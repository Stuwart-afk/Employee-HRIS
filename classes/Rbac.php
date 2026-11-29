<?php

/**
 * Role-Based Access Control (RBAC)  -  version 2
 * =============================================================================
 *
 * THE MODEL (one paragraph)
 *   Every account has a ROLE (admin, hr, employee). Employee accounts also
 *   have a RANK (employee, team_leader, manager) that ADDS supervisory power
 *   on top of the role. A permission is   module + action   and it carries a
 *   DATA SCOPE that says whose records it applies to.
 *
 *   effective scope = widest of ( role grant , rank grant ),
 *                     unless the rank has an explicit DENY  ->  none
 *
 * SCOPES (widest first)
 *   all > department > team > own > none
 *   A page asks for a MINIMUM scope. An account with a wider scope passes.
 *   (a manager with "department" passes a page that needs "own" or "team".)
 *
 * ADMIN-ONLY MODULES
 *   user_management, audit_logs, system_settings, backup_management can never
 *   be granted to HR or employees. Admin always has every action of every
 *   module, so an admin can never lock themselves out.
 *
 * CATALOG
 *   Every module lists ONLY the actions that really exist and are enforced
 *   somewhere in the system. The Roles & Permissions page is generated from it.
 *
 * HOW TO PROTECT A NEW PAGE
 *   $account = require_access('payroll', 'view', 'all', ['admin', 'hr']);
 *   rbac_gate_post('payroll', ['create_period' => 'create'], 'form');
 *   // in templates:  if (rbac_can('payroll', 'approve')) { ...show button... }
 *
 * Tables: roles, modules, permissions, role_permissions, rank_permissions.
 */

final class Rbac
{
    public const ROLES   = ['admin', 'hr', 'employee'];
    public const RANKS   = ['employee', 'team_leader', 'manager'];
    public const ACTIONS = ['view', 'create', 'edit', 'delete', 'approve', 'submit'];
    public const SCOPES  = ['all', 'department', 'team', 'own', 'none'];

    private const SCOPE_LEVEL = [
        'none'       => 0,
        'own'        => 1,
        'team'       => 2,
        'department' => 3,
        'all'        => 4,
    ];

    /** Scope a rank grants when the admin ticks an action. Fixed by design. */
    public const RANK_SCOPE = [
        'employee'    => 'own',
        'team_leader' => 'team',
        'manager'     => 'department',
    ];

    public const ROLE_SCOPE = [
        'admin'    => 'all',
        'hr'       => 'all',
        'employee' => 'own',
    ];

    /** Modules only an administrator can ever use. */
    public const ADMIN_ONLY = [
        'user_management',
        'audit_logs',
        'system_settings',
        'backup_management',
    ];

    /**
     * Catalog: module => label, group, description, actions[action => [label, help]]
     * Only real, enforced actions are listed.
     */
    public const CATALOG = [
        'dashboard' => [
            'label' => 'Dashboard', 'group' => 'Overview',
            'description' => 'Landing pages for each portal.',
            'actions' => [
                'view' => ['View', 'Open the dashboard'],
            ],
        ],
        'reports' => [
            'label' => 'Reports', 'group' => 'Overview',
            'description' => 'Company reports and summaries.',
            'actions' => [
                'view' => ['View', 'Open reports'],
            ],
        ],
        'employee_records' => [
            'label' => 'Employee Records', 'group' => 'People',
            'description' => 'Employee profiles, departments and positions.',
            'actions' => [
                'view'   => ['View', 'See employee profiles'],
                'create' => ['Add', 'Add a new employee'],
                'edit'   => ['Edit', 'Edit employees, departments and positions'],
                'delete' => ['Deactivate', 'Deactivate an employee'],
                'submit' => ['Update own', 'Update own profile photo and details'],
            ],
        ],
        'employee_onboarding' => [
            'label' => 'Onboarding', 'group' => 'People',
            'description' => 'New-hire onboarding and pre-employment documents.',
            'actions' => [
                'view'   => ['View', 'See onboarding progress'],
                'edit'   => ['Manage', 'Update steps, schedules and documents'],
                'submit' => ['Complete own', 'Complete own onboarding steps'],
            ],
        ],
        'recruitment' => [
            'label' => 'Recruitment', 'group' => 'People',
            'description' => 'Job vacancies, applicants and interviews.',
            'actions' => [
                'view'   => ['View', 'See vacancies and applicants'],
                'create' => ['Post jobs', 'Post a job vacancy'],
                'edit'   => ['Manage', 'Schedule interviews and move applicants'],
            ],
        ],
        'promotion_management' => [
            'label' => 'Promotions', 'group' => 'People',
            'description' => 'Promotion recommendations and approvals.',
            'actions' => [
                'view'    => ['View', 'See promotion requests'],
                'submit'  => ['Recommend', 'Recommend an employee for promotion'],
                'approve' => ['Decide', 'Approve or reject promotions'],
            ],
        ],
        'attendance' => [
            'label' => 'Attendance', 'group' => 'Time and leave',
            'description' => 'Time clock, schedules, overtime and attendance reports.',
            'actions' => [
                'view'    => ['View', 'See attendance, late and absence reports'],
                'create'  => ['Add punch', 'Add a manual time punch'],
                'edit'    => ['Schedules', 'Create, change and assign work schedules'],
                'delete'  => ['Delete schedule', 'Delete a work schedule'],
                'approve' => ['Overtime', 'Approve or reject overtime'],
                'submit'  => ['Clock in/out', 'Clock in/out and file overtime'],
            ],
        ],
        'leave_requests' => [
            'label' => 'Leave', 'group' => 'Time and leave',
            'description' => 'Leave types, balances and leave requests.',
            'actions' => [
                'view'    => ['View', 'See leave requests and balances'],
                'create'  => ['Leave types', 'Create leave types'],
                'edit'    => ['Balances', 'Allocate and adjust leave balances'],
                'approve' => ['Approve', 'Approve or reject leave requests'],
                'submit'  => ['File own', 'File and cancel own leave'],
            ],
        ],
        'payroll' => [
            'label' => 'Payroll', 'group' => 'Pay and benefits',
            'description' => 'Salaries, payroll periods, benefits and final pay.',
            'actions' => [
                'view'    => ['View', 'Open payroll, benefits and settlements'],
                'create'  => ['Run', 'Create periods, generate payslips, compute final pay'],
                'edit'    => ['Edit', 'Set salaries, benefit plans and assignments'],
                'approve' => ['Finalize', 'Finalize payroll, mark paid, release final pay'],
            ],
        ],
        'payslips' => [
            'label' => 'Payslips', 'group' => 'Pay and benefits',
            'description' => 'Reading payslips (employees only ever see their own).',
            'actions' => [
                'view' => ['View', 'Open payslips'],
            ],
        ],
        'user_management' => [
            'label' => 'User Management', 'group' => 'Administration',
            'description' => 'Accounts, invitations, roles and status.',
            'actions' => [
                'view'   => ['View', 'See user accounts'],
                'create' => ['Invite', 'Create accounts and send invitations'],
                'edit'   => ['Edit', 'Change roles, status and resend invitations'],
                'delete' => ['Delete', 'Delete pending accounts'],
            ],
        ],
        'audit_logs' => [
            'label' => 'Audit Trail', 'group' => 'Administration',
            'description' => 'Who did what, and when.',
            'actions' => [
                'view' => ['View', 'Open the audit trail'],
            ],
        ],
        'system_settings' => [
            'label' => 'Roles & Permissions', 'group' => 'Administration',
            'description' => 'This page: who can do what.',
            'actions' => [
                'view' => ['View', 'Open Roles & Permissions'],
                'edit' => ['Change', 'Change roles and permissions'],
            ],
        ],
        'backup_management' => [
            'label' => 'Backups', 'group' => 'Administration',
            'description' => 'Database backups and restore.',
            'actions' => [
                'view'    => ['View', 'See, download and verify backups'],
                'create'  => ['Run', 'Run a backup now'],
                'edit'    => ['Schedule', 'Change the backup schedule'],
                'delete'  => ['Delete', 'Delete a backup'],
                'approve' => ['Restore', 'Restore or test-restore a backup'],
            ],
        ],
    ];

    /** Kept for older code that reads Rbac::MODULES. */
    public const MODULES = [
        'dashboard' => 'Dashboard',
        'employee_records' => 'Employee Records',
        'employee_onboarding' => 'Employee Onboarding',
        'recruitment' => 'Recruitment',
        'attendance' => 'Attendance',
        'leave_requests' => 'Leave Requests',
        'payroll' => 'Payroll',
        'payslips' => 'Payslips',
        'promotion_management' => 'Promotion Management',
        'user_management' => 'User Management',
        'audit_logs' => 'Audit Logs',
        'reports' => 'Reports',
        'system_settings' => 'System Settings',
        'backup_management' => 'Backup Management',
    ];

    /**
     * Default grants. Used for brand-new modules, for "Reset to defaults" and
     * by the v2 migration. Admin is implicit (everything, scope all).
     */
    public const DEFAULT_ROLE_GRANTS = [
        'hr' => [
            'dashboard'            => ['view'],
            'reports'              => ['view'],
            'employee_records'     => ['view', 'create', 'edit', 'delete'],
            'employee_onboarding'  => ['view', 'edit'],
            'recruitment'          => ['view', 'create', 'edit'],
            'promotion_management' => ['view', 'approve'],
            'attendance'           => ['view', 'create', 'edit', 'delete', 'approve'],
            'leave_requests'       => ['view', 'create', 'edit', 'approve'],
            'payroll'              => ['view', 'create', 'edit', 'approve'],
            'payslips'             => ['view'],
        ],
        'employee' => [
            'dashboard'            => ['view'],
            'employee_records'     => ['view', 'submit'],
            'employee_onboarding'  => ['view', 'submit'],
            'attendance'           => ['view', 'submit'],
            'leave_requests'       => ['view', 'submit'],
            'payslips'             => ['view'],
            'promotion_management' => ['view'],
        ],
    ];

    public const DEFAULT_RANK_GRANTS = [
        'team_leader' => [
            'dashboard'            => ['view'],
            'reports'              => ['view'],
            'employee_records'     => ['view'],
            'attendance'           => ['view'],
            'leave_requests'       => ['view', 'approve'],
            'promotion_management' => ['view', 'submit'],
        ],
        'manager' => [
            'dashboard'            => ['view'],
            'reports'              => ['view'],
            'employee_records'     => ['view'],
            'attendance'           => ['view'],
            'leave_requests'       => ['view', 'approve'],
            'promotion_management' => ['view', 'submit', 'approve'],
        ],
    ];

    /**
     * Grants that earlier versions were missing and that the existing pages
     * need (clock-in, own profile photo, onboarding, recommendations).
     * The v2 migration applies these once.
     */
    public const MIGRATION_ROLE_GRANTS = [
        'employee' => [
            'employee_records'    => ['submit'],
            'employee_onboarding' => ['view', 'submit'],
            'attendance'          => ['submit'],
        ],
        'hr' => [
            'payroll'  => ['view', 'create', 'edit', 'approve'],
            'reports'  => ['view'],
        ],
    ];

    public const MIGRATION_RANK_GRANTS = [
        'team_leader' => ['promotion_management' => ['view', 'submit']],
        'manager'     => ['promotion_management' => ['view', 'submit', 'approve']],
    ];

    /** @var array<string, array<string, array<string, string>>>|null */
    private static ?array $matrix = null;
    /** @var array<string, array<string, array<string, array{effect:string,scope:string}>>>|null */
    private static ?array $rankMatrix = null;
    /** @var array<string, bool>|null */
    private static ?array $moduleActive = null;

    private static ?string $boundRank = null;
    private static array $idCache = [];

    // ─────────────────────────── normalizers ───────────────────────────

    public static function normalizeRole(mixed $role): string
    {
        return strtolower(trim((string) $role));
    }

    public static function normalizeRank(mixed $rank): string
    {
        $rank = strtolower(trim((string) $rank));
        return in_array($rank, self::RANKS, true) ? $rank : 'employee';
    }

    private static function normalizeAction(string $action): string
    {
        return strtolower(trim($action));
    }

    private static function normalizeModule(string $module): string
    {
        return strtolower(trim($module));
    }

    // ─────────────────────────── scope helpers ───────────────────────────

    public static function scopeLevel(string $scope): int
    {
        return self::SCOPE_LEVEL[$scope] ?? 0;
    }

    /** True when $have is at least as wide as $need. */
    public static function scopeAtLeast(string $have, string $need): bool
    {
        return self::scopeLevel($have) >= self::scopeLevel($need);
    }

    public static function maxScope(string $a, string $b): string
    {
        return self::scopeLevel($a) >= self::scopeLevel($b) ? $a : $b;
    }

    public static function catalogHasAction(string $module, string $action): bool
    {
        return isset(self::CATALOG[$module]['actions'][$action]);
    }

    public static function isAdminOnly(string $module): bool
    {
        return in_array($module, self::ADMIN_ONLY, true);
    }

    /**
     * Remember the verified account for the rest of this request so code that
     * calls Rbac::can() without a rank still honours the user's rank.
     */
    public static function bindAccount(array $account): void
    {
        self::$boundRank = self::normalizeRank($account['rank'] ?? 'employee');
    }

    // ─────────────────────────── loading ───────────────────────────

    /** Role permissions: role => module => action => scope. */
    public static function matrix(PDO $pdo): array
    {
        if (self::$matrix !== null) {
            return self::$matrix;
        }
        $matrix = [];
        try {
            $stmt = $pdo->query("
                SELECT r.role_key, m.module_key, p.permission_key, rp.data_scope
                FROM role_permissions rp
                INNER JOIN roles r ON r.id = rp.role_id
                INNER JOIN modules m ON m.id = rp.module_id
                INNER JOIN permissions p ON p.id = rp.permission_id
            ");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $role   = self::normalizeRole($row['role_key']);
                $module = self::normalizeModule($row['module_key']);
                $action = self::normalizeAction($row['permission_key']);
                $scope  = strtolower(trim((string) $row['data_scope']));
                if (!in_array($role, self::ROLES, true)
                    || !in_array($action, self::ACTIONS, true)
                    || !in_array($scope, self::SCOPES, true)) {
                    continue;
                }
                $matrix[$role][$module][$action] = $scope;
            }
        } catch (Throwable $e) {
            error_log('RBAC role permission loading failed: ' . $e->getMessage());
        }
        return self::$matrix = $matrix;
    }

    /** Rank permissions: rank => module => action => [effect, scope]. */
    public static function rankPermissions(PDO $pdo): array
    {
        if (self::$rankMatrix !== null) {
            return self::$rankMatrix;
        }
        $matrix = [];
        try {
            $stmt = $pdo->query("
                SELECT rp.rank_key, m.module_key, p.permission_key, rp.effect, rp.data_scope
                FROM rank_permissions rp
                INNER JOIN modules m ON m.id = rp.module_id
                INNER JOIN permissions p ON p.id = rp.permission_id
            ");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $rank   = self::normalizeRank($row['rank_key']);
                $module = self::normalizeModule($row['module_key']);
                $action = self::normalizeAction($row['permission_key']);
                $effect = strtolower(trim((string) $row['effect']));
                $scope  = strtolower(trim((string) $row['data_scope']));
                if (!in_array($action, self::ACTIONS, true)
                    || !in_array($effect, ['allow', 'deny'], true)
                    || !in_array($scope, self::SCOPES, true)) {
                    continue;
                }
                $matrix[$rank][$module][$action] = ['effect' => $effect, 'scope' => $scope];
            }
        } catch (Throwable $e) {
            error_log('RBAC rank permission loading failed: ' . $e->getMessage());
        }
        return self::$rankMatrix = $matrix;
    }

    /** Active flag per module (modules.is_active). */
    private static function moduleActiveMap(PDO $pdo): array
    {
        if (self::$moduleActive !== null) {
            return self::$moduleActive;
        }
        $map = [];
        try {
            $stmt = $pdo->query('SELECT module_key, is_active FROM modules');
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $map[self::normalizeModule($row['module_key'])] = (int) $row['is_active'] === 1;
            }
        } catch (Throwable $e) {
            error_log('RBAC module lookup failed: ' . $e->getMessage());
        }
        return self::$moduleActive = $map;
    }

    /** Clear caches. Call after saving permission changes. */
    public static function reset(): void
    {
        self::$matrix = null;
        self::$rankMatrix = null;
        self::$moduleActive = null;
        self::$idCache = [];
    }

    // ─────────────────────────── the decision ───────────────────────────

    /**
     * Effective data scope for an account, module and action.
     *
     * @param string|null $rank  Employee rank. Null = the rank bound for this
     *                           request by the guard (employee accounts only).
     */
    public static function scope(
        PDO $pdo,
        mixed $role,
        string $module,
        ?string $rank = null,
        string $ability = 'view'
    ): string {
        $role    = self::normalizeRole($role);
        $module  = self::normalizeModule($module);
        $ability = self::normalizeAction($ability);

        if (!isset(self::CATALOG[$module]) || !self::catalogHasAction($module, $ability)) {
            return 'none';
        }
        if (!in_array($role, self::ROLES, true)) {
            return 'none';
        }

        // Admin: everything, always.
        if ($role === 'admin') {
            return 'all';
        }

        // Admin-only modules are never available to anyone else.
        if (self::isAdminOnly($module)) {
            return 'none';
        }

        $scope = self::matrix($pdo)[$role][$module][$ability] ?? 'none';

        // Everyone with an account may open a dashboard (their own at least).
        if ($module === 'dashboard' && $ability === 'view' && self::scopeLevel($scope) < 1) {
            $scope = self::ROLE_SCOPE[$role] ?? 'own';
        }

        // Rank adds to the role (employee accounts only).
        if ($role === 'employee') {
            $rank = self::normalizeRank($rank ?? self::$boundRank ?? 'employee');
            $override = self::rankPermissions($pdo)[$rank][$module][$ability] ?? null;
            if ($override !== null) {
                if ($override['effect'] === 'deny') {
                    return 'none';
                }
                $scope = self::maxScope($scope, $override['scope']);
            }
        }

        return $scope;
    }

    public static function can(
        PDO $pdo,
        mixed $role,
        string $module,
        string $ability,
        ?string $rank = null
    ): bool {
        return self::scope($pdo, $role, $module, $rank, $ability) !== 'none';
    }

    /** True when the module exists, is switched on, and the account may view it. */
    public static function moduleEnabled(
        PDO $pdo,
        mixed $role,
        string $module,
        ?string $rank = null
    ): bool {
        $role   = self::normalizeRole($role);
        $module = self::normalizeModule($module);

        if (!isset(self::CATALOG[$module]) || !in_array($role, self::ROLES, true)) {
            return false;
        }
        if ($module !== 'dashboard') {
            $active = self::moduleActiveMap($pdo);
            if (empty($active[$module])) {
                return false;
            }
        }
        return self::can($pdo, $role, $module, 'view', $rank);
    }

    /**
     * Everything an account can do: module => action => scope.
     * Used by the "Check a user" preview and the smoke test.
     */
    public static function effective(PDO $pdo, string $role, string $rank = 'employee'): array
    {
        $out = [];
        foreach (self::CATALOG as $module => $def) {
            foreach (array_keys($def['actions']) as $action) {
                $out[$module][$action] = self::scope($pdo, $role, $module, $rank, $action);
            }
        }
        return $out;
    }

    // ─────────────────────────── whose records? ───────────────────────────

    /** Active direct reports of a manager / team leader. */
    public static function teamEmployeeIds(PDO $pdo, ?int $managerEmployeeId): array
    {
        if ($managerEmployeeId === null || $managerEmployeeId < 1) {
            return [];
        }
        $key = 'team:' . $managerEmployeeId;
        if (isset(self::$idCache[$key])) {
            return self::$idCache[$key];
        }
        try {
            $stmt = $pdo->prepare("
                SELECT id FROM employees
                WHERE manager_id = :manager_id AND employment_status = 'Active'
                ORDER BY id
            ");
            $stmt->execute(['manager_id' => $managerEmployeeId]);
            return self::$idCache[$key] = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) {
            error_log('RBAC team lookup failed: ' . $e->getMessage());
            return [];   // fail closed
        }
    }

    /** Active people in a department (optionally leaving one employee out). */
    public static function departmentEmployeeIds(PDO $pdo, ?int $departmentId, ?int $exceptEmployeeId = null): array
    {
        if ($departmentId === null || $departmentId < 1) {
            return [];
        }
        $key = 'dept:' . $departmentId . ':' . (int) $exceptEmployeeId;
        if (isset(self::$idCache[$key])) {
            return self::$idCache[$key];
        }
        try {
            $stmt = $pdo->prepare("
                SELECT id FROM employees
                WHERE department_id = :d AND employment_status = 'Active' AND id <> :x
                ORDER BY id
            ");
            $stmt->execute(['d' => $departmentId, 'x' => (int) $exceptEmployeeId]);
            return self::$idCache[$key] = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) {
            error_log('RBAC department lookup failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Employee ids an account may see for a given scope.
     *   all        -> null  (no filter)
     *   department -> people in the same department (and direct reports)
     *   team       -> direct reports
     *   own        -> only themselves
     *   none       -> nobody
     *
     * $account needs: employee_id, department_id (as returned by guard_account()).
     */
    public static function visibleEmployeeIds(PDO $pdo, array $account, string $scope): ?array
    {
        $me = isset($account['employee_id']) ? (int) $account['employee_id'] : 0;

        switch ($scope) {
            case 'all':
                return null;
            case 'department':
                $ids = array_merge(
                    self::departmentEmployeeIds($pdo, $account['department_id'] ?? null, $me ?: null),
                    self::teamEmployeeIds($pdo, $me ?: null)
                );
                return array_values(array_unique(array_map('intval', $ids)));
            case 'team':
                return self::teamEmployeeIds($pdo, $me ?: null);
            case 'own':
                return $me > 0 ? [$me] : [];
            default:
                return [];
        }
    }

    /** May this account touch one specific employee's records at this scope? */
    public static function canAccessEmployee(PDO $pdo, array $account, string $scope, int $targetEmployeeId): bool
    {
        if ($targetEmployeeId < 1 || $scope === 'none') {
            return false;
        }
        $ids = self::visibleEmployeeIds($pdo, $account, $scope);
        return $ids === null || in_array($targetEmployeeId, $ids, true);
    }

    /** Older name, kept so existing calls keep working. */
    public static function isTeamMember(PDO $pdo, ?int $managerEmployeeId, int $employeeId): bool
    {
        return $employeeId > 0
            && in_array($employeeId, self::teamEmployeeIds($pdo, $managerEmployeeId), true);
    }

    public static function isSuperAdmin(mixed $role): bool
    {
        return self::normalizeRole($role) === 'admin';
    }

    public static function canManageBackups(mixed $role): bool
    {
        return self::isSuperAdmin($role);
    }

    // ─────────────────────────── defaults / migration ───────────────────────────

    /**
     * Create missing roles, actions and modules, and install default grants.
     *
     * $reset = false : additive. A (role, module) that already has any rows is
     *                  left exactly as the admin configured it.
     * $reset = true  : delete HR / employee / rank grants and restore defaults.
     *
     * @return array<string,int>
     */
    public static function installDefaults(PDO $pdo, bool $reset = false): array
    {
        $stats = ['modules_added' => 0, 'role_rows' => 0, 'rank_rows' => 0, 'reset' => $reset ? 1 : 0];
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }

        try {
            foreach ([['admin', 'Administrator', 1], ['hr', 'HR Staff', 1], ['employee', 'Employee', 0]] as [$k, $n, $p]) {
                $pdo->prepare('INSERT IGNORE INTO roles (role_key, role_name, is_protected) VALUES (?, ?, ?)')
                    ->execute([$k, $n, $p]);
            }
            foreach (self::ACTIONS as $a) {
                $pdo->prepare('INSERT IGNORE INTO permissions (permission_key, permission_name) VALUES (?, ?)')
                    ->execute([$a, ucfirst($a)]);
            }
            $sort = 1;
            foreach (self::CATALOG as $key => $def) {
                $st = $pdo->prepare('SELECT id FROM modules WHERE module_key = ?');
                $st->execute([$key]);
                if ($st->fetchColumn() === false) {
                    $pdo->prepare('INSERT INTO modules (module_key, module_name, is_active, sort_order) VALUES (?, ?, 1, ?)')
                        ->execute([$key, $def['label'], $sort]);
                    $stats['modules_added']++;
                }
                $sort++;
            }

            $roleId = self::idMap($pdo, 'roles', 'role_key');
            $modId  = self::idMap($pdo, 'modules', 'module_key');
            $permId = self::idMap($pdo, 'permissions', 'permission_key');

            if ($reset) {
                foreach (['hr', 'employee'] as $r) {
                    $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId[$r]]);
                }
                $pdo->exec('DELETE FROM rank_permissions');
            }

            // Admin: every catalog action, scope all.
            $up = $pdo->prepare("
                INSERT INTO role_permissions (role_id, module_id, permission_id, data_scope)
                VALUES (?, ?, ?, 'all')
                ON DUPLICATE KEY UPDATE data_scope = 'all'
            ");
            foreach (self::CATALOG as $module => $def) {
                foreach (array_keys($def['actions']) as $action) {
                    $up->execute([$roleId['admin'], $modId[$module], $permId[$action]]);
                }
            }

            // HR and employee roles.
            $ins = $pdo->prepare("
                INSERT IGNORE INTO role_permissions (role_id, module_id, permission_id, data_scope)
                VALUES (?, ?, ?, ?)
            ");
            foreach (self::DEFAULT_ROLE_GRANTS as $role => $modules) {
                foreach ($modules as $module => $actions) {
                    $cnt = $pdo->prepare('SELECT COUNT(*) FROM role_permissions WHERE role_id = ? AND module_id = ?');
                    $cnt->execute([$roleId[$role], $modId[$module]]);
                    if ((int) $cnt->fetchColumn() > 0) {
                        continue;   // admin already configured this module
                    }
                    foreach ($actions as $action) {
                        $ins->execute([$roleId[$role], $modId[$module], $permId[$action], self::ROLE_SCOPE[$role]]);
                        $stats['role_rows'] += $ins->rowCount();
                    }
                }
            }

            // Rank grants.
            $insR = $pdo->prepare("
                INSERT IGNORE INTO rank_permissions (rank_key, module_id, permission_id, effect, data_scope)
                VALUES (?, ?, ?, 'allow', ?)
            ");
            foreach (self::DEFAULT_RANK_GRANTS as $rank => $modules) {
                foreach ($modules as $module => $actions) {
                    $cnt = $pdo->prepare('SELECT COUNT(*) FROM rank_permissions WHERE rank_key = ? AND module_id = ?');
                    $cnt->execute([$rank, $modId[$module]]);
                    if ((int) $cnt->fetchColumn() > 0) {
                        continue;
                    }
                    foreach ($actions as $action) {
                        $insR->execute([$rank, $modId[$module], $permId[$action], self::RANK_SCOPE[$rank]]);
                        $stats['rank_rows'] += $insR->rowCount();
                    }
                }
            }

            if ($ownTx) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        self::reset();
        return $stats;
    }

    /**
     * One-time repairs for databases built with the older permission page.
     * Returns a list of human-readable lines describing what changed.
     */
    public static function migrateToV2(PDO $pdo): array
    {
        $log = [];
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }
        try {
            $log[] = 'Defaults installed: ' . json_encode(self::installDefaults($pdo, false));

            $roleId = self::idMap($pdo, 'roles', 'role_key');
            $modId  = self::idMap($pdo, 'modules', 'module_key');
            $permId = self::idMap($pdo, 'permissions', 'permission_key');

            // 1. Role scopes are fixed per role.
            $n = $pdo->prepare("UPDATE role_permissions SET data_scope = 'own' WHERE role_id = ? AND data_scope IN ('all','department','team')");
            $n->execute([$roleId['employee']]);
            $log[] = 'Employee role: ' . $n->rowCount() . ' row(s) set to scope "own".';

            $n = $pdo->prepare("UPDATE role_permissions SET data_scope = 'all' WHERE role_id = ? AND data_scope IN ('department','team','own')");
            $n->execute([$roleId['hr']]);
            $log[] = 'HR role: ' . $n->rowCount() . ' row(s) set to scope "all".';

            // 2. Rank rows: "deny" used to mean "box not ticked". It now means an explicit block, so clear the old ones.
            $n = $pdo->exec("DELETE FROM rank_permissions WHERE effect = 'deny'");
            $log[] = "Rank permissions: removed {$n} old 'deny' row(s) (they meant 'not ticked').";

            foreach (self::RANK_SCOPE as $rank => $scope) {
                $n = $pdo->prepare("UPDATE rank_permissions SET data_scope = ? WHERE rank_key = ? AND effect = 'allow'");
                $n->execute([$scope, $rank]);
            }
            $log[] = 'Rank permissions: scopes normalised (manager=department, team_leader=team, employee=own).';

            // 3. Admin-only modules cannot be held by hr / employee.
            foreach (self::ADMIN_ONLY as $module) {
                if (!isset($modId[$module])) {
                    continue;
                }
                $n = $pdo->prepare('DELETE FROM role_permissions WHERE module_id = ? AND role_id IN (?, ?)');
                $n->execute([$modId[$module], $roleId['hr'], $roleId['employee']]);
                $m = $pdo->prepare('DELETE FROM rank_permissions WHERE module_id = ?');
                $m->execute([$modId[$module]]);
                if ($n->rowCount() > 0) {
                    $log[] = "Admin-only module '{$module}': removed {$n->rowCount()} HR/employee grant(s).";
                }
            }

            // 4. Grants the existing pages need but older defaults did not include.
            $set = $pdo->prepare("
                INSERT INTO role_permissions (role_id, module_id, permission_id, data_scope)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE data_scope = IF(data_scope = 'none', VALUES(data_scope), data_scope)
            ");
            $added = 0;
            foreach (self::MIGRATION_ROLE_GRANTS as $role => $modules) {
                foreach ($modules as $module => $actions) {
                    foreach ($actions as $action) {
                        $set->execute([$roleId[$role], $modId[$module], $permId[$action], self::ROLE_SCOPE[$role]]);
                        $added += $set->rowCount() > 0 ? 1 : 0;
                    }
                }
            }
            $setR = $pdo->prepare("
                INSERT INTO rank_permissions (rank_key, module_id, permission_id, effect, data_scope)
                VALUES (?, ?, ?, 'allow', ?)
                ON DUPLICATE KEY UPDATE effect = 'allow', data_scope = VALUES(data_scope)
            ");
            foreach (self::MIGRATION_RANK_GRANTS as $rank => $modules) {
                foreach ($modules as $module => $actions) {
                    foreach ($actions as $action) {
                        $setR->execute([$rank, $modId[$module], $permId[$action], self::RANK_SCOPE[$rank]]);
                        $added++;
                    }
                }
            }
            $log[] = "Required grants applied or confirmed: {$added}.";

            if ($ownTx) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        self::reset();
        return $log;
    }

    // ─────────────────────────── editing (used by admin/permissions.php) ───────────────────────────

    /** Subjects an administrator can edit: role hr / employee, rank team_leader / manager. */
    public static function isEditableSubject(string $type, string $key): bool
    {
        return ($type === 'role' && in_array($key, ['hr', 'employee'], true))
            || ($type === 'rank' && in_array($key, ['team_leader', 'manager'], true));
    }

    /**
     * Current setting of every module/action for one subject.
     *   role : 'allow' | 'none'
     *   rank : 'allow' | 'deny' | 'inherit'
     *
     * @return array<string, array<string, string>>
     */
    public static function currentCells(PDO $pdo, string $type, string $key): array
    {
        self::reset();
        $out = [];
        $matrix = self::matrix($pdo);
        $ranks  = self::rankPermissions($pdo);

        foreach (self::CATALOG as $module => $def) {
            foreach (array_keys($def['actions']) as $action) {
                if ($type === 'role') {
                    $scope = $matrix[$key][$module][$action] ?? 'none';
                    $out[$module][$action] = $scope !== 'none' ? 'allow' : 'none';
                } else {
                    $row = $ranks[$key][$module][$action] ?? null;
                    $out[$module][$action] = $row === null ? 'inherit' : ($row['effect'] === 'deny' ? 'deny' : 'allow');
                }
            }
        }
        return $out;
    }

    /**
     * Save one subject. Returns the list of changes:
     * [ [module, action, from, to], ... ]  (empty when nothing changed).
     *
     * Rules that protect against lock-outs:
     *  - only hr / employee roles and team_leader / manager ranks are editable
     *  - admin-only modules are never written
     *  - "dashboard > view" stays on for roles
     *  - only actions that exist in the catalog are written
     */
    public static function saveSubject(PDO $pdo, string $type, string $key, array $cells): array
    {
        if (!self::isEditableSubject($type, $key)) {
            throw new RuntimeException('This role or rank cannot be edited.');
        }

        $current = self::currentCells($pdo, $type, $key);
        $allowedValues = $type === 'role' ? ['allow', 'none'] : ['allow', 'deny', 'inherit'];
        $changes = [];

        foreach (self::CATALOG as $module => $def) {
            if (self::isAdminOnly($module)) {
                continue;
            }
            foreach (array_keys($def['actions']) as $action) {
                $new = $cells[$module][$action] ?? $current[$module][$action];
                if (!is_string($new) || !in_array($new, $allowedValues, true)) {
                    throw new RuntimeException("Invalid value for {$module} > {$action}.");
                }
                if ($type === 'role' && $module === 'dashboard' && $action === 'view') {
                    $new = 'allow';
                }
                if ($new !== $current[$module][$action]) {
                    $changes[] = [$module, $action, $current[$module][$action], $new];
                }
            }
        }
        if (!$changes) {
            return [];
        }

        $roleId = self::idMap($pdo, 'roles', 'role_key');
        $modId  = self::idMap($pdo, 'modules', 'module_key');
        $permId = self::idMap($pdo, 'permissions', 'permission_key');

        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }
        try {
            foreach ($changes as [$module, $action, $from, $to]) {
                if (!isset($modId[$module], $permId[$action])) {
                    throw new RuntimeException("Module or action missing in the database: {$module} > {$action}. Run the RBAC migration.");
                }
                if ($type === 'role') {
                    if ($to === 'allow') {
                        $pdo->prepare("
                            INSERT INTO role_permissions (role_id, module_id, permission_id, data_scope)
                            VALUES (?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE data_scope = VALUES(data_scope)
                        ")->execute([$roleId[$key], $modId[$module], $permId[$action], self::ROLE_SCOPE[$key]]);
                    } else {
                        $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ? AND module_id = ? AND permission_id = ?')
                            ->execute([$roleId[$key], $modId[$module], $permId[$action]]);
                    }
                } else {
                    if ($to === 'inherit') {
                        $pdo->prepare('DELETE FROM rank_permissions WHERE rank_key = ? AND module_id = ? AND permission_id = ?')
                            ->execute([$key, $modId[$module], $permId[$action]]);
                    } else {
                        $pdo->prepare("
                            INSERT INTO rank_permissions (rank_key, module_id, permission_id, effect, data_scope)
                            VALUES (?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE effect = VALUES(effect), data_scope = VALUES(data_scope)
                        ")->execute([$key, $modId[$module], $permId[$action], $to, $to === 'allow' ? self::RANK_SCOPE[$key] : 'none']);
                    }
                }
            }
            if ($ownTx) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        self::reset();
        return $changes;
    }

    /** Restore the defaults for ONE subject. Returns the number of rows written. */
    public static function resetSubject(PDO $pdo, string $type, string $key): int
    {
        if (!self::isEditableSubject($type, $key)) {
            throw new RuntimeException('This role or rank cannot be reset.');
        }
        $roleId = self::idMap($pdo, 'roles', 'role_key');
        $modId  = self::idMap($pdo, 'modules', 'module_key');
        $permId = self::idMap($pdo, 'permissions', 'permission_key');
        $written = 0;

        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }
        try {
            if ($type === 'role') {
                $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId[$key]]);
                foreach ((self::DEFAULT_ROLE_GRANTS[$key] ?? []) as $module => $actions) {
                    foreach ($actions as $action) {
                        $pdo->prepare('INSERT INTO role_permissions (role_id, module_id, permission_id, data_scope) VALUES (?, ?, ?, ?)')
                            ->execute([$roleId[$key], $modId[$module], $permId[$action], self::ROLE_SCOPE[$key]]);
                        $written++;
                    }
                }
            } else {
                $pdo->prepare('DELETE FROM rank_permissions WHERE rank_key = ?')->execute([$key]);
                foreach ((self::DEFAULT_RANK_GRANTS[$key] ?? []) as $module => $actions) {
                    foreach ($actions as $action) {
                        $pdo->prepare("INSERT INTO rank_permissions (rank_key, module_id, permission_id, effect, data_scope) VALUES (?, ?, ?, 'allow', ?)")
                            ->execute([$key, $modId[$module], $permId[$action], self::RANK_SCOPE[$key]]);
                        $written++;
                    }
                }
            }
            if ($ownTx) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        self::reset();
        return $written;
    }

    /**
     * Runs the RBAC v2 migration once per database (tracked in rbac_schema_version).
     * Returns the log lines, or an empty array when it was already applied.
     */
    public static function applyPendingMigrations(PDO $pdo, bool $force = false): array
    {
        try {
            $done = (int) $pdo->query('SELECT COUNT(*) FROM rbac_schema_version WHERE version = 2')->fetchColumn() > 0;
        } catch (Throwable $e) {
            // first run: the tracking table does not exist yet
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS rbac_schema_version (
                    version INT NOT NULL PRIMARY KEY,
                    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $done = false;
        }
        if ($done && !$force) {
            return [];
        }
        $log = self::migrateToV2($pdo);
        $pdo->exec('INSERT IGNORE INTO rbac_schema_version (version) VALUES (2)');
        return $log;
    }

    /** @return array<string,int> key => id */
    private static function idMap(PDO $pdo, string $table, string $keyColumn): array
    {
        $map = [];
        foreach ($pdo->query("SELECT id, {$keyColumn} AS k FROM {$table}")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(string) $row['k']] = (int) $row['id'];
        }
        return $map;
    }
}
