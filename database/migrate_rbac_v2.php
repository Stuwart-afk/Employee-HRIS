<?php

/**
 * RBAC v2 migration (CLI).
 *
 * The app also runs this by itself the first time it starts after the new
 * files are installed (see config/database.php), so you only need this script
 * if you set HRIS_RBAC_AUTOMIGRATE=0 or want to see exactly what changed.
 *
 *   php database/migrate_rbac_v2.php             run once (does nothing if already applied)
 *   php database/migrate_rbac_v2.php --force     run the repairs again
 *   php database/migrate_rbac_v2.php --reset     restore ALL default permissions (destructive)
 *
 * What it does:
 *   - creates missing roles, actions and modules
 *   - sets role scopes (HR = all, Employee = own) and rank scopes
 *   - removes old rank "deny" rows (they only ever meant "box not ticked")
 *   - removes HR / employee grants on admin-only modules
 *   - adds the grants the existing pages need (clock-in, own photo, onboarding, recommendations)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

putenv('HRIS_RBAC_AUTOMIGRATE=0');   // this script does the migration itself
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/Rbac.php';

if (!($pdo instanceof PDO)) {
    fwrite(STDERR, "No database connection.\n");
    exit(1);
}

$name = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($name === '' || preg_match('/prod|production|live/i', $name)) {
    fwrite(STDERR, "Refusing to run on database '{$name}'. Remove this check only if you are sure.\n");
    exit(1);
}

$args = $argv ?? [];

if (in_array('--reset', $args, true)) {
    $stats = Rbac::installDefaults($pdo, true);
    echo "Defaults restored: " . json_encode($stats) . "\n";
    Rbac::migrateToV2($pdo);
    exit(0);
}

$log = Rbac::applyPendingMigrations($pdo, in_array('--force', $args, true));
if (!$log) {
    echo "RBAC v2 was already applied. Use --force to run the repairs again.\n";
    exit(0);
}
echo "RBAC v2 applied:\n";
foreach ($log as $line) {
    echo "  - {$line}\n";
}
