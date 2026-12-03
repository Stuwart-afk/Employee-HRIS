<?php

class LeaveType
{
    /**
     * Names that employee/file_leave.php re-creates whenever they are missing.
     * They can be switched off, but never renamed or deleted: the filing form
     * would silently add a second copy under the old name.
     */
    public const BUILT_IN = [
        'Annual Leave',
        'Sick Leave',
        'Personal Leave',
        'Maternity Leave',
        'Paternity Leave',
        'Bereavement Leave',
        'Emergency Leave',
    ];

    private PDO $pdo;

    public function __construct(PDO $pdo) { $this->pdo = $pdo; }

    public function getAll(): array {
        $sql = "SELECT id, leave_name, description, default_days, status, created_at
                FROM leave_types
                ORDER BY leave_name ASC";
        $st = $this->pdo->prepare($sql);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getActive(): array {
        $sql = "SELECT id, leave_name, default_days
                FROM leave_types
                WHERE status = 'Active'
                ORDER BY leave_name ASC";
        $st = $this->pdo->prepare($sql);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(array $data): bool {
        $sql = "INSERT INTO leave_types (leave_name, description, default_days, status)
                VALUES (:leave_name, :description, :default_days, :status)";
        $st = $this->pdo->prepare($sql);
        return $st->execute([
            'leave_name'   => trim($data['leave_name']),
            'description'  => ($data['description'] ?? '') !== '' ? $data['description'] : null,
            'default_days' => (int)($data['default_days'] ?? 0),
            'status'       => $data['status'] ?? 'Active',
        ]);
    }


    // ------------------------------------------------------------------
    // Leave-type management (HR "Leave Types" tab). Everything below is
    // additive: the methods above keep their exact behaviour.
    // ------------------------------------------------------------------

    public static function isBuiltIn(string $name): bool
    {
        $needle = strtolower(trim($name));
        foreach (self::BUILT_IN as $builtIn) {
            if (strtolower($builtIn) === $needle) {
                return true;
            }
        }
        return false;
    }

    public function findById(int $id): ?array
    {
        $st = $this->pdo->prepare(
            "SELECT id, leave_name, description, default_days, status, created_at
             FROM leave_types
             WHERE id = :id
             LIMIT 1"
        );
        $st->execute(['id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Case-insensitive duplicate check, optionally ignoring one type (for edits). */
    public function nameExists(string $name, ?int $excludeId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM leave_types
                WHERE LOWER(TRIM(leave_name)) = LOWER(TRIM(:name))";
        $params = ['name' => $name];
        if ($excludeId !== null) {
            $sql .= " AND id <> :exclude_id";
            $params['exclude_id'] = $excludeId;
        }
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return (int)$st->fetchColumn() > 0;
    }

    public function update(int $id, array $data): bool
    {
        $st = $this->pdo->prepare(
            "UPDATE leave_types
             SET leave_name = :leave_name,
                 description = :description,
                 default_days = :default_days,
                 status = :status
             WHERE id = :id"
        );
        return $st->execute([
            'leave_name'   => trim((string)$data['leave_name']),
            'description'  => ($data['description'] ?? '') !== '' ? $data['description'] : null,
            'default_days' => (int)($data['default_days'] ?? 0),
            'status'       => ($data['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active',
            'id'           => $id,
        ]);
    }

    public function setStatus(int $id, string $status): bool
    {
        $st = $this->pdo->prepare("UPDATE leave_types SET status = :status WHERE id = :id");
        return $st->execute([
            'status' => $status === 'Inactive' ? 'Inactive' : 'Active',
            'id'     => $id,
        ]);
    }

    /** How many requests and balance rows reference this type. */
    public function usage(int $id): array
    {
        $st = $this->pdo->prepare(
            "SELECT
                (SELECT COUNT(*) FROM leave_requests WHERE leave_type_id = :req_id) AS requests,
                (SELECT COUNT(*) FROM leave_balances WHERE leave_type_id = :bal_id) AS balances"
        );
        $st->execute(['req_id' => $id, 'bal_id' => $id]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'requests' => (int)($row['requests'] ?? 0),
            'balances' => (int)($row['balances'] ?? 0),
        ];
    }

    /** Only call this for a type with no requests and no balances (see usage()). */
    public function delete(int $id): bool
    {
        $st = $this->pdo->prepare("DELETE FROM leave_types WHERE id = :id");
        $st->execute(['id' => $id]);
        return $st->rowCount() > 0;
    }

    /** ['Active' => n, 'Inactive' => n, 'All' => n] */
    public function statusCounts(): array
    {
        $counts = ['Active' => 0, 'Inactive' => 0, 'All' => 0];
        $rows = $this->pdo->query("SELECT status, COUNT(*) AS c FROM leave_types GROUP BY status")
            ->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $status = (string)$row['status'];
            if (isset($counts[$status])) {
                $counts[$status] = (int)$row['c'];
            }
            $counts['All'] += (int)$row['c'];
        }
        return $counts;
    }

    public function countFiltered(string $search = '', string $status = ''): int
    {
        $params = [];
        $sql = "SELECT COUNT(*) FROM leave_types lt" . $this->filterSql($search, $status, $params);
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return (int)$st->fetchColumn();
    }

    /** One page of leave types with how often each is used. */
    public function searchWithUsage(string $search = '', string $status = '', int $limit = 10, int $offset = 0): array
    {
        $params = [];
        $sql = "SELECT lt.id, lt.leave_name, lt.description, lt.default_days, lt.status, lt.created_at,
                       (SELECT COUNT(*) FROM leave_requests lr WHERE lr.leave_type_id = lt.id) AS request_count,
                       (SELECT COUNT(*) FROM leave_balances lb WHERE lb.leave_type_id = lt.id) AS balance_count
                FROM leave_types lt"
            . $this->filterSql($search, $status, $params)
            . " ORDER BY lt.leave_name ASC"
            . " LIMIT " . max(1, $limit) . " OFFSET " . max(0, $offset);
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private function filterSql(string $search, string $status, array &$params): string
    {
        $where = [];
        if ($search !== '') {
            $like = '%' . addcslashes($search, '\\%_') . '%';
            $where[] = "(lt.leave_name LIKE :search_name OR lt.description LIKE :search_desc)";
            $params['search_name'] = $like;
            $params['search_desc'] = $like;
        }
        if ($status === 'Active' || $status === 'Inactive') {
            $where[] = "lt.status = :filter_status";
            $params['filter_status'] = $status;
        }
        return $where ? ' WHERE ' . implode(' AND ', $where) : '';
    }
}
