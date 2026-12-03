<?php

require_once __DIR__ . '/LeaveAuditLog.php';
require_once __DIR__ . '/../classes/AuditLogger.php';
class LeaveRequest
{
    public const STATUSES = ['Pending', 'Approved', 'Rejected', 'Cancelled'];

    // LEFT JOINs keep requests whose leave type or employee row is gone.
    private const SELECT_WITH_NAMES = "
        SELECT lr.id, lr.employee_id, e.employee_id AS employee_no,
               e.first_name, e.middle_name, e.last_name,
               lr.leave_type_id, COALESCE(lt.leave_name, 'Custom / Other') AS leave_name,
               lr.start_date, lr.end_date, lr.number_of_days, lr.reason, lr.status,
               lr.approved_by, lr.approved_at, lr.created_at
        FROM leave_requests AS lr
        LEFT JOIN employees AS e ON e.id = lr.employee_id
        LEFT JOIN leave_types AS lt ON lt.id = lr.leave_type_id
    ";

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function findById(int $id): ?array
    {
        $st = $this->pdo->prepare(self::SELECT_WITH_NAMES . " WHERE lr.id = :id LIMIT 1");
        $st->execute(['id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Newest first, optionally filtered by status and/or employee (employees.id). */
    public function search(?string $status = null, ?int $employeeId = null): array
    {
        $where = [];
        $params = [];
        if ($status !== null) {
            $where[] = 'lr.status = :st';
            $params['st'] = $status;
        }
        if ($employeeId !== null) {
            $where[] = 'lr.employee_id = :emp';
            $params['emp'] = $employeeId;
        }
        $sql = self::SELECT_WITH_NAMES
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY lr.created_at DESC, lr.id DESC';
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Requests belonging to any of the given employees (employees.id list),
     * newest first. Used for a manager's team. Empty list => no requests.
     *
     * @param int[] $employeeIds
     */
    public function searchForEmployees(array $employeeIds, ?string $status = null): array
    {
        $employeeIds = array_values(array_unique(array_map('intval', $employeeIds)));
        if (!$employeeIds) {
            return [];
        }
        $in = implode(',', array_fill(0, count($employeeIds), '?'));
        $params = $employeeIds;
        $sql = self::SELECT_WITH_NAMES . " WHERE lr.employee_id IN ({$in})";
        if ($status !== null) {
            $sql .= ' AND lr.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY lr.created_at DESC, lr.id DESC';
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * The owner withdraws a Pending request. Returns false when the request
     * is not theirs or is no longer Pending.
     */
    public function cancel(int $requestId, int $employeeId, array $actor = []): bool
    {
        $st = $this->pdo->prepare("
            UPDATE leave_requests
            SET status = 'Cancelled'
            WHERE id = :id AND employee_id = :emp AND status = 'Pending'
        ");
        $st->execute(['id' => $requestId, 'emp' => $employeeId]);
        if ($st->rowCount() === 0) {
            return false;
        }

        $this->audit()->log(
            $requestId,
            $employeeId,
            LeaveAuditLog::ACTION_CANCELLED,
            'Pending',
            'Cancelled',
            $actor + ['id' => $employeeId, 'role' => 'employee']
        );
        AuditLogger::log('leave.cancel', 'leave_request', $requestId, [
            'employee_id' => $employeeId,
        ]);

        return true;
    }

    public function create(array $data): bool
    {
        $sql = "INSERT INTO leave_requests
                (employee_id, leave_type_id, start_date, end_date, number_of_days, reason, status)
                VALUES
                (:emp, :type, :start, :end, :days, :reason, 'Pending')";
        $st = $this->pdo->prepare($sql);
        $result = $st->execute([
            'emp'   => $data['employee_id'],
            'type'  => $data['leave_type_id'],
            'start' => $data['start_date'],
            'end'   => $data['end_date'],
            'days'  => $data['number_of_days'],
            'reason' => $data['reason'] ?? null,
        ]);

        if ($result) {
            AuditLogger::log('leave.create', 'leave_request', (int)$this->pdo->lastInsertId(), [
                'employee_id'   => $data['employee_id'],
                'leave_type_id' => $data['leave_type_id'],
                'start_date'    => $data['start_date'],
                'end_date'      => $data['end_date'],
                'days'          => $data['number_of_days'],
            ]);
        }

        return $result;
    }

    public function getForHR(?string $status = null): array
    {
        $sql = "SELECT lr.*, e.employee_id AS employee_no,
                       e.first_name, e.middle_name, e.last_name,
                       lt.leave_name
                FROM leave_requests lr
                JOIN employees e ON e.id = lr.employee_id
                JOIN leave_types lt ON lt.id = lr.leave_type_id";
        $params = [];
        if ($status) {
            $sql .= " WHERE lr.status = :st";
            $params['st'] = $status;
        }
        $sql .= " ORDER BY lr.created_at DESC";
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getForEmployee(int $employeeId): array
    {
        $sql = "SELECT lr.*, lt.leave_name
                FROM leave_requests lr
                JOIN leave_types lt ON lt.id = lr.leave_type_id
                WHERE lr.employee_id = :emp
                ORDER BY lr.created_at DESC";
        $st = $this->pdo->prepare($sql);
        $st->execute(['emp' => $employeeId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }


    /**
     * @param array $actor Reviewer account for the audit trail:
     *                     ['id' => ?int, 'name' => ?string, 'email' => ?string, 'role' => ?string]
     * @param string|null $remarks Optional note, kept in the leave history (the employee can read it)
     */
    public function approve(int $requestId, ?int $hrUserId = null, array $actor = [], ?string $remarks = null): bool
    {
        try {
            $this->pdo->beginTransaction();


            $q = "SELECT * FROM leave_requests WHERE id = :id FOR UPDATE";
            $st = $this->pdo->prepare($q);
            $st->execute(['id' => $requestId]);
            $lr = $st->fetch(PDO::FETCH_ASSOC);
            if (!$lr) throw new RuntimeException('Request not found');
            if ($lr['status'] !== 'Pending') throw new RuntimeException('Request is not Pending');


            $yrStart = (int)date('Y', strtotime($lr['start_date']));
            $yrEnd   = (int)date('Y', strtotime($lr['end_date']));
            if ($yrStart !== $yrEnd) throw new RuntimeException('Leave spanning multiple years not supported in this version.');


            $sqlLT = "SELECT default_days FROM leave_types WHERE id = :t";
            $stLT = $this->pdo->prepare($sqlLT);
            $stLT->execute(['t' => $lr['leave_type_id']]);
            $lt = $stLT->fetch(PDO::FETCH_ASSOC);
            $defaultAlloc = $lt ? (float)$lt['default_days'] : 0.0;

            $lb = new LeaveBalance($this->pdo);
            $lb->ensureRow((int)$lr['employee_id'], (int)$lr['leave_type_id'], $yrStart, $defaultAlloc);


            if (!$lb->hasSufficient((int)$lr['employee_id'], (int)$lr['leave_type_id'], $yrStart, (float)$lr['number_of_days'])) {
                throw new RuntimeException('Insufficient leave balance.');
            }


            $qa = "UPDATE leave_requests
                   SET status='Approved', approved_by=:by, approved_at=NOW()
                   WHERE id=:id";
            $sta = $this->pdo->prepare($qa);
            $sta->execute(['by' => $hrUserId, 'id' => $requestId]);


            $lb->consume((int)$lr['employee_id'], (int)$lr['leave_type_id'], $yrStart, (float)$lr['number_of_days']);

            $this->pdo->commit();

            AuditLogger::log('leave.approve', 'leave_request', $requestId, [
                'employee_id'  => $lr['employee_id'],
                'days'         => $lr['number_of_days'],
                'leave_type'   => $lr['leave_type_id'],
                'start_date'   => $lr['start_date'],
                'end_date'     => $lr['end_date'],
                'approved_by'  => $hrUserId,
            ]);

            $this->audit()->log(
                $requestId,
                (int)$lr['employee_id'],
                LeaveAuditLog::ACTION_APPROVED,
                'Pending',
                'Approved',
                $actor + ['id' => $hrUserId, 'role' => 'hr'],
                $remarks
            );
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * @param string|null $remarks Optional reason, kept in the leave history (the employee can read it)
     */
    public function reject(int $requestId, ?int $hrUserId = null, array $actor = [], ?string $remarks = null): bool
    {
        $sql = "UPDATE leave_requests
                SET status='Rejected', approved_by=:by, approved_at=NOW()
                WHERE id=:id AND status='Pending'";
        $st = $this->pdo->prepare($sql);
        $st->execute(['by' => $hrUserId, 'id' => $requestId]);

        if ($st->rowCount() === 0) {
            return false; // not found or no longer Pending
        }

        // MySQL has no UPDATE ... RETURNING, so read the owner separately
        $own = $this->pdo->prepare("SELECT employee_id FROM leave_requests WHERE id = :id");
        $own->execute(['id' => $requestId]);
        $employeeId = $own->fetchColumn();

        $this->audit()->log(
            $requestId,
            (int)$employeeId,
            LeaveAuditLog::ACTION_REJECTED,
            'Pending',
            'Rejected',
            $actor + ['id' => $hrUserId, 'role' => 'hr'],
            $remarks
        );

        AuditLogger::log('leave.reject', 'leave_request', $requestId, [
            'employee_id' => $employeeId,
            'rejected_by' => $hrUserId,
        ]);

        return true;
    }

    /**
     * Record a reminder that this request is still waiting for HR, and push a
     * realtime "leave.reminder" event to the employee and HR. The request's
     * status is unchanged (it stays Pending). Returns false if the request is
     * not found or no longer Pending.
     *
     * @param array $actor Who/what sent the reminder (usually the scheduler).
     */
    public function remind(int $requestId, array $actor = [], ?string $remarks = null): bool
    {
        $st = $this->pdo->prepare("SELECT employee_id, status FROM leave_requests WHERE id = :id LIMIT 1");
        $st->execute(['id' => $requestId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        if (!$row || $row['status'] !== 'Pending') {
            return false; // nothing to remind about
        }

        // old == new (Pending) because a reminder does not change the status.
        return $this->audit()->log(
            $requestId,
            (int)$row['employee_id'],
            LeaveAuditLog::ACTION_REMINDER,
            'Pending',
            'Pending',
            $actor + ['role' => 'system'],
            $remarks
        );
    }

    /** How many reminders have already been logged for this request. */
    public function countReminders(int $requestId): int
    {
        try {
            $st = $this->pdo->prepare("
                SELECT COUNT(*) FROM leave_request_logs
                WHERE leave_request_id = :id AND action = :action
            ");
            $st->execute(['id' => $requestId, 'action' => LeaveAuditLog::ACTION_REMINDER]);
            return (int)$st->fetchColumn();
        } catch (PDOException $e) {
            // Audit table may not exist yet on a fresh install; treat as none.
            return 0;
        }
    }

    // ------------------------------------------------------------------
    // HR "Leave Requests" tab: filtered, paginated reads. Additive: the
    // older getForHR() / search() above are unchanged.
    // ------------------------------------------------------------------

    private const HR_LIST_SELECT = "
        SELECT lr.id, lr.employee_id, e.employee_id AS employee_no,
               e.first_name, e.middle_name, e.last_name,
               d.name AS department_name,
               lr.leave_type_id, lt.leave_name, lt.default_days AS type_default_days,
               lr.start_date, lr.end_date, lr.number_of_days, lr.reason, lr.status,
               lr.approved_by, lr.approved_at, lr.created_at,
               DATEDIFF(NOW(), lr.created_at) AS waiting_days
        FROM leave_requests lr
        JOIN employees e ON e.id = lr.employee_id
        JOIN leave_types lt ON lt.id = lr.leave_type_id
        LEFT JOIN departments d ON d.id = e.department_id
    ";

    /**
     * Requests for the HR list, one page at a time.
     *
     * Filters (all optional): status ('All' or empty = any), q (employee no
     * or name), type (leave_types.id), from / to (Y-m-d; a request matches
     * when its dates overlap the range).
     *
     * Pending requests come oldest first (the order HR should handle them),
     * every other view newest first.
     */
    public function searchForHR(array $filters = [], int $limit = 10, int $offset = 0): array
    {
        $params = [];
        $where = $this->hrFilterSql($filters, $params, true);
        $oldestFirst = ($filters['status'] ?? '') === 'Pending';
        $sql = self::HR_LIST_SELECT . $where
            . ($oldestFirst
                ? ' ORDER BY lr.created_at ASC, lr.id ASC'
                : ' ORDER BY lr.created_at DESC, lr.id DESC')
            . ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countForHR(array $filters = []): int
    {
        $params = [];
        $sql = "SELECT COUNT(*)
                FROM leave_requests lr
                JOIN employees e ON e.id = lr.employee_id
                JOIN leave_types lt ON lt.id = lr.leave_type_id"
            . $this->hrFilterSql($filters, $params, true);
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return (int)$st->fetchColumn();
    }

    /**
     * Requests per status under the same search / type / date filters
     * (the status filter itself is ignored): the numbers on the status tabs.
     * Returns ['Pending' => n, 'Approved' => n, 'Rejected' => n, 'Cancelled' => n, 'All' => n].
     */
    public function statusCounts(array $filters = []): array
    {
        $params = [];
        $sql = "SELECT lr.status, COUNT(*) AS c
                FROM leave_requests lr
                JOIN employees e ON e.id = lr.employee_id
                JOIN leave_types lt ON lt.id = lr.leave_type_id"
            . $this->hrFilterSql($filters, $params, false)
            . " GROUP BY lr.status";
        $st = $this->pdo->prepare($sql);
        $st->execute($params);

        $counts = array_fill_keys(self::STATUSES, 0);
        $counts['All'] = 0;
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $status = (string)$row['status'];
            if (array_key_exists($status, $counts)) {
                $counts[$status] = (int)$row['c'];
            }
            $counts['All'] += (int)$row['c'];
        }
        return $counts;
    }

    /** The oldest Pending requests, front of the approval queue first. */
    public function getPendingQueue(int $limit = 5): array
    {
        $st = $this->pdo->query(
            self::HR_LIST_SELECT
            . " WHERE lr.status = 'Pending'"
            . " ORDER BY lr.created_at ASC, lr.id ASC"
            . " LIMIT " . max(1, $limit)
        );
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Status history rows for the given requests, oldest first. Empty when
     * the audit table does not exist yet (fresh installs).
     *
     * @param int[] $requestIds
     */
    public function getHistoryForRequests(array $requestIds): array
    {
        $ids = [];
        foreach ($requestIds as $value) {
            $id = (int)$value;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if (!$ids) {
            return [];
        }
        try {
            $st = $this->pdo->query(
                "SELECT leave_request_id, action, old_status, new_status,
                        performed_by_name, performed_by_role, remarks, created_at
                 FROM leave_request_logs
                 WHERE leave_request_id IN (" . implode(',', $ids) . ")
                 ORDER BY leave_request_id ASC, created_at ASC, id ASC"
            );
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('LeaveRequest::getHistoryForRequests failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * WHERE clause (with a leading space, or '') for the HR filters. Needs
     * the aliases lr, e and lt. Placeholders are unique, so this works with
     * native and emulated prepared statements alike.
     */
    private function hrFilterSql(array $filters, array &$params, bool $withStatus): string
    {
        $where = [];

        $status = (string)($filters['status'] ?? '');
        if ($withStatus && $status !== '' && $status !== 'All') {
            $where[] = 'lr.status = :f_status';
            $params['f_status'] = $status;
        }

        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '\\%_') . '%';
            $where[] = "(e.employee_id LIKE :f_q1
                      OR e.first_name LIKE :f_q2
                      OR e.last_name LIKE :f_q3
                      OR CONCAT(e.first_name, ' ', e.last_name) LIKE :f_q4
                      OR CONCAT(e.last_name, ', ', e.first_name) LIKE :f_q5)";
            foreach (['f_q1', 'f_q2', 'f_q3', 'f_q4', 'f_q5'] as $key) {
                $params[$key] = $like;
            }
        }

        $type = (int)($filters['type'] ?? 0);
        if ($type > 0) {
            $where[] = 'lr.leave_type_id = :f_type';
            $params['f_type'] = $type;
        }

        $from = (string)($filters['from'] ?? '');
        if ($from !== '') {
            $where[] = 'lr.end_date >= :f_from';
            $params['f_from'] = $from;
        }

        $to = (string)($filters['to'] ?? '');
        if ($to !== '') {
            $where[] = 'lr.start_date <= :f_to';
            $params['f_to'] = $to;
        }

        return $where ? ' WHERE ' . implode(' AND ', $where) : '';
    }

    private function audit(): LeaveAuditLog
    {
        return new LeaveAuditLog($this->pdo);
    }
}
