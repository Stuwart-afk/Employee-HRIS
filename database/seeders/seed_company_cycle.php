<?php

/**
 * HRIS COMPANY CYCLE SEEDER  (3 years: 2023-12-01 -> 2026-11-28)
 *
 * Builds one believable company story:
 *   Year 1 (Dec 2023 - Nov 2024)  startup, small team, first regularizations, a few resignations
 *   Year 2 (Dec 2024 - Nov 2025)  growth, hiring waves, new Customer Support department, 1st promotion cycle
 *   Year 3 (Dec 2025 - Nov 2026)  mature, steady turnover, 2nd promotion cycle, settlements
 *
 * Run (CLI only):
 *   php database/seed_company_cycle.php                 # 40 -> 120 employees
 *   php database/seed_company_cycle.php --reset         # wipe ONLY what this seeder created, then rebuild
 *   php database/seed_company_cycle.php --employees=300 # bigger company (final active headcount)
 *
 * Rules:
 *   - Same data on every run (fixed random seed).
 *   - Safe to run twice: a marker table stops a second run. Use --reset to rebuild.
 *   - Refuses to run on a database whose name looks like production.
 *   - Refuses to run on a database that already holds employees from another seeder.
 *   - Demo logins kept: hr / hr123 and admin / admin123.
 *     Every other account uses the password  Welcome123!
 *
 * Payslips are computed with the same formulas the UI uses
 * (hr/payroll.php -> GeneratePayslipHandler -> Domain\Payroll\Payslip::compute),
 * using the deduction rates that were in force at the time.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

ini_set('memory_limit', '768M');
date_default_timezone_set('Asia/Manila');

$options = getopt('', ['reset', 'employees:', 'help']);

if (isset($options['help'])) {
    echo "Usage: php database/seed_company_cycle.php [--reset] [--employees=120]\n";
    exit(0);
}

$finalHeadcount = isset($options['employees']) ? max(30, (int)$options['employees']) : 120;
$doReset = isset($options['reset']);

$host   = getenv('DB_HOST') ?: 'localhost';
$port   = getenv('DB_PORT') ?: '3306';
$dbname = getenv('DB_NAME') ?: 'hris';
$user   = getenv('DB_USER') ?: 'root';
$pass   = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4",
    $user,
    $pass,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);
$pdo->exec("SET time_zone = '+08:00'");

$seeder = new CompanyCycleSeeder($pdo, $finalHeadcount);
$seeder->run($doReset);

final class CompanyCycleSeeder
{
    private const SEED = 20231201;
    private const START = '2023-12-01';
    private const END = '2026-11-28';          // "today" for the demo data
    private const EMAIL_DOMAIN = 'hris-cycle.test';
    private const MARK = '[cycle-seed]';

    private const DEPTS = [
        'HRD' => ['Human Resources', 'Recruitment, employee relations and leave administration'],
        'IT'  => ['Information Technology', 'Software development, systems and technical support'],
        'FIN' => ['Finance', 'Accounting, payroll and budgeting'],
        'OPS' => ['Operations', 'Daily operations, logistics and process delivery'],
        'SAL' => ['Sales and Marketing', 'Client acquisition, accounts and marketing'],
        'CSD' => ['Customer Support', 'Customer service and support desk'],
    ];

    // code => [title, description, dept, min, max, weight, is_manager_position]
    private const POSITIONS = [
        'HRO' => ['HR Officer', 'Handles employee records and HR operations', 'HRD', 24000, 32000, 5, false],
        'REC' => ['Recruitment Specialist', 'Sources and onboards new hires', 'HRD', 24000, 30000, 3, false],
        'HRM' => ['HR Manager', 'Leads the HR department', 'HRD', 65000, 80000, 0, true],
        'DEV' => ['Software Developer', 'Builds and maintains internal applications', 'IT', 38000, 65000, 10, false],
        'ITS' => ['IT Support Specialist', 'Provides technical support', 'IT', 24000, 32000, 6, false],
        'SYS' => ['System Administrator', 'Manages infrastructure and security', 'IT', 38000, 55000, 3, false],
        'QAE' => ['QA Engineer', 'Tests and verifies software quality', 'IT', 30000, 42000, 4, false],
        'ITM' => ['IT Manager', 'Leads the IT department', 'IT', 80000, 100000, 0, true],
        'ACC' => ['Accountant', 'Handles accounting and reporting', 'FIN', 28000, 40000, 6, false],
        'PAY' => ['Payroll Specialist', 'Processes payroll and remittances', 'FIN', 28000, 38000, 3, false],
        'FNM' => ['Finance Manager', 'Leads the Finance department', 'FIN', 75000, 95000, 0, true],
        'OPA' => ['Operations Associate', 'Runs daily operations tasks', 'OPS', 18000, 24000, 9, false],
        'LOG' => ['Logistics Coordinator', 'Coordinates deliveries and inventory', 'OPS', 20000, 28000, 4, false],
        'OPM' => ['Operations Manager', 'Leads the Operations department', 'OPS', 70000, 90000, 0, true],
        'SLE' => ['Sales Executive', 'Manages client accounts and deals', 'SAL', 22000, 35000, 6, false],
        'MKS' => ['Marketing Specialist', 'Runs campaigns and content', 'SAL', 26000, 36000, 3, false],
        'SLM' => ['Sales Manager', 'Leads Sales and Marketing', 'SAL', 70000, 90000, 0, true],
        'CSA' => ['Customer Support Agent', 'Handles customer tickets and calls', 'CSD', 18000, 24000, 9, false],
        'CSS' => ['Customer Support Specialist', 'Handles escalated support cases', 'CSD', 22000, 30000, 2, false],
        'CSM' => ['Customer Support Manager', 'Leads the Customer Support department', 'CSD', 65000, 85000, 0, true],
    ];

    private const FEMALE = ['Maria', 'Angela', 'Sophia', 'Isabella', 'Camille', 'Patricia', 'Nicole', 'Andrea', 'Christine',
        'Michelle', 'Jasmine', 'Kristine', 'Bianca', 'Diana', 'Faith', 'Hannah', 'Julia', 'Lara', 'Nina', 'Carla',
        'Denise', 'Erika', 'Frances', 'Grace', 'Irene', 'Joanna', 'Katrina', 'Lorraine', 'Monica', 'Natalie',
        'Patrice', 'Rhea', 'Samantha', 'Trisha', 'Vanessa', 'Wendy', 'Yvonne', 'Zia', 'Alyssa', 'Bea', 'Chloe',
        'Danica', 'Ellaine', 'Fiona', 'Gwen', 'Heidi', 'Ivy', 'Jessa', 'Karen', 'Liza'];
    private const MALE = ['Brandon', 'Kaiser', 'Donald', 'Joshua', 'Kevin', 'Daniel', 'Patrick', 'Nathan', 'Mark', 'Ryan',
        'Michael', 'Jerome', 'Adrian', 'Carlos', 'Ethan', 'Gabriel', 'Isaac', 'Miguel', 'Oliver', 'Lance',
        'Aaron', 'Benedict', 'Christian', 'Dennis', 'Emmanuel', 'Francis', 'Gerald', 'Harvey', 'Ivan', 'Jules',
        'Kenneth', 'Leo', 'Marvin', 'Noel', 'Oscar', 'Paolo', 'Raymond', 'Stephen', 'Tristan', 'Victor',
        'Wilson', 'Xavier', 'Yuri', 'Zandro', 'Allan', 'Bryan', 'Cedric', 'Dominic', 'Erwin', 'Felix'];
    private const LAST = ['Reyes', 'Santos', 'Cruz', 'Garcia', 'Mendoza', 'Torres', 'Flores', 'Villanueva', 'Ramos', 'Aquino',
        'Castillo', 'Navarro', 'Bautista', 'Dela Cruz', 'Perez', 'Dizon', 'Lopez', 'Castro', 'Gonzales', 'Fernandez',
        'Rivera', 'Del Rosario', 'Domingo', 'Gutierrez', 'Salazar', 'Valdez', 'Aguilar', 'Soriano', 'Pascual', 'Tolentino',
        'Manalo', 'Mercado', 'Francisco', 'Hernandez', 'Lim', 'Tan', 'Uy', 'Go', 'Sy', 'Ong',
        'Abella', 'Alcantara', 'Briones', 'Cabrera', 'Dumalagan', 'Estrada', 'Fuentes', 'Galang', 'Ilagan', 'Jimenez',
        'Labrador', 'Macaraeg', 'Natividad', 'Ocampo', 'Padilla', 'Quizon', 'Rosales', 'Sarmiento', 'Tabora', 'Ubaldo',
        'Velasco', 'Yap', 'Zamora', 'Alvarez', 'Bernardo', 'Cortez', 'Dacanay', 'Enriquez', 'Ferrer', 'Guevarra'];
    private const CITIES = ['Cebu City', 'Mandaue City', 'Lapu-Lapu City', 'Talisay City', 'Consolacion, Cebu', 'Minglanilla, Cebu', 'Liloan, Cebu', 'Naga City, Cebu'];

    private PDO $db;
    private int $final;
    private array $counts = [];

    private array $deptIds = [];
    private array $posIds = [];
    private array $leaveTypeIds = [];
    private array $planIds = [];
    private int $shiftId = 0;
    private int $adminUserId = 0;
    private int $hrUserId = 0;
    private string $hrName = 'HR Department';

    private array $emps = [];
    private array $deptManager = [];       // dept => emp index
    private array $deptTLs = [];           // dept => [emp index]
    private array $usedNames = [];
    private array $usedUsernames = [];
    private array $usedEmails = [];
    private array $promoRequests = [];     // built in planPromotions()

    private array $holidays = [];
    private array $holOff = [];            // date => true (no work)
    private array $holRegular = [];        // date => true (paid regular holiday)
    private array $holSnw = [];            // date => true (special non-working, no work no pay)
    private array $dowCache = [];

    private array $leaveOcc = [];          // idx => [date => true] approved leave days
    private array $leaveUsed = [];         // idx => year => typeName => days
    private array $leaveAlloc = [];        // idx => year => typeName => days
    private array $agg = [];               // idx => periodKey => [days, lateMin, lateDays, otMin]
    private array $audit = [];

    public function __construct(PDO $db, int $finalHeadcount)
    {
        $this->db = $db;
        $this->final = $finalHeadcount;
    }

    // ───────────────────────────── entry point ─────────────────────────────

    public function run(bool $reset): void
    {
        $t0 = microtime(true);
        $this->assertDevelopmentDatabase();
        $this->ensureMetaTable();
        $this->guardState($reset);

        mt_srand(self::SEED);

        $this->db->beginTransaction();
        try {
        $this->phase('1/9 Foundation (departments, positions, leave types, shifts, holidays)');
        $this->seedFoundation();

        $this->phase('2/9 People timeline (hiring, separations, promotions plan)');
        $this->buildPlan();
        $this->planPromotions();
        $this->buildSalaryTimelines();

        $this->phase('3/9 Employees, user accounts, schedules, salaries, benefits');
        $this->seedPeople();

        $this->phase('4/9 Recruitment (vacancies, applicants, onboarding)');
        $this->seedRecruitment();

        $this->phase('5/9 Leave balances, requests and logs');
        $this->seedLeave();

        $this->phase('6/9 Attendance (both tables), overtime requests, corrections');
        $this->seedAttendance();

        $this->phase('7/9 Promotions');
        $this->seedPromotions();

        $this->phase('8/9 Payroll periods, payslips, 13th month, separations');
        $this->seedPayroll();
        $this->seedSeparations();

        $this->phase('9/9 Audit logs and final state');
        $this->seedAuditLogs();
        $this->finalizeState();

        $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            echo "\nSeeding failed and was rolled back. No partial data was kept.\n";
            throw $e;
        }

        $this->setMeta('completed_at', date('Y-m-d H:i:s'));
        if ($this->adminUserId > 0 && $this->getMeta('admin_user_id') === null) {
            // admin existed before this run: nothing to remember
        }
        $this->printSummary(microtime(true) - $t0);
    }

    // ───────────────────────────── guards / meta ─────────────────────────────

    private function assertDevelopmentDatabase(): void
    {
        $name = (string)$this->db->query('SELECT DATABASE()')->fetchColumn();
        if ($name === '' || preg_match('/prod|production|live/i', $name)) {
            throw new RuntimeException("Refusing to seed database '{$name}'. Use a development database.");
        }
        $env = strtolower((string)(getenv('APP_ENV') ?: ''));
        if ($env === 'production' || $env === 'prod') {
            throw new RuntimeException('APP_ENV is production. Refusing to seed.');
        }
    }

    private function ensureMetaTable(): void
    {
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS hris_company_cycle_meta (
                k VARCHAR(64) NOT NULL PRIMARY KEY,
                v VARCHAR(255) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private function getMeta(string $k): ?string
    {
        $st = $this->db->prepare('SELECT v FROM hris_company_cycle_meta WHERE k = ?');
        $st->execute([$k]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string)$v;
    }

    private function setMeta(string $k, string $v): void
    {
        $st = $this->db->prepare('INSERT INTO hris_company_cycle_meta (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
        $st->execute([$k, $v]);
    }

    private function guardState(bool $reset): void
    {
        $done = $this->getMeta('completed_at');
        $ours = (int)$this->scalar("SELECT COUNT(*) FROM employees WHERE email LIKE '%@" . self::EMAIL_DOMAIN . "'");
        $all  = (int)$this->scalar('SELECT COUNT(*) FROM employees');

        if ($reset) {
            echo "Reset requested: removing data created by this seeder...\n";
            $this->resetOwnData();
            return;
        }
        if ($done !== null) {
            echo "Company cycle data already seeded on {$done}. Nothing to do.\n";
            echo "Use --reset to wipe it and rebuild.\n";
            exit(0);
        }
        if ($ours > 0) {
            throw new RuntimeException('A previous run stopped half way. Run again with --reset.');
        }
        if ($all > 0) {
            throw new RuntimeException(
                "The employees table already has {$all} row(s) from another seeder. "
                . 'Use an empty database (for Docker: docker compose down -v, then up), then run this seeder.'
            );
        }
    }

    private function resetOwnData(): void
    {
        $sub = "(SELECT id FROM employees WHERE email LIKE '%@" . self::EMAIL_DOMAIN . "')";
        $steps = [
            "DELETE FROM attendance WHERE employee_id IN {$sub}",
            "DELETE FROM attendance_records WHERE employee_id IN {$sub}",
            "DELETE FROM attendance_corrections WHERE employee_id IN {$sub}",
            "DELETE FROM leave_request_logs WHERE employee_id IN {$sub}",
            "DELETE FROM employee_work_schedules WHERE employee_id IN {$sub}",
            "DELETE FROM employee_schedule_history WHERE employee_id IN {$sub}",
            "DELETE FROM employee_onboarding_documents WHERE onboarding_id IN (SELECT id FROM employee_onboarding WHERE email LIKE '%@" . self::EMAIL_DOMAIN . "')",
            "DELETE FROM employee_onboarding WHERE email LIKE '%@" . self::EMAIL_DOMAIN . "'",
            "DELETE FROM job_applicants WHERE email LIKE '%@" . self::EMAIL_DOMAIN . "' OR email LIKE '%@applicant.test'",
            "DELETE FROM job_vacancies WHERE description LIKE '" . self::MARK . "%'",
            "DELETE FROM promotion_logs WHERE employee_id IN {$sub}",
            "DELETE FROM promotion_requests WHERE employee_id IN {$sub}",
            "DELETE FROM payslips WHERE employee_id IN {$sub}",
            "DELETE FROM users WHERE employee_id IN {$sub}",
            "DELETE FROM employees WHERE email LIKE '%@" . self::EMAIL_DOMAIN . "'",
            "DELETE FROM audit_logs WHERE JSON_UNQUOTE(JSON_EXTRACT(details, '$.seed')) = 'company_cycle'",
            "DELETE FROM holidays WHERE description LIKE '" . self::MARK . "%'",
            "DELETE FROM payroll_periods WHERE start_date >= '2023-12-01' AND id NOT IN (SELECT DISTINCT payroll_period_id FROM payslips)",
        ];
        foreach ($steps as $sql) {
            $this->db->exec($sql);
        }
        $admin = $this->getMeta('admin_user_id');
        if ($admin !== null) {
            $st = $this->db->prepare('DELETE FROM users WHERE id = ? AND employee_id IS NULL');
            $st->execute([(int)$admin]);
        }
        $this->db->exec('DELETE FROM hris_company_cycle_meta');
    }

    // ───────────────────────────── tiny helpers ─────────────────────────────

    private function phase(string $label): void
    {
        echo "[" . date('H:i:s') . "] {$label}\n";
    }

    private function scalar(string $sql)
    {
        return $this->db->query($sql)->fetchColumn();
    }

    private function rnd(int $a, int $b): int
    {
        return mt_rand($a, $b);
    }

    private function rf(float $a, float $b): float
    {
        return $a + (mt_rand() / mt_getrandmax()) * ($b - $a);
    }

    private function chance(float $p): bool
    {
        return (mt_rand() / mt_getrandmax()) < $p;
    }

    private function pick(array $list)
    {
        return $list[mt_rand(0, count($list) - 1)];
    }

    private function shuffled(array $list): array
    {
        $list = array_values($list);
        for ($i = count($list) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            $tmp = $list[$i];
            $list[$i] = $list[$j];
            $list[$j] = $tmp;
        }
        return $list;
    }

    private function weighted(array $weights)
    {
        $sum = (int)array_sum($weights);
        $r = mt_rand(1, max(1, $sum));
        foreach ($weights as $key => $w) {
            $r -= $w;
            if ($r <= 0) {
                return $key;
            }
        }
        return array_key_first($weights);
    }

    private function addDays(string $d, int $n): string
    {
        return date('Y-m-d', strtotime($d . ' 12:00:00') + $n * 86400);
    }

    private function dow(string $d): int
    {
        if (!isset($this->dowCache[$d])) {
            $this->dowCache[$d] = (int)date('N', strtotime($d . ' 12:00:00'));
        }
        return $this->dowCache[$d];
    }

    private function daysBetween(string $a, string $b): int
    {
        return (int)round((strtotime($b . ' 12:00:00') - strtotime($a . ' 12:00:00')) / 86400);
    }

    private function isWorkday(string $d): bool
    {
        return $this->dow($d) <= 5 && !isset($this->holOff[$d]);
    }

    private function nextWeekday(string $d): string
    {
        while ($this->dow($d) > 5) {
            $d = $this->addDays($d, 1);
        }
        return $d;
    }

    private function randDate(string $a, string $b): string
    {
        $n = $this->daysBetween($a, $b);
        return $this->addDays($a, mt_rand(0, max(0, $n)));
    }

    private function fullName(array $e): string
    {
        return $e['first'] . ' ' . $e['last'];
    }

    private function now(): string
    {
        return self::END . ' 17:30:00';
    }

    private function insertRow(string $table, array $data): int
    {
        $cols = '`' . implode('`,`', array_keys($data)) . '`';
        $ph = implode(',', array_fill(0, count($data), '?'));
        $this->db->prepare("INSERT INTO `{$table}` ({$cols}) VALUES ({$ph})")->execute(array_values($data));
        $this->counts[$table] = ($this->counts[$table] ?? 0) + 1;
        return (int)$this->db->lastInsertId();
    }

    private function bulk(string $table, array $columns, array $rows, int $batch = 300): void
    {
        if (!$rows) {
            return;
        }
        $colSql = '`' . implode('`,`', $columns) . '`';
        $one = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';
        foreach (array_chunk($rows, $batch) as $chunk) {
            $sql = "INSERT INTO `{$table}` ({$colSql}) VALUES " . implode(',', array_fill(0, count($chunk), $one));
            $params = [];
            foreach ($chunk as $row) {
                foreach ($row as $v) {
                    $params[] = $v;
                }
            }
            $this->db->prepare($sql)->execute($params);
        }
        $this->counts[$table] = ($this->counts[$table] ?? 0) + count($rows);
    }

    private function idByColumn(string $table, string $col, string $val): ?int
    {
        $st = $this->db->prepare("SELECT id FROM `{$table}` WHERE `{$col}` = ? LIMIT 1");
        $st->execute([$val]);
        $id = $st->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    private function audit(string $ts, ?int $actor, string $action, string $entity, ?int $entityId, string $msg): void
    {
        $this->audit[] = [$ts, $actor, $action, $entity, $entityId, $msg];
    }

    // ───────────────────────────── phase 1: foundation ─────────────────────────────

    private function seedFoundation(): void
    {
        foreach (self::DEPTS as $code => [$name, $desc]) {
            $id = $this->idByColumn('departments', 'code', $code);
            if ($id === null) {
                $created = $code === 'CSD' ? '2025-01-02 09:00:00' : '2018-01-02 09:00:00';
                $id = $this->insertRow('departments', [
                    'code' => $code, 'name' => $name, 'description' => $desc,
                    'status' => 'Active', 'created_at' => $created,
                ]);
            }
            $this->deptIds[$code] = $id;
        }

        foreach (self::POSITIONS as $code => $p) {
            $id = $this->idByColumn('positions', 'code', $code);
            if ($id === null) {
                $id = $this->insertRow('positions', [
                    'code' => $code, 'title' => $p[0], 'description' => $p[1], 'status' => 'Active',
                ]);
            }
            $this->posIds[$code] = $id;
        }

        $leaveTypes = [
            ['Annual Leave', 'Paid time off for vacation, rest, and personal recreation', 12],
            ['Sick Leave', 'Paid leave for illness, medical appointments, and health recovery', 6],
            ['Personal Leave', 'Leave for urgent personal matters or emergencies', 3],
            ['Maternity Leave', 'Paid leave for female employees during childbirth and postpartum recovery', 105],
            ['Paternity Leave', 'Paid leave for married male employees upon child delivery', 7],
            ['Bereavement Leave', 'Leave taken upon the death of an immediate family member', 3],
            ['Emergency Leave', 'Leave for unforeseen emergencies, calamities, or disasters', 3],
        ];
        foreach ($leaveTypes as [$name, $desc, $days]) {
            $id = $this->idByColumn('leave_types', 'leave_name', $name);
            if ($id === null) {
                $id = $this->insertRow('leave_types', [
                    'leave_name' => $name, 'description' => $desc, 'default_days' => $days, 'status' => 'Active',
                ]);
            }
            $this->leaveTypeIds[$name] = $id;
        }

        $plans = [
            ['Rice Subsidy (De Minimis)', 'Allowance', 2000, 0],
            ['Transportation Allowance', 'Allowance', 1500, 0],
            ['Meal Allowance', 'Allowance', 1500, 0],
            ['HMO Medical Coverage', 'Health', 2500, 6],
            ['Senior / Loyalty Gratuity Top-Up', 'Retirement', 5000, 60],
        ];
        foreach ($plans as [$name, $cat, $amt, $tenure]) {
            $id = $this->idByColumn('benefit_plans', 'name', $name);
            if ($id === null) {
                $id = $this->insertRow('benefit_plans', [
                    'name' => $name, 'category' => $cat, 'default_amount' => $amt,
                    'is_taxable' => 0, 'min_tenure_months' => $tenure, 'is_active' => 1,
                ]);
            }
            $this->planIds[$name] = $id;
        }

        foreach ([['SSS', 'Percentage', 4.5, 'Basic'], ['PhilHealth', 'Percentage', 2.25, 'Basic'],
                  ['Pag-IBIG', 'Fixed', 100, 'Basic'], ['Withholding Tax', 'Percentage', 0, 'Gross']] as [$n, $t, $r, $a]) {
            if ($this->idByColumn('deduction_rates', 'name', $n) === null) {
                $this->insertRow('deduction_rates', ['name' => $n, 'type' => $t, 'rate' => $r, 'applies_to' => $a, 'is_active' => 1]);
            }
        }

        $shift = $this->db->query("SELECT id FROM work_shifts WHERE is_default = 1 ORDER BY id LIMIT 1")->fetchColumn();
        if ($shift === false) {
            $shift = $this->insertRow('work_shifts', [
                'name' => 'Regular Day Shift', 'shift_name' => 'Regular Day Shift', 'shift_code' => 'SCH-DAY',
                'work_days_label' => 'Monday - Friday', 'working_days' => 'Mon,Tue,Wed,Thu,Fri', 'rest_days' => 'Sat,Sun',
                'start_time' => '08:00:00', 'end_time' => '17:00:00', 'break_time_label' => '12:00 PM - 01:00 PM',
                'break_minutes' => 60, 'grace_minutes' => 15, 'overtime_after_minutes' => 0, 'overtime_multiplier' => 1.25,
                'effective_date' => self::START, 'status' => 'Active', 'is_active' => 1,
                'standard_hours' => 8, 'break_hours' => 1, 'ot_grace_minutes' => 15, 'is_default' => 1,
            ]);
        }
        $this->shiftId = (int)$shift;

        $this->buildHolidays();
        $rows = [];
        foreach ($this->holidays as $h) {
            $st = $this->db->prepare('SELECT id FROM holidays WHERE holiday_date = ? AND holiday_name = ? LIMIT 1');
            $st->execute([$h[1], $h[0]]);
            if ($st->fetchColumn() === false) {
                $rows[] = [$h[0], $h[1], $h[2], self::MARK . ' ' . $h[5], $h[3], $h[4], 'Active'];
            }
        }
        $this->bulk('holidays', ['holiday_name', 'holiday_date', 'holiday_type', 'description', 'coverage', 'region', 'status'], $rows);
    }

    private function buildHolidays(): void
    {
        $list = [];
        $add = function (string $name, string $date, string $type, string $note = '', string $coverage = 'Nationwide', ?string $region = null) use (&$list) {
            if ($date >= '2023-12-01' && $date <= '2026-11-30') {
                $list[] = [$name, $date, $type, $coverage, $region, $note !== '' ? $note : $name];
            }
        };
        $R = 'Regular Holiday';
        $S = 'Special Non-Working';
        $holyWeek = [2024 => '03-28', 2025 => '04-17', 2026 => '04-02'];
        $fitr = [2024 => '04-10', 2025 => '03-31', 2026 => '03-20'];
        $adha = [2024 => '06-17', 2025 => '06-06', 2026 => '05-27'];
        $cny  = [2024 => '02-10', 2025 => '01-29', 2026 => '02-17'];

        for ($y = 2023; $y <= 2026; $y++) {
            $add("New Year's Day", "$y-01-01", $R);
            $add('Araw ng Kagitingan', "$y-04-09", $R);
            $add('Labor Day', "$y-05-01", $R);
            $add('Independence Day', "$y-06-12", $R);
            $add('Bonifacio Day', "$y-11-30", $R);
            $add('Christmas Day', "$y-12-25", $R);
            $add('Rizal Day', "$y-12-30", $R);

            $d = "$y-08-31";
            while ($this->dow($d) !== 1) {
                $d = $this->addDays($d, -1);
            }
            $add('National Heroes Day', $d, $R);

            $add('Ninoy Aquino Day', "$y-08-21", $S);
            $add("All Saints' Day", "$y-11-01", $S);
            $add('Feast of the Immaculate Conception', "$y-12-08", $S);
            $add('New Year\'s Eve', "$y-12-31", $S);
            if ($y >= 2024) {
                $add('Christmas Eve', "$y-12-24", $S);
                $add('EDSA People Power Anniversary', "$y-02-25", 'Special Working');
                $add('Cebu City Charter Day', "$y-02-24", $S, 'Cebu City Charter Day', 'Regional', 'Cebu City');
            }
            if (isset($holyWeek[$y])) {
                $thu = "$y-" . $holyWeek[$y];
                $add('Maundy Thursday', $thu, $R);
                $add('Good Friday', $this->addDays($thu, 1), $R);
                $add('Black Saturday', $this->addDays($thu, 2), $S);
                $add("Eid'l Fitr", "$y-" . $fitr[$y], $R, "Eid'l Fitr (date follows the national proclamation)");
                $add("Eid'l Adha", "$y-" . $adha[$y], $R, "Eid'l Adha (date follows the national proclamation)");
                $add('Chinese New Year', "$y-" . $cny[$y], $S);
            }
        }
        $add('Additional special non-working day', '2024-11-02', $S);
        $add('Additional special non-working day', '2025-10-31', $S);

        usort($list, fn($a, $b) => strcmp($a[1], $b[1]));
        $this->holidays = $list;
        foreach ($list as $h) {
            if ($h[2] === 'Special Working') {
                continue;
            }
            $this->holOff[$h[1]] = true;
            if ($h[2] === 'Regular Holiday') {
                $this->holRegular[$h[1]] = true;
            } else {
                $this->holSnw[$h[1]] = true;
            }
        }
    }

    // ───────────────────────────── phase 2: the people plan ─────────────────────────────

    private function apportion(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        $out = [];
        $rema = [];
        $used = 0;
        foreach ($weights as $k => $w) {
            $exact = $total * $w / $sum;
            $out[$k] = (int)floor($exact);
            $rema[$k] = $exact - $out[$k];
            $used += $out[$k];
        }
        arsort($rema);
        foreach (array_keys($rema) as $k) {
            if ($used >= $total) {
                break;
            }
            $out[$k]++;
            $used++;
        }
        return $out;
    }

    private function positionsFor(string $dept, bool $manager): array
    {
        $out = [];
        foreach (self::POSITIONS as $code => $p) {
            if ($p[2] === $dept && $p[6] === $manager) {
                $out[$code] = $p[5];
            }
        }
        return $out;
    }

    private function managerPosition(string $dept): string
    {
        foreach (self::POSITIONS as $code => $p) {
            if ($p[2] === $dept && $p[6]) {
                return $code;
            }
        }
        return 'HRM';
    }

    private function makePerson(string $dept, string $posCode, string $rank, string $hire): array
    {
        $gender = $this->chance(0.5) ? 'Female' : 'Male';
        $first = '';
        $last = '';
        for ($try = 0; $try < 40; $try++) {
            $first = $this->pick($gender === 'Female' ? self::FEMALE : self::MALE);
            $last = $this->pick(self::LAST);
            if (!isset($this->usedNames[$first . '|' . $last])) {
                break;
            }
        }
        $this->usedNames[$first . '|' . $last] = true;

        $slug = strtolower(preg_replace('/[^a-z]/i', '', $first)) . '.' . strtolower(preg_replace('/[^a-z]/i', '', $last));
        $username = $slug;
        $n = 2;
        while (isset($this->usedUsernames[$username])) {
            $username = $slug . $n++;
        }
        $this->usedUsernames[$username] = true;

        $emailLocal = $username;
        $this->usedEmails[$emailLocal] = true;

        $p = self::POSITIONS[$posCode];
        $base = (int)(round($this->rnd($p[3], $p[4]) / 100) * 100);
        $allow = $rank === 'manager' ? 3000 : ($rank === 'team_leader' ? 1500 : 1000);

        $age = $this->rnd(21, 52);
        $dob = sprintf('%04d-%02d-%02d', 2026 - $age, $this->rnd(1, 12), $this->rnd(1, 28));

        return [
            'code' => '', 'first' => $first, 'middle' => $this->pick(self::LAST), 'last' => $last,
            'gender' => $gender, 'dob' => $dob,
            'phone' => '09' . $this->rnd(17, 99) . str_pad((string)$this->rnd(0, 9999999), 7, '0', STR_PAD_LEFT),
            'email' => $emailLocal . '@' . self::EMAIL_DOMAIN,
            'address' => $this->pick(self::CITIES) . ', Philippines',
            'dept' => $dept, 'pos' => $posCode, 'rank' => $rank,
            'hire' => $hire, 'lwd' => null, 'sepType' => null,
            'status' => 'Active', 'username' => $username, 'role' => $dept === 'HRD' ? 'hr' : 'employee',
            'baseSalary' => $base, 'baseAllow' => $allow, 'salaries' => [], 'promos' => [],
            'seq' => count($this->emps),
            'pLate' => $this->chance(0.06) ? $this->rf(0.25, 0.35) : $this->rf(0.02, 0.15),
            'pAbs' => $this->chance(0.04) ? $this->rf(0.04, 0.07) : $this->rf(0.003, 0.022),
            'pOt' => ($dept === 'OPS' || $dept === 'IT' || $dept === 'CSD') ? $this->rf(0.04, 0.14) : $this->rf(0.02, 0.08),
            'id' => 0, 'userId' => 0, 'idx' => -1,
        ];
    }

    private function buildPlan(): void
    {
        $F = $this->final;
        $S = max(10, intdiv($F, 3));
        $G = $F - $S;
        $y1 = $S + (int)round($G * 15 / 80);
        $y2 = $S + (int)round($G * 50 / 80);
        $yStart = [$S, $y1, $y2];
        $yEnd = [$y1, $y2, $F];

        // initial team (employed before the window)
        $initial = $this->apportion($S, ['HRD' => 10, 'IT' => 30, 'FIN' => 15, 'OPS' => 30, 'SAL' => 15]);
        foreach ($initial as $dept => $count) {
            $tlCount = $count >= 6 ? intdiv($count, 6) : 0;
            for ($i = 0; $i < $count; $i++) {
                if ($i === 0) {
                    $e = $this->makePerson($dept, $this->managerPosition($dept), 'manager', $this->nextWeekday($this->randDate('2018-03-01', '2020-12-31')));
                } elseif ($i <= $tlCount) {
                    $e = $this->makePerson($dept, $this->weighted($this->positionsFor($dept, false)), 'team_leader', $this->nextWeekday($this->randDate('2019-01-07', '2021-12-31')));
                } else {
                    $e = $this->makePerson($dept, $this->weighted($this->positionsFor($dept, false)), 'employee', $this->nextWeekday($this->randDate('2020-01-06', '2023-10-31')));
                }
                $this->emps[] = $e;
            }
        }
        $active = array_keys($this->emps);

        // separations per year, placed on months
        $sepTotals = [(int)round($F * 0.033), (int)round($F * 0.067), (int)round($F * 0.10)];
        $sepMonths = [];
        for ($y = 0; $y < 3; $y++) {
            $total = max(1, $sepTotals[$y]);
            for ($k = 0; $k < $total; $k++) {
                if ($y === 2 && $k >= $total - 2) {
                    $m = $k === $total - 2 ? 34 : 35;      // keep two recent separations for the demo
                } elseif ($y === 0) {
                    $m = $this->rnd(2, 11);
                } elseif ($y === 1) {
                    $m = $this->rnd(12, 23);
                } else {
                    $m = $this->rnd(24, 33);
                }
                $sepMonths[$m] = ($sepMonths[$m] ?? 0) + 1;
            }
        }

        $deptWeights = ['HRD' => 8, 'IT' => 30, 'FIN' => 14, 'OPS' => 30, 'SAL' => 18];

        for ($m = 0; $m < 36; $m++) {
            $mStart = date('Y-m-01', strtotime(self::START . ' +' . $m . ' months'));
            $mEnd = date('Y-m-t', strtotime($mStart));
            $capEnd = min($mEnd, self::END);
            $sepCap = min($mEnd, '2026-11-20');

            // separations first
            $nSep = $sepMonths[$m] ?? 0;
            for ($s = 0; $s < $nSep; $s++) {
                $cands = [];
                foreach ($active as $idx) {
                    $e = $this->emps[$idx];
                    if ($e['rank'] === 'employee' && $e['hire'] <= $this->addDays($mStart, -75)) {
                        $cands[] = $idx;
                    }
                }
                if (!$cands) {
                    break;
                }
                $idx = $this->pick($cands);
                $lwd = $this->nextWeekday($this->randDate($this->addDays($mStart, 7), $this->addDays($sepCap, -1)));
                if ($lwd > $sepCap) {
                    $lwd = $this->addDays($lwd, -3);
                    $lwd = $this->nextWeekday($lwd) > $sepCap ? $sepCap : $this->nextWeekday($lwd);
                }
                while ($this->dow($lwd) > 5 || isset($this->holOff[$lwd])) {
                    $lwd = $this->addDays($lwd, -1);
                }
                $r = $this->rnd(1, 100);
                $this->emps[$idx]['lwd'] = $lwd;
                $this->emps[$idx]['sepType'] = $r <= 80 ? 'Resignation' : ($r <= 90 ? 'End of Contract' : 'Termination');
                $this->emps[$idx]['status'] = 'Inactive';
                $active = array_values(array_diff($active, [$idx]));
            }

            // hires to reach the month-end target
            $y = intdiv($m, 12);
            $within = ($m % 12) + 1;
            $target = (int)round($yStart[$y] + ($yEnd[$y] - $yStart[$y]) * $within / 12);
            $hires = max(0, $target - count($active));
            if ($m === 13) {
                $hires = max($hires, 4);
            }

            $mondays = [];
            $d = $mStart;
            while ($d <= $capEnd) {
                if ($this->dow($d) === 1) {
                    $mondays[] = $d;
                }
                $d = $this->addDays($d, 1);
            }
            if (!$mondays) {
                $mondays[] = $this->nextWeekday($mStart);
            }

            for ($h = 0; $h < $hires; $h++) {
                $weights = $deptWeights;
                if ($m >= 13) {
                    $weights['CSD'] = ($m < 25) ? 40 : 20;
                }
                if ($m === 13 && $h === 0) {
                    $dept = 'CSD';
                    $rank = 'manager';
                    $pos = $this->managerPosition('CSD');
                } else {
                    $dept = $this->weighted($weights);
                    $rank = 'employee';
                    $pos = $this->weighted($this->positionsFor($dept, false));
                }
                $mondayPool = array_slice($mondays, 0, 3);
                $hire = $this->pick($mondayPool);
                if ($m === 13 && $h === 0) {
                    $hire = $mondays[0];
                }
                $this->emps[] = $this->makePerson($dept, $pos, $rank, $hire);
                $active[] = count($this->emps) - 1;
            }
        }

        // order by hire date, then assign employee codes
        usort($this->emps, function ($a, $b) {
            return [$a['hire'], $a['seq']] <=> [$b['hire'], $b['seq']];
        });
        $width = max(3, strlen((string)count($this->emps)));
        foreach ($this->emps as $i => $e) {
            $this->emps[$i]['idx'] = $i;
            $this->emps[$i]['code'] = 'EMP-' . str_pad((string)($i + 1), $width, '0', STR_PAD_LEFT);
        }
        foreach ($this->emps as $i => $e) {
            if ($e['rank'] === 'manager') {
                $this->deptManager[$e['dept']] = $i;
            }
        }
    }

    private function planPromotions(): void
    {
        $F = $this->final;
        $cycles = [
            ['eff' => '2025-07-01', 'from' => '2025-05-12', 'to' => '2025-06-13', 'approve' => (int)round($F * 0.05), 'reject' => 2],
            ['eff' => '2026-07-01', 'from' => '2026-05-11', 'to' => '2026-06-12', 'approve' => (int)round($F * 0.08), 'reject' => 3],
        ];
        $reasons = [
            'Consistently exceeds targets and mentors newer teammates.',
            'Takes ownership of difficult tasks and keeps the team on schedule.',
            'Reliable attendance record and strong peer feedback.',
            'Shows initiative in improving team processes.',
            'Ready for more responsibility based on recent performance reviews.',
        ];
        $rejectReasons = [
            'Not yet meeting the required leadership experience.',
            'Needs more time in the current role before promotion.',
            'Team leader headcount for the department is already filled.',
        ];

        foreach ($cycles as $c) {
            $elig = [];
            foreach ($this->emps as $i => $e) {
                if ($e['rank'] === 'employee' && $e['lwd'] === null && !$e['promos']
                    && $e['hire'] <= $this->addDays($c['eff'], -365) && isset($this->deptManager[$e['dept']])) {
                    $elig[] = $i;
                }
            }
            $elig = $this->shuffled($elig);
            $take = min(count($elig), $c['approve'] + $c['reject']);
            for ($k = 0; $k < $take; $k++) {
                $i = $elig[$k];
                $approved = $k < $c['approve'];
                $created = $this->randDate($c['from'], $c['to']);
                $req = [
                    'emp' => $i, 'rank' => 'team_leader', 'created' => $created, 'eff' => $c['eff'],
                    'status' => $approved ? 'approved' : 'rejected',
                    'reason' => $this->pick($reasons),
                    'mgrRemarks' => $approved ? 'Recommended for promotion.' : $this->pick($rejectReasons),
                ];
                $this->promoRequests[] = $req;
                if ($approved) {
                    $this->emps[$i]['promos'][] = ['eff' => $c['eff']];
                    $this->emps[$i]['rank'] = 'team_leader';
                }
            }
        }

        // a few requests still waiting for the manager, so the review page has live items
        $elig = [];
        foreach ($this->emps as $i => $e) {
            if ($e['rank'] === 'employee' && $e['lwd'] === null && $e['hire'] <= '2025-11-01' && isset($this->deptManager[$e['dept']])) {
                $elig[] = $i;
            }
        }
        $elig = $this->shuffled($elig);
        for ($k = 0; $k < min(3, count($elig)); $k++) {
            $this->promoRequests[] = [
                'emp' => $elig[$k], 'rank' => 'team_leader', 'created' => $this->addDays(self::END, -$this->rnd(2, 12)), 'eff' => null,
                'status' => 'pending_manager_review', 'reason' => $this->pick($reasons), 'mgrRemarks' => null,
            ];
        }

        foreach ($this->emps as $i => $e) {
            if ($e['rank'] === 'team_leader') {
                $this->deptTLs[$e['dept']][] = $i;
            }
        }
    }

    private function buildSalaryTimelines(): void
    {
        foreach ($this->emps as $i => $e) {
            $events = [];
            foreach ([2024, 2025, 2026] as $y) {
                $eff = "$y-01-01";
                if ($e['hire'] <= ($y - 1) . '-10-01' && ($e['lwd'] === null || $e['lwd'] > $eff)) {
                    $events[] = [$eff, 'merit'];
                }
            }
            foreach ($e['promos'] as $p) {
                $events[] = [$p['eff'], 'promo'];
            }
            usort($events, fn($a, $b) => strcmp($a[0], $b[0]));

            $basic = (float)$e['baseSalary'];
            $allow = (float)$e['baseAllow'];
            $rows = [[$e['hire'], $basic, $allow]];
            foreach ($events as [$date, $kind]) {
                if ($kind === 'merit') {
                    $basic = round($basic * 1.04 / 50) * 50;
                } else {
                    $basic = round($basic * 1.15 / 50) * 50;
                    $allow = 1500.0;
                }
                $rows[] = [$date, $basic, $allow];
            }
            $this->emps[$i]['salaries'] = $rows;
        }
    }

    // ───────────────────────────── phase 3: people ─────────────────────────────

    private function seedPeople(): void
    {
        $adminId = $this->db->prepare('SELECT id FROM users WHERE username = ?');
        $adminId->execute(['admin']);
        $existingAdmin = $adminId->fetchColumn();
        if ($existingAdmin === false) {
            $this->adminUserId = $this->insertRow('users', [
                'employee_id' => null, 'username' => 'admin', 'password' => password_hash('admin123', PASSWORD_DEFAULT),
                'role' => 'admin', 'status' => 'Active', 'setup_completed' => 1,
                'last_activity' => $this->addDays(self::END, -1) . ' 16:20:00', 'created_at' => self::START . ' 08:00:00',
            ]);
            $this->setMeta('admin_user_id', (string)$this->adminUserId);
        } else {
            $this->adminUserId = (int)$existingAdmin;
        }

        $hrHash = password_hash('hr123', PASSWORD_DEFAULT);
        $sharedHash = password_hash('Welcome123!', PASSWORD_DEFAULT);

        // the first non-manager HR person becomes the "hr" demo login
        $hrIdx = null;
        foreach ($this->emps as $i => $e) {
            if ($e['dept'] === 'HRD' && $e['rank'] !== 'manager' && $e['lwd'] === null) {
                $hrIdx = $i;
                break;
            }
        }

        $now = $this->now();
        $sixMonthsAgo = $this->addDays(self::END, -183);

        foreach ($this->emps as $i => $e) {
            $type = ($e['lwd'] === null && $e['hire'] > $sixMonthsAgo) ? 'Probationary' : 'Full-time';
            $empId = $this->insertRow('employees', [
                'employee_id' => $e['code'], 'first_name' => $e['first'], 'middle_name' => $e['middle'], 'last_name' => $e['last'],
                'date_of_birth' => $e['dob'], 'gender' => $e['gender'], 'phone' => $e['phone'], 'email' => $e['email'],
                'address' => $e['address'], 'department_id' => $this->deptIds[$e['dept']], 'position_id' => $this->posIds[$e['pos']],
                'rank' => $e['rank'], 'manager_id' => null, 'date_hired' => $e['hire'],
                'employment_type' => $type, 'employment_status' => $e['status'],
                'created_at' => $e['hire'] . ' 09:00:00', 'updated_at' => $e['lwd'] !== null ? $e['lwd'] . ' 17:00:00' : $now,
            ]);
            $this->emps[$i]['id'] = $empId;

            $username = $e['username'];
            $hash = $sharedHash;
            if ($hrIdx !== null && $i === $hrIdx) {
                $username = 'hr';
                $hash = $hrHash;
                $this->emps[$i]['username'] = 'hr';
            }
            $lastAct = null;
            if ($e['lwd'] === null) {
                $lastAct = $this->chance(0.7)
                    ? date('Y-m-d H:i:s', strtotime(self::END . ' 17:00:00') - $this->rnd(3600, 3 * 86400))
                    : date('Y-m-d H:i:s', strtotime(self::END . ' 17:00:00') - $this->rnd(4 * 86400, 25 * 86400));
            } else {
                $lastAct = $e['lwd'] . ' 17:00:00';
            }
            $userId = $this->insertRow('users', [
                'employee_id' => $empId, 'username' => $username, 'password' => $hash, 'role' => $e['role'],
                'status' => $e['lwd'] === null ? 'Active' : 'Inactive', 'setup_completed' => 1,
                'last_activity' => $lastAct, 'created_at' => $e['hire'] . ' 09:00:00',
            ]);
            $this->emps[$i]['userId'] = $userId;
            if ($hrIdx !== null && $i === $hrIdx) {
                $this->hrUserId = $userId;
                $this->hrName = $this->fullName($e);
            }
        }
        if ($this->hrUserId === 0) {
            $this->hrUserId = $this->adminUserId;
        }

        // managers (final state): TL -> dept manager, employee -> a TL of the dept (round robin) or the manager
        $rr = [];
        foreach ($this->emps as $i => $e) {
            $mgr = null;
            if ($e['rank'] === 'employee') {
                $tls = $this->deptTLs[$e['dept']] ?? [];
                if ($tls) {
                    $rr[$e['dept']] = ($rr[$e['dept']] ?? -1) + 1;
                    $mgr = $this->emps[$tls[$rr[$e['dept']] % count($tls)]]['id'];
                } elseif (isset($this->deptManager[$e['dept']])) {
                    $mgr = $this->emps[$this->deptManager[$e['dept']]]['id'];
                }
            } elseif ($e['rank'] === 'team_leader' && isset($this->deptManager[$e['dept']])) {
                $mgr = $this->emps[$this->deptManager[$e['dept']]]['id'];
            }
            if ($mgr !== null && $mgr !== $e['id']) {
                $this->db->prepare('UPDATE employees SET manager_id = ? WHERE id = ?')->execute([$mgr, $e['id']]);
            }
        }

        // salaries, benefits, schedules
        $salRows = [];
        $benRows = [];
        $schRows = [];
        $hisRows = [];
        $standard = [['Rice Subsidy (De Minimis)', 2000], ['Transportation Allowance', 1500], ['Meal Allowance', 1500]];

        foreach ($this->emps as $i => $e) {
            $n = count($e['salaries']);
            foreach ($e['salaries'] as $k => $s) {
                $isLast = ($k === $n - 1);
                $status = ($isLast && $e['lwd'] === null) ? 'Active' : 'Inactive';
                $salRows[] = [$e['id'], 'Monthly', $s[1], $s[2], $s[0], $status, $s[0] . ' 08:00:00'];
            }

            $benefits = [];
            foreach ($standard as [$plan, $amt]) {
                $benefits[] = [$plan, $e['hire']];
            }
            $hmo = $this->addDays($e['hire'], 183);
            if ($hmo <= self::END && ($e['lwd'] === null || $hmo < $e['lwd'])) {
                $benefits[] = ['HMO Medical Coverage', $hmo];
            }
            foreach ($benefits as [$plan, $eff]) {
                $benRows[] = [
                    $e['id'], $this->planIds[$plan], null, $eff, $e['lwd'],
                    $e['lwd'] === null ? 'Active' : 'Inactive',
                    $e['lwd'] === null ? 'Enrolled by HR.' : 'Ended on separation.', $eff . ' 09:00:00',
                ];
            }
            $this->emps[$i]['benefits'] = array_map(function ($b) use ($e) {
                $amt = ['Rice Subsidy (De Minimis)' => 2000, 'Transportation Allowance' => 1500, 'Meal Allowance' => 1500, 'HMO Medical Coverage' => 2500][$b[0]];
                return ['amount' => $amt, 'eff' => $b[1], 'end' => $e['lwd']];
            }, $benefits);

            $schRows[] = [
                $e['id'], self::DEPTS[$e['dept']][0], $this->shiftId, 'Regular Day Shift', 'Monday - Friday',
                'Mon,Tue,Wed,Thu,Fri', 'Sat,Sun', '08:00:00', '17:00:00', '12:00 PM - 01:00 PM', 15, 0, 1.25,
                $e['hire'], 'HR System',
            ];
            $hisRows[] = [
                $e['id'], self::DEPTS[$e['dept']][0], $this->shiftId, 'Regular Day Shift', '08:00:00', '17:00:00',
                'Mon,Tue,Wed,Thu,Fri', 'Sat,Sun', 0, 1.25, $e['hire'], 'Assigned', 'HR System',
                'Initial schedule assignment', $e['hire'] . ' 09:00:00',
            ];
        }

        $this->bulk('employee_salaries', ['employee_id', 'pay_type', 'basic_salary', 'allowance', 'effective_date', 'status', 'created_at'], $salRows);
        $this->bulk('employee_benefits', ['employee_id', 'benefit_plan_id', 'custom_amount', 'effective_date', 'end_date', 'status', 'notes', 'created_at'], $benRows);
        $this->bulk('employee_work_schedules', [
            'employee_id', 'department_name', 'shift_id', 'shift_name', 'work_days_label', 'working_days', 'rest_days',
            'shift_start', 'shift_end', 'break_time_label', 'grace_minutes', 'overtime_after_minutes', 'overtime_multiplier',
            'effective_from', 'assigned_by',
        ], $schRows);
        $this->bulk('employee_schedule_history', [
            'employee_id', 'department_name', 'shift_id', 'shift_name', 'shift_start', 'shift_end', 'working_days', 'rest_days',
            'overtime_after_minutes', 'overtime_multiplier', 'effective_from', 'action_type', 'changed_by', 'notes', 'created_at',
        ], $hisRows);

        foreach ($this->emps as $e) {
            if ($e['hire'] >= self::START) {
                $this->audit($e['hire'] . ' 09:15:00', $this->hrUserId, 'create', 'employees', $e['id'],
                    $this->fullName($e) . ' (' . $e['code'] . ') onboarded to ' . self::DEPTS[$e['dept']][0] . '.');
            }
            $reg = $this->addDays($e['hire'], 183);
            if ($e['hire'] >= self::START && $reg <= self::END && ($e['lwd'] === null || $reg < $e['lwd'])) {
                $this->audit($reg . ' 10:00:00', $this->hrUserId, 'update', 'employees', $e['id'],
                    $this->fullName($e) . ' regularized after probation.');
            }
        }
        $this->audit('2025-01-02 09:00:00', $this->adminUserId, 'create', 'departments', $this->deptIds['CSD'], 'Customer Support department launched.');
    }

    // ───────────────────────────── phase 4: recruitment ─────────────────────────────

    private function seedRecruitment(): void
    {
        $groups = [];
        foreach ($this->emps as $i => $e) {
            if ($e['hire'] >= self::START) {
                $key = substr($e['hire'], 0, 7) . '|' . $e['dept'] . '|' . $e['pos'];
                $groups[$key][] = $i;
            }
        }
        ksort($groups);

        $modes = ['Online / Video Call', 'On-site Interview', 'Phone Screening'];
        $notes = ['Strong technical fundamentals and clear communication.', 'Good culture fit; relevant experience.',
                  'Asked thoughtful questions about the role.', 'Meets all requirements; recommended for hire.'];
        $rejectNotes = ['Skills did not match the role requirements.', 'Another candidate was a closer match.',
                        'Salary expectation beyond budget.', 'Did not proceed after the interview.'];

        $appRows = [];
        foreach ($groups as $key => $idxList) {
            [$month, $dept, $pos] = explode('|', $key);
            $first = $this->emps[$idxList[0]];
            $created = $this->addDays($first['hire'], -$this->rnd(30, 60)) . ' 09:00:00';
            $title = self::POSITIONS[$pos][0];
            $vacId = $this->insertRow('job_vacancies', [
                'title' => $title, 'department' => self::DEPTS[$dept][0], 'employment_type' => 'Full-time',
                'openings' => count($idxList), 'status' => 'Closed',
                'description' => self::MARK . " Hiring {$title} for " . self::DEPTS[$dept][0] . '.', 'created_at' => $created,
            ]);
            $mgrName = isset($this->deptManager[$dept]) ? $this->fullName($this->emps[$this->deptManager[$dept]]) : $this->hrName;

            foreach ($idxList as $i) {
                $e = $this->emps[$i];
                $interview = $this->addDays($e['hire'], -$this->rnd(14, 28)) . ' 10:00:00';
                if ($interview < $created) {
                    $interview = $this->addDays(substr($created, 0, 10), 7) . ' 10:00:00';
                }
                $decided = $this->addDays($e['hire'], -$this->rnd(7, 13)) . ' 15:00:00';
                if ($decided < $interview) {
                    $decided = substr($interview, 0, 10) . ' 17:00:00';
                }
                $mode = $this->pick($modes);
                $appId = $this->insertRow('job_applicants', [
                    'vacancy_id' => $vacId, 'full_name' => $this->fullName($e), 'email' => $e['email'], 'phone' => $e['phone'],
                    'job_title' => $title, 'department' => self::DEPTS[$dept][0], 'stage' => 'Hired',
                    'interview_at' => $interview, 'interview_mode' => $mode,
                    'interview_location' => $mode === 'On-site Interview' ? 'Head Office, Cebu City' : null,
                    'interviewer_name' => $mgrName, 'interview_notes' => $this->pick($notes),
                    'decision_notes' => 'Offer accepted.', 'decided_at' => $decided,
                    'email_sent_at' => date('Y-m-d H:i:s', strtotime($decided) + 3600),
                    'created_at' => $this->addDays(substr($interview, 0, 10), -$this->rnd(3, 10)) . ' 11:00:00',
                ]);
                $this->emps[$i]['applicantId'] = $appId;
            }

            $others = $this->rnd(2, 4);
            for ($k = 0; $k < $others; $k++) {
                $gender = $this->chance(0.5);
                $nm = $this->pick($gender ? self::FEMALE : self::MALE) . ' ' . $this->pick(self::LAST);
                $appRows[] = [
                    $vacId, $nm, strtolower(preg_replace('/[^a-z]/i', '', $nm)) . $this->rnd(1, 999) . '@applicant.test',
                    '09' . $this->rnd(17, 99) . str_pad((string)$this->rnd(0, 9999999), 7, '0', STR_PAD_LEFT),
                    $title, self::DEPTS[$dept][0], 'Rejected',
                    $this->addDays(substr($created, 0, 10), $this->rnd(10, 25)) . ' 10:00:00', 'Online / Video Call', null,
                    $mgrName, 'Interviewed; not selected.', $this->pick($rejectNotes),
                    $this->addDays(substr($created, 0, 10), $this->rnd(26, 35)) . ' 15:00:00', null,
                    $this->addDays(substr($created, 0, 10), $this->rnd(1, 9)) . ' 11:00:00',
                ];
            }
        }
        $this->bulk('job_applicants', [
            'vacancy_id', 'full_name', 'email', 'phone', 'job_title', 'department', 'stage', 'interview_at', 'interview_mode',
            'interview_location', 'interviewer_name', 'interview_notes', 'decision_notes', 'decided_at', 'email_sent_at', 'created_at',
        ], $appRows);

        // onboarding + documents for every hire inside the window
        $recent = $this->addDays(self::END, -14);
        $docRows = [];
        foreach ($this->emps as $i => $e) {
            if ($e['hire'] < self::START) {
                continue;
            }
            $hrPeople = [];
            foreach ($this->emps as $x) {
                if ($x['dept'] === 'HRD' && $x['hire'] <= $e['hire'] && ($x['lwd'] === null || $x['lwd'] >= $e['hire'])) {
                    $hrPeople[] = $x;
                }
            }
            $fac = $hrPeople ? $this->pick($hrPeople) : $e;
            $buddies = [];
            foreach ($this->emps as $x) {
                if ($x['dept'] === $e['dept'] && $x['id'] !== $e['id'] && $x['hire'] < $e['hire'] && ($x['lwd'] === null || $x['lwd'] >= $e['hire'])) {
                    $buddies[] = $x;
                }
            }
            $buddy = $buddies ? $this->pick($buddies) : null;

            $done = $e['hire'] < $recent;
            $orient = $e['hire'] . ' 09:00:00';
            $obId = $this->insertRow('employee_onboarding', [
                'candidate_id' => $e['applicantId'] ?? null, 'employee_id' => $e['id'], 'employee_code' => $e['code'],
                'full_name' => $this->fullName($e), 'email' => $e['email'], 'department' => self::DEPTS[$e['dept']][0],
                'job_title' => self::POSITIONS[$e['pos']][0], 'stage' => 'Hired', 'status' => $done ? 'Completed' : 'In Progress',
                'step_info' => 1, 'step_docs' => 1, 'step_documents' => $done ? 1 : 0, 'step_account' => 1,
                'step_orientation' => $done ? 1 : 0, 'step_policy' => $done ? 1 : 0,
                'orientation_at' => $orient, 'orientation_room' => 'Training Room A',
                'facilitator_employee_id' => $fac['id'], 'facilitator_name' => $this->fullName($fac),
                'buddy_name' => $buddy ? $this->fullName($buddy) : null,
                'orientation_attended_at' => $done ? $orient : null, 'checked_in_by' => $done ? $this->fullName($fac) : null,
                'policy_acknowledged_at' => $done ? $e['hire'] . ' 15:00:00' : null,
                'orientation_email_sent_at' => $this->addDays($e['hire'], -3) . ' 10:00:00',
                'created_at' => $this->addDays($e['hire'], -5) . ' 10:00:00', 'updated_at' => $e['hire'] . ' 16:00:00',
            ]);
            $docRows[] = [
                $obId, 'UMID', sprintf('%04d-%07d-%d', $this->rnd(1000, 9999), $this->rnd(1000000, 9999999), $this->rnd(0, 9)), 1,
                'NBI Clearance', 'NBI-' . $this->rnd(100000, 999999), 1, $this->addDays($e['hire'], -10),
                1,
                sprintf('%02d-%07d-%d', $this->rnd(10, 99), $this->rnd(1000000, 9999999), $this->rnd(0, 9)),
                sprintf('%02d-%09d-%d', $this->rnd(10, 99), $this->rnd(100000000, 999999999), $this->rnd(0, 9)),
                sprintf('%04d-%04d-%04d', $this->rnd(1000, 9999), $this->rnd(1000, 9999), $this->rnd(1000, 9999)),
                sprintf('%03d-%03d-%03d-000', $this->rnd(100, 999), $this->rnd(100, 999), $this->rnd(100, 999)),
                $this->pick(self::FEMALE) . ' ' . $e['last'], '09' . $this->rnd(17, 99) . str_pad((string)$this->rnd(0, 9999999), 7, '0', STR_PAD_LEFT),
                'Documents verified on file.', $this->fullName($fac), $this->addDays($e['hire'], -2) . ' 14:00:00',
            ];
        }
        $this->bulk('employee_onboarding_documents', [
            'onboarding_id', 'gov_id_type', 'gov_id_number', 'gov_id_verified', 'clearance_type', 'clearance_ref', 'clearance_verified',
            'job_offer_signed_date', 'job_offer_verified', 'sss_number', 'philhealth_number', 'pagibig_number', 'tin_number',
            'emergency_contact_name', 'emergency_contact_phone', 'remarks', 'verified_by', 'verified_at',
        ], $docRows);

        // open vacancies with a live pipeline (Applied / Interview)
        $open = [['DEV', 'IT'], ['CSA', 'CSD'], ['OPA', 'OPS'], ['ACC', 'FIN'], ['SLE', 'SAL'], ['REC', 'HRD']];
        $openRows = [];
        foreach ($open as [$pos, $dept]) {
            $title = self::POSITIONS[$pos][0];
            $created = $this->addDays(self::END, -$this->rnd(5, 24));
            $vacId = $this->insertRow('job_vacancies', [
                'title' => $title, 'department' => self::DEPTS[$dept][0], 'employment_type' => 'Full-time',
                'openings' => $this->rnd(1, 2), 'status' => 'Open',
                'description' => self::MARK . " Now hiring: {$title} for " . self::DEPTS[$dept][0] . '.', 'created_at' => $created . ' 09:00:00',
            ]);
            $n = $this->rnd(3, 6);
            for ($k = 0; $k < $n; $k++) {
                $isInterview = $this->chance(0.4);
                $nm = $this->pick($this->chance(0.5) ? self::FEMALE : self::MALE) . ' ' . $this->pick(self::LAST);
                $mgrName = isset($this->deptManager[$dept]) ? $this->fullName($this->emps[$this->deptManager[$dept]]) : $this->hrName;
                $openRows[] = [
                    $vacId, $nm, strtolower(preg_replace('/[^a-z]/i', '', $nm)) . $this->rnd(1, 999) . '@applicant.test',
                    '09' . $this->rnd(17, 99) . str_pad((string)$this->rnd(0, 9999999), 7, '0', STR_PAD_LEFT),
                    $title, self::DEPTS[$dept][0], $isInterview ? 'Interview' : 'Applied',
                    $isInterview ? $this->addDays(self::END, $this->rnd(-2, 6)) . ' 10:00:00' : null,
                    $isInterview ? 'Online / Video Call' : null, null, $isInterview ? $mgrName : null, null, null, null, null,
                    $this->addDays($created, $this->rnd(0, 4)) . ' 12:00:00',
                ];
            }
        }
        $this->bulk('job_applicants', [
            'vacancy_id', 'full_name', 'email', 'phone', 'job_title', 'department', 'stage', 'interview_at', 'interview_mode',
            'interview_location', 'interviewer_name', 'interview_notes', 'decision_notes', 'decided_at', 'email_sent_at', 'created_at',
        ], $openRows);
    }

    // ───────────────────────────── phase 5: leave ─────────────────────────────

    private function windowFor(array $e, int $year): ?array
    {
        $a = max($e['hire'], "$year-01-01", self::START);
        $b = min($e['lwd'] ?? self::END, "$year-12-31", self::END);
        return $a <= $b ? [$a, $b] : null;
    }

    private function approverUserId(array $e): int
    {
        if ($e['rank'] === 'manager' || !isset($this->deptManager[$e['dept']])) {
            return $this->hrUserId;
        }
        return $this->emps[$this->deptManager[$e['dept']]]['userId'];
    }

    private function approverName(array $e): string
    {
        if ($e['rank'] === 'manager' || !isset($this->deptManager[$e['dept']])) {
            return $this->hrName;
        }
        return $this->fullName($this->emps[$this->deptManager[$e['dept']]]);
    }

    private function workdaysInRange(string $a, string $b): int
    {
        $n = 0;
        for ($d = $a; $d <= $b; $d = $this->addDays($d, 1)) {
            if ($this->isWorkday($d)) {
                $n++;
            }
        }
        return $n;
    }

    private function seedLeave(): void
    {
        $defaults = ['Annual Leave' => 12, 'Sick Leave' => 6, 'Personal Leave' => 3, 'Emergency Leave' => 3, 'Bereavement Leave' => 3];
        $reasons = [
            'Annual Leave' => ['Family vacation', 'Rest and recreation', 'Out-of-town trip', 'Personal errands', 'Fiesta celebration in the province'],
            'Sick Leave' => ['Fever and flu', 'Medical check-up', 'Stomach ache', 'Migraine', 'Recovering from minor procedure'],
            'Personal Leave' => ['Government paperwork', 'Family matter', 'Bank and personal appointment'],
            'Emergency Leave' => ['Typhoon damage at home', 'Family emergency', 'Power and water outage at home'],
            'Bereavement Leave' => ['Death of a close relative'],
        ];

        // allocations
        foreach ($this->emps as $i => $e) {
            for ($y = 2023; $y <= 2026; $y++) {
                $w = $this->windowFor($e, $y);
                if ($w === null) {
                    continue;
                }
                $months = 12;
                if ((int)substr($e['hire'], 0, 4) === $y) {
                    $months = 12 - (int)substr($e['hire'], 5, 2) + 1;
                }
                foreach ($defaults as $type => $days) {
                    $alloc = (float)$days;
                    if (in_array($type, ['Annual Leave', 'Sick Leave', 'Personal Leave'], true) && $months < 12) {
                        $alloc = round($days * $months / 12 * 2) / 2;
                    }
                    $this->leaveAlloc[$i][$y][$type] = $alloc;
                    $this->leaveUsed[$i][$y][$type] = 0.0;
                }
                $special = $e['gender'] === 'Female' ? 'Maternity Leave' : 'Paternity Leave';
                $this->leaveAlloc[$i][$y][$special] = $e['gender'] === 'Female' ? 105.0 : 7.0;
                $this->leaveUsed[$i][$y][$special] = 0.0;
            }
        }

        $reqRows = [];    // built individually (need ids for logs)
        $taken = [];

        $makeRequest = function (int $i, string $type, string $start, int $len, ?string $forceStatus = null, ?int $calendarDays = null) use (&$taken, $reasons) {
            $e = $this->emps[$i];
            // end date = len-th working day from start (or fixed calendar span)
            if ($calendarDays !== null) {
                $end = $this->addDays($start, $calendarDays - 1);
                $days = (float)$calendarDays;
            } else {
                $end = $start;
                $count = 1;
                while ($count < $len) {
                    $end = $this->addDays($end, 1);
                    if ($this->isWorkday($end)) {
                        $count++;
                    }
                }
                $days = (float)$count;
            }
            $year = (int)substr($start, 0, 4);
            if (substr($end, 0, 4) !== substr($start, 0, 4)) {
                return false;
            }
            if ($forceStatus === null && $end > self::END) {
                return false;
            }
            for ($d = $start; $d <= $end; $d = $this->addDays($d, 1)) {
                if (isset($taken[$e['idx']][$d])) {
                    return false;
                }
            }
            if (($this->leaveAlloc[$e['idx']][$year][$type] ?? null) === null) {
                return false;
            }
            for ($d = $start; $d <= $end; $d = $this->addDays($d, 1)) {
                $taken[$e['idx']][$d] = true;
            }

            $remaining = $this->leaveAlloc[$e['idx']][$year][$type] - $this->leaveUsed[$e['idx']][$year][$type];
            $status = $forceStatus;
            $remarks = null;
            if ($status === null) {
                $r = $this->rnd(1, 100);
                $status = $r <= 88 ? 'Approved' : ($r <= 96 ? 'Rejected' : 'Cancelled');
                if ($status === 'Approved' && $days > $remaining) {
                    $status = 'Rejected';
                    $remarks = 'Insufficient leave balance.';
                }
            }
            if ($status === 'Rejected' && $remarks === null) {
                $remarks = $this->pick(['Team coverage needed on those dates.', 'Please file earlier next time.', 'Project deadline on those dates.']);
            }

            $isSudden = in_array($type, ['Sick Leave', 'Emergency Leave', 'Bereavement Leave'], true);
            if ($forceStatus === 'Pending') {
                $created = $this->addDays(self::END, -$this->rnd(1, 12)) . ' ' . sprintf('%02d:%02d:00', $this->rnd(9, 16), $this->rnd(0, 59));
            } elseif ($isSudden) {
                $created = $start . ' ' . sprintf('06:%02d:00', $this->rnd(20, 59));
            } else {
                $created = $this->addDays($start, -$this->rnd(5, 25)) . ' ' . sprintf('%02d:%02d:00', $this->rnd(9, 16), $this->rnd(0, 59));
            }
            if (substr($created, 0, 10) < $e['hire']) {
                $created = $e['hire'] . ' 17:00:00';
            }
            $decidedAt = date('Y-m-d H:i:s', strtotime($created) + $this->rnd(2, 30) * 3600);
            if ($decidedAt > $this->now()) {
                $decidedAt = $this->now();
            }
            $approver = $this->approverUserId($e);
            $reasonPool = $reasons[$type] ?? ['Approved time off'];

            $id = $this->insertRow('leave_requests', [
                'employee_id' => $e['id'], 'leave_type_id' => $this->leaveTypeIds[$type],
                'start_date' => $start, 'end_date' => $end, 'number_of_days' => $days,
                'reason' => $type === 'Maternity Leave' ? 'Childbirth and postpartum recovery' : ($type === 'Paternity Leave' ? 'Birth of child' : $this->pick($reasonPool)),
                'status' => $status,
                'approved_by' => in_array($status, ['Approved', 'Rejected'], true) ? $approver : null,
                'approved_at' => in_array($status, ['Approved', 'Rejected'], true) ? $decidedAt : null,
                'created_at' => $created,
            ]);

            $logs = [[$id, $e['id'], 'submitted', null, 'Pending', $e['userId'], $this->fullName($e), $e['email'], $e['role'], null, $created]];
            if ($status === 'Approved' || $status === 'Rejected') {
                $logs[] = [$id, $e['id'], strtolower($status), 'Pending', $status, $approver, $this->approverName($e), null, 'employee', $remarks, $decidedAt];
            } elseif ($status === 'Cancelled') {
                $logs[] = [$id, $e['id'], 'cancelled', 'Pending', 'Cancelled', $e['userId'], $this->fullName($e), $e['email'], $e['role'], 'Cancelled by employee.', $decidedAt];
            }
            $this->bulk('leave_request_logs', [
                'leave_request_id', 'employee_id', 'action', 'old_status', 'new_status', 'performed_by_id', 'performed_by_name',
                'performed_by_email', 'performed_by_role', 'remarks', 'created_at',
            ], $logs);

            if ($status === 'Approved') {
                $this->leaveUsed[$e['idx']][$year][$type] += $days;
                for ($d = $start; $d <= $end; $d = $this->addDays($d, 1)) {
                    if ($this->isWorkday($d)) {
                        $this->leaveOcc[$e['idx']][$d] = true;
                    }
                }
            }
            if ($status === 'Approved' || $status === 'Rejected') {
                $this->audit($decidedAt, $approver, $status === 'Approved' ? 'approve' : 'reject', 'leave_requests', $id,
                    $type . ' request of ' . $this->fullName($e) . ' ' . strtolower($status) . '.');
            }
            return true;
        };

        $pickStart = function (string $a, string $b): ?string {
            for ($try = 0; $try < 12; $try++) {
                $d = $this->randDate($a, $b);
                if ($this->isWorkday($d)) {
                    return $d;
                }
            }
            return null;
        };

        foreach ($this->emps as $i => $e) {
            for ($y = 2023; $y <= 2026; $y++) {
                $w = $this->windowFor($e, $y);
                if ($w === null) {
                    continue;
                }
                $firstAnnual = $this->addDays($e['hire'], 90);
                $plans = [
                    ['Annual Leave', $this->rnd(0, 3), 5],
                    ['Sick Leave', $this->rnd(0, 3), 3],
                    ['Personal Leave', $this->chance(0.5) ? 1 : 0, 1],
                    ['Emergency Leave', $this->chance(0.1) ? 1 : 0, 2],
                    ['Bereavement Leave', $this->chance(0.03) ? 1 : 0, 3],
                ];
                foreach ($plans as [$type, $count, $maxLen]) {
                    for ($k = 0; $k < $count; $k++) {
                        $from = $w[0];
                        if ($type === 'Annual Leave' && $firstAnnual > $from) {
                            $from = $firstAnnual;
                        }
                        $to = $this->addDays($w[1], -1);
                        if ($from >= $to) {
                            continue;
                        }
                        $start = $pickStart($from, $to);
                        if ($start === null) {
                            continue;
                        }
                        $len = $maxLen === 1 ? 1 : ($this->chance(0.6) ? $this->rnd(1, min(2, $maxLen)) : $this->rnd(1, $maxLen));
                        $makeRequest($i, $type, $start, $len);
                    }
                }
            }
        }

        // a few long leaves: maternity and paternity
        $mat = 0;
        $pat = 0;
        foreach ($this->shuffled(array_keys($this->emps)) as $i) {
            $e = $this->emps[$i];
            if ($e['lwd'] !== null || $e['hire'] > '2025-06-30') {
                continue;
            }
            if ($e['gender'] === 'Female' && $mat < 3) {
                $start = $pickStart('2025-02-03', '2026-05-29');
                if ($start !== null && $makeRequest($i, 'Maternity Leave', $start, 0, 'Approved', 105)) {
                    $mat++;
                }
            } elseif ($e['gender'] === 'Male' && $pat < 4) {
                $start = $pickStart('2024-06-03', '2026-09-30');
                if ($start !== null && $makeRequest($i, 'Paternity Leave', $start, 7, 'Approved')) {
                    $pat++;
                }
            }
            if ($mat >= 3 && $pat >= 4) {
                break;
            }
        }

        // pending requests for December 2026 (current demo queue)
        $pending = 0;
        foreach ($this->shuffled(array_keys($this->emps)) as $i) {
            $e = $this->emps[$i];
            if ($e['lwd'] !== null || $e['hire'] > '2026-08-01') {
                continue;
            }
            $start = $pickStart('2026-12-07', '2026-12-22');
            if ($start !== null && $makeRequest($i, 'Annual Leave', $start, $this->rnd(1, 4), 'Pending')) {
                $pending++;
            }
            if ($pending >= max(4, (int)round(count($this->emps) * 0.06))) {
                break;
            }
        }

        // balances
        $rows = [];
        foreach ($this->leaveAlloc as $i => $years) {
            foreach ($years as $y => $types) {
                foreach ($types as $type => $alloc) {
                    $used = $this->leaveUsed[$i][$y][$type];
                    $rows[] = [$this->emps[$i]['id'], $this->leaveTypeIds[$type], $y, $alloc, $used, max(0, $alloc - $used), "$y-01-01 00:00:00"];
                }
            }
        }
        $this->bulk('leave_balances', ['employee_id', 'leave_type_id', 'year', 'allocated_days', 'used_days', 'remaining_days', 'created_at'], $rows);
    }

    // ───────────────────────────── phase 6: attendance ─────────────────────────────

    private function seedAttendance(): void
    {
        $attCols = ['employee_id', 'email', 'time_in', 'time_out', 'break_time', 'workhours', 'shift_date', 'status', 'regular_hours',
            'overtime_minutes', 'overtime_hours', 'overtime_status', 'overtime_reviewed_by', 'overtime_reviewed_at',
            'missing_out_flagged_at', 'created_at'];
        $recCols = ['employee_id', 'work_date', 'time_in', 'time_out', 'break_start', 'break_end', 'scheduled_start', 'scheduled_end',
            'late_minutes', 'overtime_minutes', 'status', 'notes'];
        $otCols = ['employee_id', 'work_date', 'start_time', 'end_time', 'requested_minutes', 'approved_minutes', 'ot_type', 'reason',
            'status', 'reviewed_by', 'reviewed_at', 'created_at'];
        $corCols = ['employee_id', 'work_date', 'requested_time_in', 'requested_time_out', 'reason', 'status', 'reviewed_by', 'reviewed_at', 'created_at'];

        $att = [];
        $rec = [];
        $ots = [];
        $cors = [];
        $otReasons = ['Month-end closing tasks', 'Urgent client deliverable', 'System deployment support', 'Inventory count',
            'Covering for absent teammate', 'Backlog of customer tickets', 'Payroll cut-off preparation', 'Project deadline'];
        $corReasons = ['Forgot to clock out', 'Clock-out button did not respond', 'Left in a hurry after an emergency call'];

        $emps = $this->emps;
        $d = self::START;
        $endDate = self::END;

        while ($d <= $endDate) {
            $dow = $this->dow($d);
            if ($dow > 5 || isset($this->holOff[$d])) {
                $d = $this->addDays($d, 1);
                continue;
            }
            $dayTs = strtotime($d . ' 00:00:00');
            $startTs = $dayTs + 8 * 3600;
            $endTs = $dayTs + 17 * 3600;
            $dayNum = (int)substr($d, 8, 2);
            $pk = substr($d, 0, 7) . ($dayNum <= 15 ? 'a' : 'b');
            $monthEnd = $dayNum >= 26;
            $ageDays = $this->daysBetween($d, $endDate);
            $lateMul = $dow === 1 ? 1.4 : ($dow === 5 ? 1.1 : 1.0);
            $absMul = $dow === 1 ? 1.6 : ($dow === 5 ? 1.3 : 1.0);

            foreach ($emps as $i => $e) {
                if ($e['hire'] > $d || ($e['lwd'] !== null && $e['lwd'] < $d)) {
                    continue;
                }
                if (isset($this->leaveOcc[$i][$d])) {
                    continue;
                }
                $first = ($d === $e['hire']);

                if (!$first && $this->chance($e['pAbs'] * $absMul)) {
                    $rec[] = [$e['id'], $d, null, null, null, null, '08:00:00', '17:00:00', 0, 0, 'Absent', 'No time-in recorded'];
                    continue;
                }

                // time in
                $late = !$first && $this->chance($e['pLate'] * $lateMul);
                if ($late) {
                    $r = $this->rnd(1, 100);
                    $minAfter = $r <= 55 ? $this->rnd(16, 29) : ($r <= 88 ? $this->rnd(30, 59) : $this->rnd(60, 120));
                } else {
                    $minAfter = $this->rnd(-25, 12);
                }
                $inTs = $startTs + $minAfter * 60 + $this->rnd(0, 59);
                $lateMin = $inTs > $startTs ? intdiv($inTs - $startTs, 60) : 0;
                $lateDays = $lateMin >= 60 ? 1.0 : ($lateMin >= 30 ? 0.5 : 0.0);
                $recLate = ($inTs > $startTs + 15 * 60) ? $lateMin : 0;
                $recStatus = $recLate > 0 ? 'Late' : 'Present';

                // time out
                $wantsOt = !$first && $this->chance($e['pOt'] * ($monthEnd ? 1.3 : 1.0));
                $pastEnd = $wantsOt ? $this->rnd(20, 200) : $this->rnd(0, 14);
                $outTs = $endTs + $pastEnd * 60 + $this->rnd(0, 59);
                $breakTs = $dayTs + 12 * 3600 + $this->rnd(0, 15) * 60;
                $bStart = date('H:i:s', $breakTs);
                $bEnd = date('H:i:s', $breakTs + 3600);

                $missing = !$first && $this->chance(0.004);
                $createdIn = date('Y-m-d H:i:s', $inTs);

                if ($missing && $ageDays <= 14) {
                    // stale open shift: HR must correct it
                    $att[] = [$e['id'], $e['email'], $createdIn, null, null, 0, $d, 'MISSING_OUT', 0, 0, 0, 'NONE', null, null,
                        date('Y-m-d H:i:s', $inTs + 16 * 3600), $createdIn];
                    $rec[] = [$e['id'], $d, date('H:i:s', $inTs), null, $bStart, $bEnd, '08:00:00', '17:00:00', $recLate, 0, $recStatus, 'No time-out recorded'];
                    if ($this->chance(0.6)) {
                        $cors[] = [$e['id'], $d, null, '17:05:00', $this->pick($corReasons), 'Pending', null, null, date('Y-m-d H:i:s', $endTs + 3600)];
                    }
                    $this->aggAdd($i, $pk, $lateMin, $lateDays, 0);
                    continue;
                }

                $gross = ($outTs - $inTs) / 3600;
                $work = round(max(0, $gross - 1), 2);
                $pastEndMin = max(0, intdiv($outTs - $endTs, 60));
                $overStd = max(0, (int)round(($work - 8) * 60));
                $otMin = $pastEndMin > 15 ? min($pastEndMin, $overStd) : 0;
                $otHours = round($otMin / 60, 2);
                $regular = round(max(0, $work - $otHours), 2);

                $otStatus = 'NONE';
                $reviewedBy = null;
                $reviewedAt = null;
                $recOt = 0;
                $otForAgg = 0;
                if ($otMin > 0) {
                    $reviewer = $this->approverUserId($e);
                    $reqCreated = date('Y-m-d H:i:s', $outTs + $this->rnd(60, 1500));
                    $decided = $this->addDays($d, 1) . ' ' . sprintf('%02d:%02d:00', $this->rnd(9, 15), $this->rnd(0, 59));
                    if ($ageDays <= 10) {
                        $otStatus = 'PENDING_APPROVAL';
                        $reqStatus = 'Pending';
                        $approvedMin = 0;
                    } elseif ($this->chance(0.88)) {
                        $otStatus = 'APPROVED';
                        $reqStatus = 'Approved';
                        $approvedMin = $otMin;
                        $recOt = $otMin;
                        $reviewedBy = $reviewer;
                        $reviewedAt = $decided;
                    } else {
                        $otStatus = 'REJECTED';
                        $reqStatus = 'Rejected';
                        $approvedMin = 0;
                        $reviewedBy = $reviewer;
                        $reviewedAt = $decided;
                    }
                    $ots[] = [$e['id'], $d, '17:00:00', date('H:i:s', $outTs), $otMin, $approvedMin, 'Regular Day', $this->pick($otReasons),
                        $reqStatus, $reqStatus === 'Pending' ? null : $this->approverName($e), $reqStatus === 'Pending' ? null : $decided, $reqCreated];
                    $otForAgg = $approvedMin;
                }

                $att[] = [$e['id'], $e['email'], $createdIn, date('Y-m-d H:i:s', $outTs), date('Y-m-d H:i:s', $breakTs), $work, $d,
                    'COMPLETED', $regular, $otMin, $otHours, $otStatus, $reviewedBy, $reviewedAt, null, $createdIn];
                $rec[] = [$e['id'], $d, date('H:i:s', $inTs), date('H:i:s', $outTs), $bStart, $bEnd, '08:00:00', '17:00:00',
                    $recLate, $recOt, $recStatus, null];

                // a forgotten clock-out that HR already fixed
                if (!$missing && $ageDays > 14 && $this->chance(0.003)) {
                    $cors[] = [$e['id'], $d, null, date('H:i:s', $outTs), $this->pick($corReasons), 'Approved', $this->hrName,
                        $this->addDays($d, 1) . ' 10:00:00', date('Y-m-d H:i:s', $endTs + 3600)];
                }
                $this->aggAdd($i, $pk, $lateMin, $lateDays, $otForAgg);
            }

            if (count($att) >= 3000) {
                $this->bulk('attendance', $attCols, $att, 400);
                $this->bulk('attendance_records', $recCols, $rec, 500);
                $att = [];
                $rec = [];
            }
            $d = $this->addDays($d, 1);
        }

        $this->bulk('attendance', $attCols, $att, 400);
        $this->bulk('attendance_records', $recCols, $rec, 500);
        $this->bulk('overtime_requests', $otCols, $ots, 400);
        $this->bulk('attendance_corrections', $corCols, $cors, 400);
    }

    private function aggAdd(int $i, string $pk, int $lateMin, float $lateDays, int $otMin): void
    {
        if (!isset($this->agg[$i][$pk])) {
            $this->agg[$i][$pk] = [0, 0, 0.0, 0];
        }
        $this->agg[$i][$pk][0]++;
        $this->agg[$i][$pk][1] += $lateMin;
        $this->agg[$i][$pk][2] += $lateDays;
        $this->agg[$i][$pk][3] += $otMin;
    }

    // ───────────────────────────── phase 7: promotions ─────────────────────────────

    private function seedPromotions(): void
    {
        foreach ($this->promoRequests as $r) {
            $e = $this->emps[$r['emp']];
            $mgrIdx = $this->deptManager[$e['dept']] ?? null;
            $mgrUser = $mgrIdx !== null ? $this->emps[$mgrIdx]['userId'] : $this->hrUserId;
            $createdAt = $r['created'] . ' 09:30:00';
            $mgrReviewed = $r['status'] === 'pending_manager_review' ? null : $this->addDays($r['created'], 3) . ' 14:00:00';
            $hrReviewed = $r['status'] === 'approved' ? $this->addDays($r['created'], 7) . ' 11:00:00' : null;

            $reqId = $this->insertRow('promotion_requests', [
                'employee_id' => $e['id'], 'recommended_by' => $mgrUser, 'recommended_rank' => $r['rank'], 'reason' => $r['reason'],
                'effective_date' => $r['eff'], 'status' => $r['status'],
                'manager_id' => $r['status'] === 'pending_manager_review' ? null : $mgrUser,
                'manager_remarks' => $r['mgrRemarks'], 'manager_reviewed_at' => $mgrReviewed,
                'hr_id' => $r['status'] === 'approved' ? $this->hrUserId : null,
                'hr_remarks' => $r['status'] === 'approved' ? 'Approved following HR review.' : null,
                'hr_reviewed_at' => $hrReviewed, 'created_at' => $createdAt, 'updated_at' => $hrReviewed ?? $mgrReviewed ?? $createdAt,
            ]);

            if ($r['status'] === 'approved') {
                $this->insertRow('promotion_logs', [
                    'employee_id' => $e['id'], 'old_rank' => 'employee', 'new_rank' => $r['rank'], 'promoted_by' => $this->hrUserId,
                    'promotion_request_id' => $reqId, 'effective_date' => $r['eff'], 'created_at' => $hrReviewed,
                ]);
                $this->audit($hrReviewed, $this->hrUserId, 'approve', 'promotion_requests', $reqId,
                    $this->fullName($e) . ' promoted to team leader, effective ' . $r['eff'] . '.');
            } elseif ($r['status'] === 'rejected') {
                $this->audit($mgrReviewed, $mgrUser, 'reject', 'promotion_requests', $reqId,
                    'Promotion recommendation for ' . $this->fullName($e) . ' was not approved.');
            } else {
                $this->audit($createdAt, $mgrUser, 'create', 'promotion_requests', $reqId,
                    'Promotion recommended for ' . $this->fullName($e) . '.');
            }
        }
    }

    // ───────────────────────────── phase 8: payroll ─────────────────────────────

    private function ratesAt(string $date): array
    {
        return [
            'sss' => $date >= '2025-01-01' ? 5.0 : 4.5,
            'ph' => $date >= '2024-01-01' ? 2.5 : 2.25,
            'pagibig' => $date >= '2024-02-01' ? 200.0 : 100.0,
        ];
    }

    private function salaryAt(array $e, string $date): array
    {
        $cur = $e['salaries'][0];
        foreach ($e['salaries'] as $s) {
            if ($s[0] <= $date) {
                $cur = $s;
            }
        }
        return [$cur[1], $cur[2]];
    }

    private function weekdays(string $a, string $b): int
    {
        $n = 0;
        for ($d = $a; $d <= $b; $d = $this->addDays($d, 1)) {
            if ($this->dow($d) <= 5) {
                $n++;
            }
        }
        return $n;
    }

    private function seedPayroll(): void
    {
        $periods = [];
        for ($m = 0; $m < 36; $m++) {
            $ms = date('Y-m-01', strtotime(self::START . ' +' . $m . ' months'));
            $me = date('Y-m-t', strtotime($ms));
            $mid = substr($ms, 0, 8) . '15';
            $nextMonth = date('Y-m', strtotime($ms . ' +1 month'));
            $periods[] = [$ms, $mid, substr($ms, 0, 8) . '20', date('M j', strtotime($ms)) . '-15, ' . date('Y', strtotime($ms)), 'a'];
            $periods[] = [substr($ms, 0, 8) . '16', $me, $nextMonth . '-05', date('M', strtotime($ms)) . ' 16-' . date('j, Y', strtotime($me)), 'b'];
        }

        $psCols = ['payroll_period_id', 'employee_id', 'pay_type', 'basic_salary', 'working_days', 'days_worked', 'absent_days', 'late_minutes',
            'ot_hours', 'ot_rate_multiplier', 'basic_pay', 'allowance', 'overtime_pay', 'other_earnings', 'gross_pay', 'sss', 'philhealth',
            'pagibig', 'withholding_tax', 'absences_deduction', 'late_deduction', 'other_deductions', 'total_deductions', 'net_pay',
            'remarks', 'status', 'created_at', 'updated_at'];

        foreach ($periods as [$start, $end, $payDate, $name, $half]) {
            $existing = $this->db->prepare('SELECT id FROM payroll_periods WHERE start_date = ? AND end_date = ?');
            $existing->execute([$start, $end]);
            $pid = $existing->fetchColumn();
            $isDraft = $payDate > self::END;
            if ($pid === false) {
                $pid = $this->insertRow('payroll_periods', [
                    'period_name' => $name, 'start_date' => $start, 'end_date' => $end, 'pay_date' => $payDate,
                    'status' => $isDraft ? 'Draft' : 'Paid', 'created_by' => $this->hrUserId,
                    'created_at' => $this->addDays($start, 0) . ' 08:00:00', 'updated_at' => $isDraft ? $this->now() : $payDate . ' 09:00:00',
                ]);
            }
            $pid = (int)$pid;

            if ($isDraft) {
                continue;
            }
            $this->audit($this->addDays($end, 1) . ' 14:00:00', $this->hrUserId, 'process', 'payroll_periods', $pid, $name . ' payroll generated and finalized.');
            $this->audit($payDate . ' 09:00:00', $this->hrUserId, 'update', 'payroll_periods', $pid, $name . ' payslips released (Paid).');

            $pk = substr($start, 0, 7) . $half;
            $workingDays = max(1, $this->weekdays($start, $end));
            $rates = $this->ratesAt($end);
            $rows = [];
            $thirteenth = ($half === 'a' && substr($start, 5, 2) === '12');

            foreach ($this->emps as $i => $e) {
                if ($e['hire'] > $end) {
                    continue;
                }
                if ($e['lwd'] !== null && $e['lwd'] <= $end) {
                    continue;   // final pay of leavers is handled by their settlement
                }
                $a = $this->agg[$i][$pk] ?? [0, 0, 0.0, 0];
                $daysWorked = (float)$a[0];
                $otHours = round($a[3] / 60, 4);
                if ($daysWorked <= 0 && $otHours <= 0) {
                    continue;
                }
                [$basicSalary, $baseAllow] = $this->salaryAt($e, $end);
                $benefitsMonthly = 0.0;
                foreach ($e['benefits'] as $b) {
                    if ($b['eff'] <= $end && ($b['end'] === null || $b['end'] >= $end)) {
                        $benefitsMonthly += $b['amount'];
                    }
                }
                $periodAllowance = round(($baseAllow + $benefitsMonthly) / 2, 2);

                $absent = max(0.0, $workingDays - $daysWorked);
                $half2 = round($basicSalary / 2, 2);
                $daily = $half2 / $workingDays;
                $hourly = $daily / 8;

                $basicPay = $half2;
                $absDed = round($daily * $absent, 2);
                $lateDed = round($daily * $a[2], 2);
                $otPay = round($hourly * $otHours * 1.25, 2);
                $other = 0.0;
                $remarks = null;
                if ($thirteenth) {
                    $months = ((int)substr($e['hire'], 0, 4) === (int)substr($start, 0, 4)) ? 12 - (int)substr($e['hire'], 5, 2) + 1 : 12;
                    $other = round($basicSalary * $months / 12, 2);
                    $remarks = '13th month pay included';
                }
                $gross = round($basicPay + $periodAllowance + $otPay + $other, 2);

                $sss = round(round($basicSalary * $rates['sss'] / 100, 2) / 2, 2);
                $ph = round(round($basicSalary * $rates['ph'] / 100, 2) / 2, 2);
                $pag = round($rates['pagibig'] / 2, 2);
                $total = round($sss + $ph + $pag + $absDed + $lateDed, 2);
                $net = round($gross - $total, 2);

                $rows[] = [$pid, $e['id'], 'Monthly', $basicSalary, $workingDays, $daysWorked, $absent, $a[1], round($otHours, 2), 1.25,
                    $basicPay, $periodAllowance, $otPay, $other, $gross, $sss, $ph, $pag, 0, $absDed, $lateDed, 0, $total, $net,
                    $remarks, 'Paid', $this->addDays($end, 1) . ' 14:00:00', $payDate . ' 09:00:00'];
            }
            $this->bulk('payslips', $psCols, $rows, 250);

            if ($thirteenth) {
                $this->audit($payDate . ' 08:00:00', $this->hrUserId, 'process', 'payslips', null, '13th month pay released for ' . substr($start, 0, 4) . '.');
            }
        }

        foreach ([['2024-01-01', 'PhilHealth premium rate changed to 2.5%.'], ['2024-02-01', 'Pag-IBIG contribution changed to PHP 200.'],
                  ['2025-01-01', 'SSS contribution rate changed to 5.0%.']] as [$date, $msg]) {
            $this->audit($date . ' 08:30:00', $this->adminUserId, 'update', 'deduction_rates', null, $msg);
        }
    }

    private function seedSeparations(): void
    {
        $rows = [];
        $hrPeople = $this->hrName;
        foreach ($this->emps as $i => $e) {
            if ($e['lwd'] === null) {
                continue;
            }
            [$basic] = $this->salaryAt($e, $e['lwd']);
            $periodStart = (int)substr($e['lwd'], 8, 2) <= 15 ? substr($e['lwd'], 0, 8) . '01' : substr($e['lwd'], 0, 8) . '16';
            $periodEnd = (int)substr($e['lwd'], 8, 2) <= 15 ? substr($e['lwd'], 0, 8) . '15' : date('Y-m-t', strtotime($e['lwd']));
            $wdPeriod = max(1, $this->weekdays($periodStart, $periodEnd));
            $wdWorked = $this->weekdays($periodStart, $e['lwd']);
            $unpaid = round(($basic / 2) * $wdWorked / $wdPeriod, 2);

            $lwdYear = (int)substr($e['lwd'], 0, 4);
            $monthsServed = ((int)substr($e['hire'], 0, 4) === $lwdYear)
                ? (int)substr($e['lwd'], 5, 2) - (int)substr($e['hire'], 5, 2) + 1
                : (int)substr($e['lwd'], 5, 2);
            $prorated13 = round($basic * max(1, $monthsServed) / 12, 2);

            $remainAnnual = 0.0;
            if (isset($this->leaveAlloc[$i][$lwdYear]['Annual Leave'])) {
                $remainAnnual = max(0.0, $this->leaveAlloc[$i][$lwdYear]['Annual Leave'] - $this->leaveUsed[$i][$lwdYear]['Annual Leave']);
            }
            $leavePay = $e['sepType'] === 'Termination' ? 0.0 : round($remainAnnual * ($basic / 22), 2);

            $yos = round($this->daysBetween($e['hire'], $e['lwd']) / 365.25, 2);
            $gratuity = ($yos >= 5 && $e['sepType'] === 'Resignation') ? 5000.0 : 0.0;
            $accountability = $this->chance(0.3) ? (float)($this->rnd(5, 25) * 100) : 0.0;
            $net = round($unpaid + $prorated13 + $leavePay + $gratuity - $accountability, 2);
            $recent = $this->daysBetween($e['lwd'], self::END) <= 30;

            $note = $e['sepType'] === 'Resignation' ? 'Voluntary resignation; 30-day notice served.'
                : ($e['sepType'] === 'End of Contract' ? 'Contract ended and was not renewed.' : 'Terminated for policy violation after due process.');
            if ($accountability > 0) {
                $note .= ' Deduction for unreturned company equipment.';
            }

            $created = date('Y-m-d H:i:s', min(strtotime($this->addDays($e['lwd'], 2) . ' 10:00:00'), strtotime($this->now())));
            $rows[] = [$e['id'], $e['sepType'], $e['hire'], $e['lwd'], $yos, $unpaid, $prorated13, $leavePay, $gratuity, 0, $accountability,
                $net, $note, $recent ? 'Pending_Clearance' : 'Released', $this->hrName, $created];

            $this->audit($e['lwd'] . ' 17:00:00', $this->hrUserId, 'update', 'employees', $e['id'],
                $this->fullName($e) . ' separated (' . $e['sepType'] . ').');
        }
        $this->bulk('separation_settlements', [
            'employee_id', 'separation_type', 'hire_date', 'last_working_day', 'years_of_service', 'unpaid_salary', 'prorated_13th_month',
            'leave_conversion_pay', 'retirement_gratuity_pay', 'tax_refund_amount', 'deductions_or_accountability', 'net_final_pay',
            'notes', 'status', 'reviewed_by', 'created_at',
        ], $rows);
    }

    // ───────────────────────────── phase 9: audit + final state ─────────────────────────────

    private function seedAuditLogs(): void
    {
        // routine sign-ins for the two demo accounts (Mon and Thu)
        for ($d = self::START; $d <= self::END; $d = $this->addDays($d, 1)) {
            $w = $this->dow($d);
            if ($w === 1 || $w === 4) {
                $this->audit($d . ' 08:' . sprintf('%02d', $this->rnd(5, 55)) . ':00', $this->hrUserId, 'login', 'users', $this->hrUserId, 'HR signed in.');
                if ($w === 1) {
                    $this->audit($d . ' 09:' . sprintf('%02d', $this->rnd(5, 55)) . ':00', $this->adminUserId, 'login', 'users', $this->adminUserId, 'Admin signed in.');
                }
            }
        }
        usort($this->audit, fn($a, $b) => strcmp($a[0], $b[0]));

        $rows = [];
        foreach ($this->audit as [$ts, $actor, $action, $entity, $entityId, $msg]) {
            if ($ts > $this->now()) {
                continue;
            }
            $rows[] = [$actor, $action, $entity, $entityId, json_encode(['message' => $msg, 'seed' => 'company_cycle']), $ts];
        }
        $this->bulk('audit_logs', ['actor_user_id', 'action', 'entity_type', 'entity_id', 'details', 'created_at'], $rows, 500);
    }

    private function finalizeState(): void
    {
        // keep the live rate table equal to today's rates so a new Draft period computes correctly
        $current = [['SSS', 5.0], ['PhilHealth', 2.5], ['Pag-IBIG', 200.0]];
        foreach ($current as [$name, $rate]) {
            $this->db->prepare('UPDATE deduction_rates SET rate = ? WHERE name = ?')->execute([$rate, $name]);
        }
    }

    private function printSummary(float $seconds): void
    {
        $active = 0;
        foreach ($this->emps as $e) {
            if ($e['lwd'] === null) {
                $active++;
            }
        }
        echo "\nCompany cycle seeding completed in " . round($seconds, 1) . " seconds.\n";
        echo "Window: " . self::START . " to " . self::END . "\n";
        echo "Employees created: " . count($this->emps) . "  (active now: {$active})\n\n";
        echo str_pad('table', 32) . "rows\n" . str_repeat('-', 42) . "\n";
        ksort($this->counts);
        foreach ($this->counts as $table => $n) {
            echo str_pad($table, 32) . $n . "\n";
        }
        echo "\nDemo logins:  hr / hr123    admin / admin123\n";
        echo "Every other account: <firstname.lastname> / Welcome123!\n";
        echo "Re-run safely any time. Use --reset to rebuild.\n";
    }
}
