<?php
// hr/leave_management.php
//
// HR / admin leave centre with three tabs: Leave Requests, Leave Balances and
// Leave Types. Every action is a POST to this same file; `form` says which:
//
//   type_create | type_update | type_status | type_delete   -> permission "create"  (leave types)
//   balance_alloc | balance_bulk                            -> permission "edit"    (balances)
//   request_action                                          -> permission "approve" (requests)
//
// The form names, their fields and the default redirects of type_create,
// balance_alloc and request_action are unchanged from the earlier version.

require_once __DIR__ . '/../authentication/guard.php';
$account = require_access('leave_requests', 'view', 'all', ['admin', 'hr']);
rbac_gate_post('leave_requests', [
  'type_create'      => 'create',
  'type_update'      => 'create',
  'type_status'      => 'create',
  'type_delete'      => 'create',
  'balance_alloc'    => 'edit',
  'balance_bulk'     => 'edit',
  'request_action'   => 'approve',
], 'form', 'edit', 'all');

require __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php'; // h(), fullName()
require __DIR__ . '/../classes/LeaveType.php';
require __DIR__ . '/../classes/LeaveBalance.php';
require __DIR__ . '/../classes/LeaveRequest.php';
require_once __DIR__ . '/../classes/DSA/Stack.php';
require_once __DIR__ . '/../classes/DSA/Queue.php';

// ---------------------------------------------------------------- constants
const LM_TABS     = ['requests', 'balances', 'types'];
const LM_STATUSES = ['Pending', 'Approved', 'Rejected', 'Cancelled', 'All'];
const LM_PER_PAGE = [10, 25, 50];
// Query-string keys a form may send back so HR returns to the same view.
const LM_URL_KEYS = ['tab', 'status', 'q', 'type', 'from', 'to', 'per', 'page', 'emp', 'year', 'inactive', 'tstatus'];

// ------------------------------------------------------------------ helpers
// All helpers are prefixed lm_ so they can never clash with the shared header.

/** A trimmed string from $_GET ('' when missing or not a string). */
function lm_get(string $key): string
{
  $value = $_GET[$key] ?? '';
  return is_string($value) ? trim($value) : '';
}

/** A trimmed string from $_POST ('' when missing or not a string). */
function lm_post(string $key): string
{
  $value = $_POST[$key] ?? '';
  return is_string($value) ? trim($value) : '';
}

/** A positive integer id from $_POST, or 0. */
function lm_post_id(string $key): int
{
  $value = lm_post($key);
  return ctype_digit($value) ? (int)$value : 0;
}

/** A valid Y-m-d date from $_GET, or ''. */
function lm_get_date(string $key): string
{
  $value = lm_get($key);
  if ($value === '') {
    return '';
  }
  $date = DateTime::createFromFormat('Y-m-d', $value);
  return ($date !== false && $date->format('Y-m-d') === $value) ? $value : '';
}

/** Link to this page. Empty values are left out so URLs stay short. */
function lm_url(array $params = []): string
{
  $clean = [];
  foreach ($params as $key => $value) {
    if ($value === null || $value === '' || $value === false) {
      continue;
    }
    $clean[$key] = $value;
  }
  return '/hr/leave_management.php' . ($clean ? '?' . http_build_query($clean) : '');
}

function lm_redirect(array $params): never
{
  header('Location: ' . lm_url($params));
  exit;
}

/** Remembers the current view so every form can send it back (see lm_back_params). */
function lm_back(?string $set = null): string
{
  static $value = '';
  if ($set !== null) {
    $value = $set;
  }
  return $value;
}

/** The view a POST came from, reduced to known keys. [] when none was sent. */
function lm_back_params(): array
{
  $raw = $_POST['back'] ?? '';
  if (!is_string($raw) || $raw === '') {
    return [];
  }
  parse_str($raw, $parsed);
  $out = [];
  foreach (LM_URL_KEYS as $key) {
    if (isset($parsed[$key]) && is_string($parsed[$key]) && $parsed[$key] !== '') {
      $out[$key] = substr($parsed[$key], 0, 100);
    }
  }
  return $out;
}

/** Hidden fields every POST form carries: CSRF token, form name, current view. */
function lm_form_fields(string $form, array $extra = []): string
{
  $html = csrf_field()
    . '<input type="hidden" name="form" value="' . h($form) . '">'
    . '<input type="hidden" name="back" value="' . h(lm_back()) . '">';
  foreach ($extra as $name => $value) {
    $html .= '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '">';
  }
  return $html;
}

/** 12.00 -> "12", 1.50 -> "1.5" */
function lm_days($value): string
{
  $text = number_format((float)$value, 2, '.', '');
  return rtrim(rtrim($text, '0'), '.');
}

function lm_date(?string $date): string
{
  if ($date === null || $date === '') {
    return '—';
  }
  $time = strtotime($date);
  return $time === false ? '—' : date('M j, Y', $time);
}

function lm_range(string $start, string $end): string
{
  return $start === $end ? lm_date($start) : lm_date($start) . ' → ' . lm_date($end);
}

function lm_initials(array $row): string
{
  $first = mb_substr((string)($row['first_name'] ?? ''), 0, 1);
  $last  = mb_substr((string)($row['last_name'] ?? ''), 0, 1);
  $text  = mb_strtoupper($first . $last);
  return $text !== '' ? $text : '?';
}

function lm_waiting(int $days): string
{
  if ($days <= 0) {
    return 'Filed today';
  }
  return 'Waiting ' . $days . ($days === 1 ? ' day' : ' days');
}

function lm_status_pill(string $status): string
{
  $classes = [
    'Pending'   => 'pill-warning',
    'Approved'  => 'pill-active',
    'Rejected'  => 'pill-inactive',
    'Cancelled' => 'pill-neutral',
  ];
  return '<span class="pill ' . ($classes[$status] ?? 'pill-neutral') . '">' . h($status) . '</span>';
}

/** Meter colour for a balance: how much of the allocation is still left. */
function lm_level(float $allocated, float $remaining): string
{
  if ($allocated <= 0) {
    return 'none';
  }
  $ratio = $remaining / $allocated;
  if ($remaining <= 0) {
    return 'empty';
  }
  return $ratio <= 0.25 ? 'low' : 'ok';
}

/**
 * Can this Pending request be approved right now, and what should HR know?
 * Mirrors the rules in LeaveRequest::approve(): one calendar year, and enough
 * days left (a missing balance row is created from the type's default days).
 */
function lm_balance_info(array $request, array $balanceMap): array
{
  $needed = (float)$request['number_of_days'];
  $yearStart = (int)substr((string)$request['start_date'], 0, 4);
  $yearEnd   = (int)substr((string)$request['end_date'], 0, 4);
  $key = $request['employee_id'] . '|' . $request['leave_type_id'] . '|' . $yearStart;
  $balance = $balanceMap[$key] ?? null;

  $implicit = $balance === null;
  $allocated = $implicit ? (float)$request['type_default_days'] : (float)$balance['allocated_days'];
  $remaining = $implicit ? (float)$request['type_default_days'] : (float)$balance['remaining_days'];

  $info = [
    'year'       => $yearStart,
    'needed'     => $needed,
    'allocated'  => $allocated,
    'remaining'  => $remaining,
    'implicit'   => $implicit,
    'state'      => 'ok',
    'canApprove' => true,
    'short'      => '',
    'text'       => '',
  ];

  if ($yearStart !== $yearEnd) {
    $info['state'] = 'span';
    $info['canApprove'] = false;
    $info['short'] = 'Spans two years';
    $info['text'] = 'This leave runs across two calendar years, which cannot be approved as one request. '
      . 'Reject it and ask the employee to file one request per year.';
  } elseif ($remaining < $needed) {
    $info['state'] = 'short';
    $info['canApprove'] = false;
    $info['short'] = $implicit && $allocated <= 0 ? 'No balance' : 'Short by ' . lm_days($needed - $remaining);
    $info['text'] = $implicit && $allocated <= 0
      ? 'Nothing is allocated for ' . $yearStart . ' and this leave type has no default days. Allocate a balance first, or reject the request.'
      : 'Only ' . lm_days($remaining) . ' day(s) left for ' . $yearStart . ' but ' . lm_days($needed) . ' requested. Allocate more days first, or reject the request.';
  } else {
    $info['short'] = lm_days($remaining) . ' of ' . lm_days($allocated) . ' left';
    $info['text'] = lm_days($remaining) . ' of ' . lm_days($allocated) . ' day(s) left for ' . $yearStart
      . '. After approval: ' . lm_days($remaining - $needed) . ' left.'
      . ($implicit ? ' (The default allocation is created on approval.)' : '');
  }

  return $info;
}

/** JSON for the Review button (read by the review dialog). Safe inside an HTML attribute. */
function lm_review_payload(array $request, array $info): string
{
  $days = (float)$request['number_of_days'];
  $payload = [
    'id'          => (int)$request['id'],
    'employee'    => fullName($request),
    'empNo'       => (string)$request['employee_no'],
    'department'  => (string)($request['department_name'] ?? ''),
    'type'        => (string)$request['leave_name'],
    'dates'       => lm_range((string)$request['start_date'], (string)$request['end_date']),
    'days'        => lm_days($days) . ($days === 1.0 ? ' day' : ' days'),
    'reason'      => (string)($request['reason'] ?? ''),
    'state'       => $info['state'],
    'text'        => $info['text'],
    'canApprove'  => (bool)$info['canApprove'],
    'allocateUrl' => lm_url(['tab' => 'balances', 'emp' => (int)$request['employee_id'], 'year' => $info['year']]),
  ];
  $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
  return $json !== false ? $json : '{}';
}

/** Page numbers to show, with '…' gaps: 1 … 4 5 6 … 12 */
function lm_page_window(int $page, int $pages): array
{
  if ($pages <= 7) {
    return range(1, $pages);
  }
  $start = max(2, $page - 1);
  $end   = min($pages - 1, $page + 1);
  if ($page <= 3) {
    $start = 2;
    $end = 4;
  }
  if ($page >= $pages - 2) {
    $start = $pages - 3;
    $end = $pages - 1;
  }
  $out = [1];
  if ($start > 2) {
    $out[] = '…';
  }
  for ($i = $start; $i <= $end; $i++) {
    $out[] = $i;
  }
  if ($end < $pages - 1) {
    $out[] = '…';
  }
  $out[] = $pages;
  return $out;
}

/**
 * "Showing 1–10 of 57", rows-per-page select and page numbers.
 * $state is the current filter set WITHOUT page; include 'per' when not 10.
 */
function lm_pager(int $total, int $page, int $pages, int $perPage, array $state, string $noun): void
{
  if ($total <= 0) {
    return;
  }
  $from = ($page - 1) * $perPage + 1;
  $to = min($total, $page * $perPage);
  $slug = trim((string)preg_replace('/[^a-z0-9]+/i', '-', $noun), '-');
  $link = static function (int $target) use ($state): string {
    return lm_url(array_merge($state, ['page' => $target > 1 ? $target : null]));
  };
?>
  <div class="lm-pager">
    <p class="lm-pager-info">
      Showing <strong><?= number_format($from) ?>–<?= number_format($to) ?></strong>
      of <strong><?= number_format($total) ?></strong> <?= h($noun) ?>
    </p>

    <?php if ($total > LM_PER_PAGE[0]): ?>
      <form method="get" action="/hr/leave_management.php" class="lm-pager-size">
        <?php foreach ($state as $key => $value): ?>
          <?php if ($key !== 'per' && $key !== 'page' && $value !== null && $value !== ''): ?>
            <input type="hidden" name="<?= h($key) ?>" value="<?= h($value) ?>">
          <?php endif; ?>
        <?php endforeach; ?>
        <label for="lm-per-<?= h($slug) ?>">Rows per page</label>
        <select name="per" id="lm-per-<?= h($slug) ?>" data-autosubmit>
          <?php foreach (LM_PER_PAGE as $option): ?>
            <option value="<?= $option ?>" <?= $option === $perPage ? 'selected' : '' ?>><?= $option ?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="button lm-btn-sm">Go</button></noscript>
      </form>
    <?php endif; ?>

    <?php if ($pages > 1): ?>
      <nav class="lm-pager-nav" aria-label="<?= h(ucfirst($noun)) ?> pages">
        <?php if ($page > 1): ?>
          <a class="lm-page lm-page-arrow" href="<?= h($link($page - 1)) ?>" rel="prev" aria-label="Previous page"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
        <?php else: ?>
          <span class="lm-page lm-page-arrow is-disabled" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>
        <?php endif; ?>

        <?php foreach (lm_page_window($page, $pages) as $item): ?>
          <?php if ($item === '…'): ?>
            <span class="lm-page-gap" aria-hidden="true">…</span>
          <?php elseif ($item === $page): ?>
            <span class="lm-page is-current" aria-current="page"><?= $item ?></span>
          <?php else: ?>
            <a class="lm-page" href="<?= h($link((int)$item)) ?>" aria-label="Page <?= (int)$item ?>"><?= (int)$item ?></a>
          <?php endif; ?>
        <?php endforeach; ?>

        <?php if ($page < $pages): ?>
          <a class="lm-page lm-page-arrow" href="<?= h($link($page + 1)) ?>" rel="next" aria-label="Next page"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
        <?php else: ?>
          <span class="lm-page lm-page-arrow is-disabled" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  </div>
<?php
}

/** Human message for a ?done= code (fixed texts, so a crafted link cannot show anything else). */
function lm_done_message(string $code, int $created = 0, int $skipped = 0): string
{
  switch ($code) {
    case 'type_created':
      return 'Leave type created.';
    case 'type_updated':
      return 'Leave type updated.';
    case 'type_activated':
      return 'Leave type activated. Employees can file it again.';
    case 'type_deactivated':
      return 'Leave type deactivated. It is hidden from new requests; existing requests and balances are kept.';
    case 'type_deleted':
      return 'Leave type deleted.';
    case 'balance_saved':
      return 'Leave balance saved.';
    case 'request_approved':
      return 'Request approved and the days were deducted from the balance.';
    case 'request_rejected':
      return 'Request rejected.';
    case 'bulk':
      return $created . ' balance' . ($created === 1 ? '' : 's') . ' created'
        . ($skipped > 0 ? '; ' . $skipped . ' already existed and were left unchanged.' : '.');
    default:
      return '';
  }
}

/** Form fields of the add / edit leave type dialog, cleaned. */
function lm_read_type_post(): array
{
  $status = lm_post('status');
  return [
    'leave_name'   => lm_post('leave_name'),
    'description'  => lm_post('description'),
    'default_days' => (int)lm_post('default_days'),
    'status'       => in_array($status, ['Active', 'Inactive'], true) ? $status : 'Active',
  ];
}

function lm_validate_type(array $data): void
{
  if ($data['leave_name'] === '') {
    throw new RuntimeException('Leave name is required.');
  }
  if (mb_strlen($data['leave_name']) > 100) {
    throw new RuntimeException('Leave name must be 100 characters or fewer.');
  }
  if ($data['default_days'] < 0 || $data['default_days'] > 365) {
    throw new RuntimeException('Default days must be a whole number from 0 to 365.');
  }
  if (mb_strlen($data['description']) > 500) {
    throw new RuntimeException('Description must be 500 characters or fewer.');
  }
}

// ------------------------------------------------------------------ models
$lt = new LeaveType($pdo);
$lb = new LeaveBalance($pdo);
$lr = new LeaveRequest($pdo);

// ------------------------------------------------- POST actions (router)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check($account['role']);

  $form     = lm_post('form');
  $back     = lm_back_params();
  $fallback = ['tab' => 'requests']; // where to go when the form did not send its view
  $err      = '';
  $done     = '';
  $doneNew  = 0;
  $doneSkip = 0;
  $bulkYear = 0;

  try {
    switch ($form) {
      case 'type_create':
        $data = lm_read_type_post();
        lm_validate_type($data);
        if ($lt->nameExists($data['leave_name'])) {
          throw new RuntimeException('A leave type named "' . $data['leave_name'] . '" already exists.');
        }
        $lt->create($data);
        AuditLogger::log('leave_type.create', 'leave_type', (int)$pdo->lastInsertId(), [
          'leave_name'   => $data['leave_name'],
          'default_days' => $data['default_days'],
          'status'       => $data['status'],
        ]);
        $fallback = ['tab' => 'types'];
        $done = 'type_created';
        break;

      case 'type_update':
        $typeId = lm_post_id('id');
        $type = $typeId > 0 ? $lt->findById($typeId) : null;
        if ($type === null) {
          throw new RuntimeException('That leave type no longer exists.');
        }
        $data = lm_read_type_post();
        lm_validate_type($data);
        if (LeaveType::isBuiltIn((string)$type['leave_name']) && strcasecmp($data['leave_name'], trim((string)$type['leave_name'])) !== 0) {
          throw new RuntimeException('"' . $type['leave_name'] . '" is a built-in leave type, so its name cannot be changed. You can still change its days, description and status.');
        }
        if ($lt->nameExists($data['leave_name'], $typeId)) {
          throw new RuntimeException('A leave type named "' . $data['leave_name'] . '" already exists.');
        }
        $lt->update($typeId, $data);
        AuditLogger::log('leave_type.update', 'leave_type', $typeId, [
          'leave_name'   => $data['leave_name'],
          'default_days' => $data['default_days'],
          'status'       => $data['status'],
          'was_name'     => $type['leave_name'],
          'was_days'     => (int)$type['default_days'],
          'was_status'   => $type['status'],
        ]);
        $fallback = ['tab' => 'types'];
        $done = 'type_updated';
        break;

      case 'type_status':
        $typeId = lm_post_id('id');
        $newStatus = lm_post('status');
        $type = $typeId > 0 ? $lt->findById($typeId) : null;
        if ($type === null) {
          throw new RuntimeException('That leave type no longer exists.');
        }
        if (!in_array($newStatus, ['Active', 'Inactive'], true)) {
          throw new RuntimeException('Invalid status.');
        }
        $lt->setStatus($typeId, $newStatus);
        AuditLogger::log('leave_type.status', 'leave_type', $typeId, [
          'leave_name' => $type['leave_name'],
          'status'     => $newStatus,
        ]);
        $fallback = ['tab' => 'types'];
        $done = $newStatus === 'Active' ? 'type_activated' : 'type_deactivated';
        break;

      case 'type_delete':
        $typeId = lm_post_id('id');
        $type = $typeId > 0 ? $lt->findById($typeId) : null;
        if ($type === null) {
          throw new RuntimeException('That leave type no longer exists.');
        }
        if (LeaveType::isBuiltIn((string)$type['leave_name'])) {
          throw new RuntimeException('"' . $type['leave_name'] . '" is a built-in leave type and cannot be deleted. Deactivate it instead.');
        }
        $usage = $lt->usage($typeId);
        if ($usage['requests'] > 0 || $usage['balances'] > 0) {
          throw new RuntimeException('"' . $type['leave_name'] . '" is already used by ' . $usage['requests'] . ' request(s) and ' . $usage['balances'] . ' balance(s), so it cannot be deleted. Deactivate it instead.');
        }
        $lt->delete($typeId);
        AuditLogger::log('leave_type.delete', 'leave_type', $typeId, ['leave_name' => $type['leave_name']]);
        $fallback = ['tab' => 'types'];
        $done = 'type_deleted';
        break;

      case 'balance_alloc':
        // Allocate/adjust one balance
        $employeeId  = lm_post_id('employee_id');  // internal employees.id
        $leaveTypeId = lm_post_id('leave_type_id');
        $yearText    = lm_post('year');
        $year        = $yearText !== '' ? (int)$yearText : (int)date('Y');
        $daysText    = lm_post('allocated_days');

        if (!is_numeric($daysText) || $employeeId <= 0 || $leaveTypeId <= 0 || $year < 2000 || $year > 2100 || (float)$daysText < 0) {
          throw new RuntimeException('Please enter valid Employee, Leave Type, Year, and Allocated Days.');
        }
        $allocated = round((float)$daysText, 2);
        if ($allocated > 366) {
          throw new RuntimeException('Allocated days cannot be more than 366.');
        }
        if ($lb->findEmployee($employeeId) === null) {
          throw new RuntimeException('That employee no longer exists.');
        }
        if ($lt->findById($leaveTypeId) === null) {
          throw new RuntimeException('That leave type no longer exists.');
        }
        $existing = $lb->find($employeeId, $leaveTypeId, $year);
        if ($existing !== null && $allocated < (float)$existing['used_days']) {
          throw new RuntimeException('Allocated days cannot be lower than the ' . lm_days($existing['used_days']) . ' day(s) already used.');
        }
        $lb->upsertAllocated($employeeId, $leaveTypeId, $year, $allocated);
        AuditLogger::log('leave_balance.allocate', 'leave_balance', $existing !== null ? (int)$existing['id'] : null, [
          'employee_id'    => $employeeId,
          'leave_type_id'  => $leaveTypeId,
          'year'           => $year,
          'allocated_days' => $allocated,
          'was_allocated'  => $existing !== null ? (float)$existing['allocated_days'] : null,
        ]);
        // Return to balances tab, keep context if you were looking at this employee/year
        $fallback = ['tab' => 'balances', 'emp' => $employeeId, 'year' => $year];
        $done = 'balance_saved';
        break;

      case 'balance_bulk':
        // Year-start allocation: adds missing balances only, never overwrites
        $yearText = lm_post('year');
        $bulkYear = $yearText !== '' ? (int)$yearText : (int)date('Y');
        if ($bulkYear < 2000 || $bulkYear > 2100) {
          throw new RuntimeException('Please enter a valid year.');
        }
        $typeIds = $_POST['type_ids'] ?? [];
        if (!is_array($typeIds)) {
          $typeIds = [];
        }
        $typeIds = array_values(array_filter(array_map('intval', $typeIds), static fn(int $id): bool => $id > 0));
        if (!$typeIds) {
          throw new RuntimeException('Select at least one leave type to allocate.');
        }
        $result = $lb->allocateDefaults($bulkYear, $typeIds);
        AuditLogger::log('leave_balance.bulk_allocate', 'leave_balance', null, [
          'year'          => $bulkYear,
          'leave_type_ids' => $typeIds,
          'created'       => $result['created'],
          'skipped'       => $result['skipped'],
        ]);
        $doneNew = $result['created'];
        $doneSkip = $result['skipped'];
        $fallback = ['tab' => 'balances', 'year' => $bulkYear];
        $done = 'bulk';
        break;

      case 'request_action':
        // Approve or Reject a request
        $requestId = lm_post_id('id');
        $action    = lm_post('action');
        if ($requestId <= 0 || !in_array($action, ['approve', 'reject'], true)) {
          throw new RuntimeException('Invalid request/action.');
        }
        $remarks = mb_substr(lm_post('remarks'), 0, 500);
        $remarks = $remarks !== '' ? $remarks : null;

        // Reviewer for the transaction history; the name is looked up
        // from users/employees when the log is written.
        $hrUserId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
        $actor    = ['role' => $_SESSION['role'] ?? 'hr'];

        if ($action === 'approve') {
          $lr->approve($requestId, $hrUserId, $actor, $remarks);
          $done = 'request_approved';
        } else {
          if (!$lr->reject($requestId, $hrUserId, $actor, $remarks)) {
            throw new RuntimeException('This request is no longer pending, so it could not be rejected.');
          }
          $done = 'request_rejected';
        }
        $fallback = ['tab' => 'requests', 'status' => 'Pending'];
        break;

      default:
        // Unknown form -> ignore
        break;
    }
  } catch (PDOException $e) {
    // PDOException extends RuntimeException, so it must be caught first:
    // database messages must never reach the browser.
    error_log('Leave management "' . $form . '" failed: ' . $e->getMessage());
    $err = 'Something went wrong while saving. Please try again.';
  } catch (RuntimeException $e) {
    $err = $e->getMessage(); // our own, user-readable rule messages
  } catch (Throwable $e) {
    error_log('Leave management "' . $form . '" failed: ' . $e->getMessage());
    $err = 'Something went wrong while saving. Please try again.';
  }

  $target = $back ?: $fallback;
  if ($bulkYear > 0 && $err === '') {
    $target['year'] = (string)$bulkYear;
  }
  if ($err !== '') {
    $target['err'] = mb_substr($err, 0, 300);
  } elseif ($done !== '') {
    $target['done'] = $done;
    if ($done === 'bulk') {
      $target['n'] = $doneNew;
      $target['s'] = $doneSkip;
    }
  }
  lm_redirect($target);
}

// ------------------------------------------------------- GET: view state
$tab = lm_get('tab');
if (!in_array($tab, LM_TABS, true)) {
  $tab = 'requests';
}

$err = mb_substr(lm_get('err'), 0, 300);
$okMessage = lm_done_message(lm_get('done'), (int)lm_get('n'), (int)lm_get('s'));

$perPage = (int)lm_get('per');
if (!in_array($perPage, LM_PER_PAGE, true)) {
  $perPage = LM_PER_PAGE[0];
}
$perParam = $perPage !== LM_PER_PAGE[0] ? $perPage : null;
$page = max(1, (int)lm_get('page'));
$search = mb_substr(lm_get('q'), 0, 100);

$canCreateType  = rbac_can('leave_requests', 'create', 'all');
$canEditBalance = rbac_can('leave_requests', 'edit', 'all');
$canApprove     = rbac_can('leave_requests', 'approve', 'all');

// Leave types (needed by filters, dialogs and the bulk allocation form)
$typesAll    = [];
$typesActive = [];
$loadError   = '';
try {
  $typesAll    = $lt->getAll();
  $typesActive = $lt->getActive();
} catch (Throwable $e) {
  error_log('Leave types load failed: ' . $e->getMessage());
  $loadError = 'Some data could not be loaded. Please refresh the page.';
}

// Summary cards (never allowed to break the page)
$metrics = ['pending' => 0, 'oldest' => null, 'onLeave' => 0, 'soon' => 0, 'types' => 0];
try {
  $row = $pdo->query("SELECT COUNT(*) AS c, MAX(DATEDIFF(NOW(), created_at)) AS oldest FROM leave_requests WHERE status = 'Pending'")->fetch(PDO::FETCH_ASSOC);
  $metrics['pending'] = (int)($row['c'] ?? 0);
  $metrics['oldest'] = isset($row['oldest']) ? (int)$row['oldest'] : null;
  $metrics['onLeave'] = (int)$pdo->query("SELECT COUNT(DISTINCT employee_id) FROM leave_requests WHERE status = 'Approved' AND CURDATE() BETWEEN start_date AND end_date")->fetchColumn();
  $metrics['soon'] = (int)$pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status = 'Approved' AND start_date > CURDATE() AND start_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)")->fetchColumn();
  $metrics['types'] = (int)$pdo->query("SELECT COUNT(*) FROM leave_types WHERE status = 'Active'")->fetchColumn();
} catch (Throwable $e) {
  error_log('Leave summary failed: ' . $e->getMessage());
}

// Defaults for every tab, so the view never meets an undefined variable
$status = 'Pending';
$typeFilter = 0;
$dateFrom = '';
$dateTo = '';
$requests = [];
$statusCounts = array_fill_keys(LM_STATUSES, 0);
$leaveHistoryStacks = []; // keyed by leave_request_id
$pendingQueue = new Queue();
$balanceMap = [];
$total = 0;
$pages = 1;

$year = (int)date('Y');
$yearText = lm_get('year');
if (ctype_digit($yearText) && (int)$yearText >= 2000 && (int)$yearText <= 2100) {
  $year = (int)$yearText;
}
$empId = ctype_digit(lm_get('emp')) ? (int)lm_get('emp') : 0;
$includeInactive = lm_get('inactive') === '1';
$empSelected = null;
$empBalances = [];
$pendingDays = [];
$overview = [];
$overviewBalances = [];
$coverage = ['total' => 0, 'allocated' => 0];

$typeStatus = lm_get('tstatus');
if (!in_array($typeStatus, ['Active', 'Inactive'], true)) {
  $typeStatus = '';
}
$typeRows = [];
$typeCounts = ['Active' => 0, 'Inactive' => 0, 'All' => 0];

try {
  if ($tab === 'requests') {
    // Requests: filter by status, search, type and dates
    $status = lm_get('status');
    if (!in_array($status, LM_STATUSES, true)) {
      $status = 'Pending';
    }
    $typeFilter = ctype_digit(lm_get('type')) ? (int)lm_get('type') : 0;
    $dateFrom = lm_get_date('from');
    $dateTo = lm_get_date('to');
    $filters = ['status' => $status, 'q' => $search, 'type' => $typeFilter, 'from' => $dateFrom, 'to' => $dateTo];

    $total = $lr->countForHR($filters);
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);
    $requests = $lr->searchForHR($filters, $perPage, ($page - 1) * $perPage);
    $statusCounts = $lr->statusCounts($filters);

    // ── DSA: Stack — status history for each request on this page ──
    foreach ($lr->getHistoryForRequests(array_column($requests, 'id')) as $log) {
      $rid = (int)$log['leave_request_id'];
      if (!isset($leaveHistoryStacks[$rid])) {
        $leaveHistoryStacks[$rid] = new Stack();
      }
      // Push each status change onto the stack
      $leaveHistoryStacks[$rid]->push([
        'action'     => $log['action'],
        'old_status' => $log['old_status'],
        'new_status' => $log['new_status'],
        'changed_by' => $log['performed_by_name'],
        'role'       => $log['performed_by_role'],
        'remarks'    => $log['remarks'],
        'changed_at' => $log['created_at'],
      ]);
    }

    // ── DSA: Queue — the oldest Pending requests, front = next to review ──
    $queueRows = $lr->getPendingQueue(5);
    foreach ($queueRows as $row) {
      $pendingQueue->enqueue($row);
    }

    // Balances behind the Pending requests shown (page rows and queue)
    $needBalance = [];
    foreach (array_merge($requests, $queueRows) as $row) {
      if ($row['status'] === 'Pending') {
        $needBalance[(int)$row['employee_id']] = (int)substr((string)$row['start_date'], 0, 4);
      }
    }
    $balanceYears = [];
    foreach (array_merge($requests, $queueRows) as $row) {
      if ($row['status'] === 'Pending') {
        $balanceYears[(int)substr((string)$row['start_date'], 0, 4)] = true;
        $balanceYears[(int)substr((string)$row['end_date'], 0, 4)] = true;
      }
    }
    foreach ($lb->getForEmployees(array_keys($needBalance), array_keys($balanceYears)) as $b) {
      $balanceMap[$b['employee_id'] . '|' . $b['leave_type_id'] . '|' . $b['year']] = $b;
    }
  } elseif ($tab === 'balances') {
    $coverage = $lb->coverage($year);

    // An exact employee number (EMP-001) opens that employee straight away
    if ($empId === 0 && $search !== '') {
      $exact = $lb->findEmployeeByNumber($search);
      if ($exact !== null) {
        $empId = (int)$exact['id'];
      }
    }

    if ($empId === 0) {
      $total = $lb->countEmployees($search, $includeInactive);
      $pages = max(1, (int)ceil($total / $perPage));
      $page = min($page, $pages);
      $overview = $lb->searchEmployees($search, $includeInactive, $perPage, ($page - 1) * $perPage);
      // A single search result opens straight away
      if ($search !== '' && $total === 1 && $overview) {
        $empId = (int)$overview[0]['id'];
      }
    }

    if ($empId > 0) {
      $empSelected = $lb->findEmployee($empId);
      if ($empSelected === null) {
        $empId = 0;
      }
    }

    if ($empSelected !== null) {
      $empBalances = $lb->getAllTypesForEmployee($empId, $year);
      $pendingDays = $lb->getPendingDays($empId, $year);
    } elseif ($overview) {
      foreach ($lb->getForEmployees(array_column($overview, 'id'), [$year]) as $b) {
        $overviewBalances[(int)$b['employee_id']][] = $b;
      }
    }
  } else { // types
    $total = $lt->countFiltered($search, $typeStatus);
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);
    $typeRows = $lt->searchWithUsage($search, $typeStatus, $perPage, ($page - 1) * $perPage);
    $typeCounts = $lt->statusCounts();
  }
} catch (Throwable $e) {
  error_log('Leave management load failed (' . $tab . '): ' . $e->getMessage());
  $loadError = 'Some data could not be loaded. Please refresh the page.';
}

// The filters of the current view, WITHOUT the page number (used by links, pager, forms)
if ($tab === 'requests') {
  $viewState = ['tab' => 'requests', 'status' => $status, 'q' => $search, 'type' => $typeFilter ?: null, 'from' => $dateFrom, 'to' => $dateTo, 'per' => $perParam];
} elseif ($tab === 'balances') {
  $viewState = ['tab' => 'balances', 'q' => $empSelected === null ? $search : null, 'emp' => $empSelected !== null ? $empId : null, 'year' => $year, 'inactive' => $includeInactive ? '1' : null, 'per' => $perParam];
} else {
  $viewState = ['tab' => 'types', 'q' => $search, 'tstatus' => $typeStatus, 'per' => $perParam];
}
// Every form posts this back so HR returns to the same page of the same view
lm_back(http_build_query(array_filter(
  array_merge($viewState, ['page' => $page > 1 ? $page : null]),
  static fn($value): bool => $value !== null && $value !== ''
)));

require __DIR__ . '/../templates/hrTemplates/header.php';
?>

<div id="lm-root" data-tab="<?= h($tab) ?>">

<section class="page-head lm-head">
  <div class="ph-text">
    <p class="eyebrow">TIME AND LEAVE</p>
    <h1>Leave Management</h1>
    <p>Review requests, keep balances accurate and manage the leave types employees can file.</p>
  </div>
  <div class="ph-actions">
    <span class="lm-live">Real-time updates: <strong data-realtime-status>Offline</strong></span>
    <?php if ($tab === 'types' && $canCreateType): ?>
      <button type="button" class="primary-button" data-type-new><i class="bi bi-plus-lg" aria-hidden="true"></i> New leave type</button>
    <?php elseif ($tab === 'balances' && $canEditBalance): ?>
      <button type="button" class="primary-button" data-open="lm-bulk-dialog"><i class="bi bi-people" aria-hidden="true"></i> Allocate for everyone</button>
    <?php endif; ?>
  </div>
</section>

<?php if ($err !== ''): ?>
  <div class="lm-alert lm-alert-error" role="alert"><i class="bi bi-exclamation-octagon" aria-hidden="true"></i><span><?= h($err) ?></span></div>
<?php endif; ?>
<?php if ($okMessage !== ''): ?>
  <div class="lm-alert lm-alert-ok" role="status"><i class="bi bi-check-circle" aria-hidden="true"></i><span><?= h($okMessage) ?></span></div>
<?php endif; ?>
<?php if ($loadError !== ''): ?>
  <div class="lm-alert lm-alert-error" role="alert"><i class="bi bi-exclamation-octagon" aria-hidden="true"></i><span><?= h($loadError) ?></span></div>
<?php endif; ?>

<div id="lm-refresh" class="lm-alert lm-alert-info" role="status" hidden>
  <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
  <span>Leave activity just happened. Refresh to see the latest.</span>
  <button type="button" class="button lm-btn-sm" data-reload>Refresh</button>
</div>

<div class="metric-strip lm-metrics">
  <article class="metric-card lm-stat">
    <span class="lm-stat-ico lm-ico-amber"><i class="bi bi-hourglass-split" aria-hidden="true"></i></span>
    <span class="metric-title">Pending approval</span>
    <span class="metric-number"><?= (int)$metrics['pending'] ?></span>
    <span class="metric-description"><?= $metrics['pending'] > 0 && $metrics['oldest'] !== null ? 'Oldest ' . lm_waiting((int)$metrics['oldest']) : 'Nothing waiting' ?></span>
  </article>
  <article class="metric-card lm-stat">
    <span class="lm-stat-ico lm-ico-teal"><i class="bi bi-person-walking" aria-hidden="true"></i></span>
    <span class="metric-title">On leave today</span>
    <span class="metric-number teal"><?= (int)$metrics['onLeave'] ?></span>
    <span class="metric-description">Approved, covering today</span>
  </article>
  <article class="metric-card lm-stat">
    <span class="lm-stat-ico lm-ico-blue"><i class="bi bi-calendar-event" aria-hidden="true"></i></span>
    <span class="metric-title">Starting in 7 days</span>
    <span class="metric-number blue"><?= (int)$metrics['soon'] ?></span>
    <span class="metric-description">Approved, upcoming</span>
  </article>
  <article class="metric-card lm-stat">
    <span class="lm-stat-ico lm-ico-violet"><i class="bi bi-tags" aria-hidden="true"></i></span>
    <span class="metric-title">Active leave types</span>
    <span class="metric-number purple"><?= (int)$metrics['types'] ?></span>
    <span class="metric-description">Employees can file these</span>
  </article>
</div>

<nav class="lm-tabs" aria-label="Leave management sections">
  <a class="lm-tab <?= $tab === 'requests' ? 'is-active' : '' ?>" href="<?= h(lm_url(['tab' => 'requests'])) ?>" <?= $tab === 'requests' ? 'aria-current="page"' : '' ?>>
    <i class="bi bi-inbox" aria-hidden="true"></i> Leave Requests
    <?php if ($metrics['pending'] > 0): ?><span class="lm-count lm-count-warn"><?= (int)$metrics['pending'] ?></span><?php endif; ?>
  </a>
  <a class="lm-tab <?= $tab === 'balances' ? 'is-active' : '' ?>" href="<?= h(lm_url(['tab' => 'balances'])) ?>" <?= $tab === 'balances' ? 'aria-current="page"' : '' ?>>
    <i class="bi bi-piggy-bank" aria-hidden="true"></i> Leave Balances
  </a>
  <a class="lm-tab <?= $tab === 'types' ? 'is-active' : '' ?>" href="<?= h(lm_url(['tab' => 'types'])) ?>" <?= $tab === 'types' ? 'aria-current="page"' : '' ?>>
    <i class="bi bi-tags" aria-hidden="true"></i> Leave Types
    <span class="lm-count"><?= (int)$metrics['types'] ?></span>
  </a>
</nav>

<?php if ($tab === 'requests'): ?>
<!-- ======================================================== LEAVE REQUESTS -->

  <nav class="lm-statusbar" aria-label="Filter by status">
    <?php foreach (LM_STATUSES as $s): ?>
      <a class="lm-statuslink lm-s-<?= h(strtolower($s)) ?> <?= $status === $s ? 'is-active' : '' ?>"
        href="<?= h(lm_url(array_merge($viewState, ['status' => $s]))) ?>"
        <?= $status === $s ? 'aria-current="true"' : '' ?>>
        <?= h($s) ?> <span class="lm-count"><?= (int)($statusCounts[$s] ?? 0) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>

  <?php $filtersActive = $search !== '' || $typeFilter > 0 || $dateFrom !== '' || $dateTo !== ''; ?>
  <form method="get" action="/hr/leave_management.php" class="toolbar lm-filters panel">
    <input type="hidden" name="tab" value="requests">
    <input type="hidden" name="status" value="<?= h($status) ?>">
    <?php if ($perParam !== null): ?><input type="hidden" name="per" value="<?= (int)$perParam ?>"><?php endif; ?>
    <div class="field grow">
      <label for="lm-q">Search employee</label>
      <input type="search" id="lm-q" name="q" value="<?= h($search) ?>" placeholder="EMP-001 or employee name" autocomplete="off">
    </div>
    <div class="field">
      <label for="lm-type">Leave type</label>
      <select id="lm-type" name="type">
        <option value="">All types</option>
        <?php foreach ($typesAll as $t): ?>
          <option value="<?= (int)$t['id'] ?>" <?= $typeFilter === (int)$t['id'] ? 'selected' : '' ?>><?= h($t['leave_name']) ?><?= $t['status'] === 'Inactive' ? ' (inactive)' : '' ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="lm-from">Leave from</label>
      <input type="date" id="lm-from" name="from" value="<?= h($dateFrom) ?>">
    </div>
    <div class="field">
      <label for="lm-to">Leave to</label>
      <input type="date" id="lm-to" name="to" value="<?= h($dateTo) ?>">
    </div>
    <div class="tb-actions">
      <button type="submit" class="primary-button"><i class="bi bi-funnel" aria-hidden="true"></i> Apply</button>
      <?php if ($filtersActive): ?>
        <a class="button" href="<?= h(lm_url(['tab' => 'requests', 'status' => $status, 'per' => $perParam])) ?>">Reset</a>
      <?php endif; ?>
    </div>
  </form>

  <?php if (!$pendingQueue->isEmpty()): ?>
    <!-- ── Queue: Pending Requests Panel (oldest first, FIFO) ── -->
    <section class="panel lm-queue" aria-labelledby="lm-queue-title">
      <div class="panel-head">
        <h2 id="lm-queue-title"><i class="bi bi-hourglass-split" aria-hidden="true"></i> Approval queue</h2>
        <span class="muted">Oldest first (FIFO) · <?= (int)$metrics['pending'] ?> waiting in total</span>
      </div>
      <ol class="lm-queue-list">
        <?php $position = 1; ?>
        <?php foreach ($pendingQueue->toArray() as $qItem): ?>
          <?php $qInfo = lm_balance_info($qItem, $balanceMap); ?>
          <li class="lm-queue-item <?= $position === 1 ? 'is-next' : '' ?>">
            <span class="lm-queue-pos"><?= $position === 1 ? 'Next' : '#' . $position ?></span>
            <span class="lm-person">
              <span class="lm-avatar" aria-hidden="true"><?= h(lm_initials($qItem)) ?></span>
              <span class="lm-person-text">
                <strong><?= h(fullName($qItem)) ?></strong>
                <small><?= h($qItem['leave_name']) ?> · <?= h(lm_range((string)$qItem['start_date'], (string)$qItem['end_date'])) ?> · <?= h(lm_days($qItem['number_of_days'])) ?> day<?= (float)$qItem['number_of_days'] === 1.0 ? '' : 's' ?></small>
              </span>
            </span>
            <span class="lm-queue-wait"><?= h(lm_waiting((int)$qItem['waiting_days'])) ?></span>
            <?php if ($canApprove): ?>
              <button type="button" class="button lm-btn-sm lm-btn-review" data-review="<?= h(lm_review_payload($qItem, $qInfo)) ?>"><i class="bi bi-eye" aria-hidden="true"></i> Review</button>
            <?php endif; ?>
          </li>
          <?php $position++; ?>
        <?php endforeach; ?>
      </ol>
    </section>
  <?php endif; ?>

  <section class="panel table-card" aria-label="Leave requests">
    <div class="panel-head">
      <h2><?= $status === 'All' ? 'All requests' : h($status) . ' requests' ?></h2>
      <span class="muted"><?= number_format($total) ?> found<?= $status === 'Pending' && $total > 1 ? ' · oldest first' : '' ?></span>
    </div>
    <div class="lm-scroll">
      <table class="lm-table">
        <thead>
          <tr>
            <th>Employee</th>
            <th>Leave type</th>
            <th>Dates</th>
            <th>Days</th>
            <th>Balance</th>
            <th>Status</th>
            <th>Filed</th>
            <th><span class="lm-sr">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($requests)): ?>
            <tr>
              <td colspan="8">
                <div class="empty-state">
                  <span class="es-ico"><i class="bi bi-inbox" aria-hidden="true"></i></span>
                  <?= $filtersActive ? 'No requests match these filters.' : 'No ' . ($status === 'All' ? '' : strtolower($status) . ' ') . 'requests.' ?>
                </div>
              </td>
            </tr>
          <?php else: foreach ($requests as $r): ?>
            <?php
            $rid = (int)$r['id'];
            $isPending = $r['status'] === 'Pending';
            // ── DSA: Stack — status history for this request ──
            $stack   = $leaveHistoryStacks[$rid] ?? new Stack();
            $history = $stack->toArrayReversed();
            $trail   = $stack->size();
            $info    = $isPending ? lm_balance_info($r, $balanceMap) : null;
            ?>
            <tr class="lm-row">
              <td>
                <div class="lm-person">
                  <span class="lm-avatar" aria-hidden="true"><?= h(lm_initials($r)) ?></span>
                  <span class="lm-person-text">
                    <strong><?= h(fullName($r)) ?></strong>
                    <small><?= h($r['employee_no']) ?><?= !empty($r['department_name']) ? ' · ' . h($r['department_name']) : '' ?></small>
                  </span>
                </div>
              </td>
              <td><?= h($r['leave_name']) ?></td>
              <td class="lm-nowrap"><?= h(lm_range((string)$r['start_date'], (string)$r['end_date'])) ?></td>
              <td><?= h(lm_days($r['number_of_days'])) ?></td>
              <td>
                <?php if ($info !== null): ?>
                  <span class="lm-bal lm-bal-<?= h($info['state']) ?>" title="<?= h($info['text']) ?>"><?= h($info['short']) ?></span>
                <?php else: ?>
                  <span class="muted">—</span>
                <?php endif; ?>
              </td>
              <td><?= lm_status_pill((string)$r['status']) ?></td>
              <td class="lm-nowrap"><span class="lm-filed"><?= h(lm_date(substr((string)$r['created_at'], 0, 10))) ?></span></td>
              <td>
                <div class="lm-actions">
                  <?php if ($isPending && $canApprove && $info !== null): ?>
                    <button type="button" class="button lm-btn-sm lm-btn-review" data-review="<?= h(lm_review_payload($r, $info)) ?>"><i class="bi bi-check2-square" aria-hidden="true"></i> Review</button>
                  <?php endif; ?>
                  <button type="button" class="lm-iconbtn" data-toggle-detail="lm-detail-<?= $rid ?>" aria-expanded="false" aria-controls="lm-detail-<?= $rid ?>" aria-label="Show details for request <?= $rid ?>">
                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                  </button>
                </div>
              </td>
            </tr>
            <tr class="lm-detail" id="lm-detail-<?= $rid ?>" hidden>
              <td colspan="8">
                <div class="lm-detail-grid">
                  <div>
                    <h3>Reason</h3>
                    <p><?= !empty($r['reason']) ? nl2br(h($r['reason'])) : '<span class="muted">No reason given.</span>' ?></p>
                    <?php if ($r['status'] === 'Approved' || $r['status'] === 'Rejected'): ?>
                      <h3>Reviewed</h3>
                      <p><?= h(lm_date(!empty($r['approved_at']) ? substr((string)$r['approved_at'], 0, 10) : null)) ?></p>
                    <?php endif; ?>
                  </div>
                  <div>
                    <h3>History <span class="muted">(<?= $trail ?> change<?= $trail === 1 ? '' : 's' ?>, newest first)</span></h3>
                    <?php if ($trail > 0): ?>
                      <ol class="lm-timeline">
                        <?php foreach ($history as $entry): ?>
                          <li>
                            <span class="pill pill-neutral"><?= h($entry['old_status'] ?? 'New') ?></span>
                            <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            <span class="pill <?= $entry['new_status'] === 'Approved' ? 'pill-active' : ($entry['new_status'] === 'Rejected' ? 'pill-inactive' : 'pill-neutral') ?>"><?= h($entry['new_status'] ?? '') ?></span>
                            <span class="muted">
                              <?= h($entry['action'] === 'Reminder' ? 'Reminder sent' : 'by ' . ($entry['changed_by'] ?? 'system')) ?>
                              · <?= h(date('M j, Y g:i A', strtotime((string)$entry['changed_at']))) ?>
                            </span>
                            <?php if (!empty($entry['remarks'])): ?>
                              <span class="lm-remark">“<?= h($entry['remarks']) ?>”</span>
                            <?php endif; ?>
                          </li>
                        <?php endforeach; ?>
                      </ol>
                    <?php else: ?>
                      <p class="muted">No history recorded.</p>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php lm_pager($total, $page, $pages, $perPage, $viewState, 'requests'); ?>
  </section>

<?php elseif ($tab === 'balances'): ?>
<!-- ======================================================== LEAVE BALANCES -->

  <?php if ($empSelected === null): ?>
    <form method="get" action="/hr/leave_management.php" class="toolbar lm-filters panel">
      <input type="hidden" name="tab" value="balances">
      <?php if ($perParam !== null): ?><input type="hidden" name="per" value="<?= (int)$perParam ?>"><?php endif; ?>
      <div class="field grow">
        <label for="lm-q">Search employee</label>
        <input type="search" id="lm-q" name="q" value="<?= h($search) ?>" placeholder="EMP-001 or employee name" autocomplete="off">
      </div>
      <div class="field">
        <label for="lm-year">Year</label>
        <input type="number" id="lm-year" name="year" min="2000" max="2100" value="<?= (int)$year ?>">
      </div>
      <div class="field lm-check-field">
        <label class="lm-check"><input type="checkbox" name="inactive" value="1" <?= $includeInactive ? 'checked' : '' ?>> Include inactive</label>
      </div>
      <div class="tb-actions">
        <button type="submit" class="primary-button"><i class="bi bi-search" aria-hidden="true"></i> Search</button>
        <?php if ($search !== '' || $includeInactive): ?>
          <a class="button" href="<?= h(lm_url(['tab' => 'balances', 'year' => $year, 'per' => $perParam])) ?>">Reset</a>
        <?php endif; ?>
      </div>
    </form>

    <?php $missing = max(0, $coverage['total'] - $coverage['allocated']); ?>
    <div class="lm-coverage <?= $missing > 0 ? 'has-gap' : '' ?>">
      <i class="bi <?= $missing > 0 ? 'bi-exclamation-triangle' : 'bi-check-circle' ?>" aria-hidden="true"></i>
      <span>
        <strong><?= (int)$coverage['allocated'] ?> of <?= (int)$coverage['total'] ?></strong> active employees have leave allocated for <?= (int)$year ?>.
        <?php if ($missing > 0): ?>
          <?= (int)$missing ?> still have none<?= $canEditBalance ? ' — use “Allocate for everyone” to add them.' : '.' ?>
        <?php endif; ?>
      </span>
    </div>

    <section class="panel table-card" aria-label="Employee leave balances">
      <div class="panel-head">
        <h2>Balances for <?= (int)$year ?></h2>
        <span class="muted"><?= number_format($total) ?> employee<?= $total === 1 ? '' : 's' ?></span>
      </div>
      <div class="lm-scroll">
        <table class="lm-table">
          <thead>
            <tr>
              <th>Employee</th>
              <th>Leave balances (left / allocated)</th>
              <th><span class="lm-sr">Manage</span></th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($overview)): ?>
              <tr>
                <td colspan="3">
                  <div class="empty-state">
                    <span class="es-ico"><i class="bi bi-people" aria-hidden="true"></i></span>
                    <?= $search !== '' ? 'No employee found for “' . h($search) . '”.' : 'No employees found.' ?>
                  </div>
                </td>
              </tr>
            <?php else: foreach ($overview as $e): ?>
              <?php $rows = $overviewBalances[(int)$e['id']] ?? []; ?>
              <tr class="lm-row">
                <td>
                  <div class="lm-person">
                    <span class="lm-avatar" aria-hidden="true"><?= h(lm_initials($e)) ?></span>
                    <span class="lm-person-text">
                      <strong><?= h(fullName($e)) ?></strong>
                      <small><?= h($e['employee_id']) ?><?= !empty($e['department_name']) ? ' · ' . h($e['department_name']) : '' ?><?= $e['employment_status'] === 'Inactive' ? ' · Inactive' : '' ?></small>
                    </span>
                  </div>
                </td>
                <td>
                  <?php if (empty($rows)): ?>
                    <span class="pill pill-neutral">Not allocated for <?= (int)$year ?></span>
                  <?php else: ?>
                    <div class="lm-chips">
                      <?php foreach ($rows as $b): ?>
                        <span class="lm-chip lm-chip-<?= h(lm_level((float)$b['allocated_days'], (float)$b['remaining_days'])) ?>">
                          <?= h($b['leave_name']) ?> <strong><?= h(lm_days($b['remaining_days'])) ?>/<?= h(lm_days($b['allocated_days'])) ?></strong>
                        </span>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td>
                  <a class="button lm-btn-sm" href="<?= h(lm_url(['tab' => 'balances', 'emp' => (int)$e['id'], 'year' => $year])) ?>">
                    <?= $canEditBalance ? 'Manage' : 'View' ?> <i class="bi bi-arrow-right" aria-hidden="true"></i>
                  </a>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
      <?php lm_pager($total, $page, $pages, $perPage, $viewState, 'employees'); ?>
    </section>

  <?php else: ?>
    <?php
    $backToList = lm_url(['tab' => 'balances', 'year' => $year, 'per' => $perParam]);
    ?>
    <section class="panel lm-empcard">
      <div class="lm-person lm-person-lg">
        <span class="lm-avatar lm-avatar-lg" aria-hidden="true"><?= h(lm_initials($empSelected)) ?></span>
        <span class="lm-person-text">
          <a class="lm-back" href="<?= h($backToList) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> All employees</a>
          <strong><?= h(fullName($empSelected)) ?></strong>
          <small>
            <?= h($empSelected['employee_id']) ?>
            <?= !empty($empSelected['department_name']) ? ' · ' . h($empSelected['department_name']) : '' ?>
            <?= !empty($empSelected['date_hired']) ? ' · Hired ' . h(lm_date((string)$empSelected['date_hired'])) : '' ?>
          </small>
        </span>
      </div>
      <div class="lm-yearnav" aria-label="Year">
        <a class="lm-iconbtn" href="<?= h(lm_url(['tab' => 'balances', 'emp' => $empId, 'year' => $year - 1])) ?>" aria-label="Previous year"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
        <strong><?= (int)$year ?></strong>
        <a class="lm-iconbtn" href="<?= h(lm_url(['tab' => 'balances', 'emp' => $empId, 'year' => $year + 1])) ?>" aria-label="Next year"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
      </div>
    </section>

    <section class="panel table-card" aria-label="Leave balances of <?= h(fullName($empSelected)) ?>">
      <div class="panel-head">
        <h2>Leave balances for <?= (int)$year ?></h2>
        <span class="muted"><?= $canEditBalance ? 'Set how many days this employee gets per leave type' : 'View only' ?></span>
      </div>
      <div class="lm-scroll">
        <table class="lm-table">
          <thead>
            <tr>
              <th>Leave type</th>
              <th>Allocated</th>
              <th>Used</th>
              <th>Pending</th>
              <th>Remaining</th>
              <th>Usage</th>
              <?php if ($canEditBalance): ?><th>Allocate days</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($empBalances)): ?>
              <tr><td colspan="7"><div class="empty-state"><span class="es-ico"><i class="bi bi-tags" aria-hidden="true"></i></span>No active leave types yet. Add one in the Leave Types tab.</div></td></tr>
            <?php else: foreach ($empBalances as $b): ?>
              <?php
              $has = $b['balance_id'] !== null;
              $alloc = $has ? (float)$b['allocated_days'] : 0.0;
              $used = $has ? (float)$b['used_days'] : 0.0;
              $left = $has ? (float)$b['remaining_days'] : 0.0;
              $pend = (float)($pendingDays[(int)$b['leave_type_id']] ?? 0);
              $pct = $alloc > 0 ? min(100, max(0, (int)round($used / $alloc * 100))) : 0;
              ?>
              <tr class="lm-row">
                <td>
                  <strong><?= h($b['leave_name']) ?></strong>
                  <?php if ($b['type_status'] === 'Inactive'): ?><span class="lm-tag">Inactive type</span><?php endif; ?>
                  <small class="lm-sub">Default <?= h(lm_days($b['default_days'])) ?> days</small>
                </td>
                <td><?= $has ? h(lm_days($alloc)) : '<span class="pill pill-neutral">Not allocated</span>' ?></td>
                <td><?= $has ? h(lm_days($used)) : '—' ?></td>
                <td><?= $pend > 0 ? '<span class="pill pill-warning">' . h(lm_days($pend)) . '</span>' : '<span class="muted">—</span>' ?></td>
                <td><?= $has ? '<strong class="lm-left lm-left-' . h(lm_level($alloc, $left)) . '">' . h(lm_days($left)) . '</strong>' : '—' ?></td>
                <td>
                  <?php if ($has && $alloc > 0): ?>
                    <div class="lm-meter lm-meter-<?= h(lm_level($alloc, $left)) ?>" role="img" aria-label="<?= $pct ?> percent used"><span style="width: <?= $pct ?>%"></span></div>
                    <small class="lm-sub"><?= $pct ?>% used</small>
                  <?php else: ?>
                    <span class="muted">—</span>
                  <?php endif; ?>
                </td>
                <?php if ($canEditBalance): ?>
                  <td>
                    <form method="post" class="lm-alloc-form lm-once">
                      <?= lm_form_fields('balance_alloc', ['employee_id' => (int)$empSelected['id'], 'leave_type_id' => (int)$b['leave_type_id'], 'year' => $year]) ?>
                      <input type="number" name="allocated_days" min="<?= h(lm_days($used)) ?>" max="366" step="0.5"
                        value="<?= h(lm_days($has ? $alloc : $b['default_days'])) ?>"
                        aria-label="Allocated days for <?= h($b['leave_name']) ?>" required>
                      <button type="submit" class="button lm-btn-sm"><?= $has ? 'Update' : 'Allocate' ?></button>
                    </form>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
      <p class="lm-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Allocated days cannot go below the days already used. “Pending” days are requested but not yet deducted.</p>
    </section>
  <?php endif; ?>

<?php else: ?>
<!-- ============================================================ LEAVE TYPES -->

  <nav class="lm-statusbar" aria-label="Filter by status">
    <?php foreach (['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'] as $value => $label): ?>
      <a class="lm-statuslink <?= $typeStatus === $value ? 'is-active' : '' ?>"
        href="<?= h(lm_url(array_merge($viewState, ['tstatus' => $value]))) ?>"
        <?= $typeStatus === $value ? 'aria-current="true"' : '' ?>>
        <?= h($label) ?> <span class="lm-count"><?= (int)($typeCounts[$value === '' ? 'All' : $value] ?? 0) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>

  <form method="get" action="/hr/leave_management.php" class="toolbar lm-filters panel">
    <input type="hidden" name="tab" value="types">
    <input type="hidden" name="tstatus" value="<?= h($typeStatus) ?>">
    <?php if ($perParam !== null): ?><input type="hidden" name="per" value="<?= (int)$perParam ?>"><?php endif; ?>
    <div class="field grow">
      <label for="lm-q">Search leave types</label>
      <input type="search" id="lm-q" name="q" value="<?= h($search) ?>" placeholder="Name or description" autocomplete="off">
    </div>
    <div class="tb-actions">
      <button type="submit" class="primary-button"><i class="bi bi-search" aria-hidden="true"></i> Search</button>
      <?php if ($search !== ''): ?>
        <a class="button" href="<?= h(lm_url(['tab' => 'types', 'tstatus' => $typeStatus, 'per' => $perParam])) ?>">Reset</a>
      <?php endif; ?>
    </div>
  </form>

  <section class="panel table-card" aria-label="Leave types">
    <div class="panel-head">
      <h2>Leave types</h2>
      <span class="muted"><?= number_format($total) ?> found</span>
    </div>
    <div class="lm-scroll">
      <table class="lm-table">
        <thead>
          <tr>
            <th>Leave type</th>
            <th>Default days</th>
            <th>Status</th>
            <th>Used by</th>
            <?php if ($canCreateType): ?><th><span class="lm-sr">Actions</span></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($typeRows)): ?>
            <tr><td colspan="5"><div class="empty-state"><span class="es-ico"><i class="bi bi-tags" aria-hidden="true"></i></span><?= $search !== '' || $typeStatus !== '' ? 'No leave types match.' : 'No leave types yet.' ?></div></td></tr>
          <?php else: foreach ($typeRows as $t): ?>
            <?php
            $tid = (int)$t['id'];
            $builtIn = LeaveType::isBuiltIn((string)$t['leave_name']);
            $inUse = (int)$t['request_count'] > 0 || (int)$t['balance_count'] > 0;
            $payload = [
              'id' => $tid, 'name' => $t['leave_name'], 'description' => $t['description'],
              'days' => (int)$t['default_days'], 'status' => $t['status'], 'builtin' => $builtIn,
            ];
            $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            ?>
            <tr class="lm-row">
              <td>
                <strong><?= h($t['leave_name']) ?></strong>
                <span class="lm-tag <?= $builtIn ? '' : 'lm-tag-custom' ?>"><?= $builtIn ? ' ' : 'Custom' ?></span>
                <?php if (!empty($t['description'])): ?><small class="lm-sub"><?= h($t['description']) ?></small><?php endif; ?>
              </td>
              <td>
                <?= h(lm_days($t['default_days'])) ?>
                <?php if ((int)$t['default_days'] === 0 && $t['status'] === 'Active'): ?>
                  <span class="lm-tag lm-tag-warn" title="Requests of this type cannot be approved until days are allocated to the employee">No default</span>
                <?php endif; ?>
              </td>
              <td><span class="pill <?= $t['status'] === 'Active' ? 'pill-active' : 'pill-neutral' ?>"><?= h($t['status']) ?></span></td>
              <td>
                <span class="muted"><?= (int)$t['request_count'] ?> request<?= (int)$t['request_count'] === 1 ? '' : 's' ?> · <?= (int)$t['balance_count'] ?> balance<?= (int)$t['balance_count'] === 1 ? '' : 's' ?></span>
              </td>
              <?php if ($canCreateType): ?>
                <td>
                  <div class="lm-actions">
                    <button type="button" class="button lm-btn-sm" data-type-edit="<?= h($payloadJson ?: '{}') ?>"><i class="bi bi-pencil" aria-hidden="true"></i> Edit</button>
                    <form method="post" class="lm-inline"
                      data-confirm="<?= $t['status'] === 'Active' ? 'Hide “' . h($t['leave_name']) . '” from new requests? Existing requests and balances are kept.' : 'Let employees file “' . h($t['leave_name']) . '” again?' ?>"
                      data-confirm-title="<?= $t['status'] === 'Active' ? 'Deactivate leave type' : 'Activate leave type' ?>"
                      data-confirm-label="<?= $t['status'] === 'Active' ? 'Deactivate' : 'Activate' ?>"
                      <?= $t['status'] === 'Active' ? 'data-confirm-tone="danger"' : '' ?>>
                      <?= lm_form_fields('type_status', ['id' => $tid, 'status' => $t['status'] === 'Active' ? 'Inactive' : 'Active']) ?>
                      <button type="submit" class="button lm-btn-sm"><?= $t['status'] === 'Active' ? 'Deactivate' : 'Activate' ?></button>
                    </form>
                    <?php if (!$builtIn && !$inUse): ?>
                      <form method="post" class="lm-inline"
                        data-confirm="Permanently delete “<?= h($t['leave_name']) ?>”? This cannot be undone."
                        data-confirm-title="Delete leave type" data-confirm-label="Delete" data-confirm-tone="danger">
                        <?= lm_form_fields('type_delete', ['id' => $tid]) ?>
                        <button type="submit" class="lm-iconbtn lm-iconbtn-danger" aria-label="Delete <?= h($t['leave_name']) ?>"><i class="bi bi-trash" aria-hidden="true"></i></button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <p class="lm-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Default days are used when a balance is first created. Changing them does not alter balances that already exist. Built-in types keep their names because the employee filing form depends on them.</p>
    <?php lm_pager($total, $page, $pages, $perPage, $viewState, 'leave types'); ?>
  </section>
<?php endif; ?>

<?php if ($canCreateType): ?>
<!-- Add / edit leave type -->
<dialog id="lm-type-dialog" class="lm-dialog" aria-labelledby="lm-type-title">
  <form method="post" class="lm-once">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= h(lm_back()) ?>">
    <input type="hidden" name="form" id="lm-type-form" value="type_create">
    <input type="hidden" name="id" id="lm-type-id" value="">
    <div class="lm-dialog-head">
      <h2 id="lm-type-title">New leave type</h2>
      <button type="button" class="lm-iconbtn" data-close aria-label="Close"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>
    <div class="lm-dialog-body">
      <div class="lm-formrow">
        <label for="lm-type-name">Leave name *</label>
        <input type="text" id="lm-type-name" name="leave_name" maxlength="100" required>
        <small id="lm-type-note" class="lm-sub" hidden>This is a built-in type, so its name is locked.</small>
      </div>
      <div class="lm-formrow">
        <label for="lm-type-days">Default days</label>
        <input type="number" id="lm-type-days" name="default_days" min="0" max="365" step="1" value="0">
        <small class="lm-sub">Given to an employee when their balance is first created.</small>
      </div>
      <div class="lm-formrow">
        <label for="lm-type-desc">Description</label>
        <textarea id="lm-type-desc" name="description" maxlength="500" rows="3"></textarea>
      </div>
      <div class="lm-formrow">
        <label for="lm-type-status">Status</label>
        <select id="lm-type-status" name="status">
          <option value="Active">Active</option>
          <option value="Inactive">Inactive</option>
        </select>
      </div>
    </div>
    <div class="lm-dialog-foot">
      <button type="button" class="button" data-close>Cancel</button>
      <button type="submit" class="primary-button" id="lm-type-submit">Add leave type</button>
    </div>
  </form>
</dialog>
<?php endif; ?>

<?php if ($canApprove): ?>
<!-- Review a pending request -->
<dialog id="lm-review-dialog" class="lm-dialog" aria-labelledby="lm-rv-title">
  <form method="post" class="lm-once">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= h(lm_back()) ?>">
    <input type="hidden" name="form" value="request_action">
    <input type="hidden" name="id" id="lm-rv-id" value="">
    <div class="lm-dialog-head">
      <h2 id="lm-rv-title">Review leave request</h2>
      <button type="button" class="lm-iconbtn" data-close aria-label="Close"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>
    <div class="lm-dialog-body">
      <dl class="lm-facts">
        <div><dt>Employee</dt><dd id="lm-rv-emp"></dd></div>
        <div><dt>Leave type</dt><dd id="lm-rv-type"></dd></div>
        <div><dt>Dates</dt><dd id="lm-rv-dates"></dd></div>
        <div><dt>Days</dt><dd id="lm-rv-days"></dd></div>
        <div class="lm-facts-wide"><dt>Reason</dt><dd id="lm-rv-reason"></dd></div>
      </dl>
      <div id="lm-rv-balance" class="lm-callout" role="note"></div>
      <a id="lm-rv-allocate" class="lm-back" href="#" hidden><i class="bi bi-piggy-bank" aria-hidden="true"></i> Open this employee’s balances</a>
      <div class="lm-formrow">
        <label for="lm-rv-remarks">Remarks <span class="muted">(optional, the employee can read this in their leave history)</span></label>
        <textarea id="lm-rv-remarks" name="remarks" maxlength="500" rows="3" placeholder="For example: approved, enjoy your break"></textarea>
      </div>
    </div>
    <div class="lm-dialog-foot">
      <button type="button" class="button" data-close>Cancel</button>
      <button type="submit" name="action" value="reject" class="button lm-btn-reject"><i class="bi bi-x-circle" aria-hidden="true"></i> Reject</button>
      <button type="submit" name="action" value="approve" class="primary-button" id="lm-rv-approve"><i class="bi bi-check-circle" aria-hidden="true"></i> Approve</button>
    </div>
  </form>
</dialog>
<?php endif; ?>

<?php if ($canEditBalance): ?>
<!-- Year-start allocation for everyone -->
<dialog id="lm-bulk-dialog" class="lm-dialog" aria-labelledby="lm-bulk-title">
  <form method="post" class="lm-once">
    <?= lm_form_fields('balance_bulk') ?>
    <div class="lm-dialog-head">
      <h2 id="lm-bulk-title">Allocate leave for everyone</h2>
      <button type="button" class="lm-iconbtn" data-close aria-label="Close"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>
    <div class="lm-dialog-body">
      <div class="lm-formrow">
        <label for="lm-bulk-year">Year</label>
        <input type="number" id="lm-bulk-year" name="year" min="2000" max="2100" value="<?= (int)$year ?>" required>
      </div>
      <fieldset class="lm-formrow lm-fieldset">
        <legend>Leave types</legend>
        <?php foreach ($typesActive as $t): ?>
          <?php
          $days = (int)$t['default_days'];
          $perPerson = (bool)preg_match('/maternity|paternity/i', (string)$t['leave_name']);
          ?>
          <label class="lm-check">
            <input type="checkbox" name="type_ids[]" value="<?= (int)$t['id'] ?>" <?= ($days > 0 && !$perPerson) ? 'checked' : '' ?> <?= $days <= 0 ? 'disabled' : '' ?>>
            <?= h($t['leave_name']) ?>
            <small class="lm-sub"><?= $days > 0 ? h(lm_days($days)) . ' days' . ($perPerson ? ' · usually given per employee' : '') : 'no default days' ?></small>
          </label>
        <?php endforeach; ?>
      </fieldset>
      <div class="lm-callout lm-callout-ok">
        <i class="bi bi-shield-check" aria-hidden="true"></i>
        Only <strong>adds missing balances</strong> for <?= (int)$coverage['total'] ?> active employees. Balances that already exist for that year are never changed.
      </div>
    </div>
    <div class="lm-dialog-foot">
      <button type="button" class="button" data-close>Cancel</button>
      <button type="submit" class="primary-button"><i class="bi bi-people" aria-hidden="true"></i> Allocate</button>
    </div>
  </form>
</dialog>
<?php endif; ?>

<!-- Generic confirmation -->
<dialog id="lm-confirm-dialog" class="lm-dialog lm-dialog-sm" aria-labelledby="lm-confirm-title">
  <div class="lm-dialog-head">
    <h2 id="lm-confirm-title">Please confirm</h2>
    <button type="button" class="lm-iconbtn" data-close aria-label="Close"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
  </div>
  <div class="lm-dialog-body"><p id="lm-confirm-text"></p></div>
  <div class="lm-dialog-foot">
    <button type="button" class="button" data-close>Cancel</button>
    <button type="button" class="primary-button" id="lm-confirm-ok">Confirm</button>
  </div>
</dialog>

</div>

<script>
(function () {
  'use strict';
  var root = document.getElementById('lm-root');
  if (!root) { return; }

  function $(selector, scope) { return (scope || document).querySelector(selector); }
  function $$(selector, scope) { return Array.prototype.slice.call((scope || document).querySelectorAll(selector)); }
  function openDialog(dialog) {
    if (!dialog) { return; }
    if (typeof dialog.showModal === 'function') { dialog.showModal(); } else { dialog.setAttribute('open', ''); }
  }
  function closeDialog(dialog) {
    if (typeof dialog.close === 'function') { dialog.close(); } else { dialog.removeAttribute('open'); }
  }
  function parse(text) { try { return JSON.parse(text); } catch (e) { return null; } }

  // Dialogs: close buttons and a click on the dimmed backdrop
  $$('dialog.lm-dialog').forEach(function (dialog) {
    dialog.addEventListener('click', function (event) { if (event.target === dialog) { closeDialog(dialog); } });
    $$('[data-close]', dialog).forEach(function (button) {
      button.addEventListener('click', function () { closeDialog(dialog); });
    });
  });

  // Leave type: add / edit
  var typeDialog = $('#lm-type-dialog');
  function openType(data) {
    var editing = !!(data && data.id);
    $('#lm-type-form').value = editing ? 'type_update' : 'type_create';
    $('#lm-type-id').value = editing ? data.id : '';
    $('#lm-type-title').textContent = editing ? 'Edit leave type' : 'New leave type';
    var name = $('#lm-type-name');
    name.value = editing ? data.name : '';
    name.readOnly = !!(editing && data.builtin);
    $('#lm-type-note').hidden = !(editing && data.builtin);
    $('#lm-type-days').value = editing ? data.days : 0;
    $('#lm-type-desc').value = editing && data.description ? data.description : '';
    $('#lm-type-status').value = editing ? data.status : 'Active';
    $('#lm-type-submit').textContent = editing ? 'Save changes' : 'Add leave type';
    openDialog(typeDialog);
    (name.readOnly ? $('#lm-type-days') : name).focus();
  }

  // Review a request
  var reviewDialog = $('#lm-review-dialog');
  function openReview(data) {
    $('#lm-rv-id').value = data.id;
    $('#lm-rv-emp').textContent = data.employee + ' (' + data.empNo + ')' + (data.department ? ' · ' + data.department : '');
    $('#lm-rv-type').textContent = data.type;
    $('#lm-rv-dates').textContent = data.dates;
    $('#lm-rv-days').textContent = data.days;
    $('#lm-rv-reason').textContent = data.reason || 'No reason given.';
    var note = $('#lm-rv-balance');
    note.className = 'lm-callout lm-callout-' + data.state;
    note.textContent = data.text;
    var link = $('#lm-rv-allocate');
    link.hidden = data.canApprove;
    link.href = data.allocateUrl;
    $('#lm-rv-approve').disabled = !data.canApprove;
    $('#lm-rv-remarks').value = '';
    openDialog(reviewDialog);
  }

  // Confirmation for small forms (data-confirm)
  var confirmDialog = $('#lm-confirm-dialog');
  var confirmForm = null;
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form.matches || !form.matches('form[data-confirm]')) { return; }
    event.preventDefault();
    confirmForm = form;
    $('#lm-confirm-title').textContent = form.getAttribute('data-confirm-title') || 'Please confirm';
    $('#lm-confirm-text').textContent = form.getAttribute('data-confirm');
    var ok = $('#lm-confirm-ok');
    ok.textContent = form.getAttribute('data-confirm-label') || 'Confirm';
    ok.className = form.getAttribute('data-confirm-tone') === 'danger' ? 'button lm-btn-reject' : 'primary-button';
    openDialog(confirmDialog);
  });
  $('#lm-confirm-ok').addEventListener('click', function () {
    if (!confirmForm) { return; }
    var form = confirmForm;
    confirmForm = null;
    closeDialog(confirmDialog);
    form.submit(); // programmatic submit does not re-trigger the handler above
  });

  // One click handler for every action button
  document.addEventListener('click', function (event) {
    var target = event.target.closest('[data-type-new],[data-type-edit],[data-review],[data-open],[data-toggle-detail],[data-reload]');
    if (!target) { return; }
    if (target.hasAttribute('data-type-new')) { openType(null); }
    else if (target.hasAttribute('data-type-edit')) { openType(parse(target.getAttribute('data-type-edit'))); }
    else if (target.hasAttribute('data-review')) { var data = parse(target.getAttribute('data-review')); if (data) { openReview(data); } }
    else if (target.hasAttribute('data-open')) { openDialog(document.getElementById(target.getAttribute('data-open'))); }
    else if (target.hasAttribute('data-reload')) { window.location.replace(window.location.href.split('#')[0]); }
    else if (target.hasAttribute('data-toggle-detail')) {
      var row = document.getElementById(target.getAttribute('data-toggle-detail'));
      if (row) {
        var open = row.hidden;
        row.hidden = !open;
        target.setAttribute('aria-expanded', open ? 'true' : 'false');
        target.classList.toggle('is-open', open);
      }
    }
  });

  // Rows-per-page changes apply straight away
  $$('select[data-autosubmit]').forEach(function (select) {
    select.addEventListener('change', function () { select.form.submit(); });
  });

  // Stop double submits (disabled one tick later so the clicked button's value is still sent)
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (event.defaultPrevented || !form.matches || !form.matches('form.lm-once')) { return; }
    setTimeout(function () {
      $$('button[type="submit"]', form).forEach(function (button) { button.disabled = true; });
    }, 0);
  });

  // Real-time: never reload while HR is typing or has a dialog open
  window.addEventListener('hris:realtime', function (event) {
    var detail = event.detail || {};
    if (String(detail.type || '').indexOf('leave.') !== 0) { return; }
    if (String(detail.action || '').toLowerCase() === 'reminder') { return; }
    event.preventDefault(); // this page decides when to refresh
    var active = document.activeElement;
    var busy = $$('dialog.lm-dialog').some(function (dialog) { return dialog.open; })
      || (active && /^(INPUT|TEXTAREA|SELECT)$/.test(active.tagName));
    if (!busy && root.getAttribute('data-tab') === 'requests') {
      setTimeout(function () { window.location.replace(window.location.href.split('#')[0]); }, 2500);
    } else {
      $('#lm-refresh').hidden = false;
    }
  });
})();
</script>

<!-- Real-time: HR hears every leave event. This page handles the refresh itself (see above). -->
<script src="../asset/js/realtime.js" data-refresh="prompt" defer></script>
