<?php

class LeaveBalance
{
    private PDO $pdo;

    public function __construct(PDO $pdo) { $this->pdo = $pdo; }

    public function getForEmployee(int $employeeId, ?int $year = null): array {
        $year = $year ?? (int)date('Y');
        $sql = "SELECT lb.id, lb.employee_id, lb.leave_type_id, lb.year,
                       lb.allocated_days, lb.used_days, lb.remaining_days,
                       lt.leave_name
                FROM leave_balances lb
                JOIN leave_types lt ON lt.id = lb.leave_type_id
                WHERE lb.employee_id = :emp AND lb.year = :yr
                ORDER BY lt.leave_name ASC";
        $st = $this->pdo->prepare($sql);
        $st->execute(['emp' => $employeeId, 'yr' => $year]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    
    public function upsertAllocated(int $employeeId, int $leaveTypeId, int $year, float $allocated): bool {
        $sql = "
        INSERT INTO leave_balances (employee_id, leave_type_id, year, allocated_days, used_days, remaining_days)
        VALUES (:emp, :type, :yr, :alloc, 0, :alloc)
        ON DUPLICATE KEY UPDATE
            remaining_days = GREATEST(VALUES(allocated_days) - used_days, 0),
            allocated_days = VALUES(allocated_days),
            updated_at = NOW()
        ";
        $st = $this->pdo->prepare($sql);
        return $st->execute([
            'emp' => $employeeId,
            'type'=> $leaveTypeId,
            'yr'  => $year,
            'alloc' => $allocated
        ]);
    }

    
    public function consume(int $employeeId, int $leaveTypeId, int $year, float $days): bool {
        $sql = "
        UPDATE leave_balances
        -- MySQL evaluates SET left to right, so remaining_days must be
        -- computed before used_days changes (Postgres used the old values).
        SET remaining_days = GREATEST(allocated_days - (used_days + :d), 0),
            used_days = used_days + :d,
            updated_at = NOW()
        WHERE employee_id = :emp AND leave_type_id = :type AND year = :yr
        ";
        $st = $this->pdo->prepare($sql);
        return $st->execute(['d'=>$days, 'emp'=>$employeeId, 'type'=>$leaveTypeId, 'yr'=>$year]);
    }

    public function ensureRow(int $employeeId, int $leaveTypeId, int $year, float $defaultAllocated = 0): bool {
        
        $sql = "
        INSERT INTO leave_balances (employee_id, leave_type_id, year, allocated_days, used_days, remaining_days)
        VALUES (:emp, :type, :yr, :alloc, 0, :alloc)
        ON DUPLICATE KEY UPDATE id = id
        ";
        $st = $this->pdo->prepare($sql);
        return $st->execute([
            'emp'=>$employeeId, 'type'=>$leaveTypeId, 'yr'=>$year, 'alloc'=>$defaultAllocated
        ]);
    }

    public function hasSufficient(int $employeeId, int $leaveTypeId, int $year, float $needed): bool {
        $sql = "SELECT remaining_days FROM leave_balances
                WHERE employee_id = :emp AND leave_type_id = :type AND year = :yr
                LIMIT 1";
        $st = $this->pdo->prepare($sql);
        $st->execute(['emp'=>$employeeId, 'type'=>$leaveTypeId, 'yr'=>$year]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return false;
        return (float)$row['remaining_days'] >= $needed;
    }


    // ------------------------------------------------------------------
    // HR "Leave Balances" tab. Everything below is additive: the methods
    // above keep their exact behaviour (LeaveBalanceTest covers them).
    // ------------------------------------------------------------------

    /** One balance row, or null when none exists yet. */
    public function find(int $employeeId, int $leaveTypeId, int $year): ?array
    {
        $st = $this->pdo->prepare(
            "SELECT id, employee_id, leave_type_id, year, allocated_days, used_days, remaining_days
             FROM leave_balances
             WHERE employee_id = :emp AND leave_type_id = :type AND year = :yr
             LIMIT 1"
        );
        $st->execute(['emp' => $employeeId, 'type' => $leaveTypeId, 'yr' => $year]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Balance rows (with the leave type name) for several employees and
     * years at once, so a page of requests needs a single query.
     *
     * @param int[] $employeeIds employees.id values
     * @param int[] $years
     */
    public function getForEmployees(array $employeeIds, array $years): array
    {
        $employeeIds = $this->cleanIds($employeeIds);
        $years = $this->cleanIds($years);
        if (!$employeeIds || !$years) {
            return [];
        }
        $st = $this->pdo->query(
            "SELECT lb.id, lb.employee_id, lb.leave_type_id, lb.year,
                    lb.allocated_days, lb.used_days, lb.remaining_days,
                    lt.leave_name
             FROM leave_balances lb
             JOIN leave_types lt ON lt.id = lb.leave_type_id
             WHERE lb.employee_id IN (" . implode(',', $employeeIds) . ")
               AND lb.year IN (" . implode(',', $years) . ")
             ORDER BY lt.leave_name ASC"
        );
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Every active leave type for one employee and year, with the balance
     * if one exists (balance_id is null when nothing is allocated yet).
     * An inactive type is still listed when the employee has a balance for it.
     */
    public function getAllTypesForEmployee(int $employeeId, int $year): array
    {
        $st = $this->pdo->prepare(
            "SELECT lt.id AS leave_type_id, lt.leave_name, lt.default_days, lt.status AS type_status,
                    lb.id AS balance_id, lb.allocated_days, lb.used_days, lb.remaining_days
             FROM leave_types lt
             LEFT JOIN leave_balances lb
                    ON lb.leave_type_id = lt.id
                   AND lb.employee_id = :emp
                   AND lb.year = :yr
             WHERE lt.status = 'Active' OR lb.id IS NOT NULL
             ORDER BY lt.leave_name ASC"
        );
        $st->execute(['emp' => $employeeId, 'yr' => $year]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Days already requested but not yet approved, per leave type, for the
     * requests that start in $year. Returns [leave_type_id => days].
     */
    public function getPendingDays(int $employeeId, int $year): array
    {
        $st = $this->pdo->prepare(
            "SELECT leave_type_id, SUM(number_of_days) AS days
             FROM leave_requests
             WHERE employee_id = :emp
               AND status = 'Pending'
               AND start_date >= :year_start
               AND start_date <= :year_end
             GROUP BY leave_type_id"
        );
        $st->execute([
            'emp'        => $employeeId,
            'year_start' => sprintf('%04d-01-01', $year),
            'year_end'   => sprintf('%04d-12-31', $year),
        ]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(int)$row['leave_type_id']] = (float)$row['days'];
        }
        return $out;
    }

    /** One employee with department and hire date, or null. */
    public function findEmployee(int $employeeId): ?array
    {
        $st = $this->pdo->prepare(
            "SELECT e.id, e.employee_id, e.first_name, e.middle_name, e.last_name,
                    e.employment_status, e.date_hired, d.name AS department_name
             FROM employees e
             LEFT JOIN departments d ON d.id = e.department_id
             WHERE e.id = :id
             LIMIT 1"
        );
        $st->execute(['id' => $employeeId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Exact employee number match (for example EMP-001), case-insensitive. */
    public function findEmployeeByNumber(string $employeeNo): ?array
    {
        $st = $this->pdo->prepare("SELECT id FROM employees WHERE employee_id = :no LIMIT 1");
        $st->execute(['no' => trim($employeeNo)]);
        $id = $st->fetchColumn();
        return $id !== false ? $this->findEmployee((int)$id) : null;
    }

    /**
     * How many employees exist and how many already have at least one
     * balance for the year: ['total' => n, 'allocated' => n].
     * Inactive employees are not counted.
     */
    public function coverage(int $year): array
    {
        $st = $this->pdo->prepare(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN EXISTS (
                        SELECT 1 FROM leave_balances lb
                        WHERE lb.employee_id = e.id AND lb.year = :yr
                    ) THEN 1 ELSE 0 END), 0) AS allocated
             FROM employees e
             WHERE e.employment_status <> 'Inactive'"
        );
        $st->execute(['yr' => $year]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'total'     => (int)($row['total'] ?? 0),
            'allocated' => (int)($row['allocated'] ?? 0),
        ];
    }

    public function countEmployees(string $search = '', bool $includeInactive = false): int
    {
        $params = [];
        $st = $this->pdo->prepare(
            "SELECT COUNT(*) FROM employees e" . $this->employeeFilterSql($search, $includeInactive, $params)
        );
        $st->execute($params);
        return (int)$st->fetchColumn();
    }

    /** One page of employees (alphabetical) for the balances overview. */
    public function searchEmployees(string $search = '', bool $includeInactive = false, int $limit = 10, int $offset = 0): array
    {
        $params = [];
        $st = $this->pdo->prepare(
            "SELECT e.id, e.employee_id, e.first_name, e.middle_name, e.last_name,
                    e.employment_status, d.name AS department_name
             FROM employees e
             LEFT JOIN departments d ON d.id = e.department_id"
            . $this->employeeFilterSql($search, $includeInactive, $params)
            . " ORDER BY e.last_name ASC, e.first_name ASC, e.id ASC"
            . " LIMIT " . max(1, $limit) . " OFFSET " . max(0, $offset)
        );
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Year-start allocation: give every non-inactive employee the default
     * days of the chosen leave types for $year.
     *
     * It only ever ADDS missing balance rows. A balance that already exists
     * (allocated or used) is never touched. Types with 0 default days and
     * inactive types are skipped. Runs in one transaction.
     *
     * @param int[] $leaveTypeIds
     * @return array ['created' => int, 'skipped' => int]
     */
    public function allocateDefaults(int $year, array $leaveTypeIds): array
    {
        $leaveTypeIds = $this->cleanIds($leaveTypeIds);
        if (!$leaveTypeIds) {
            return ['created' => 0, 'skipped' => 0];
        }
        $in = implode(',', $leaveTypeIds);

        $types = $this->pdo->query(
            "SELECT id, default_days FROM leave_types
             WHERE status = 'Active' AND default_days > 0 AND id IN ($in)"
        )->fetchAll(PDO::FETCH_ASSOC);
        $employees = $this->pdo->query(
            "SELECT id FROM employees WHERE employment_status <> 'Inactive'"
        )->fetchAll(PDO::FETCH_COLUMN);

        if (!$types || !$employees) {
            return ['created' => 0, 'skipped' => 0];
        }

        $st = $this->pdo->prepare(
            "SELECT employee_id, leave_type_id FROM leave_balances
             WHERE year = :yr AND leave_type_id IN ($in)"
        );
        $st->execute(['yr' => $year]);
        $existing = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $existing[$row['employee_id'] . '|' . $row['leave_type_id']] = true;
        }

        $insert = $this->pdo->prepare(
            "INSERT INTO leave_balances (employee_id, leave_type_id, year, allocated_days, used_days, remaining_days)
             VALUES (:emp, :type, :yr, :alloc, 0, :remaining)
             ON DUPLICATE KEY UPDATE id = id"
        );

        $created = 0;
        $skipped = 0;
        $this->pdo->beginTransaction();
        try {
            foreach ($employees as $employeeId) {
                foreach ($types as $type) {
                    if (isset($existing[$employeeId . '|' . $type['id']])) {
                        $skipped++;
                        continue;
                    }
                    $insert->execute([
                        'emp'       => (int)$employeeId,
                        'type'      => (int)$type['id'],
                        'yr'        => $year,
                        'alloc'     => (float)$type['default_days'],
                        'remaining' => (float)$type['default_days'],
                    ]);
                    $created++;
                }
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    private function employeeFilterSql(string $search, bool $includeInactive, array &$params): string
    {
        $where = [];
        if (!$includeInactive) {
            $where[] = "e.employment_status <> 'Inactive'";
        }
        if ($search !== '') {
            $like = '%' . addcslashes($search, '\\%_') . '%';
            $where[] = "(e.employee_id LIKE :q1
                      OR e.first_name LIKE :q2
                      OR e.last_name LIKE :q3
                      OR CONCAT(e.first_name, ' ', e.last_name) LIKE :q4
                      OR CONCAT(e.last_name, ', ', e.first_name) LIKE :q5)";
            foreach (['q1', 'q2', 'q3', 'q4', 'q5'] as $key) {
                $params[$key] = $like;
            }
        }
        return $where ? ' WHERE ' . implode(' AND ', $where) : '';
    }

    /** Positive, unique integers only (safe to put straight into an IN list). */
    private function cleanIds(array $values): array
    {
        $out = [];
        foreach ($values as $value) {
            $id = (int)$value;
            if ($id > 0) {
                $out[$id] = $id;
            }
        }
        return array_values($out);
    }
}
