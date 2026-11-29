<?php
/**
 * Prometheus Metrics Endpoint (v2)
 * ================================
 * Exposes HRIS application metrics in the Prometheus text exposition format.
 * Scraped by Prometheus from the hris-exporter container at
 *   http://hris-exporter:9091/monitoring/metrics.php
 *
 * HOW THIS FILE WORKS (read this first if you are learning)
 * ---------------------------------------------------------
 * Prometheus is a *pull* system: every 30 s it makes an HTTP GET to this
 * file and stores whatever numbers come back. This script therefore only has
 * to (1) ask MySQL some questions and (2) print the answers as plain text:
 *
 *     # HELP hris_employees_total Total number of employees
 *     # TYPE hris_employees_total gauge
 *     hris_employees_total 300
 *
 * Metric types used here:
 *   gauge   - a number that can go up AND down (employees today, queue size)
 *   counter - a number that only goes up (total logins ever). Query it with
 *             rate()/increase() to get "per second" / "in the last X".
 *
 * Every group of queries lives inside a "collector" ($collect(...)). If one
 * collector fails (a table is missing, a column renamed) the others still
 * work, and hris_collector_success{collector="..."} drops to 0 so you can see
 * exactly which part broke instead of the whole page going blank.
 *
 * ORIGINAL METRICS (unchanged names, so your existing dashboard keeps working)
 *   hris_up, hris_db_up, hris_db_query_duration_seconds,
 *   hris_employees_total / _active_total / _inactive_total,
 *   hris_leave_requests_total, hris_leave_requests_by_status_total{status},
 *   hris_leave_days_by_status_total{status}, hris_leave_requests_this_month,
 *   hris_leave_requests_by_type_total{leave_type},
 *   hris_leave_transactions_total{action}, hris_leave_types_total,
 *   hris_scrape_duration_seconds, hris_scrape_errors, hris_php_version_info
 *
 * NEW METRICS (see MONITORING-GUIDE.md for the full table)
 *   hris_collector_success / hris_collector_duration_seconds {collector}
 *   hris_mysql_*            MySQL health (connections, queries, slow queries)
 *   hris_db_size_bytes, hris_table_rows_estimate{table}
 *   hris_failed_logins_*, hris_logins_last_24h, hris_audit_events_24h{action}
 *   hris_users_*            accounts by status / role, recently active
 *   hris_attendance_*       today's attendance, late and overtime minutes
 *   hris_overtime_*         overtime requests and backlog
 *   hris_payroll_*, hris_payslips_by_status_total
 *   hris_job_*, hris_onboarding_*, hris_promotion_requests_*
 *   hris_backup_*           last success, failures, size, schedule enabled
 *   hris_cron_*             scheduler heartbeat, last exit code, interval
 *   hris_leave_oldest_pending_age_seconds
 */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Security: only allow Prometheus / internal network access.
// (Docker bridge networks, private LAN and localhost.)
// ---------------------------------------------------------------------------
const ALLOWED_NETWORKS = [
    '127.0.0.1',
    '::1',
    '172.16.0.0/12',  // Docker bridge networks
    '10.0.0.0/8',     // Private LAN
    '192.168.0.0/16', // Private LAN / Docker Desktop
];

function ipIsAllowed(string $ip): bool
{
    // Unwrap IPv4-mapped IPv6 addresses such as ::ffff:172.18.0.3
    if (stripos($ip, '::ffff:') === 0) {
        $ip = substr($ip, 7);
    }
    foreach (ALLOWED_NETWORKS as $cidr) {
        if (strpos($cidr, '/') === false) {
            if ($ip === $cidr) return true;
            continue;
        }
        [$subnet, $bits] = explode('/', $cidr);
        $subnetLong = ip2long($subnet);
        $ipLong     = ip2long($ip);
        if ($subnetLong === false || $ipLong === false) continue;
        $mask = -1 << (32 - (int)$bits);
        if (($ipLong & $mask) === ($subnetLong & $mask)) return true;
    }
    return false;
}

if (PHP_SAPI !== 'cli') {
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!ipIsAllowed($clientIp)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit("403 Forbidden\n");
    }
}

// ---------------------------------------------------------------------------
// Metric registry: groups samples per metric so HELP/TYPE appear exactly once
// per metric name, as the exposition format requires.
// ---------------------------------------------------------------------------
final class MetricRegistry
{
    /** @var array<string, array{help:string, type:string, samples:list<string>}> */
    private array $metrics = [];

    public function gauge(string $name, string $help, float|int $value, array $labels = []): void
    {
        $this->add($name, 'gauge', $help, $value, $labels);
    }

    public function counter(string $name, string $help, float|int $value, array $labels = []): void
    {
        $this->add($name, 'counter', $help, $value, $labels);
    }

    private function add(string $name, string $type, string $help, float|int $value, array $labels): void
    {
        if (!isset($this->metrics[$name])) {
            $this->metrics[$name] = ['help' => $help, 'type' => $type, 'samples' => []];
        }
        $this->metrics[$name]['samples'][] = $name . $this->labelStr($labels) . ' ' . $this->num($value);
    }

    private function labelStr(array $labels): string
    {
        if (!$labels) return '';
        $parts = [];
        foreach ($labels as $k => $v) {
            $v = str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], (string)$v);
            $parts[] = $k . '="' . $v . '"';
        }
        return '{' . implode(',', $parts) . '}';
    }

    private function num(float|int $v): string
    {
        if (is_int($v)) return (string)$v;
        if (is_nan($v)) return 'NaN';
        return rtrim(rtrim(sprintf('%.6F', $v), '0'), '.') ?: '0';
    }

    public function render(): string
    {
        $out = [];
        foreach ($this->metrics as $name => $m) {
            $out[] = "# HELP {$name} " . str_replace(["\\", "\n"], ["\\\\", "\\n"], $m['help']);
            $out[] = "# TYPE {$name} {$m['type']}";
            foreach ($m['samples'] as $s) {
                $out[] = $s;
            }
        }
        return implode("\n", $out) . "\n";
    }
}

$reg          = new MetricRegistry();
$scrapeStart  = microtime(true);
$scrapeErrors = 0;

// ---------------------------------------------------------------------------
// DB connection (MySQL). HRIS_DB_THROW_ON_FAIL makes database.php throw instead
// of die(), so a DB outage is reported as hris_db_up 0 rather than breaking
// the scrape with a plain-text error page.
// ---------------------------------------------------------------------------
define('HRIS_DB_THROW_ON_FAIL', true);
$pdo = null;
try {
    require __DIR__ . '/../config/database.php';
} catch (Throwable $e) {
    $pdo = null;
    $scrapeErrors++;
    error_log('metrics.php [connect]: ' . $e->getMessage());
}

$reg->gauge('hris_up', 'HRIS metrics endpoint is reachable (always 1)', 1);
$reg->gauge(
    'hris_php_version_info',
    'PHP version info (always 1, read the version from labels)',
    1,
    ['version' => PHP_VERSION, 'major' => (string)PHP_MAJOR_VERSION]
);
$reg->gauge('hris_db_up', 'Database connectivity check (1=up, 0=down)', $pdo instanceof PDO ? 1 : 0);

// ---------------------------------------------------------------------------
// Collector helpers
// ---------------------------------------------------------------------------

/**
 * Run one group of queries. Never lets an exception escape: it is logged,
 * counted in hris_scrape_errors and flagged in hris_collector_success.
 * A missing table (SQLSTATE 42S02) is treated as "feature not installed yet",
 * not as an error.
 */
$collect = static function (string $name, callable $fn) use ($reg, &$scrapeErrors): void {
    $t0 = microtime(true);
    $ok = 1;
    try {
        $fn();
    } catch (PDOException $e) {
        if ((string)$e->getCode() !== '42S02') {
            $ok = 0;
            $scrapeErrors++;
            error_log("metrics.php [{$name}]: " . $e->getMessage());
        }
    } catch (Throwable $e) {
        $ok = 0;
        $scrapeErrors++;
        error_log("metrics.php [{$name}]: " . $e->getMessage());
    }
    $reg->gauge('hris_collector_success', 'Did this collector finish without errors (1=yes, 0=no)', $ok, ['collector' => $name]);
    $reg->gauge('hris_collector_duration_seconds', 'Time spent in this collector (seconds)', round(microtime(true) - $t0, 6), ['collector' => $name]);
};

if ($pdo instanceof PDO) {

    /** @return list<array<string,mixed>> */
    $q = static fn (string $sql): array => $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    /** First column of the first row. */
    $one = static fn (string $sql): mixed => $pdo->query($sql)->fetchColumn();

    /** Safe label value: trimmed, never empty, max 60 chars. */
    $lbl = static function (mixed $v, string $fallback = 'unknown'): string {
        $s = trim((string)$v);
        return $s === '' ? $fallback : substr($s, 0, 60);
    };

    /**
     * Emit one gauge per group. SQL must return columns `k` (label value) and
     * `cnt` (number). $zero pre-fills known labels with 0 so dashboard panels
     * never go blank when a group is empty.
     */
    $grouped = static function (
        string $metric,
        string $help,
        string $sql,
        string $label,
        array $zero = [],
        bool $normalize = true
    ) use ($reg, $q, $lbl): void {
        $vals = array_fill_keys($zero, 0);
        foreach ($q($sql) as $r) {
            $k = $lbl($r['k']);
            if ($normalize) {
                $k = ucfirst(strtolower($k));
            }
            $vals[$k] = ($vals[$k] ?? 0) + (float)$r['cnt'];
        }
        foreach ($vals as $k => $v) {
            $reg->gauge($metric, $help, $v, [$label => (string)$k]);
        }
    };

    // ----- 1. Database round trip -----------------------------------------
    $collect('db_rtt', function () use ($reg, $pdo): void {
        $t0 = microtime(true);
        $pdo->query('SELECT 1')->fetchColumn();
        $reg->gauge('hris_db_query_duration_seconds', 'Round-trip time for a simple SELECT 1 query', round(microtime(true) - $t0, 6));
    });

    // ----- 2. Employees ----------------------------------------------------
    $collect('employees', function () use ($reg, $q, $grouped): void {
        $row = $q("
            SELECT COUNT(*) AS total,
                   COALESCE(SUM(CASE WHEN employment_status = 'Active' THEN 1 ELSE 0 END), 0) AS active
            FROM employees
        ")[0];
        $total  = (int)$row['total'];
        $active = (int)$row['active'];
        $reg->gauge('hris_employees_total', 'Total number of employees in the system', $total);
        $reg->gauge('hris_employees_active_total', 'Number of active employees', $active);
        $reg->gauge('hris_employees_inactive_total', 'Number of inactive / deactivated employees', $total - $active);

        $grouped(
            'hris_employees_by_status_total',
            'Employees grouped by employment_status',
            "SELECT employment_status AS k, COUNT(*) AS cnt FROM employees GROUP BY employment_status",
            'status',
            ['Active', 'Inactive', 'On leave', 'Suspended']
        );
    });

    // ----- 3. Leave requests (original metrics, unchanged) -----------------
    $collect('leave', function () use ($reg, $q, $one): void {
        $byStatus = ['Pending' => 0, 'Approved' => 0, 'Rejected' => 0, 'Cancelled' => 0];
        $daysBy   = ['Pending' => 0.0, 'Approved' => 0.0, 'Rejected' => 0.0, 'Cancelled' => 0.0];
        $reqTotal = 0;
        $rows = $q("
            SELECT status, COUNT(*) AS cnt, COALESCE(SUM(number_of_days), 0) AS days
            FROM leave_requests
            GROUP BY status
        ");
        foreach ($rows as $r) {
            // Normalise 'pending' / 'PENDING' etc. to the label the dashboard uses
            $status = ucfirst(strtolower(trim((string)$r['status']))) ?: 'Unknown';
            $byStatus[$status] = ($byStatus[$status] ?? 0) + (int)$r['cnt'];
            $daysBy[$status]   = ($daysBy[$status] ?? 0.0) + (float)$r['days'];
            $reqTotal += (int)$r['cnt'];
        }
        $reg->gauge('hris_leave_requests_total', 'Total leave requests ever filed', $reqTotal);
        foreach ($byStatus as $status => $cnt) {
            $reg->gauge('hris_leave_requests_by_status_total', 'Leave requests grouped by current status', $cnt, ['status' => (string)$status]);
        }
        foreach ($daysBy as $status => $days) {
            $reg->gauge('hris_leave_days_by_status_total', 'Leave days grouped by current request status', $days, ['status' => (string)$status]);
        }

        // Filed this month (Asia/Manila calendar month)
        $count = (int)$one("
            SELECT COUNT(*) FROM leave_requests
            WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')
              AND created_at <  DATE_FORMAT(NOW() + INTERVAL 1 MONTH, '%Y-%m-01')
        ");
        $reg->gauge('hris_leave_requests_this_month', 'Leave requests filed in the current calendar month', $count);

        // NEW: age of the oldest request still waiting for a decision
        $age = (int)$one("
            SELECT COALESCE(TIMESTAMPDIFF(SECOND, MIN(created_at), NOW()), 0)
            FROM leave_requests
            WHERE LOWER(status) = 'pending'
        ");
        $reg->gauge('hris_leave_oldest_pending_age_seconds', 'Age in seconds of the oldest Pending leave request (0 if none)', $age);

        // Requests by leave type
        $rows = $q("
            SELECT COALESCE(lt.leave_name, 'Other') AS leave_name, COUNT(*) AS cnt
            FROM leave_requests lr
            LEFT JOIN leave_types lt ON lt.id = lr.leave_type_id
            GROUP BY COALESCE(lt.leave_name, 'Other')
        ");
        foreach ($rows as $r) {
            $reg->gauge('hris_leave_requests_by_type_total', 'Leave requests grouped by leave type', (int)$r['cnt'], ['leave_type' => (string)$r['leave_name']]);
        }
    });

    $collect('leave_audit', function () use ($reg, $q, $one): void {
        // Audit-log transactions (table is created on first logged action)
        $tx = ['Filed' => 0, 'Approved' => 0, 'Rejected' => 0, 'Cancelled' => 0];
        foreach ($q("SELECT action, COUNT(*) AS cnt FROM leave_request_logs GROUP BY action") as $r) {
            $tx[(string)$r['action']] = (int)$r['cnt'];
        }
        foreach ($tx as $action => $cnt) {
            $reg->gauge('hris_leave_transactions_total', 'Recorded leave transactions by action (audit log)', $cnt, ['action' => (string)$action]);
        }
        $reg->gauge('hris_leave_types_total', 'Number of configured leave types', (int)$one('SELECT COUNT(*) FROM leave_types'));
    });

    // ----- 4. MySQL server health (no extra privileges needed) -------------
    $collect('mysql', function () use ($reg, $q, $one): void {
        $st = [];
        $rows = $q("SHOW GLOBAL STATUS WHERE Variable_name IN (
            'Threads_connected','Threads_running','Connections','Questions','Slow_queries',
            'Aborted_connects','Aborted_clients','Uptime','Innodb_row_lock_current_waits',
            'Created_tmp_disk_tables')");
        foreach ($rows as $r) {
            $st[(string)$r['Variable_name']] = (float)$r['Value'];
        }
        $g = static fn (string $k): float => $st[$k] ?? 0.0;

        $reg->gauge('hris_mysql_threads_connected', 'Open client connections to MySQL', $g('Threads_connected'));
        $reg->gauge('hris_mysql_threads_running', 'Connections currently executing a statement', $g('Threads_running'));
        $reg->gauge('hris_mysql_uptime_seconds', 'Seconds since MySQL started', $g('Uptime'));
        $reg->gauge('hris_mysql_innodb_row_lock_waits', 'InnoDB transactions currently waiting for a row lock', $g('Innodb_row_lock_current_waits'));
        $reg->counter('hris_mysql_connections_total', 'Connection attempts since MySQL started', $g('Connections'));
        $reg->counter('hris_mysql_queries_total', 'Statements executed since MySQL started', $g('Questions'));
        $reg->counter('hris_mysql_slow_queries_total', 'Queries slower than long_query_time since MySQL started', $g('Slow_queries'));
        $reg->counter('hris_mysql_aborted_connects_total', 'Failed connection attempts (bad credentials, timeouts)', $g('Aborted_connects'));
        $reg->counter('hris_mysql_aborted_clients_total', 'Connections closed without a proper quit', $g('Aborted_clients'));
        $reg->counter('hris_mysql_tmp_disk_tables_total', 'Temporary tables spilled to disk (slow, memory pressure)', $g('Created_tmp_disk_tables'));

        $var = $q("SHOW GLOBAL VARIABLES LIKE 'max_connections'");
        if ($var) {
            $reg->gauge('hris_mysql_max_connections', 'Configured connection limit', (float)$var[0]['Value']);
        }

        $size = (float)$one("SELECT COALESCE(SUM(data_length + index_length), 0)
                             FROM information_schema.tables WHERE table_schema = DATABASE()");
        $reg->gauge('hris_db_size_bytes', 'Size of the HRIS database (data + indexes)', $size);
    });

    $collect('table_rows', function () use ($grouped): void {
        $grouped(
            'hris_table_rows_estimate',
            'Approximate row count of the 10 largest tables (information_schema estimate)',
            "SELECT table_name AS k, table_rows AS cnt FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'
             ORDER BY table_rows DESC LIMIT 10",
            'table',
            [],
            false
        );
    });

    // ----- 5. Security & audit trail ---------------------------------------
    $collect('security', function () use ($reg, $q, $one, $grouped): void {
        $reg->counter(
            'hris_failed_logins_total',
            'Failed login attempts recorded in audit_logs (all time)',
            (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'login.failed'")
        );
        $reg->gauge(
            'hris_failed_logins_last_15m',
            'Failed login attempts in the last 15 minutes',
            (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'login.failed' AND created_at >= NOW() - INTERVAL 15 MINUTE")
        );
        $reg->gauge(
            'hris_logins_last_24h',
            'Successful logins in the last 24 hours',
            (int)$one("SELECT COUNT(*) FROM audit_logs WHERE action = 'login' AND created_at >= NOW() - INTERVAL 24 HOUR")
        );
        $grouped(
            'hris_audit_events_24h',
            'Audit-log events in the last 24 hours, by action (top 30)',
            "SELECT action AS k, COUNT(*) AS cnt FROM audit_logs
             WHERE created_at >= NOW() - INTERVAL 24 HOUR
             GROUP BY action ORDER BY cnt DESC LIMIT 30",
            'action',
            [],
            false
        );
    });

    $collect('users', function () use ($reg, $one, $grouped): void {
        $grouped(
            'hris_users_by_status',
            'User accounts grouped by status',
            "SELECT status AS k, COUNT(*) AS cnt FROM users GROUP BY status",
            'status',
            ['Active', 'Inactive']
        );
        $grouped(
            'hris_users_by_role',
            'User accounts grouped by role',
            "SELECT role AS k, COUNT(*) AS cnt FROM users GROUP BY role",
            'role',
            [],
            false
        );
        $reg->gauge(
            'hris_users_active_last_15m',
            'Users with activity in the last 15 minutes (approximate "online now")',
            (int)$one("SELECT COUNT(*) FROM users WHERE last_activity >= NOW() - INTERVAL 15 MINUTE")
        );
    });

    // ----- 6. Attendance & overtime -----------------------------------------
    $collect('attendance', function () use ($reg, $q, $one, $grouped): void {
        $grouped(
            'hris_attendance_today',
            'Attendance records for today, by status',
            "SELECT status AS k, COUNT(*) AS cnt FROM attendance_records WHERE work_date = CURDATE() GROUP BY status",
            'status',
            ['Present', 'Late', 'Absent']
        );
        $row = $q("SELECT COALESCE(SUM(late_minutes),0) AS late, COALESCE(SUM(overtime_minutes),0) AS ot
                   FROM attendance_records WHERE work_date = CURDATE()")[0];
        $reg->gauge('hris_attendance_late_minutes_today', 'Total late minutes recorded today', (int)$row['late']);
        $reg->gauge('hris_attendance_overtime_minutes_today', 'Total overtime minutes recorded today', (int)$row['ot']);
        $reg->gauge(
            'hris_attendance_missing_timeout_today',
            'Today\'s shifts flagged for a missing time-out',
            (int)$one("SELECT COUNT(*) FROM attendance WHERE shift_date = CURDATE() AND missing_out_flagged_at IS NOT NULL")
        );
    });

    $collect('overtime', function () use ($reg, $one, $grouped): void {
        $grouped(
            'hris_overtime_requests_by_status_total',
            'Overtime requests grouped by status',
            "SELECT status AS k, COUNT(*) AS cnt FROM overtime_requests GROUP BY status",
            'status',
            ['Pending', 'Approved', 'Rejected']
        );
        $reg->gauge(
            'hris_overtime_pending_over_3d',
            'Overtime requests still Pending after more than 3 days',
            (int)$one("SELECT COUNT(*) FROM overtime_requests WHERE LOWER(status) = 'pending' AND created_at < NOW() - INTERVAL 3 DAY")
        );
    });

    // ----- 7. Payroll --------------------------------------------------------
    $collect('payroll', function () use ($reg, $q, $grouped, $pdo): void {
        $grouped(
            'hris_payroll_periods_by_status',
            'Payroll periods grouped by status',
            "SELECT status AS k, COUNT(*) AS cnt FROM payroll_periods GROUP BY status",
            'status',
            ['Draft', 'Processed', 'Paid', 'Cancelled']
        );
        $grouped(
            'hris_payslips_by_status_total',
            'Payslips grouped by status',
            "SELECT status AS k, COUNT(*) AS cnt FROM payslips GROUP BY status",
            'status',
            ['Draft', 'Finalized', 'Paid']
        );

        // Latest payroll period (aggregates only, no per-employee data)
        $latest = $q("SELECT id, period_name, status FROM payroll_periods ORDER BY end_date DESC, id DESC LIMIT 1");
        if ($latest) {
            $p = $latest[0];
            $reg->gauge('hris_payroll_latest_period_info', 'Latest payroll period (always 1, read labels)', 1, [
                'period' => (string)$p['period_name'],
                'status' => (string)$p['status'],
            ]);
            $stmt = $pdo->prepare("
                SELECT COUNT(*) AS n,
                       COALESCE(SUM(gross_pay), 0)         AS gross,
                       COALESCE(SUM(total_deductions), 0)  AS ded,
                       COALESCE(SUM(net_pay), 0)           AS net
                FROM payslips WHERE payroll_period_id = ?
            ");
            $stmt->execute([(int)$p['id']]);
            $a = $stmt->fetch(PDO::FETCH_ASSOC);
            $reg->gauge('hris_payroll_latest_payslips', 'Payslips in the latest payroll period', (int)$a['n']);
            $reg->gauge('hris_payroll_latest_gross_pay', 'Gross pay total, latest payroll period', (float)$a['gross']);
            $reg->gauge('hris_payroll_latest_deductions', 'Total deductions, latest payroll period', (float)$a['ded']);
            $reg->gauge('hris_payroll_latest_net_pay', 'Net pay total, latest payroll period', (float)$a['net']);
        }
    });

    // ----- 8. Recruitment, onboarding, promotions ---------------------------
    $collect('recruitment', function () use ($reg, $one, $grouped): void {
        $grouped(
            'hris_job_vacancies_by_status',
            'Job vacancies grouped by status',
            "SELECT status AS k, COUNT(*) AS cnt FROM job_vacancies GROUP BY status",
            'status',
            ['Open', 'Closed']
        );
        $grouped(
            'hris_job_applicants_by_stage',
            'Job applicants grouped by hiring stage',
            "SELECT stage AS k, COUNT(*) AS cnt FROM job_applicants GROUP BY stage",
            'stage',
            [],
            false
        );
        $reg->gauge(
            'hris_job_applicants_created_7d',
            'New applicants in the last 7 days',
            (int)$one("SELECT COUNT(*) FROM job_applicants WHERE created_at >= NOW() - INTERVAL 7 DAY")
        );
    });

    $collect('onboarding', function () use ($grouped): void {
        $grouped(
            'hris_onboarding_by_status',
            'Employee onboarding records grouped by status',
            "SELECT status AS k, COUNT(*) AS cnt FROM employee_onboarding GROUP BY status",
            'status',
            [],
            false
        );
    });

    $collect('promotions', function () use ($grouped): void {
        $grouped(
            'hris_promotion_requests_by_status',
            'Promotion requests grouped by workflow status',
            "SELECT status AS k, COUNT(*) AS cnt FROM promotion_requests GROUP BY status",
            'status',
            [],
            false
        );
    });

    // ----- 9. Backups (separate hris_backup_metadata database) --------------
    $collect('backups', function () use ($reg, $q, $one, $grouped): void {
        $meta = 'hris_backup_metadata';

        $reg->gauge(
            'hris_backup_last_success_timestamp_seconds',
            'Unix time of the last successful backup (0 = never)',
            (int)$one("SELECT COALESCE(UNIX_TIMESTAMP(MAX(completed_at)), 0)
                       FROM {$meta}.backup_activity_logs
                       WHERE operation_type = 'backup' AND status = 'success'")
        );
        $reg->gauge(
            'hris_backup_failed_24h',
            'Backup operations that failed in the last 24 hours',
            (int)$one("SELECT COUNT(*) FROM {$meta}.backup_activity_logs
                       WHERE operation_type = 'backup' AND status = 'failed'
                         AND started_at >= NOW() - INTERVAL 24 HOUR")
        );
        $reg->gauge(
            'hris_backup_running',
            'Backup operations currently running',
            (int)$one("SELECT COUNT(*) FROM {$meta}.backup_activity_logs
                       WHERE operation_type = 'backup' AND status = 'running'")
        );
        $reg->gauge(
            'hris_backup_running_stuck',
            'Backup operations still "running" after more than 2 hours (probably hung)',
            (int)$one("SELECT COUNT(*) FROM {$meta}.backup_activity_logs
                       WHERE operation_type = 'backup' AND status = 'running'
                         AND started_at < NOW() - INTERVAL 2 HOUR")
        );

        $rows = $q("SELECT backup_type, status, COUNT(*) AS cnt FROM {$meta}.backup_activity_logs
                    WHERE operation_type = 'backup' AND started_at >= NOW() - INTERVAL 7 DAY
                    GROUP BY backup_type, status");
        foreach ($rows as $r) {
            $reg->gauge('hris_backup_operations_7d', 'Backup operations in the last 7 days', (int)$r['cnt'], [
                'type'   => (string)$r['backup_type'],
                'status' => (string)$r['status'],
            ]);
        }

        $size = $one("SELECT file_size_bytes FROM {$meta}.automatic_backup_logs
                      WHERE status = 'success' ORDER BY completed_at DESC LIMIT 1");
        if ($size !== false && $size !== null) {
            $reg->gauge('hris_backup_last_size_bytes', 'Size of the most recent successful automatic backup', (float)$size);
        }

        $enabled = $one("SELECT enabled FROM {$meta}.backup_settings WHERE id = 1");
        if ($enabled !== false && $enabled !== null) {
            $reg->gauge('hris_backup_schedule_enabled', 'Automatic backups switched on in Backup Management (1/0)', (int)$enabled);
        }
    });
}

// ----- 10. Cron scheduler heartbeat (no DB needed) ---------------------------
// cron/scheduler.php writes a small JSON file to a Docker volume that this
// container mounts read-only.
(static function () use ($reg): void {
    $file = getenv('HRIS_CRON_HEARTBEAT') ?: '/cron_state/heartbeat';
    if (!is_file($file)) {
        $reg->gauge('hris_cron_heartbeat_present', 'Does the scheduler heartbeat file exist (1/0)', 0);
        return;
    }
    $reg->gauge('hris_cron_heartbeat_present', 'Does the scheduler heartbeat file exist (1/0)', 1);
    $mtime = (int)@filemtime($file);
    $reg->gauge('hris_cron_last_heartbeat_timestamp_seconds', 'Unix time the scheduler last touched its heartbeat', $mtime);

    $json = json_decode((string)@file_get_contents($file), true);
    if (is_array($json)) {
        if (isset($json['exit_code'])) {
            $reg->gauge('hris_cron_last_exit_code', 'Exit code of the last scheduled job run (0 = success)', (int)$json['exit_code']);
        }
        if (isset($json['interval_seconds'])) {
            $reg->gauge('hris_cron_interval_seconds', 'Configured seconds between scheduler runs', (int)$json['interval_seconds']);
        }
        if (isset($json['run'])) {
            $reg->gauge('hris_cron_run_number', 'Run counter since the scheduler container started', (int)$json['run']);
        }
    }
})();

// ----- Final: self-monitoring -------------------------------------------------
$reg->gauge('hris_scrape_duration_seconds', 'Time taken to collect all HRIS metrics (seconds)', round(microtime(true) - $scrapeStart, 6));
$reg->gauge('hris_scrape_errors', 'Number of errors encountered during this metrics scrape', $scrapeErrors);

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; version=0.0.4; charset=utf-8');
    header('Cache-Control: no-cache, no-store');
}
echo $reg->render();
