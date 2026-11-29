<?php
// classes/BackupAuth.php
// Authentication and authorization for all backup endpoints.

require_once __DIR__ . '/../authentication/guard.php';

// Which backup permission does this endpoint need?
//   view    - list, download, verify, status, settings screen
//   create  - run a backup now
//   edit    - save the schedule
//   delete  - delete a backup
//   approve - restore / test restore
$backupAbilities = [
    'create'        => 'create',
    'delete'        => 'delete',
    'save_settings' => 'edit',
    'restore'       => 'approve',
    'restore_test'  => 'approve',
];
$backupAbility = $backupAbilities[basename((string)($_SERVER['SCRIPT_NAME'] ?? ''), '.php')] ?? 'view';

// Verify the logged-in account against the database and the permission matrix.
$account = require_access('backup_management', $backupAbility, 'all', ['admin']);

// Only administrators (Super Admins for now) can manage backups.
if (!Rbac::canManageBackups($account['role'] ?? '')) {
    guard_forbidden(
        $account['role'] ?? null,
        'Only the Super Admin can access Backup Management.'
    );
}
