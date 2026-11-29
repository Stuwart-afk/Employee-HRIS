<?php
/**
 * Variables supplied by adash_collect() through adash_render() (extract()).
 * These annotations only help the editor; they do not change behaviour.
 *
 * @var int    $audit24h
 * @var bool   $backupEnabled
 * @var string $backupFrequency
 * @var bool   $backupStale
 * @var bool   $canAudit
 * @var bool   $canBackups
 * @var int    $failedLogins24h
 * @var int    $failedLogins7d
 * @var bool   $hasBackupTables
 * @var array  $lastGoodBackup
 * @var array  $lastRestore
 */
?>
<?php if ($canAudit || $canBackups): ?>
    <article class="adash-panel adash-security-panel">
        <div class="panel-heading">
            <div>
                <p class="panel-kicker">Governance &amp; resilience</p>
                <h2>System health</h2>
            </div>
            <?php if ($canBackups): ?><a class="panel-link" href="/admin/backup_management.php">Backups <i class="bi bi-arrow-up-right"></i></a><?php endif; ?>
        </div>
        <div class="health-list">
            <?php if ($canAudit): ?>
                <div class="health-row"><span class="health-icon teal"><i class="bi bi-activity"></i></span><div><strong><?= adash_num($audit24h) ?> audit events</strong><small>recorded in the last 24 hours</small></div><em class="health-ok">Tracked</em></div>
                <div class="health-row"><span class="health-icon <?= $failedLogins24h > 0 ? 'danger' : 'green' ?>"><i class="bi bi-shield-exclamation"></i></span><div><strong><?= adash_num($failedLogins24h) ?> failed sign-ins</strong><small><?= adash_num($failedLogins7d) ?> in the last 7 days</small></div><em class="<?= $failedLogins24h >= 5 ? 'health-warn' : 'health-ok' ?>"><?= $failedLogins24h >= 5 ? 'Review' : 'Normal' ?></em></div>
            <?php endif; ?>
            <?php if ($hasBackupTables): ?>
                <div class="health-row"><span class="health-icon blue"><i class="bi bi-database-check"></i></span><div><strong><?= $backupEnabled ? 'Automatic backup · ' . h(ucfirst($backupFrequency)) : 'Backup schedule disabled' ?></strong><small><?= !empty($lastGoodBackup['completed_at']) ? 'Last success ' . h(adash_ago_seconds($lastGoodBackup['age_seconds'] ?? null)) . ' · ' . h(adash_bytes($lastGoodBackup['file_size_bytes'] ?? 0)) : 'No successful backup on record' ?></small></div><em class="<?= ($backupEnabled && !$backupStale) ? 'health-ok' : 'health-warn' ?>"><?= ($backupEnabled && !$backupStale) ? 'Ready' : 'Action' ?></em></div>
                <?php if (!empty($lastRestore)): ?>
                    <div class="health-row"><span class="health-icon <?= ($lastRestore['status'] ?? '') === 'failed' ? 'danger' : 'green' ?>"><i class="bi bi-arrow-counterclockwise"></i></span><div><strong>Last restore: <?= h(ucfirst((string)($lastRestore['status'] ?? 'unknown'))) ?></strong><small><?= h(adash_ago_seconds($lastRestore['age_seconds'] ?? null)) ?></small></div><em class="<?= ($lastRestore['status'] ?? '') === 'failed' ? 'health-warn' : 'health-ok' ?>"><?= ($lastRestore['status'] ?? '') === 'failed' ? 'Review' : 'OK' ?></em></div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </article>
<?php endif; ?>
