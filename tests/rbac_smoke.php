<?php

/**
 * RBAC smoke test.
 *
 * Signs in as different kinds of accounts and opens every page in
 * classes/RbacPages.php. The expected answer is computed from the permission
 * matrix in the database, so the test proves that every page really enforces
 * what Roles & Permissions says.
 *
 * It also opens every page WITHOUT signing in (all must send you to the login
 * page) and tries a few write actions without permission (all must be refused).
 *
 * Nothing is changed: the write tests send no CSRF token and are stopped (or
 * would be rejected) before they do anything.
 *
 * Usage (from the project folder, inside the web container):
 *
 *   php tests/rbac_smoke.php --base=http://localhost \
 *       --user=admin:admin:admin123 \
 *       --user=hr:hr:hr123 \
 *       --user=employee:<employee-username>:<password> \
 *       --user=team_leader:<username>:<password> \
 *       --user=manager:<username>:<password>
 *
 *   --user=<kind>:<username>:<password>   kind = admin | hr | employee | team_leader | manager
 *   --base=<url>                          where the app answers (default http://localhost)
 *
 * With the company-cycle seeder, every employee password is  Welcome123!
 * Pick a team leader / manager with:
 *   SELECT u.username, e.rank FROM users u JOIN employees e ON e.id = u.employee_id WHERE e.rank <> 'employee' AND u.status = 'Active';
 *
 * Exit code: 0 = everything as expected, 1 = at least one mismatch.
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}
if (!function_exists('curl_init')) {
    exit("The PHP curl extension is needed for this test.\n");
}

putenv('HRIS_RBAC_AUTOMIGRATE=0');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/Rbac.php';
require_once __DIR__ . '/../classes/RbacPages.php';

$opts = getopt('', ['base::', 'user:']);
$base = rtrim((string) ($opts['base'] ?? 'http://localhost'), '/');
$userArgs = isset($opts['user']) ? (array) $opts['user'] : [];

$accounts = [];
foreach ($userArgs as $arg) {
    $parts = explode(':', $arg, 3);
    if (count($parts) === 3 && isset(RbacPages::SUBJECTS[$parts[0]])) {
        $accounts[$parts[0]] = [$parts[1], $parts[2]];
    } else {
        exit("Bad --user value: {$arg}\n");
    }
}

/**
 * The web server redirects /hr/payroll.php to /hr/payroll (clean URLs).
 * Ask for the clean URL directly so we reach the page, not the redirect.
 */
function smoke_clean(string $path): string
{
    return preg_replace('/\.php(\?|$)/', '$1', $path);
}

/** One HTTP request. Returns [status, location, body]. */
function smoke_request(string $url, string $jar, ?array $post = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HEADER         => true,
        CURLOPT_COOKIEJAR      => $jar,
        CURLOPT_COOKIEFILE     => $jar,
        CURLOPT_TIMEOUT        => 30,
    ]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $headers = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    $location = '';
    if (preg_match('/^Location:\s*(.+)$/mi', $headers, $m)) {
        $location = trim($m[1]);
    }
    return [$status, $location, $body];
}

/** True when a redirect sends the visitor out of the area they asked for (e.g. /hr/x.php -> /admin/dashboard.php). */
function smoke_redirect_leaves_area(string $requestedPath, string $location): bool
{
    $path = (string) (parse_url($location, PHP_URL_PATH) ?? '');
    if ($path === '') {
        return true;
    }
    if ($path[0] !== '/') {
        $path = dirname($requestedPath) . '/' . $path;
        $parts = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }
        $path = '/' . implode('/', $parts);
    }
    $reqTop = explode('/', trim($requestedPath, '/'))[0];
    $locTop = explode('/', trim($path, '/'))[0];
    return $reqTop !== $locTop;
}

/**
 * Denied = 401/403, or a redirect to a login/logout page, or a redirect that
 * leaves the area of the page that was asked for.
 */
function smoke_denied(int $status, string $location, string $body, string $requestedPath = ''): bool
{
    if ($status === 403 || $status === 401) {
        return true;
    }
    if ($status >= 300 && $status < 400) {
        if (preg_match('/login|logout|forgot|setup_password/i', $location)) {
            return true;
        }
        return $requestedPath !== '' && smoke_redirect_leaves_area($requestedPath, $location);
    }
    return false;
}

$pass = 0;
$fail = 0;
$failures = [];

function smoke_record(string $subject, string $what, bool $expectedDenied, bool $actualDenied, int $status, array &$failures, int &$pass, int &$fail, string $location = ''): void
{
    if ($expectedDenied === $actualDenied) {
        $pass++;
        return;
    }
    $fail++;
    $failures[] = sprintf(
        '%-12s %-48s expected %-7s got %-7s (HTTP %d%s)',
        $subject,
        $what,
        $expectedDenied ? 'DENIED' : 'ALLOWED',
        $actualDenied ? 'DENIED' : 'ALLOWED',
        $status,
        $location !== '' ? ' -> ' . $location : ''
    );
}

$tmp = sys_get_temp_dir();

// ─────────── 1. Anonymous: every page must send you to login ───────────
echo "1/3  Not signed in (every page must refuse)...\n";
$jar = tempnam($tmp, 'rbac_anon_');
foreach (RbacPages::ALL as $page) {
    [$status, $loc, $body] = smoke_request($base . smoke_clean($page[0]), $jar);
    smoke_record('anonymous', $page[0], true, smoke_denied($status, $loc, $body, $page[0]), $status, $failures, $pass, $fail, $loc);
}
@unlink($jar);

// ─────────── 2. Each account opens every page ───────────
echo "2/3  Signed-in accounts (page access must match the permission matrix)...\n";
foreach ($accounts as $subject => [$username, $password]) {
    $jar = tempnam($tmp, 'rbac_' . $subject . '_');
    [$status, $loc] = smoke_request($base . '/authentication/login.php', $jar, ['identifier' => $username, 'password' => $password]);
    if ($status < 300 || $status >= 400 || stripos($loc, 'login') !== false) {
        $fail++;
        $failures[] = sprintf('%-12s could not sign in as "%s" (HTTP %d, %s)', $subject, $username, $status, $loc);
        @unlink($jar);
        continue;
    }

    [$role, $rank] = RbacPages::SUBJECTS[$subject];
    $checked = 0;
    foreach (RbacPages::ALL as $page) {
        $expectedDenied = !RbacPages::canOpenAs($pdo, $role, $rank, $page);
        [$st, $lc, $bd] = smoke_request($base . smoke_clean($page[0]), $jar);
        smoke_record($subject, $page[0], $expectedDenied, smoke_denied($st, $lc, $bd, $page[0]), $st, $failures, $pass, $fail, $lc);
        $checked++;
    }
    echo sprintf("     %-12s %d pages checked as %s\n", $subject, $checked, $username);

    // ─────────── 3. Write actions without permission ───────────
    // [url, fields, module, ability, roles]
    $writes = [
        ['/hr/payroll.php',            ['form' => 'finalize_all_payslips'], 'payroll',        'approve', ['admin', 'hr']],
        ['/hr/payroll.php',            ['form' => 'set_salary'],            'payroll',        'edit',    ['admin', 'hr']],
        ['/hr/payroll.php',            ['form' => 'create_period'],         'payroll',        'create',  ['admin', 'hr']],
        ['/hr/leave_management.php',   ['form' => 'balance_alloc'],         'leave_requests', 'edit',    ['admin', 'hr']],
        ['/hr/leave_management.php',   ['form' => 'request_action'],        'leave_requests', 'approve', ['admin', 'hr']],
        ['/hr/schedule_management.php', ['sm_action' => 'delete_schedule'], 'attendance',     'delete',  ['admin', 'hr']],
        ['/hr/recruitment.php',        ['rec_ajax' => 'post_job'],          'recruitment',    'create',  ['admin', 'hr']],
        ['/hr/benefits.php',           ['form' => 'update_settlement_status'], 'payroll',     'approve', ['admin', 'hr']],
        ['/hr/overtime.php',           ['action' => 'approve'],             'attendance',     'approve', ['admin', 'hr']],
        ['/hr/promotion_requests.php', ['decision' => 'approve'],           'promotion_management', 'approve', ['admin', 'hr']],
        ['/admin/users.php',           ['action' => 'save_account'],        'user_management', 'edit',   ['admin']],
        ['/employee/team_leave.php',   ['decision' => 'approve'],           'leave_requests', 'approve', ['employee']],
    ];
    foreach ($writes as [$url, $fields, $module, $ability, $roles]) {
        $pseudoPage = [$url, '', $module, $ability, 'own', $roles];
        $expectedDenied = !RbacPages::canOpenAs($pdo, $role, $rank, $pseudoPage);
        [$st, $lc, $bd] = smoke_request($base . smoke_clean($url), $jar, $fields);
        // A missing CSRF token is also a 403, so do NOT use the status here. Denied by
        // permission = the permission message, or a redirect to login.
        $actualDenied = smoke_denied($st, $lc, '', $url) && $st !== 403
            || stripos($bd, 'do not have permission') !== false
            || stripos($bd, 'Permission needed') !== false
            || stripos($bd, 'access level does not cover') !== false;
        // team_leave also needs min scope "team": canOpenAs uses 'own', so refine for that page.
        if ($url === '/employee/team_leave.php') {
            $scope = Rbac::scope($pdo, $role, $module, $rank, $ability);
            $expectedDenied = !in_array($role, $roles, true) || !Rbac::scopeAtLeast($scope, 'team');
        }
        smoke_record($subject, 'POST ' . $url . ' ' . json_encode($fields), $expectedDenied, $actualDenied, $st, $failures, $pass, $fail, $lc);
    }
    @unlink($jar);
}

if (!$accounts) {
    echo "     (no --user given: only the anonymous test ran)\n";
}

echo "\n3/3  Result\n";
echo "     passed: {$pass}\n     failed: {$fail}\n";
if ($failures) {
    echo "\nMismatches:\n";
    foreach ($failures as $line) {
        echo '  - ' . $line . "\n";
    }
    echo "\nALLOWED when it should be DENIED = a page is not protected (fix first).\n";
    echo "DENIED when it should be ALLOWED  = a page is too strict or the account is broken.\n";
    exit(1);
}
echo "\nAll pages behave exactly as the permission matrix says.\n";
exit(0);
