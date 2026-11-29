<?php

/**
 * Page map: which permission each page needs.
 *
 * This is documentation that the system also USES:
 *   - Roles & Permissions > "Page map" shows who can open each page
 *   - tests/rbac_smoke.php checks that every page really enforces it
 *
 * When you protect a new page, add one line here.
 *
 * Each entry: [url, title, module, ability, minScope, roles, portal]
 */
final class RbacPages
{
    public const ALL = [
        // ── Administration (admin only) ─────────────────────────────
        ['/admin/dashboard.php',          'Admin dashboard',        'user_management',      'view',    'all',  ['admin'], 'Administration'],
        ['/admin/users.php',              'User management',        'user_management',      'view',    'all',  ['admin'], 'Administration'],
        ['/admin/create_user.php',        'Create user',            'user_management',      'create',  'all',  ['admin'], 'Administration'],
        ['/admin/audit_logs.php',         'Audit trail',            'audit_logs',           'view',    'all',  ['admin'], 'Administration'],
        ['/admin/permissions.php',        'Roles & Permissions',    'system_settings',      'view',    'all',  ['admin'], 'Administration'],
        ['/admin/backup_management.php',  'Backup management',      'backup_management',    'view',    'all',  ['admin'], 'Administration'],

        // ── HR portal (admin + hr) ──────────────────────────────────
        ['/hr/dashboard.php',             'HR dashboard',           'dashboard',            'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/report.php',                'Reports',                'reports',              'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/employees.php',             'Employees',              'employee_records',     'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/view_employee.php',         'Employee profile',       'employee_records',     'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/add_employee.php',          'Add employee',           'employee_records',     'create',  'all',  ['admin', 'hr'], 'HR'],
        ['/hr/edit_employee.php',         'Edit employee',          'employee_records',     'edit',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/department.php',            'Departments',            'employee_records',     'edit',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/position.php',              'Positions',              'employee_records',     'edit',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/recruitment.php',           'Recruitment',            'recruitment',          'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/onboarding.php',            'Onboarding',             'employee_onboarding',  'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/onboarding_documents.php',  'Pre-employment docs',    'employee_onboarding',  'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/promotion_requests.php',    'Promotion approvals',    'promotion_management', 'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/daily_attendance.php',      'Daily attendance',       'attendance',           'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/attendance_records.php',    'Attendance records',     'attendance',           'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/late_absence_monitoring.php', 'Late & absence',       'attendance',           'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/attendance_reports.php',    'Attendance reports',     'attendance',           'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/overtime.php',              'Overtime management',    'attendance',           'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/schedule_management.php',   'Schedules',              'attendance',           'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/leave_management.php',      'Leave management',       'leave_requests',       'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/payroll.php',               'Payroll',                'payroll',              'view',    'all',  ['admin', 'hr'], 'HR'],
        ['/hr/benefits.php',              'Benefits & separation',  'payroll',              'view',    'all',  ['admin', 'hr'], 'HR'],

        // ── Team leader / manager portal ────────────────────────────
        ['/manager/dashboard.php',        'Team overview',          'dashboard',            'view',    'team', ['employee'], 'My team'],
        ['/manager/team.php',             'My team',                'employee_records',     'view',    'team', ['employee'], 'My team'],
        ['/manager/leave_requests.php',   'Team leave',             'leave_requests',       'view',    'team', ['employee'], 'My team'],
        ['/manager/attendance.php',       'Team attendance',        'attendance',           'view',    'team', ['employee'], 'My team'],
        ['/employee/team.php',            'Team members',           'employee_records',     'view',    'team', ['employee'], 'My team'],
        ['/employee/team_leave.php',      'Team leave (approve)',   'leave_requests',       'view',    'team', ['employee'], 'My team'],
        ['/employee/promotion_requests.php', 'Promotion requests',  'promotion_management', 'view',    'team', ['employee'], 'My team'],

        // ── Employee self-service ───────────────────────────────────
        ['/employee/dashboard.php',       'My dashboard',           'dashboard',            'view',    'own',  ['employee'], 'Employee'],
        ['/employee/attendance.php',      'My attendance',          'attendance',           'view',    'own',  ['employee'], 'Employee'],
        ['/employee/overtime.php',        'My overtime',            'attendance',           'view',    'own',  ['employee'], 'Employee'],
        ['/employee/file_leave.php',      'File leave',             'leave_requests',       'submit',  'own',  ['employee'], 'Employee'],
        ['/employee/leave_history.php',   'My leave',               'leave_requests',       'view',    'own',  ['employee'], 'Employee'],
        ['/employee/payslips.php',        'My payslips',            'payslips',             'view',    'own',  ['employee'], 'Employee'],
        ['/employee/profile.php',         'My profile',             'employee_records',     'view',    'own',  ['employee'], 'Employee'],
        ['/employee/onboarding.php',      'My onboarding',          'employee_onboarding',  'view',    'own',  ['employee'], 'Employee'],
    ];

    /**
     * Who is each subject in the page map and the smoke test?
     * subject => [role, rank, label]
     */
    public const SUBJECTS = [
        'admin'       => ['admin',    null,          'Admin'],
        'hr'          => ['hr',       null,          'HR'],
        'employee'    => ['employee', 'employee',    'Employee'],
        'team_leader' => ['employee', 'team_leader', 'Team leader'],
        'manager'     => ['employee', 'manager',     'Manager'],
    ];

    /** May this subject open this page right now? */
    public static function canOpen(PDO $pdo, string $subject, array $page): bool
    {
        [$role, $rank] = self::SUBJECTS[$subject];
        return self::canOpenAs($pdo, $role, $rank, $page);
    }

    /** May an account with this role and rank open this page right now? */
    public static function canOpenAs(PDO $pdo, string $role, ?string $rank, array $page): bool
    {
        [, , $module, $ability, $minScope, $roles] = $page;

        $allowedRoles = array_map(
            static fn($r) => $r === 'manager' ? 'employee' : $r,
            $roles
        );
        if (!in_array($role, $allowedRoles, true)) {
            return false;
        }
        $scope = Rbac::scope($pdo, $role, $module, $rank, $ability);
        return $scope !== 'none' && Rbac::scopeAtLeast($scope, $minScope);
    }
}
