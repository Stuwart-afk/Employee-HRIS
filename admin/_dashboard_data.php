<?php

/**
 * Admin dashboard — shared data layer.
 *
 * adash_collect() runs every dashboard query once and returns the results as
 * an array. It is used by:
 *   - admin/dashboard.php            (first page render, $full = true)
 *   - admin/dashboard_fragment.php   (live refresh,       $full = false)
 * Panel markup lives in admin/partials/dashboard/*.php and is rendered with
 * adash_render(), so the first render and every live update are identical.
 */

date_default_timezone_set('Asia/Manila');

function adash_table_exists(PDO $pdo, string $table, ?string $schema = null): bool
{
    static $cache = [];
    $key = ($schema ?? '') . '.' . $table;
    if (array_key_exists($key, $cache)) return $cache[$key];
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = COALESCE(:schema, DATABASE()) AND TABLE_NAME = :table");
        $stmt->execute([':schema' => $schema, ':table' => $table]);
        return $cache[$key] = ((int)$stmt->fetchColumn() > 0);
    } catch (Throwable $e) {
        return $cache[$key] = false;
    }
}

function adash_rows(PDO $pdo, string $sql, array $params = []): array
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        error_log('Admin dashboard query failed: ' . $e->getMessage());
        return [];
    }
}

function adash_one(PDO $pdo, string $sql, array $params = []): array
{
    $rows = adash_rows($pdo, $sql, $params);
    return $rows[0] ?? [];
}

function adash_count(PDO $pdo, string $sql, array $params = []): int
{
    $row = adash_one($pdo, $sql, $params);
    return $row ? (int)reset($row) : 0;
}

function adash_num($value): string
{
    return number_format((int)$value);
}

function adash_dec($value): string
{
    $n = (float)$value;
    return rtrim(rtrim(number_format($n, 2), '0'), '.');
}

function adash_pct(int $value, int $total): int
{
    return $total > 0 ? max(0, min(100, (int)round(($value / $total) * 100))) : 0;
}

function adash_ago(?string $datetime): string
{
    if (!$datetime) return 'Never';
    $ts = strtotime($datetime);
    if ($ts === false) return '—';
    $diff = max(0, time() - $ts);
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hr ago';
    if ($diff < 86400 * 30) return floor($diff / 86400) . ' d ago';
    return date('M j, Y', $ts);
}

/**
 * Run $fn with the connection on the MySQL server's own time zone, then put
 * the app's time zone (+08:00) back.
 *
 * Why: backup.sh runs in a container whose clock is UTC and writes its
 * DATETIME values with plain NOW(), so they are stored in the server's zone,
 * while this app's connection runs in +08:00. Comparing the two directly makes
 * every backup look exactly 8 hours older than it is. On the server clock the
 * comparison is correct whatever zone the MySQL server uses.
 */
function adash_on_server_clock(PDO $pdo, callable $fn)
{
    $previous = null;
    try {
        $previous = $pdo->query('SELECT @@session.time_zone')->fetchColumn();
        $pdo->exec('SET time_zone = @@global.time_zone');
        return $fn();
    } catch (Throwable $e) {
        error_log('Admin dashboard server-clock query failed: ' . $e->getMessage());
        return null;
    } finally {
        if ($previous !== null && $previous !== false) {
            try {
                $pdo->exec('SET time_zone = ' . $pdo->quote((string)$previous));
            } catch (Throwable $e) {
                // the next request opens a fresh connection anyway
            }
        }
    }
}

function adash_ago_seconds($seconds): string
{
    if ($seconds === null || $seconds === '') return 'Never';
    $diff = max(0, (int)$seconds);
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hr ago';
    return floor($diff / 86400) . ' d ago';
}

function adash_age_days(?string $datetime): int
{
    if (!$datetime) return 0;
    $ts = strtotime($datetime);
    return $ts === false ? 0 : max(0, (int)floor((time() - $ts) / 86400));
}

function adash_bytes($bytes): string
{
    $bytes = (float)$bytes;
    if ($bytes <= 0) return '—';
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = (int)min(count($units) - 1, floor(log($bytes, 1024)));
    return round($bytes / (1024 ** $i), $i > 1 ? 1 : 0) . ' ' . $units[$i];
}

function adash_url(array $override = []): string
{
    $query = array_merge(array_intersect_key($_GET, array_flip(['m', 'trend', 'year'])), $override);
    $query = array_filter($query, static fn($v): bool => $v !== null && $v !== '');
    return '?' . http_build_query($query);
}

function adash_action_label(string $action): string
{
    // Database-trigger safety-net rows read better as plain English.
    if (str_starts_with($action, 'db.')) {
        return match (substr($action, 3)) {
            'insert' => 'Record created',
            'update' => 'Record updated',
            'delete' => 'Record deleted',
            default  => ucfirst(substr($action, 3)),
        };
    }
    return ucwords(str_replace(['.', '_'], [' · ', ' '], $action));
}

/**
 * Every authenticated request updates users.last_activity, and the audit
 * trigger on `users` logs that as "db.update". It is noise, not activity, so
 * dashboard audit numbers skip it (real user changes are audited explicitly).
 */
function adash_audit_filter(string $alias = ''): string
{
    return "NOT ({$alias}action = 'db.update' AND {$alias}entity_type = 'users')";
}

/**
 * Change marker for the "has anything changed?" check. It combines:
 *  - the newest meaningful audit row id (database writes, via audit triggers), and
 *  - the newest backup activity time (hris_backup_metadata is a separate
 *    database written by backup.sh, so it has no audit trigger).
 * Cheap: two indexed lookups.
 */
function adash_audit_mark(PDO $pdo): string
{
    $audit = (int)(adash_one($pdo, 'SELECT id FROM audit_logs WHERE ' . adash_audit_filter() . ' ORDER BY id DESC LIMIT 1')['id'] ?? 0);
    $backup = 0;
    if (adash_table_exists($pdo, 'backup_activity_logs', 'hris_backup_metadata')) {
        $backup = (int)(adash_one($pdo, 'SELECT UNIX_TIMESTAMP(MAX(COALESCE(completed_at, started_at))) AS m FROM hris_backup_metadata.backup_activity_logs')['m'] ?? 0);
    }
    return $audit . ':' . $backup;
}

function adash_action_tone(string $action): string
{
    $a = strtolower($action);
    foreach (['fail', 'denied', 'delete'] as $needle) {
        if (str_contains($a, $needle)) return 'danger';
    }
    foreach (['deactivate', 'reject', 'cancel', 'status_change', 'restore'] as $needle) {
        if (str_contains($a, $needle)) return 'warn';
    }
    foreach (['login', 'logout'] as $needle) {
        if ($a === $needle) return 'info';
    }
    return 'ok';
}

/** Panels that update live (each has a matching partial). */
function adash_live_panels(): array
{
    return ['alerts', 'kpis', 'today', 'queues', 'access', 'payroll', 'dept', 'health', 'activity'];
}

/** Render one panel partial to a string. */
function adash_render(string $panel, array $dash): string
{
    if (!in_array($panel, adash_live_panels(), true)) {
        return '';
    }
    $adashPartial = __DIR__ . '/partials/dashboard/' . $panel . '.php';
    if (!is_file($adashPartial)) {
        return '';
    }
    extract($dash, EXTR_SKIP);
    ob_start();
    include $adashPartial;
    return (string)ob_get_clean();
}

/**
 * Collect everything the dashboard shows.
 *
 * @param bool $full false = skip the hiring trend, workforce composition and
 *                   month calendar (they are not live panels and depend on the
 *                   page's ?m= / ?trend= / ?year= parameters).
 */
function adash_collect(PDO $pdo, bool $full = true): array
{
    $currentYear = (int)date('Y');
    $jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;

    /* --------------------------------------------------------------------------
     | Permission-aware sections
     | The dashboard only shows panels the signed-in administrator may open,
     | using the same RBAC checks as the sidebar.
     * -------------------------------------------------------------------------- */
    $dashRole = Rbac::normalizeRole($_SESSION['role'] ?? '');
    $dashRank = Rbac::normalizeRank($_SESSION['rank'] ?? 'employee');
    $can = static fn(string $module, string $ability = 'view'): bool => Rbac::can($pdo, $dashRole, $module, $ability, $dashRank);
    $canAudit    = $can('audit_logs');
    $canBackups  = $can('backup_management') && Rbac::canManageBackups($dashRole);
    $canPayroll  = $can('payroll');
    $canPerms    = $can('system_settings');
    $canReports  = $can('reports');

    if ($full) {
        /* --------------------------------------------------------------------------
         | Calendar state
         * -------------------------------------------------------------------------- */
        $rawM = $_GET['m'] ?? date('Y-m');
        if (!is_string($rawM) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $rawM)) $rawM = date('Y-m');
        [$calYear, $calMonth] = array_map('intval', explode('-', $rawM));
        $calToday     = date('Y-m') === $rawM ? (int)date('j') : 0;
        $calFirstDay  = (int)date('N', mktime(0, 0, 0, $calMonth, 1, $calYear)) % 7;
        $calDays      = (int)date('t', mktime(0, 0, 0, $calMonth, 1, $calYear));
        $calMonthName = date('F Y', mktime(0, 0, 0, $calMonth, 1, $calYear));
        $calMonthStart = sprintf('%04d-%02d-01', $calYear, $calMonth);
        $calMonthEnd   = sprintf('%04d-%02d-%02d', $calYear, $calMonth, $calDays);
        $prevHref = adash_url(['m' => date('Y-m', mktime(0, 0, 0, $calMonth - 1, 1, $calYear))]) . '#adash-calendar';
        $nextHref = adash_url(['m' => date('Y-m', mktime(0, 0, 0, $calMonth + 1, 1, $calYear))]) . '#adash-calendar';
        $monthOptions = [];
        for ($i = 1; $i <= 12; $i++) $monthOptions[] = ['val' => str_pad((string)$i, 2, '0', STR_PAD_LEFT), 'lbl' => date('F', mktime(0, 0, 0, $i, 1))];
        $currentYear = (int)date('Y');
        $yearOptions = range($currentYear + 1, $currentYear - 5);
        if (!in_array($calYear, $yearOptions, true)) {
            $yearOptions[] = $calYear;
            rsort($yearOptions);
        }
    }

    /* --------------------------------------------------------------------------
     | Workforce
     * -------------------------------------------------------------------------- */
    $emp = adash_one($pdo, "SELECT COUNT(*) AS total,
            SUM(employment_status = 'Active') AS active,
            SUM(employment_status <> 'Active') AS inactive,
            SUM(date_hired >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) AS hired_this_month,
            SUM(date_hired >= DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m-01') AND date_hired < DATE_FORMAT(CURDATE(), '%Y-%m-01')) AS hired_last_month
        FROM employees");
    $totalEmployees   = (int)($emp['total'] ?? 0);
    $activeEmployees  = (int)($emp['active'] ?? 0);
    $inactiveEmployees = (int)($emp['inactive'] ?? 0);
    $hiredThisMonth   = (int)($emp['hired_this_month'] ?? 0);
    $hiredLastMonth   = (int)($emp['hired_last_month'] ?? 0);
    $onLeaveEmployees = adash_count($pdo, "SELECT COUNT(DISTINCT employee_id) FROM leave_requests WHERE status = 'Approved' AND CURDATE() BETWEEN start_date AND end_date");

    /* --------------------------------------------------------------------------
     | Accounts & access
     * -------------------------------------------------------------------------- */
    $acct = adash_one($pdo, "SELECT COUNT(*) AS total,
            SUM(status = 'Active') AS active,
            SUM(status <> 'Active') AS inactive,
            SUM(status = 'Active' AND setup_completed = 0) AS pending_setup,
            SUM(status = 'Active' AND last_activity >= NOW() - INTERVAL 15 MINUTE) AS online,
            SUM(status = 'Active' AND last_activity >= NOW() - INTERVAL 24 HOUR) AS active_24h,
            SUM(status = 'Active' AND role = 'admin') AS admins
        FROM users");
    $totalUsers       = (int)($acct['total'] ?? 0);
    $activeUsers      = (int)($acct['active'] ?? 0);
    $inactiveUsers    = (int)($acct['inactive'] ?? 0);
    $pendingSetupUsers = (int)($acct['pending_setup'] ?? 0);
    $onlineUsers      = (int)($acct['online'] ?? 0);
    $active24hUsers   = (int)($acct['active_24h'] ?? 0);
    $activeAdmins     = (int)($acct['admins'] ?? 0);
    $expiredInvites   = adash_table_exists($pdo, 'user_setup_tokens')
        ? adash_count($pdo, "SELECT COUNT(*) FROM users u WHERE u.status = 'Active' AND u.setup_completed = 0 AND NOT EXISTS (SELECT 1 FROM user_setup_tokens t WHERE t.user_id = u.id AND t.used_at IS NULL AND t.expires_at > NOW())")
        : 0;
    $roleMix = adash_table_exists($pdo, 'roles')
        ? adash_rows($pdo, "SELECT u.role AS role_key, COALESCE(r.role_name, u.role) AS label, COUNT(*) AS total FROM users u LEFT JOIN roles r ON r.role_key = u.role WHERE u.status = 'Active' GROUP BY u.role, r.role_name ORDER BY total DESC, label")
        : adash_rows($pdo, "SELECT role AS role_key, role AS label, COUNT(*) AS total FROM users WHERE status = 'Active' GROUP BY role ORDER BY total DESC");
    $roleTotal = array_sum(array_map('intval', array_column($roleMix, 'total')));

    /* --------------------------------------------------------------------------
     | Approval queues
     * -------------------------------------------------------------------------- */
    $leaveQ = adash_one($pdo, "SELECT COUNT(*) AS total, COALESCE(SUM(number_of_days), 0) AS days, MIN(created_at) AS oldest, SUM(created_at < NOW() - INTERVAL 3 DAY) AS stale FROM leave_requests WHERE status = 'Pending'");
    $pendingLeave     = (int)($leaveQ['total'] ?? 0);
    $pendingLeaveDays = (float)($leaveQ['days'] ?? 0);
    $leaveOldest      = $leaveQ['oldest'] ?? null;
    $leaveStale       = (int)($leaveQ['stale'] ?? 0);

    $otQ = adash_table_exists($pdo, 'overtime_requests')
        ? adash_one($pdo, "SELECT COUNT(*) AS total, MIN(created_at) AS oldest, SUM(created_at < NOW() - INTERVAL 3 DAY) AS stale FROM overtime_requests WHERE status = 'Pending'")
        : [];
    $pendingOvertime = (int)($otQ['total'] ?? 0);
    $overtimeOldest  = $otQ['oldest'] ?? null;
    $overtimeStale   = (int)($otQ['stale'] ?? 0);

    $pendingPromotions = adash_table_exists($pdo, 'promotion_requests')
        ? adash_count($pdo, "SELECT COUNT(*) FROM promotion_requests WHERE LOWER(status) NOT IN ('approved', 'rejected', 'cancelled')")
        : 0;
    $pendingSeparation = adash_table_exists($pdo, 'separation_settlements')
        ? adash_count($pdo, "SELECT COUNT(*) FROM separation_settlements WHERE status LIKE 'Pending%'")
        : 0;
    $pendingCorrections = adash_table_exists($pdo, 'attendance_corrections')
        ? adash_count($pdo, "SELECT COUNT(*) FROM attendance_corrections WHERE status = 'Pending'")
        : 0;

    $queues = [
        ['label' => 'Leave requests',         'count' => $pendingLeave,       'href' => '/hr/leave_management.php',   'tone' => 'violet', 'note' => $pendingLeave > 0 ? adash_dec($pendingLeaveDays) . ' days · oldest ' . adash_age_days($leaveOldest) . ' d' : ''],
        ['label' => 'Overtime requests',      'count' => $pendingOvertime,    'href' => '/hr/overtime.php',           'tone' => 'blue',   'note' => $pendingOvertime > 0 ? 'oldest ' . adash_age_days($overtimeOldest) . ' d' : ''],
        ['label' => 'Promotion reviews',      'count' => $pendingPromotions,  'href' => '/hr/promotion_requests.php', 'tone' => 'teal',   'note' => ''],
        ['label' => 'Attendance corrections', 'count' => $pendingCorrections, 'href' => '/hr/attendance.php',         'tone' => 'amber',  'note' => ''],
        ['label' => 'Separation clearances',  'count' => $pendingSeparation,  'href' => '/hr/benefits.php',           'tone' => 'danger', 'note' => ''],
    ];
    $totalQueue = array_sum(array_column($queues, 'count'));
    $queueMax   = max(1, ...array_column($queues, 'count'));
    $staleQueue = $leaveStale + $overtimeStale;

    /* --------------------------------------------------------------------------
     | Attendance today
     * -------------------------------------------------------------------------- */
    $att = adash_one($pdo, "SELECT COUNT(DISTINCT employee_id) AS present,
            COUNT(DISTINCT CASE WHEN status = 'Late' THEN employee_id END) AS late,
            SUM(time_in IS NOT NULL AND time_out IS NULL) AS missing_out
        FROM attendance WHERE shift_date = CURDATE() OR DATE(time_in) = CURDATE()");
    $presentToday   = (int)($att['present'] ?? 0);
    $lateToday      = (int)($att['late'] ?? 0);
    $missingClockOut = (int)($att['missing_out'] ?? 0);
    $notClockedIn   = max(0, $activeEmployees - $presentToday - $onLeaveEmployees);
    $attendanceCoverage = adash_pct($presentToday, $activeEmployees);
    $barPresent = adash_pct($presentToday, $activeEmployees);
    $barLeave   = min(100 - $barPresent, adash_pct($onLeaveEmployees, $activeEmployees));
    $barAbsent  = max(0, 100 - $barPresent - $barLeave);

    /* --------------------------------------------------------------------------
     | Payroll & benefits (latest period only)
     * -------------------------------------------------------------------------- */
    $latestPeriod = $canPayroll ? adash_one($pdo, "SELECT id, period_name, start_date, end_date, pay_date, status FROM payroll_periods ORDER BY end_date DESC, id DESC LIMIT 1") : [];
    $slip = !empty($latestPeriod['id'])
        ? adash_one($pdo, "SELECT COUNT(*) AS total, SUM(status = 'Draft') AS draft, SUM(status = 'Finalized') AS finalized, SUM(status = 'Paid') AS paid FROM payslips WHERE payroll_period_id = :id", [':id' => (int)$latestPeriod['id']])
        : [];
    $slipTotal     = (int)($slip['total'] ?? 0);
    $draftPayslips = (int)($slip['draft'] ?? 0);
    $finalizedPayslips = (int)($slip['finalized'] ?? 0);
    $paidPayslips  = (int)($slip['paid'] ?? 0);
    $payslipDone   = adash_pct($finalizedPayslips + $paidPayslips, $slipTotal);
    $activeBenefits = $canPayroll && adash_table_exists($pdo, 'employee_benefits') ? adash_count($pdo, "SELECT COUNT(*) FROM employee_benefits WHERE status = 'Active'") : 0;
    $payDays = null;
    if (!empty($latestPeriod['pay_date'])) {
        $payDays = (int)floor((strtotime((string)$latestPeriod['pay_date']) - strtotime(date('Y-m-d'))) / 86400);
    }

    /* --------------------------------------------------------------------------
     | Security, audit and resilience
     * -------------------------------------------------------------------------- */
    $auditNoise = adash_audit_filter();
    $auditNoiseAl = adash_audit_filter('al.');
    $aud = $canAudit ? adash_one($pdo, "SELECT
            SUM(created_at >= NOW() - INTERVAL 24 HOUR) AS events_24h,
            SUM(action = 'login' AND created_at >= NOW() - INTERVAL 24 HOUR) AS logins_24h,
            SUM(action = 'login.failed' AND created_at >= NOW() - INTERVAL 24 HOUR) AS failed_24h,
            SUM(action = 'login.failed') AS failed_7d,
            SUM(action LIKE '%delete%' OR action LIKE '%deactivate%' OR action LIKE '%denied%' OR action = 'user.status_change') AS sensitive_7d
        FROM audit_logs WHERE created_at >= NOW() - INTERVAL 7 DAY AND {$auditNoise}") : [];
    $audit24h      = (int)($aud['events_24h'] ?? 0);
    $logins24h     = (int)($aud['logins_24h'] ?? 0);
    $failedLogins24h = (int)($aud['failed_24h'] ?? 0);
    $failedLogins7d  = (int)($aud['failed_7d'] ?? 0);
    $sensitive7d   = (int)($aud['sensitive_7d'] ?? 0);

    $auditDaily = $canAudit ? adash_rows($pdo, "SELECT DATE(created_at) AS d, COUNT(*) AS total, SUM(action = 'login.failed') AS failed FROM audit_logs WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND {$auditNoise} GROUP BY DATE(created_at) ORDER BY d") : [];
    $auditMap = [];
    foreach ($auditDaily as $row) $auditMap[(string)$row['d']] = ['total' => (int)$row['total'], 'failed' => (int)$row['failed']];
    $auditLabels = $auditTotals = $auditFailed = [];
    for ($i = 6; $i >= 0; $i--) {
        $key = date('Y-m-d', strtotime("-{$i} day"));
        $auditLabels[] = date('D', strtotime($key));
        $auditTotals[] = $auditMap[$key]['total'] ?? 0;
        $auditFailed[] = $auditMap[$key]['failed'] ?? 0;
    }
    $recentAudit = $canAudit ? adash_rows($pdo, "SELECT al.action, al.entity_type, al.created_at, u.username AS actor FROM audit_logs al LEFT JOIN users u ON u.id = al.actor_user_id WHERE {$auditNoiseAl} ORDER BY al.created_at DESC, al.id DESC LIMIT 8") : [];

    // Backups are recorded in the separate hris_backup_metadata database
    // (written by monitoring/backup/backup.sh); this is the same source the
    // Backup Management page reads. The copies inside `hris` are legacy/empty.
    $hasBackupTables = $canBackups
        && adash_table_exists($pdo, 'backup_settings', 'hris_backup_metadata')
        && adash_table_exists($pdo, 'backup_activity_logs', 'hris_backup_metadata');
    $backupCfg = $hasBackupTables
        ? adash_one($pdo, "SELECT enabled, frequency, backup_time, retention_days FROM hris_backup_metadata.backup_settings WHERE id = 1 LIMIT 1")
        : [];
    $backupEnabled = (int)($backupCfg['enabled'] ?? 0) === 1;
    $backupFrequency = (string)($backupCfg['frequency'] ?? 'daily');
    // Ages are measured by MySQL on the server clock (see adash_on_server_clock),
    // so they match the zone backup.sh used when it stored the timestamps.
    $sizeJoin = $hasBackupTables && adash_table_exists($pdo, 'automatic_backup_logs', 'hris_backup_metadata')
        ? "LEFT JOIN hris_backup_metadata.automatic_backup_logs a ON a.filename = l.filename"
        : "";
    $sizeCol = $sizeJoin !== '' ? "a.file_size_bytes" : "NULL";
    $hasRestoreTable = $hasBackupTables && adash_table_exists($pdo, 'restore_history', 'hris_backup_metadata');
    $backupRows = $hasBackupTables
        ? adash_on_server_clock($pdo, static function () use ($pdo, $sizeJoin, $sizeCol, $hasRestoreTable): array {
            // Newest backup attempt (automatic or manual)
            $last = adash_one($pdo, "SELECT status, started_at, completed_at, TIMESTAMPDIFF(SECOND, COALESCE(completed_at, started_at), NOW()) AS age_seconds
                FROM hris_backup_metadata.backup_activity_logs
                WHERE operation_type = 'backup' AND backup_type IN ('automatic', 'manual')
                ORDER BY started_at DESC, id DESC LIMIT 1");
            // Newest successful backup
            $good = adash_one($pdo, "SELECT l.completed_at, l.filename, {$sizeCol} AS file_size_bytes, TIMESTAMPDIFF(SECOND, l.completed_at, NOW()) AS age_seconds
                FROM hris_backup_metadata.backup_activity_logs l {$sizeJoin}
                WHERE l.operation_type = 'backup' AND l.backup_type IN ('automatic', 'manual')
                  AND l.status = 'success' AND l.completed_at IS NOT NULL
                ORDER BY l.completed_at DESC, l.id DESC LIMIT 1");
            // Newest restore
            $restore = $hasRestoreTable
                ? adash_one($pdo, "SELECT status, completed_at, selected_filename, TIMESTAMPDIFF(SECOND, COALESCE(completed_at, started_at), NOW()) AS age_seconds
                    FROM hris_backup_metadata.restore_history
                    ORDER BY COALESCE(completed_at, started_at) DESC, id DESC LIMIT 1")
                : [];
            return [$last, $good, $restore];
        })
        : null;
    [$lastBackup, $lastGoodBackup, $lastRestore] = is_array($backupRows) ? $backupRows : [[], [], []];
    $backupMaxHours = match ($backupFrequency) {
        'hourly' => 3,
        'weekly' => 192,
        default  => 36,
    };
    $goodBackupHours = isset($lastGoodBackup['age_seconds']) ? (int)floor(((int)$lastGoodBackup['age_seconds']) / 3600) : null;
    $backupStale = $hasBackupTables && $backupEnabled && ($goodBackupHours === null || $goodBackupHours > $backupMaxHours);

    /* --------------------------------------------------------------------------
     | Needs-attention feed
     * -------------------------------------------------------------------------- */
    $alerts = [];
    $addAlert = static function (string $level, string $icon, string $title, string $detail, string $href) use (&$alerts): void {
        $alerts[] = ['level' => $level, 'icon' => $icon, 'title' => $title, 'detail' => $detail, 'href' => $href];
    };
    if ($hasBackupTables) {
        if (($lastBackup['status'] ?? '') === 'failed') $addAlert('danger', 'bi-database-x', 'Last automatic backup failed', 'Open backup management to review the error.', '/admin/backup_management.php');
        if (!$backupEnabled) $addAlert('warn', 'bi-database-slash', 'Automatic backups are turned off', 'No scheduled backups will run until re-enabled.', '/admin/backup_management.php');
        elseif ($backupStale) $addAlert('warn', 'bi-database-exclamation', 'No recent successful backup', $goodBackupHours === null ? 'No successful backup is on record.' : 'Last success was ' . adash_num($goodBackupHours) . ' hours ago.', '/admin/backup_management.php');
        if (($lastRestore['status'] ?? '') === 'failed') $addAlert('danger', 'bi-arrow-counterclockwise', 'Last restore attempt failed', (string)($lastRestore['selected_filename'] ?? 'Review restore history.'), '/admin/backup_management.php');
    }
    if ($canAudit && $failedLogins24h >= 5) {
        $addAlert($failedLogins24h >= 20 ? 'danger' : 'warn', 'bi-shield-exclamation', adash_num($failedLogins24h) . ' failed sign-ins in 24 hours', 'Check the audit trail for repeated attempts.', '/admin/audit_logs.php');
    }
    if ($expiredInvites > 0) $addAlert('warn', 'bi-envelope-exclamation', adash_num($expiredInvites) . ' expired account invitation' . ($expiredInvites === 1 ? '' : 's'), 'These users cannot finish setup until the invitation is resent.', '/admin/users.php');
    if ($staleQueue > 0) $addAlert('warn', 'bi-hourglass-split', adash_num($staleQueue) . ' request' . ($staleQueue === 1 ? '' : 's') . ' waiting over 3 days', 'Leave and overtime approvals are overdue.', '/hr/leave_management.php');
    if ($missingClockOut > 0) $addAlert('info', 'bi-box-arrow-right', adash_num($missingClockOut) . ' missing clock-out' . ($missingClockOut === 1 ? '' : 's') . ' today', 'Attendance records are still open.', '/hr/attendance.php');
    if ($activeAdmins === 1) $addAlert('info', 'bi-person-exclamation', 'Only one active administrator account', 'Consider a second administrator for recovery.', '/admin/users.php');
    $levelOrder = ['danger' => 0, 'warn' => 1, 'info' => 2];
    usort($alerts, static fn(array $a, array $b): int => $levelOrder[$a['level']] <=> $levelOrder[$b['level']]);

    /* Watermark of the newest meaningful audit row: lets the page notice changes made outside PHP (cron, backups). */
    $auditMark = adash_audit_mark($pdo);

    if ($full) {
        /* --------------------------------------------------------------------------
         | Hiring trend
         * -------------------------------------------------------------------------- */
        $trendMode = (($_GET['trend'] ?? 'monthly') === 'yearly') ? 'yearly' : 'monthly';
        $trendYear = (int)($_GET['year'] ?? $currentYear);
        if ($trendYear < 2000 || $trendYear > $currentYear) $trendYear = $currentYear;
        $trendYears = range($currentYear, $currentYear - 5);
        $growthChartType = $trendMode === 'yearly' ? 'line' : 'bar';
        $growthMap = [];
        if ($trendMode === 'yearly') {
            $growthRaw = adash_rows($pdo, "SELECT YEAR(date_hired) AS period_key, COUNT(*) AS total FROM employees WHERE date_hired IS NOT NULL AND YEAR(date_hired) BETWEEN :from_year AND :to_year GROUP BY YEAR(date_hired) ORDER BY YEAR(date_hired)", [':from_year' => $trendYear - 5, ':to_year' => $trendYear]);
            foreach ($growthRaw as $row) $growthMap[(int)$row['period_key']] = (int)$row['total'];
            $growthLabels = array_map('strval', range($trendYear - 5, $trendYear));
            $growthData = array_map(static fn(string $year): int => $growthMap[(int)$year] ?? 0, $growthLabels);
            $growthTitle = 'New hires by year';
            $growthSubtitle = 'Six-year hiring history';
        } else {
            $growthRaw = adash_rows($pdo, "SELECT MONTH(date_hired) AS period_key, COUNT(*) AS total FROM employees WHERE date_hired IS NOT NULL AND YEAR(date_hired) = :year GROUP BY MONTH(date_hired) ORDER BY MONTH(date_hired)", [':year' => $trendYear]);
            foreach ($growthRaw as $row) $growthMap[(int)$row['period_key']] = (int)$row['total'];
            $growthLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            $growthData = [];
            for ($i = 1; $i <= 12; $i++) $growthData[] = $growthMap[$i] ?? 0;
            $growthTitle = 'New hires by month';
            $growthSubtitle = 'Monthly hiring record for ' . $trendYear;
        }
        $growthTotal = array_sum($growthData);
        $growthPeakValue = $growthData ? max($growthData) : 0;
        $growthPeakLabel = $growthPeakValue > 0 ? (string)$growthLabels[array_search($growthPeakValue, $growthData, true)] : '';

        /* --------------------------------------------------------------------------
         | Workforce composition and departments
         * -------------------------------------------------------------------------- */
        $employmentMix = adash_rows($pdo, "SELECT COALESCE(NULLIF(TRIM(employment_type), ''), 'Unspecified') AS label, COUNT(*) AS total FROM employees WHERE employment_status = 'Active' GROUP BY COALESCE(NULLIF(TRIM(employment_type), ''), 'Unspecified') ORDER BY total DESC, label");
        $tenureRow = adash_one($pdo, "SELECT SUM(date_hired >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)) AS under_one_year, SUM(date_hired < DATE_SUB(CURDATE(), INTERVAL 1 YEAR) AND date_hired >= DATE_SUB(CURDATE(), INTERVAL 3 YEAR)) AS one_to_three_years, SUM(date_hired < DATE_SUB(CURDATE(), INTERVAL 3 YEAR)) AS over_three_years FROM employees WHERE employment_status = 'Active'");
        $tenureMix = [
            'Under 1 year' => (int)($tenureRow['under_one_year'] ?? 0),
            '1–3 years'    => (int)($tenureRow['one_to_three_years'] ?? 0),
            '3+ years'     => (int)($tenureRow['over_three_years'] ?? 0),
        ];
        $compositionMax = max(1, ...array_map('intval', array_merge(array_column($employmentMix, 'total'), array_values($tenureMix))));
    }

    /* Department mix */
    $deptDist = adash_rows($pdo, "SELECT d.name, COUNT(e.id) AS total FROM departments d LEFT JOIN employees e ON e.department_id = d.id AND e.employment_status = 'Active' WHERE d.status = 'Active' GROUP BY d.id, d.name ORDER BY total DESC, d.name LIMIT 8");
    $maxDeptCount = max(1, (int)($deptDist[0]['total'] ?? 1));
    $totalDepartments = adash_count($pdo, "SELECT COUNT(*) FROM departments WHERE status = 'Active'");

    /* --------------------------------------------------------------------------
     | Today at a glance and calendar
     * -------------------------------------------------------------------------- */
    $todayLeaves = adash_rows($pdo, "SELECT e.first_name, e.last_name, lt.leave_name, lr.end_date FROM leave_requests lr JOIN employees e ON e.id = lr.employee_id JOIN leave_types lt ON lt.id = lr.leave_type_id WHERE lr.status = 'Approved' AND CURDATE() BETWEEN lr.start_date AND lr.end_date ORDER BY e.last_name, e.first_name LIMIT 5");
    $todayBirthdays = adash_rows($pdo, "SELECT e.first_name, e.last_name, d.name AS department_name FROM employees e LEFT JOIN departments d ON d.id = e.department_id WHERE e.date_of_birth IS NOT NULL AND MONTH(e.date_of_birth) = MONTH(CURDATE()) AND DAY(e.date_of_birth) = DAY(CURDATE()) AND e.employment_status = 'Active' ORDER BY e.last_name LIMIT 5");
    $upcomingHolidays = adash_rows($pdo, "SELECT holiday_name, holiday_date, holiday_type FROM holidays WHERE status = 'Active' AND holiday_date >= CURDATE() AND holiday_date <= DATE_ADD(CURDATE(), INTERVAL 45 DAY) ORDER BY holiday_date LIMIT 3");

    if ($full) {
        $holidays = adash_rows($pdo, "SELECT holiday_name, holiday_date, holiday_type FROM holidays WHERE status = 'Active' AND holiday_date BETWEEN :ms AND :me ORDER BY holiday_date", [':ms' => $calMonthStart, ':me' => $calMonthEnd]);
        $leaveRaw = adash_rows($pdo, "SELECT CONCAT(e.first_name, ' ', e.last_name) AS employee_name, lt.leave_name AS leave_type, lr.start_date, lr.end_date, lr.number_of_days FROM leave_requests lr JOIN employees e ON e.id = lr.employee_id JOIN leave_types lt ON lt.id = lr.leave_type_id WHERE lr.status = 'Approved' AND lr.start_date <= :me AND lr.end_date >= :ms ORDER BY lr.start_date, employee_name", [':ms' => $calMonthStart, ':me' => $calMonthEnd]);
        $monthBirthdays = adash_rows($pdo, "SELECT e.first_name, e.last_name, e.date_of_birth, d.name AS department_name FROM employees e LEFT JOIN departments d ON d.id = e.department_id WHERE e.date_of_birth IS NOT NULL AND MONTH(e.date_of_birth) = :month AND e.employment_status = 'Active' ORDER BY DAY(e.date_of_birth)", [':month' => $calMonth]);

        $leaveByDay = $holidayByDay = $birthdayByDay = [];
        $scheduleEvents = [];
        $monthStartTs = strtotime($calMonthStart);
        $monthEndTs   = strtotime($calMonthEnd);
        foreach ($leaveRaw as $row) {
            $from = max(strtotime((string)$row['start_date']), $monthStartTs);
            $to   = min(strtotime((string)$row['end_date']), $monthEndTs);
            for ($ts = $from; $ts <= $to; $ts = strtotime('+1 day', $ts)) {
                $leaveByDay[(int)date('j', $ts)][] = ['name' => $row['employee_name'], 'leave_type' => $row['leave_type'], 'start' => $row['start_date'], 'end' => $row['end_date'], 'days' => $row['number_of_days']];
            }
            $scheduleEvents[] = ['date' => date('Y-m-d', $from), 'kind' => 'Leave', 'title' => $row['employee_name'], 'detail' => $row['leave_type'] . ' · ' . adash_dec($row['number_of_days']) . ' day(s)'];
        }
        foreach ($holidays as $holiday) {
            $day = (int)date('j', strtotime((string)$holiday['holiday_date']));
            $holidayByDay[$day][] = ['name' => $holiday['holiday_name'], 'type' => $holiday['holiday_type']];
            $scheduleEvents[] = ['date' => $holiday['holiday_date'], 'kind' => 'Holiday', 'title' => $holiday['holiday_name'], 'detail' => $holiday['holiday_type']];
        }
        foreach ($monthBirthdays as $birthday) {
            $day = (int)date('j', strtotime((string)$birthday['date_of_birth']));
            $name = trim($birthday['first_name'] . ' ' . $birthday['last_name']);
            $birthdayByDay[$day][] = ['name' => $name, 'dept' => $birthday['department_name'] ?: 'Employee'];
            $scheduleEvents[] = ['date' => sprintf('%04d-%02d-%02d', $calYear, $calMonth, min($day, $calDays)), 'kind' => 'Birthday', 'title' => $name, 'detail' => $birthday['department_name'] ?: 'Employee'];
        }
        usort($scheduleEvents, static fn(array $a, array $b): int => strcmp((string)$a['date'], (string)$b['date']));
        $agendaVisible = 6;
        $jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;
        $leaveByDayJson    = json_encode($leaveByDay, $jsonFlags) ?: '{}';
        $holidayByDayJson  = json_encode($holidayByDay, $jsonFlags) ?: '{}';
        $birthdayByDayJson = json_encode($birthdayByDay, $jsonFlags) ?: '{}';
    }

    /* --------------------------------------------------------------------------
     | Presentation helpers
     * -------------------------------------------------------------------------- */
    $hour = (int)date('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    $adminName = (string)($_SESSION['username'] ?? 'Administrator');
    $hireDelta = $hiredThisMonth - $hiredLastMonth;

    if ($full) {
        $shortcuts = array_filter([
            ['/admin/users.php',            'bi-person-gear',          'Manage users',      true],
            ['/admin/permissions.php',      'bi-shield-lock',          'Permissions',       $canPerms],
            ['/hr/employees.php',           'bi-people',               'Employee records',  $can('employee_records')],
            ['/hr/report.php',              'bi-file-earmark-bar-graph', 'Reports',         $canReports],
            ['/admin/audit_logs.php',       'bi-clipboard-data',       'Audit trail',       $canAudit],
            ['/admin/backup_management.php', 'bi-database-check',      'Backups',           $canBackups],
        ], static fn(array $s): bool => $s[3]);
    }

    return get_defined_vars();
}
