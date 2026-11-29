<?php /* Admin dashboard panel: activity. Variables come from adash_collect(). */ ?>
<?php if ($canAudit): ?>
    <article class="adash-panel adash-activity-panel">
        <div class="panel-heading">
            <div>
                <p class="panel-kicker">Traceability</p>
                <h2>Audit activity</h2>
            </div>
            <a class="panel-link" href="/admin/audit_logs.php">View all <i class="bi bi-arrow-up-right"></i></a>
        </div>
        <div class="audit-tiles">
            <div><strong><?= adash_num($audit24h) ?></strong><span>events · 24 h</span></div>
            <div><strong><?= adash_num($logins24h) ?></strong><span>sign-ins · 24 h</span></div>
            <div class="<?= $failedLogins24h > 0 ? 'is-warn' : '' ?>"><strong><?= adash_num($failedLogins24h) ?></strong><span>failed sign-ins · 24 h</span></div>
            <div class="<?= $sensitive7d > 0 ? 'is-warn' : '' ?>"><strong><?= adash_num($sensitive7d) ?></strong><span>sensitive actions · 7 d</span></div>
        </div>
        <div class="activity-split">
            <div class="chart-wrap chart-small"><canvas id="auditChart" aria-label="Audit events over the last seven days" role="img"></canvas></div>
            <div class="activity-list">
                <?php if (empty($recentAudit)): ?><p class="adash-empty">No audit activity recorded yet.</p><?php else: foreach ($recentAudit as $entry): $tone = adash_action_tone((string)$entry['action']); ?>
                    <div class="activity-row">
                        <span class="activity-icon <?= h($tone) ?>"><i class="bi bi-dot"></i></span>
                        <div><strong><?= h(adash_action_label((string)$entry['action'])) ?></strong><small><?= h($entry['actor'] ?? 'System') ?> · <?= h(str_replace('_', ' ', (string)($entry['entity_type'] ?? 'System'))) ?></small></div>
                        <time title="<?= h(date('M j, Y g:i A', strtotime((string)$entry['created_at']))) ?>"><?= h(adash_ago($entry['created_at'])) ?></time>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </article>
<?php endif; ?>
