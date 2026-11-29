<?php

/**
 * authentication/guard.php
 *
 * Page guard for the whole application  (RBAC v2).
 *
 * require_access() checks:
 * 1. Visitor is logged in.
 * 2. Account is still Active in the database.
 * 3. Account role has not changed since login.
 * 4. Linked employee account is still Active.
 * 5. Account role is allowed to access the page.
 * 6. Permission matrix grants the requested action.
 * 7. The effective data scope is AT LEAST the scope the page needs
 *    (all > department > team > own).
 *
 * It returns the verified account plus 'scope' (the effective scope), so a
 * page can narrow its data:  Rbac::visibleEmployeeIds($pdo, $account, $account['scope']).
 *
 * Other helpers in this file:
 *   rbac_gate_post()  one line that protects every POST handler on a page
 *   rbac_can()        show / hide buttons in templates
 *   rbac_require()    check one more permission inside a handler
 *
 * Save as UTF-8 without BOM.
 * Do not put spaces or HTML before this PHP opening tag.
 */

// Start session only if it is not already active.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Load database connection and RBAC class.
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/Rbac.php';

/**
 * Where each role lands after login.
 */
function role_home(?string $role): string
{
    switch (Rbac::normalizeRole($role)) {
        case 'admin':
            return '/admin/dashboard.php';

        case 'hr':
            return '/hr/dashboard.php';

        case 'employee':
            return '/employee/dashboard.php';

        default:
            return '/authentication/login.php';
    }
}

/**
 * Get the database connection.
 */
function guard_pdo(): PDO
{
    global $pdo;

    if (!($pdo instanceof PDO)) {
        http_response_code(503);
        exit('Database unavailable.');
    }

    return $pdo;
}

/**
 * Redirect visitor to login.
 */
function guard_to_login(): never
{
    header('Location: /authentication/login.php');
    exit;
}

/**
 * Destroy the current session and redirect to login.
 */
function guard_logout(): never
{
    $_SESSION = [];

    if (session_status() === PHP_SESSION_ACTIVE) {
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
    }

    guard_to_login();
}

/**
 * Display a 403 Forbidden page.
 */
function guard_forbidden(
    ?string $role,
    string $message = 'You do not have permission to open this page.',
    ?array $need = null
): never {
    http_response_code(403);

    // AJAX / fetch callers get JSON instead of a full HTML page.
    $wantsJson = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
        || stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
        || (($_POST['ajax'] ?? '') === '1');
    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'success' => false, 'error' => $message, 'message' => $message]);
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');

    // "You need: Payroll > Finalize" so the person knows what to ask for.
    $needHtml = '';
    if ($need !== null && !empty($need['module'])) {
        $mod = Rbac::CATALOG[$need['module']]['label'] ?? $need['module'];
        $act = Rbac::CATALOG[$need['module']]['actions'][$need['ability'] ?? 'view'][0] ?? ($need['ability'] ?? 'view');
        $needHtml = '<p style="margin:0 0 24px;font-size:13px;color:#9a97a6">Permission needed: <strong style="color:#e8e6f0">'
            . htmlspecialchars((string) $mod, ENT_QUOTES, 'UTF-8') . ' &rsaquo; '
            . htmlspecialchars((string) $act, ENT_QUOTES, 'UTF-8')
            . '</strong>. Ask an administrator if you think you should have it.</p>';
    }

    $home = htmlspecialchars(
        role_home($role),
        ENT_QUOTES,
        'UTF-8'
    );

    $msg = htmlspecialchars(
        $message,
        ENT_QUOTES,
        'UTF-8'
    );

    echo '<!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>403 Forbidden | HRIS</title>
    </head>
    <body style="
        margin:0;
        min-height:100vh;
        display:flex;
        align-items:center;
        justify-content:center;
        background:#0a0514;
        color:#fff;
        font-family:Inter,Arial,sans-serif;
    ">
        <main style="
            max-width:420px;
            padding:32px;
            text-align:center;
        ">
            <p style="
                margin:0;
                font-size:56px;
                font-weight:800;
                color:#f43f5e;
            ">403</p>

            <h1 style="
                margin:8px 0 12px;
                font-size:22px;
            ">Access denied</h1>

            <p style="
                margin:0 0 24px;
                color:#c9c7d1;
                line-height:1.5;
            ">' . $msg . '</p>
            ' . $needHtml . '
            <a href="' . $home . '" style="
                display:inline-block;
                padding:10px 18px;
                border-radius:10px;
                background:#4763ff;
                color:#fff;
                text-decoration:none;
                font-weight:600;
            ">Go back</a>
        </main>
    </body>
    </html>';

    exit;
}

/**
 * Fresh database read of the logged-in account.
 *
 * Returns null when:
 * - User does not exist.
 * - Account is not Active.
 * - Account role has changed since login.
 * - Linked employee record is not Active.
 */
function guard_account(PDO $pdo): ?array
{
    $uid = (int) ($_SESSION['user_id'] ?? 0);

    if ($uid < 1) {
        return null;
    }

    $st = $pdo->prepare("
        SELECT
            u.id,
            u.username,
            u.role,
            u.status,
            u.employee_id,
            e.`rank` AS employee_rank,
            e.department_id
        FROM users u
        LEFT JOIN employees e
            ON e.id = u.employee_id
        WHERE u.id = :id
        LIMIT 1
    ");

    $st->execute([
        'id' => $uid
    ]);

    $row = $st->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        return null;
    }

    // Verify account status.
    if (
        strcasecmp(
            trim((string) $row['status']),
            'Active'
        ) !== 0
    ) {
        return null;
    }

    // Verify that the role has not changed since login.
    $role = Rbac::normalizeRole($row['role']);

    if (
        $role === '' ||
        $role !== Rbac::normalizeRole($_SESSION['role'] ?? '')
    ) {
        return null;
    }

    // Verify linked employee status and employee record.
    if (function_exists('hris_can_user_login')) {
        $accountCheck = hris_can_user_login($pdo, $row);

        if (empty($accountCheck['allowed'])) {
            error_log(
                'HRIS account guard denied user ID ' .
                    $uid . ': ' .
                    ($accountCheck['reason'] ?? 'Account not allowed.')
            );

            return null;
        }
    }

    return [
        'user_id' => (int) $row['id'],

        'username' => (string) $row['username'],

        'role' => $role,

        'employee_id' => $row['employee_id'] !== null
            ? (int) $row['employee_id']
            : null,

        'rank' => Rbac::normalizeRank(
            $row['employee_rank'] ?? 'employee'
        ),

        'department_id' => $row['department_id'] !== null
            ? (int) $row['department_id']
            : null,
    ];
}

/**
 * Require a valid login and optionally check permissions.
 *
 * @param string|null $module
 * @param string $ability
 * @param string|null $scope
 * @param string[]|null $roles
 */
function require_access(
    ?string $module = null,
    string $ability = 'view',
    ?string $scope = null,
    ?array $roles = null
): array {

    // Check whether the visitor is logged in.
    if (
        empty($_SESSION['user_id']) ||
        empty($_SESSION['role'])
    ) {
        guard_to_login();
    }

    $pdo = guard_pdo();

    // Verify account directly against MySQL.
    $account = guard_account($pdo);

    if ($account === null) {
        guard_logout();
    }

    $role = $account['role'];

    // Keep the session in step with the database, and let Rbac::can() calls
    // that pass no rank (older code, templates, APIs) use this account's rank.
    $_SESSION['rank'] = $account['rank'];
    Rbac::bindAccount($account);
    $GLOBALS['__rbac_account'] = $account;

    // Make actor/request metadata available to database-level audit triggers.
    guard_bind_audit_context($pdo, (int)$account['user_id']);

    // Realtime: any state-changing request tells open admin dashboards to
    // refresh. Sent after the response finishes; never throws.
    if (in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        try {
            require_once __DIR__ . '/../classes/Realtime.php';
            Realtime::dashboardChanged();
        } catch (Throwable $e) {
            // realtime must never break a page
        }
    }

    // Update last activity for the online users widget.
    // Audit triggers are paused for this housekeeping write only, otherwise
    // every page view would add a "db.update users" row to audit_logs.
    try {
        $pdo->exec('SET @hris_audit_suspended = 1');
        $pdo->prepare('UPDATE users SET last_activity = NOW() WHERE id = ?')
            ->execute([$account['user_id']]);
    } catch (Throwable $e) {
        error_log('guard last_activity update failed: ' . $e->getMessage());
    } finally {
        try {
            $pdo->exec('SET @hris_audit_suspended = 0');
        } catch (Throwable $e) {
        }
    }

    // Check allowed portal roles.
    // "manager" is a RANK, not a role. Older pages still list it, so it is
    // read as "employee account" here; the scope check below keeps plain
    // employees out.
    if ($roles !== null) {
        $allowedRoles = array_map(
            static fn($r) => Rbac::normalizeRole($r) === 'manager' ? 'employee' : Rbac::normalizeRole($r),
            $roles
        );

        if (!in_array($role, $allowedRoles, true)) {
            guard_forbidden($role);
        }
    }

    $account['scope'] = 'none';

    // Check module permission and data scope.
    if ($module !== null) {
        $account['scope'] = guard_check_permission($pdo, $account, $module, $ability, $scope);
    }

    $GLOBALS['__rbac_account'] = $account;

    return $account;
}

/**
 * The permission decision, shared by require_access(), rbac_gate_post()
 * and rbac_require(). Stops with 403 when denied; returns the effective scope.
 *
 * @param string|null $minScope  smallest scope the caller accepts (all > department > team > own)
 */
function guard_check_permission(
    PDO $pdo,
    array $account,
    string $module,
    string $ability,
    ?string $minScope = null
): string {
    $role  = $account['role'];
    $rank  = $role === 'employee' ? ($account['rank'] ?? 'employee') : null;
    $need  = ['module' => $module, 'ability' => $ability];

    $effective = Rbac::scope($pdo, $role, $module, $rank, $ability);

    if ($effective === 'none') {
        guard_forbidden($role, 'You do not have permission to do this.', $need);
    }

    if ($minScope !== null && !Rbac::scopeAtLeast($effective, $minScope)) {
        guard_forbidden(
            $role,
            'Your access level does not cover this page.',
            $need
        );
    }

    return $effective;
}

/**
 * Check one more permission inside a handler.
 * Returns the effective scope; stops with 403 when it is not granted.
 */
function rbac_require(string $module, string $ability, ?string $minScope = null): string
{
    $account = $GLOBALS['__rbac_account'] ?? null;
    if (!is_array($account)) {
        $account = require_access();
    }
    return guard_check_permission(guard_pdo(), $account, $module, $ability, $minScope);
}

/** True when the signed-in account has this permission. For hiding buttons. */
function rbac_can(string $module, string $ability = 'view', ?string $minScope = null): bool
{
    $account = $GLOBALS['__rbac_account'] ?? null;
    if (!is_array($account)) {
        return false;
    }
    $role  = $account['role'];
    $rank  = $role === 'employee' ? ($account['rank'] ?? 'employee') : null;
    $scope = Rbac::scope(guard_pdo(), $role, $module, $rank, $ability);

    return $scope !== 'none'
        && ($minScope === null || Rbac::scopeAtLeast($scope, $minScope));
}

/** Effective scope of the signed-in account ('none' when not granted). */
function rbac_scope(string $module, string $ability = 'view'): string
{
    $account = $GLOBALS['__rbac_account'] ?? null;
    if (!is_array($account)) {
        return 'none';
    }
    $role = $account['role'];
    $rank = $role === 'employee' ? ($account['rank'] ?? 'employee') : null;
    return Rbac::scope(guard_pdo(), $role, $module, $rank, $ability);
}

/**
 * Protect EVERY POST handler of a page with one line.
 *
 * Call it right after require_access(). On GET it does nothing. On POST it
 * works out which ability the submitted action needs and checks it BEFORE any
 * handler code runs.
 *
 *   // forms post  form=create_period | form=set_salary ...
 *   rbac_gate_post('payroll', ['create_period' => 'create', 'set_salary' => 'edit'], 'form');
 *
 *   // forms identified by which field is present (isset style)
 *   rbac_gate_post('promotion_management', ['submit_recommendation' => 'submit', 'manager_decision' => 'approve']);
 *
 * An action that is not in the map needs $default (edit), so a new handler is
 * never accidentally left open.
 *
 * @param array<string,string> $map  action value (or field name) => ability
 * @param string|null          $key  POST field whose value picks the action; null = isset style
 */
function rbac_gate_post(
    string $module,
    array $map = [],
    ?string $key = null,
    string $default = 'edit',
    string $minScope = 'own'
): void {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
        return;
    }

    $ability = $default;
    if ($key !== null) {
        $value = (string) ($_POST[$key] ?? '');
        if ($value !== '' && isset($map[$value])) {
            $ability = $map[$value];
        }
    } else {
        foreach ($map as $field => $mapped) {
            if (isset($_POST[$field])) {
                $ability = $mapped;
                break;
            }
        }
    }

    rbac_require($module, $ability, $minScope);
}

/**
 * Older name, still used by some pages.
 *
 * Only the specified roles may open the page.
 */
function require_role(array $allowed): void
{
    require_access(
        null,
        'view',
        null,
        $allowed
    );
}

/**
 * Require a specific employee rank.
 */
function require_rank(
    string $rank,
    string $module = 'dashboard',
    string $ability = 'view'
): array {

    $account = require_access(
        null,
        'view',
        null,
        ['employee']
    );

    $actualRank = Rbac::normalizeRank(
        $account['rank'] ?? 'employee'
    );

    if (
        $actualRank !== Rbac::normalizeRank($rank) ||
        !Rbac::can(guard_pdo(), 'employee', $module, $ability, $actualRank)
    ) {
        guard_forbidden(
            $account['role'],
            'This feature is not available for your rank.'
        );
    }

    return $account;
}

/**
 * Get normalized rank from a verified account.
 */
function account_rank(array $account): string
{
    return Rbac::normalizeRank(
        $account['rank'] ?? 'employee'
    );
}

/**
 * Current session role.
 */
function current_role()
{
    return $_SESSION['role'] ?? null;
}

/**
 * Current session user ID.
 */
function current_user_id()
{
    return $_SESSION['user_id'] ?? null;
}

/**
 * Current session employee ID.
 */
function current_employee_id()
{
    return $_SESSION['employee_id'] ?? null;
}

/**
 * Bind request identity to the current MySQL connection.
 * Database-level audit triggers use these session variables when a module
 * writes directly with PDO without an explicit AuditLogger call.
 */
function guard_bind_audit_context(PDO $pdo, int $userId): void
{
    try {
        if (empty($_SESSION['audit_request_id'])) {
            $_SESSION['audit_request_id'] = bin2hex(random_bytes(16));
        }

        $requestId = $pdo->quote((string)$_SESSION['audit_request_id']);
        $route = $pdo->quote((string)($_SERVER['REQUEST_URI'] ?? ($_SERVER['SCRIPT_NAME'] ?? 'unknown')));
        $ip = $pdo->quote((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));

        $pdo->exec(
            'SET @hris_actor_user_id = ' . (int)$userId .
                ', @hris_request_id = ' . $requestId .
                ', @hris_route = ' . $route .
                ', @hris_ip = ' . $ip .
                ', @hris_audit_suspended = 0'
        );
    } catch (Throwable $e) {
        error_log('HRIS audit context binding failed: ' . $e->getMessage());
    }
}

/**
 * CSRF protection for state-changing forms.
 */

/**
 * Generate or retrieve the session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(
            random_bytes(32)
        );
    }

    return $_SESSION['csrf'];
}

/**
 * Generate hidden CSRF input field.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' .
        htmlspecialchars(
            csrf_token(),
            ENT_QUOTES,
            'UTF-8'
        ) .
        '">';
}

/**
 * Stop with 403 unless the POSTed form carries this session's token.
 */
function csrf_check(?string $role = null): void
{
    $sent = (string) ($_POST['csrf'] ?? '');

    if (
        $sent === '' ||
        !hash_equals(csrf_token(), $sent)
    ) {
        guard_forbidden(
            $role,
            'This form has expired or is not valid. Go back, reload the page and try again.'
        );
    }
}
