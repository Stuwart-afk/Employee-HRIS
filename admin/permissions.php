<?php
// admin/permissions.php
// Roles & Permissions (RBAC v2)
//
//   Overview      who can do what, at a glance (read only)
//   Edit access   change HR, Employee, Team Leader and Manager
//   Check a user  what one real account can do, and which pages it can open
//   Page map      which permission each page needs, and who passes
//   History       every change made on this page
//
// Rules (also shown on the page):
//   - Admin always has everything and cannot be edited, so nobody can lock themselves out.
//   - User management, Audit trail, Roles & Permissions and Backups are admin only.
//   - A rank ADDS to the role. "Deny" on a rank blocks an action even if the role allows it.

require_once __DIR__ . '/../authentication/guard.php';

$account = require_access('system_settings', 'view', 'all', ['admin']);
rbac_gate_post('system_settings', ['save' => 'edit', 'reset' => 'edit'], 'op', 'edit', 'all');

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../classes/AuditLogger.php';
require_once __DIR__ . '/../classes/RbacPages.php';

$pdo = guard_pdo();

// ─────────────────────────── what can be edited ───────────────────────────

$subjects = [
    'role:hr' => [
        'type' => 'role', 'key' => 'hr', 'label' => 'HR Staff', 'kind' => 'Role',
        'scope' => 'all', 'scopeText' => 'All employees',
        'desc' => 'HR works on the whole company. Tick what HR may do in each module.',
    ],
    'role:employee' => [
        'type' => 'role', 'key' => 'employee', 'label' => 'Employee', 'kind' => 'Role',
        'scope' => 'own', 'scopeText' => 'Own records only',
        'desc' => 'Everyone with an employee account starts here. Self-service only.',
    ],
    'rank:team_leader' => [
        'type' => 'rank', 'key' => 'team_leader', 'label' => 'Team Leader', 'kind' => 'Rank',
        'scope' => 'team', 'scopeText' => 'Direct reports (team)',
        'desc' => 'Adds to the Employee role. Granted actions apply to the leader\'s team.',
    ],
    'rank:manager' => [
        'type' => 'rank', 'key' => 'manager', 'label' => 'Manager', 'kind' => 'Rank',
        'scope' => 'department', 'scopeText' => 'Whole department',
        'desc' => 'Adds to the Employee role. Granted actions apply to the manager\'s department.',
    ],
];

// Powerful actions get a warning mark and are highlighted in the review step.
$sensitive = [
    'payroll'          => ['create', 'edit', 'approve'],
    'employee_records' => ['create', 'delete'],
    'attendance'       => ['delete', 'approve'],
    'leave_requests'   => ['approve'],
    'promotion_management' => ['approve'],
];

$tabs = [
    'overview' => ['Overview', 'bi-grid-3x3-gap'],
    'edit'     => ['Edit access', 'bi-sliders'],
    'check'    => ['Check a user', 'bi-person-check'],
    'pages'    => ['Page map', 'bi-signpost-split'],
    'history'  => ['History', 'bi-clock-history'],
];

$tab = (string) ($_GET['tab'] ?? 'overview');
if (!isset($tabs[$tab])) {
    $tab = 'overview';
}
$who = (string) ($_GET['who'] ?? 'role:hr');
if (!isset($subjects[$who])) {
    $who = 'role:hr';
}

$flashOk = '';
$flashErr = '';

if (isset($_GET['saved'])) {
    $n = (int) $_GET['saved'];
    $flashOk = $n > 0
        ? $n . ' permission change' . ($n === 1 ? '' : 's') . ' saved. They apply immediately.'
        : 'Nothing was changed.';
}
if (isset($_GET['reset'])) {
    $flashOk = 'Defaults restored.';
}

// ─────────────────────────── save / reset ───────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check($account['role']);

    $op         = (string) ($_POST['op'] ?? '');
    $subjectKey = (string) ($_POST['subject'] ?? '');

    try {
        if (!isset($subjects[$subjectKey])) {
            throw new RuntimeException('Unknown role or rank.');
        }
        $type = $subjects[$subjectKey]['type'];
        $key  = $subjects[$subjectKey]['key'];

        if ($op === 'save') {
            $cells = $_POST['cell'] ?? [];
            if (!is_array($cells)) {
                throw new RuntimeException('Invalid permission data.');
            }
            $changes = Rbac::saveSubject($pdo, $type, $key, $cells);

            if ($changes) {
                $lines = [];
                foreach ($changes as [$module, $action, $from, $to]) {
                    $mLabel = Rbac::CATALOG[$module]['label'] ?? $module;
                    $aLabel = Rbac::CATALOG[$module]['actions'][$action][0] ?? $action;
                    $lines[] = "{$mLabel} > {$aLabel}: {$from} -> {$to}";
                }
                AuditLogger::log('update', 'rbac_permissions', null, [
                    'message' => 'Permissions changed for ' . $subjects[$subjectKey]['label'] . ' (' . count($changes) . ').',
                    'subject' => $subjectKey,
                    'changes' => array_slice($lines, 0, 80),
                ]);
            }
            header('Location: /admin/permissions.php?tab=edit&who=' . rawurlencode($subjectKey) . '&saved=' . count($changes));
            exit;
        }

        if ($op === 'reset') {
            $rows = Rbac::resetSubject($pdo, $type, $key);
            AuditLogger::log('update', 'rbac_permissions', null, [
                'message' => 'Permissions reset to defaults for ' . $subjects[$subjectKey]['label'] . '.',
                'subject' => $subjectKey,
                'rows'    => $rows,
            ]);
            header('Location: /admin/permissions.php?tab=edit&who=' . rawurlencode($subjectKey) . '&reset=1');
            exit;
        }

        throw new RuntimeException('Unknown action.');
    } catch (RuntimeException $e) {
        $flashErr = $e->getMessage();
        $tab = 'edit';
        $who = isset($subjects[$subjectKey]) ? $subjectKey : $who;
    } catch (Throwable $e) {
        error_log('permissions.php save failed: ' . $e->getMessage());
        $flashErr = 'Could not save the changes. Nothing was changed. Please try again.';
        $tab = 'edit';
        $who = isset($subjects[$subjectKey]) ? $subjectKey : $who;
    }
}

// ─────────────────────────── helpers for the views ───────────────────────────

/** Catalog modules grouped by their group name, in catalog order. */
$groups = [];
foreach (Rbac::CATALOG as $moduleKey => $def) {
    $groups[$def['group']][$moduleKey] = $def;
}

$scopeText = [
    'all' => 'all data', 'department' => 'department', 'team' => 'team', 'own' => 'own data', 'none' => 'no access',
];

/** Chips for one subject/module in the overview and check views. */
$renderChips = static function (array $eff, string $module, ?array $base = null) use ($scopeText): string {
    $out = '';
    foreach (Rbac::CATALOG[$module]['actions'] as $action => $meta) {
        $scope = $eff[$module][$action] ?? 'none';
        if ($scope === 'none') {
            continue;
        }
        $viaRank = $base !== null && (($base[$module][$action] ?? 'none') === 'none' || Rbac::scopeLevel($scope) > Rbac::scopeLevel($base[$module][$action]));
        $out .= '<span class="pm2-tag' . ($viaRank ? ' pm2-tag-rank' : '') . '" title="'
            . h($meta[1] . ' (' . ($scopeText[$scope] ?? $scope) . ')') . '">' . h($meta[0]) . '</span>';
    }
    return $out !== '' ? $out : '<span class="pm2-none">&mdash;</span>';
};

$pageTitle = 'Roles & Permissions';
$cssPageOverride = 'users';
require __DIR__ . '/../templates/adminTemplates/header.php';
?>
<style>
.pm2{width:100%;max-width:1240px;margin-inline:auto;padding:0 20px 120px;display:grid;gap:16px;min-width:0}
.pm2,.pm2 *{box-sizing:border-box}
.pm2 h1{margin:4px 0 6px;font-size:clamp(25px,3vw,32px)}
.pm2-sub{margin:0;color:var(--muted,#9aa6cf);font-size:13.5px;max-width:760px;line-height:1.5}
.pm2-eyebrow{margin:0;font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:var(--teal,#76f5e8);font-weight:700}
.pm2-tabs{display:flex;gap:6px;flex-wrap:wrap;border-bottom:1px solid var(--line,#2a3566);padding-bottom:0}
.pm2-tab{display:inline-flex;align-items:center;gap:8px;padding:11px 16px;border-radius:12px 12px 0 0;color:var(--muted,#9aa6cf);text-decoration:none;font-weight:600;font-size:14px;border:1px solid transparent;border-bottom:none;margin-bottom:-1px}
.pm2-tab:hover{color:var(--text,#eef2ff)}
.pm2-tab.on{color:var(--text,#eef2ff);background:var(--panel,#141b38);border-color:var(--line,#2a3566)}
.pm2-card{background:var(--panel,#141b38);border:1px solid var(--line,#2a3566);border-radius:16px;padding:18px}
.pm2-card h2{margin:0 0 4px;font-size:17px}
.pm2-flash{padding:12px 16px;border-radius:12px;font-size:14px;border:1px solid}
.pm2-ok{background:rgba(52,211,153,.1);border-color:rgba(52,211,153,.4);color:#6ee7b7}
.pm2-err{background:rgba(251,113,133,.1);border-color:rgba(251,113,133,.45);color:#fda4af}
.pm2-note{display:grid;gap:8px;grid-template-columns:repeat(auto-fit,minmax(230px,1fr))}
.pm2-note div{background:var(--panel-2,#1a2347);border:1px solid var(--line,#2a3566);border-radius:12px;padding:12px 14px;font-size:13px;color:var(--muted,#9aa6cf);line-height:1.45}
.pm2-note b{display:block;color:var(--text,#eef2ff);margin-bottom:2px;font-size:13.5px}

/* overview + page map tables */
.pm2-scroll{overflow-x:auto;border-radius:14px;border:1px solid var(--line,#2a3566)}
.pm2-table{width:100%;border-collapse:collapse;font-size:13.5px;min-width:760px}
.pm2-table th,.pm2-table td{padding:11px 12px;border-bottom:1px solid var(--line,#2a3566);text-align:left;vertical-align:top}
.pm2-table thead th{background:var(--panel-2,#1a2347);font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:var(--muted,#9aa6cf);position:sticky;top:0;z-index:1}
.pm2-table tbody tr:last-child td{border-bottom:none}
.pm2-table .pm2-grp td{background:rgba(139,92,246,.09);font-weight:700;font-size:12px;letter-spacing:.1em;text-transform:uppercase;color:var(--purple,#9f8ff2)}
.pm2-mod{font-weight:600}
.pm2-mod small{display:block;font-weight:400;color:var(--muted,#9aa6cf);font-size:12px;margin-top:2px}
.pm2-colsub{display:block;text-transform:none;letter-spacing:0;font-weight:500;font-size:11.5px;margin-top:2px;color:var(--muted,#9aa6cf)}
.pm2-tag{display:inline-block;margin:2px 4px 2px 0;padding:3px 9px;border-radius:999px;font-size:12px;font-weight:600;background:rgba(59,130,246,.14);color:#93c5fd;border:1px solid rgba(59,130,246,.35)}
.pm2-tag-rank{background:rgba(139,92,246,.16);color:#c4b5fd;border-color:rgba(139,92,246,.45)}
.pm2-none{color:var(--muted,#9aa6cf);opacity:.6}
.pm2-lock{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;color:var(--muted,#9aa6cf)}
.pm2-legend{display:flex;gap:14px;flex-wrap:wrap;font-size:12.5px;color:var(--muted,#9aa6cf);align-items:center}
.pm2-yes{color:#34d399;font-weight:700}
.pm2-no{color:var(--muted,#9aa6cf);opacity:.55}

/* edit tab */
.pm2-who{display:flex;gap:8px;flex-wrap:wrap}
.pm2-pill{display:flex;flex-direction:column;gap:1px;padding:10px 16px;border-radius:14px;border:1px solid var(--line,#2a3566);background:var(--panel,#141b38);color:var(--text,#eef2ff);text-decoration:none;min-width:150px}
.pm2-pill small{color:var(--muted,#9aa6cf);font-size:11.5px}
.pm2-pill b{font-size:14px}
.pm2-pill.on{border-color:var(--blue,#3b82f6);box-shadow:0 0 0 1px var(--blue,#3b82f6) inset;background:rgba(59,130,246,.1)}
.pm2-bar{display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between}
.pm2-search{flex:1 1 240px;max-width:360px;padding:10px 14px;border-radius:12px;border:1px solid var(--line,#2a3566);background:var(--panel-2,#1a2347);color:var(--text,#eef2ff);font-size:14px}
.pm2-grouphead{margin:18px 0 8px;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:var(--purple,#9f8ff2);font-weight:700}
.pm2-row{display:grid;grid-template-columns:minmax(180px,250px) 1fr auto;gap:12px;align-items:center;padding:12px 0;border-top:1px solid var(--line,#2a3566)}
.pm2-row:first-of-type{border-top:none}
.pm2-row[hidden]{display:none}
.pm2-chips{display:flex;gap:8px;flex-wrap:wrap}
.pm2-chip{position:relative;display:inline-flex;align-items:center;gap:7px;padding:8px 13px;border-radius:999px;border:1px solid var(--line,#2a3566);background:var(--panel-2,#1a2347);color:var(--muted,#9aa6cf);font-size:13px;font-weight:600;cursor:pointer;user-select:none;transition:.12s}
.pm2-chip:hover{border-color:var(--blue,#3b82f6);color:var(--text,#eef2ff)}
.pm2-chip input[type=checkbox]{position:absolute;opacity:0;pointer-events:none}
.pm2-chip i{font-size:13px}
.pm2-chip.is-on,.pm2-chip:has(input:checked){background:rgba(52,211,153,.14);border-color:rgba(52,211,153,.55);color:#6ee7b7}
.pm2-chip.is-deny{background:rgba(251,113,133,.14);border-color:rgba(251,113,133,.55);color:#fda4af}
.pm2-chip.is-inherit-on{border-style:dashed;color:#9bd8c6}
.pm2-chip.is-changed{box-shadow:0 0 0 2px rgba(251,191,36,.55)}
.pm2-chip:has(input:disabled){opacity:.6;cursor:not-allowed}
.pm2-chip .pm2-warn{color:#fbbf24;font-size:12px}
.pm2-mini{display:flex;gap:6px}
.pm2-mini button{padding:6px 10px;border-radius:10px;border:1px solid var(--line,#2a3566);background:transparent;color:var(--muted,#9aa6cf);font-size:12px;cursor:pointer}
.pm2-mini button:hover{color:var(--text,#eef2ff);border-color:var(--blue,#3b82f6)}
.pm2-adminonly{opacity:.75}
.pm2-savebar{position:fixed;left:50%;bottom:18px;transform:translateX(-50%);z-index:50;display:flex;gap:14px;align-items:center;background:#0e1430;border:1px solid var(--blue,#3b82f6);border-radius:16px;padding:12px 16px;box-shadow:0 14px 40px rgba(0,0,0,.5);max-width:calc(100vw - 24px)}
.pm2-savebar[hidden]{display:none}
.pm2-btn{padding:10px 16px;border-radius:12px;border:1px solid var(--line,#2a3566);background:var(--panel-2,#1a2347);color:var(--text,#eef2ff);font-weight:600;font-size:14px;cursor:pointer}
.pm2-btn.primary{background:var(--accent-grad,linear-gradient(100deg,#76f5e8,#3b82f6));color:#06101f;border-color:transparent}
.pm2-btn.danger{border-color:rgba(251,113,133,.5);color:#fda4af}
dialog.pm2-dialog{width:min(640px,calc(100vw - 24px));border:1px solid var(--line,#2a3566);border-radius:18px;background:var(--panel,#141b38);color:var(--text,#eef2ff);padding:0}
dialog.pm2-dialog::backdrop{background:rgba(3,6,18,.7)}
.pm2-dhead{padding:18px 20px 6px}.pm2-dhead h3{margin:0;font-size:18px}
.pm2-dlist{margin:0;padding:6px 20px 12px;max-height:48vh;overflow:auto;list-style:none;display:grid;gap:6px}
.pm2-dlist li{display:flex;gap:10px;align-items:center;font-size:13.5px;padding:8px 10px;border-radius:10px;background:var(--panel-2,#1a2347)}
.pm2-dlist li.warn{border:1px solid rgba(251,191,36,.5)}
.pm2-dfoot{display:flex;justify-content:flex-end;gap:10px;padding:12px 20px 18px}
.pm2-arrow{color:var(--muted,#9aa6cf)}
.pm2-to-allow{color:#6ee7b7;font-weight:700}.pm2-to-deny,.pm2-to-none{color:#fda4af;font-weight:700}.pm2-to-inherit{color:#9aa6cf;font-weight:700}

/* check tab */
.pm2-pick{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.pm2-pick select{min-width:300px;max-width:100%;padding:10px 14px;border-radius:12px;border:1px solid var(--line,#2a3566);background:var(--panel-2,#1a2347);color:var(--text,#eef2ff);font-size:14px}
.pm2-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px}
.pm2-kpi{background:var(--panel-2,#1a2347);border:1px solid var(--line,#2a3566);border-radius:12px;padding:12px 14px}
.pm2-kpi b{display:block;font-size:20px}.pm2-kpi span{font-size:12px;color:var(--muted,#9aa6cf)}
.pm2-pages{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:8px;margin-top:8px}
.pm2-pages a,.pm2-pages span{display:flex;align-items:center;gap:8px;padding:9px 12px;border-radius:10px;font-size:13px;text-decoration:none;border:1px solid var(--line,#2a3566);background:var(--panel-2,#1a2347);color:var(--text,#eef2ff)}
.pm2-pages a:hover{border-color:var(--blue,#3b82f6)}
.pm2-pages span{opacity:.45}
.pm2-hist{display:grid;gap:10px}
.pm2-hist details{background:var(--panel-2,#1a2347);border:1px solid var(--line,#2a3566);border-radius:12px;padding:12px 14px}
.pm2-hist summary{cursor:pointer;font-weight:600;font-size:14px;display:flex;gap:10px;flex-wrap:wrap;justify-content:space-between}
.pm2-hist summary small{color:var(--muted,#9aa6cf);font-weight:500}
.pm2-hist ul{margin:10px 0 0;padding-left:18px;color:var(--muted,#9aa6cf);font-size:13px;line-height:1.6}
@media (max-width:820px){.pm2-row{grid-template-columns:1fr}.pm2-mini{justify-content:flex-start}.pm2-savebar{flex-wrap:wrap;justify-content:center;width:calc(100vw - 24px)}}
</style>

<div class="pm2">

  <div>
    <p class="pm2-eyebrow">Administration</p>
    <h1>Roles &amp; Permissions</h1>
    <p class="pm2-sub">Decide who can see and do what. Changes apply immediately and every change is written to the audit trail.</p>
  </div>

  <nav class="pm2-tabs" aria-label="Permission sections">
    <?php foreach ($tabs as $key => [$label, $icon]): ?>
      <a class="pm2-tab<?= $tab === $key ? ' on' : '' ?>" href="/admin/permissions.php?tab=<?= h($key) ?><?= $key === 'edit' ? '&who=' . h(rawurlencode($who)) : '' ?>">
        <i class="bi <?= h($icon) ?>"></i><?= h($label) ?>
      </a>
    <?php endforeach; ?>
  </nav>

  <?php if ($flashOk !== ''): ?><div class="pm2-flash pm2-ok" role="status"><?= h($flashOk) ?></div><?php endif; ?>
  <?php if ($flashErr !== ''): ?><div class="pm2-flash pm2-err" role="alert"><?= h($flashErr) ?></div><?php endif; ?>

<?php // ════════════════════════ OVERVIEW ════════════════════════ ?>
<?php if ($tab === 'overview'): ?>
  <?php
    $cols = [
        'admin'       => ['Admin', 'everything, always'],
        'hr'          => ['HR', 'all employees'],
        'employee'    => ['Employee', 'own records'],
        'team_leader' => ['Team Leader', 'Employee + team'],
        'manager'     => ['Manager', 'Employee + department'],
    ];
    $eff = [];
    foreach (RbacPages::SUBJECTS as $subjectKey => [$srole, $srank]) {
        $eff[$subjectKey] = Rbac::effective($pdo, $srole, $srank ?? 'employee');
    }
  ?>
  <div class="pm2-note">
    <div><b>Role = the portal</b>Admin, HR and Employee decide which portal someone uses and their baseline access.</div>
    <div><b>Rank = extra power</b>Team Leaders and Managers are employees who <em>add</em> access to their team or department.</div>
    <div><b>Admin only</b>User management, Audit trail, Roles &amp; Permissions and Backups can never be given to anyone else.</div>
  </div>

  <div class="pm2-legend">
    <span><span class="pm2-tag">Action</span> from the role</span>
    <span><span class="pm2-tag pm2-tag-rank">Action</span> added by the rank</span>
    <span>Hover an action to see what it means.</span>
  </div>

  <div class="pm2-scroll">
    <table class="pm2-table">
      <thead>
        <tr>
          <th style="min-width:200px">Module</th>
          <?php foreach ($cols as $c): ?><th><?= h($c[0]) ?><span class="pm2-colsub"><?= h($c[1]) ?></span></th><?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($groups as $groupName => $mods): ?>
        <tr class="pm2-grp"><td colspan="<?= count($cols) + 1 ?>"><?= h($groupName) ?></td></tr>
        <?php foreach ($mods as $moduleKey => $def): ?>
          <tr>
            <td class="pm2-mod"><?= h($def['label']) ?><small><?= h($def['description']) ?></small></td>
            <?php foreach ($cols as $subjectKey => $c): ?>
              <td>
                <?php
                  if ($subjectKey !== 'admin' && Rbac::isAdminOnly($moduleKey)) {
                      echo '<span class="pm2-lock"><i class="bi bi-lock"></i> Admin only</span>';
                  } else {
                      $base = in_array($subjectKey, ['team_leader', 'manager'], true) ? $eff['employee'] : null;
                      echo $renderChips($eff[$subjectKey], $moduleKey, $base);
                  }
                ?>
              </td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p><a class="pm2-btn primary" style="display:inline-block;text-decoration:none" href="/admin/permissions.php?tab=edit">Edit access</a></p>

<?php // ════════════════════════ EDIT ════════════════════════ ?>
<?php elseif ($tab === 'edit'): ?>
  <?php
    $sub = $subjects[$who];
    $isRole = $sub['type'] === 'role';
    $cells = Rbac::currentCells($pdo, $sub['type'], $sub['key']);
    $roleBase = $isRole ? [] : Rbac::currentCells($pdo, 'role', 'employee');
  ?>
  <div class="pm2-who" role="tablist" aria-label="Choose what to edit">
    <?php foreach ($subjects as $key => $s): ?>
      <a class="pm2-pill<?= $who === $key ? ' on' : '' ?>" href="/admin/permissions.php?tab=edit&amp;who=<?= h(rawurlencode($key)) ?>">
        <small><?= h($s['kind']) ?></small><b><?= h($s['label']) ?></b>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="pm2-card">
    <div class="pm2-bar">
      <div>
        <h2><?= h($sub['label']) ?> <span class="pm2-tag<?= $isRole ? '' : ' pm2-tag-rank' ?>"><?= h($sub['scopeText']) ?></span></h2>
        <p class="pm2-sub"><?= h($sub['desc']) ?></p>
        <p class="pm2-sub" style="margin-top:6px">
          <?php if ($isRole): ?>
            Click an action to turn it <b>on</b> or <b>off</b>.
          <?php else: ?>
            Click an action to cycle: <b>Inherit</b> (use the Employee role) &rarr; <b>Allow</b> (add it) &rarr; <b>Deny</b> (block it even if the role allows it).
          <?php endif; ?>
        </p>
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <input class="pm2-search" id="pmSearch" type="search" placeholder="Find a module..." aria-label="Find a module">
        <form method="post" id="pmResetForm" style="margin:0">
          <?= csrf_field() ?>
          <input type="hidden" name="op" value="reset">
          <input type="hidden" name="subject" value="<?= h($who) ?>">
          <button class="pm2-btn danger" type="submit">Reset to defaults</button>
        </form>
      </div>
    </div>
  </div>

  <form method="post" id="pmForm" class="pm2-card" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="op" value="save">
    <input type="hidden" name="subject" value="<?= h($who) ?>">

    <?php foreach ($groups as $groupName => $mods): ?>
      <div class="pm2-group">
        <div class="pm2-grouphead"><?= h($groupName) ?></div>
        <?php foreach ($mods as $moduleKey => $def): ?>
          <?php if (Rbac::isAdminOnly($moduleKey)): ?>
            <div class="pm2-row pm2-adminonly" data-search="<?= h(strtolower($def['label'] . ' ' . $def['description'])) ?>">
              <div class="pm2-mod"><?= h($def['label']) ?><small><?= h($def['description']) ?></small></div>
              <div class="pm2-lock"><i class="bi bi-lock"></i> Admin only. Cannot be granted to HR, employees or ranks.</div>
              <div></div>
            </div>
            <?php continue; ?>
          <?php endif; ?>

          <div class="pm2-row" data-module="<?= h($moduleKey) ?>"
               data-search="<?= h(strtolower($def['label'] . ' ' . $def['description'] . ' ' . implode(' ', array_map(fn($a) => $a[0] . ' ' . $a[1], $def['actions'])))) ?>">
            <div class="pm2-mod"><?= h($def['label']) ?><small><?= h($def['description']) ?></small></div>

            <div class="pm2-chips">
              <?php foreach ($def['actions'] as $action => $meta): ?>
                <?php
                  $state = $cells[$moduleKey][$action];
                  $isSens = in_array($action, $sensitive[$moduleKey] ?? [], true);
                  $name = 'cell[' . $moduleKey . '][' . $action . ']';
                  $locked = $isRole && $moduleKey === 'dashboard' && $action === 'view';
                  $common = 'data-module-label="' . h($def['label']) . '" data-action-label="' . h($meta[0]) . '" data-sens="' . ($isSens ? '1' : '0') . '" data-initial="' . h($state) . '"';
                ?>
                <?php if ($isRole): ?>
                  <label class="pm2-chip" title="<?= h($meta[1]) ?>">
                    <input type="hidden" name="<?= h($name) ?>" value="<?= $locked ? 'allow' : 'none' ?>">
                    <input type="checkbox" name="<?= h($name) ?>" value="allow" <?= $state === 'allow' ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?> <?= $common ?>>
                    <i class="bi bi-check2"></i><span><?= h($meta[0]) ?></span>
                    <?php if ($isSens): ?><i class="bi bi-exclamation-triangle-fill pm2-warn" title="Powerful action"></i><?php endif; ?>
                  </label>
                <?php else: ?>
                  <?php $inheritedOn = ($roleBase[$moduleKey][$action] ?? 'none') === 'allow'; ?>
                  <button type="button" class="pm2-chip pm2-tri" title="<?= h($meta[1]) ?>" data-inherited="<?= $inheritedOn ? '1' : '0' ?>" <?= $common ?> data-state="<?= h($state) ?>">
                    <input type="hidden" name="<?= h($name) ?>" value="<?= h($state) ?>">
                    <i class="bi"></i><span><?= h($meta[0]) ?></span>
                    <?php if ($isSens): ?><i class="bi bi-exclamation-triangle-fill pm2-warn" title="Powerful action"></i><?php endif; ?>
                  </button>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>

            <div class="pm2-mini">
              <?php if ($isRole): ?>
                <button type="button" data-row="all">All</button>
                <button type="button" data-row="none">None</button>
              <?php else: ?>
                <button type="button" data-row="inherit">Clear</button>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </form>

  <div class="pm2-savebar" id="pmBar" hidden>
    <span id="pmCount" style="font-weight:600"></span>
    <button type="button" class="pm2-btn" id="pmDiscard">Discard</button>
    <button type="button" class="pm2-btn primary" id="pmReview">Review &amp; save</button>
  </div>

  <dialog class="pm2-dialog" id="pmDialog">
    <div class="pm2-dhead">
      <h3>Review changes to <?= h($sub['label']) ?></h3>
      <p class="pm2-sub" style="margin-top:4px">These apply immediately to everyone with this <?= $isRole ? 'role' : 'rank' ?>.</p>
    </div>
    <ul class="pm2-dlist" id="pmList"></ul>
    <div class="pm2-dfoot">
      <button type="button" class="pm2-btn" id="pmCancel">Keep editing</button>
      <button type="button" class="pm2-btn primary" id="pmConfirm">Save changes</button>
    </div>
  </dialog>

  <script>
  (function () {
    var form = document.getElementById('pmForm');
    var bar = document.getElementById('pmBar');
    var count = document.getElementById('pmCount');
    var dlg = document.getElementById('pmDialog');
    var list = document.getElementById('pmList');
    var isRole = <?= $isRole ? 'true' : 'false' ?>;
    var dirty = false;

    function stateOf(el) {
      if (el.matches('input[type=checkbox]')) { return el.checked ? 'allow' : 'none'; }
      return el.getAttribute('data-state');
    }
    function paintTri(btn) {
      var s = btn.getAttribute('data-state');
      var inh = btn.getAttribute('data-inherited') === '1';
      var icon = btn.querySelector('i.bi');
      btn.classList.remove('is-on', 'is-deny', 'is-inherit-on');
      icon.className = 'bi';
      if (s === 'allow') { btn.classList.add('is-on'); icon.classList.add('bi-check2'); }
      else if (s === 'deny') { btn.classList.add('is-deny'); icon.classList.add('bi-slash-circle'); }
      else if (inh) { btn.classList.add('is-inherit-on'); icon.classList.add('bi-check2'); }
      else { icon.classList.add('bi-dash'); }
      btn.querySelector('input').value = s;
    }
    function controls() { return Array.prototype.slice.call(form.querySelectorAll('input[type=checkbox][data-initial], button.pm2-tri')); }

    function changes() {
      var out = [];
      controls().forEach(function (el) {
        var now = stateOf(el), was = el.getAttribute('data-initial');
        var chip = el.closest('.pm2-chip');
        if (now !== was) {
          out.push({ module: el.getAttribute('data-module-label'), action: el.getAttribute('data-action-label'), from: was, to: now, sens: el.getAttribute('data-sens') === '1' });
          chip.classList.add('is-changed');
        } else { chip.classList.remove('is-changed'); }
      });
      return out;
    }
    function refresh() {
      var c = changes();
      dirty = c.length > 0;
      bar.hidden = !dirty;
      count.textContent = c.length + ' unsaved change' + (c.length === 1 ? '' : 's');
    }

    controls().forEach(function (el) {
      if (el.matches('button')) {
        paintTri(el);
        el.addEventListener('click', function () {
          var order = ['inherit', 'allow', 'deny'];
          var next = order[(order.indexOf(el.getAttribute('data-state')) + 1) % 3];
          el.setAttribute('data-state', next);
          paintTri(el); refresh();
        });
      } else {
        el.addEventListener('change', refresh);
      }
    });

    form.querySelectorAll('[data-row]').forEach(function (b) {
      b.addEventListener('click', function () {
        var row = b.closest('.pm2-row'), mode = b.getAttribute('data-row');
        row.querySelectorAll('input[type=checkbox]:not(:disabled)').forEach(function (cb) { cb.checked = (mode === 'all'); });
        row.querySelectorAll('button.pm2-tri').forEach(function (t) { t.setAttribute('data-state', 'inherit'); paintTri(t); });
        refresh();
      });
    });

    document.getElementById('pmSearch').addEventListener('input', function (e) {
      var q = e.target.value.trim().toLowerCase();
      form.querySelectorAll('.pm2-row').forEach(function (r) { r.hidden = q !== '' && (r.getAttribute('data-search') || '').indexOf(q) === -1; });
      form.querySelectorAll('.pm2-group').forEach(function (g) {
        var any = Array.prototype.some.call(g.querySelectorAll('.pm2-row'), function (r) { return !r.hidden; });
        g.hidden = !any;
      });
    });

    document.getElementById('pmReview').addEventListener('click', function () {
      var c = changes();
      list.innerHTML = '';
      c.forEach(function (x) {
        var li = document.createElement('li');
        if (x.sens && x.to !== 'none' && x.to !== 'inherit') { li.className = 'warn'; }
        li.innerHTML = '<strong></strong><span class="pm2-arrow">&rsaquo;</span><span class="a"></span><span style="margin-left:auto"><span class="f"></span> <span class="pm2-arrow">&rarr;</span> <span class="t"></span></span>';
        li.querySelector('strong').textContent = x.module;
        li.querySelector('.a').textContent = x.action + (x.sens ? ' (powerful)' : '');
        li.querySelector('.f').textContent = x.from;
        var t = li.querySelector('.t'); t.textContent = x.to; t.className = 't pm2-to-' + x.to;
        list.appendChild(li);
      });
      dlg.showModal();
    });
    document.getElementById('pmCancel').addEventListener('click', function () { dlg.close(); });
    document.getElementById('pmConfirm').addEventListener('click', function () { dirty = false; form.submit(); });
    document.getElementById('pmDiscard').addEventListener('click', function () { dirty = false; location.reload(); });
    document.getElementById('pmResetForm').addEventListener('submit', function (e) {
      if (!confirm('Restore the default permissions for <?= h($sub['label']) ?>? Your changes for this <?= $isRole ? 'role' : 'rank' ?> will be replaced.')) { e.preventDefault(); } else { dirty = false; }
    });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    refresh();
  })();
  </script>

<?php // ════════════════════════ CHECK A USER ════════════════════════ ?>
<?php elseif ($tab === 'check'): ?>
  <?php
    $users = $pdo->query("
        SELECT u.id, u.username, u.role, u.status, e.first_name, e.last_name, e.`rank` AS emp_rank, d.name AS dept
        FROM users u
        LEFT JOIN employees e ON e.id = u.employee_id
        LEFT JOIN departments d ON d.id = e.department_id
        ORDER BY FIELD(u.role, 'admin', 'hr', 'employee'), u.username
        LIMIT 600
    ")->fetchAll(PDO::FETCH_ASSOC);

    $uid = (int) ($_GET['user'] ?? 0);
    $picked = null;
    foreach ($users as $u) {
        if ((int) $u['id'] === $uid) { $picked = $u; break; }
    }
  ?>
  <div class="pm2-card">
    <h2>Check what one account can do</h2>
    <p class="pm2-sub">Pick a real user to see exactly what they can do and which pages they can open. Nothing here changes any access.</p>
    <form method="get" class="pm2-pick" style="margin-top:12px">
      <input type="hidden" name="tab" value="check">
      <select name="user" onchange="this.form.submit()" aria-label="Choose a user">
        <option value="">Choose a user...</option>
        <?php foreach ($users as $u): ?>
          <?php
            $nm = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
            $roleLabel = $u['role'] === 'employee' ? 'employee / ' . str_replace('_', ' ', (string) ($u['emp_rank'] ?? 'employee')) : $u['role'];
          ?>
          <option value="<?= (int) $u['id'] ?>" <?= $picked && (int) $picked['id'] === (int) $u['id'] ? 'selected' : '' ?>>
            <?= h($u['username'] . ($nm !== '' ? ' - ' . $nm : '') . ' (' . $roleLabel . ')' . ($u['status'] !== 'Active' ? ' [' . $u['status'] . ']' : '')) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <noscript><button class="pm2-btn primary" type="submit">Check</button></noscript>
    </form>
  </div>

  <?php if ($picked): ?>
    <?php
      $pRole = Rbac::normalizeRole($picked['role']);
      $pRank = $pRole === 'employee' ? Rbac::normalizeRank($picked['emp_rank'] ?? 'employee') : null;
      $pEff = Rbac::effective($pdo, $pRole, $pRank ?? 'employee');
      $pBase = ($pRole === 'employee' && $pRank !== 'employee') ? Rbac::effective($pdo, 'employee', 'employee') : null;

      $open = [];
      $closed = [];
      foreach (RbacPages::ALL as $pg) {
          if (RbacPages::canOpenAs($pdo, $pRole, $pRank, $pg)) { $open[] = $pg; } else { $closed[] = $pg; }
      }
      $granted = 0;
      foreach ($pEff as $mod => $acts) { foreach ($acts as $sc) { if ($sc !== 'none') { $granted++; } } }
    ?>
    <div class="pm2-kpis">
      <div class="pm2-kpi"><b><?= h(ucfirst($pRole)) ?><?= $pRank && $pRank !== 'employee' ? ' + ' . h(ucwords(str_replace('_', ' ', $pRank))) : '' ?></b><span>Role<?= $pRole === 'employee' ? ' and rank' : '' ?></span></div>
      <div class="pm2-kpi"><b><?= (int) $granted ?></b><span>Allowed actions</span></div>
      <div class="pm2-kpi"><b><?= count($open) ?> / <?= count(RbacPages::ALL) ?></b><span>Pages they can open</span></div>
      <div class="pm2-kpi"><b><?= h($picked['status']) ?></b><span>Account status<?= $picked['status'] !== 'Active' ? ' (cannot sign in)' : '' ?></span></div>
    </div>

    <div class="pm2-card">
      <h2>Allowed actions</h2>
      <div class="pm2-scroll" style="margin-top:10px">
        <table class="pm2-table" style="min-width:560px">
          <thead><tr><th>Module</th><th>What they can do</th></tr></thead>
          <tbody>
          <?php foreach ($groups as $groupName => $mods): foreach ($mods as $moduleKey => $def): ?>
            <tr>
              <td class="pm2-mod"><?= h($def['label']) ?></td>
              <td><?= $renderChips($pEff, $moduleKey, $pBase) ?></td>
            </tr>
          <?php endforeach; endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="pm2-card">
      <h2>Pages they can open</h2>
      <div class="pm2-pages">
        <?php foreach ($open as $pg): ?><a href="<?= h($pg[0]) ?>"><i class="bi bi-check-circle-fill pm2-yes"></i><?= h($pg[1]) ?></a><?php endforeach; ?>
      </div>
      <h2 style="margin-top:18px">Pages they cannot open</h2>
      <div class="pm2-pages">
        <?php foreach ($closed as $pg): ?><span title="Needs <?= h((Rbac::CATALOG[$pg[2]]['label'] ?? $pg[2]) . ' > ' . (Rbac::CATALOG[$pg[2]]['actions'][$pg[3]][0] ?? $pg[3])) ?>"><i class="bi bi-slash-circle"></i><?= h($pg[1]) ?></span><?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

<?php // ════════════════════════ PAGE MAP ════════════════════════ ?>
<?php elseif ($tab === 'pages'): ?>
  <div class="pm2-note">
    <div><b>How to read this</b>Each page needs one permission (module &rsaquo; action) at a minimum data level. A tick means that kind of account passes.</div>
    <div><b>Data level</b><em>all</em> = every employee, <em>department</em>, <em>team</em> = direct reports, <em>own</em> = only yourself. A wider level always passes a narrower page.</div>
  </div>
  <div class="pm2-scroll">
    <table class="pm2-table">
      <thead>
        <tr>
          <th>Page</th><th>Needs</th><th>At least</th>
          <?php foreach (RbacPages::SUBJECTS as $s): ?><th style="text-align:center"><?= h($s[2]) ?></th><?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
      <?php
        $lastPortal = '';
        foreach (RbacPages::ALL as $pg):
          if ($pg[6] !== $lastPortal):
            $lastPortal = $pg[6];
      ?>
        <tr class="pm2-grp"><td colspan="<?= 3 + count(RbacPages::SUBJECTS) ?>"><?= h($lastPortal) ?></td></tr>
      <?php endif; ?>
        <tr>
          <td class="pm2-mod"><a href="<?= h($pg[0]) ?>" style="color:inherit"><?= h($pg[1]) ?></a><small><?= h($pg[0]) ?></small></td>
          <td><?= h((Rbac::CATALOG[$pg[2]]['label'] ?? $pg[2]) . ' › ' . (Rbac::CATALOG[$pg[2]]['actions'][$pg[3]][0] ?? $pg[3])) ?></td>
          <td><?= h($scopeText[$pg[4]] ?? $pg[4]) ?></td>
          <?php foreach (array_keys(RbacPages::SUBJECTS) as $sk): ?>
            <td style="text-align:center"><?= RbacPages::canOpen($pdo, $sk, $pg) ? '<span class="pm2-yes" aria-label="can open">&#10003;</span>' : '<span class="pm2-no" aria-label="cannot open">&mdash;</span>' ?></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

<?php // ════════════════════════ HISTORY ════════════════════════ ?>
<?php else: ?>
  <?php
    $hist = [];
    try {
        $hist = $pdo->query("
            SELECT a.id, a.details, a.created_at, u.username
            FROM audit_logs a
            LEFT JOIN users u ON u.id = a.actor_user_id
            WHERE a.entity_type = 'rbac_permissions'
            ORDER BY a.id DESC
            LIMIT 60
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('permissions history failed: ' . $e->getMessage());
    }
  ?>
  <div class="pm2-card">
    <h2>Change history</h2>
    <p class="pm2-sub">Every save and reset made on this page. The full trail is in Audit Trail.</p>
    <?php if (!$hist): ?>
      <p class="pm2-sub" style="margin-top:12px">No changes recorded yet.</p>
    <?php else: ?>
      <div class="pm2-hist" style="margin-top:12px">
        <?php foreach ($hist as $row): ?>
          <?php $d = json_decode((string) $row['details'], true) ?: []; $lines = is_array($d['changes'] ?? null) ? $d['changes'] : []; ?>
          <details>
            <summary>
              <span><?= h($d['message'] ?? 'Permissions changed.') ?></span>
              <small><?= h($row['username'] ?? 'unknown') ?> &middot; <?= h($row['created_at']) ?></small>
            </summary>
            <?php if ($lines): ?><ul><?php foreach ($lines as $ln): ?><li><?= h($ln) ?></li><?php endforeach; ?></ul><?php endif; ?>
          </details>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

</div>
</main>
</body>
</html>
