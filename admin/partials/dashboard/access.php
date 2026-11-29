<?php /* Admin dashboard panel: access. Variables come from adash_collect(). */ ?>
<article class="adash-panel adash-access-panel">
    <div class="panel-heading">
        <div>
            <p class="panel-kicker">Identity &amp; access</p>
            <h2>Accounts by role</h2>
        </div>
        <a class="panel-link" href="/admin/users.php">Users <i class="bi bi-arrow-up-right"></i></a>
    </div>
    <?php if (empty($roleMix)): ?>
        <p class="adash-empty">No active accounts found.</p>
    <?php else: ?>
        <div class="stack-bar">
            <?php foreach ($roleMix as $i => $role): ?><i class="role-<?= $i % 5 ?>" style="width:<?= adash_pct((int)$role['total'], $roleTotal) ?>%" title="<?= h($role['label']) ?>: <?= adash_num($role['total']) ?>"></i><?php endforeach; ?>
        </div>
        <div class="role-legend">
            <?php foreach ($roleMix as $i => $role): ?><span><i class="role-<?= $i % 5 ?>"></i><?= h($role['label']) ?> <b><?= adash_num($role['total']) ?></b></span><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="stat-list">
        <a href="/admin/users.php" class="stat-row"><span><i class="bi bi-broadcast"></i> Online now</span><strong><?= adash_num($onlineUsers) ?></strong></a>
        <a href="/admin/users.php" class="stat-row"><span><i class="bi bi-person-check"></i> Active in last 24 hours</span><strong><?= adash_num($active24hUsers) ?></strong></a>
        <a href="/admin/users.php" class="stat-row <?= $pendingSetupUsers > 0 ? 'warn' : '' ?>"><span><i class="bi bi-person-lock"></i> Awaiting account setup</span><strong><?= adash_num($pendingSetupUsers) ?></strong></a>
        <a href="/admin/users.php" class="stat-row <?= $expiredInvites > 0 ? 'warn' : '' ?>"><span><i class="bi bi-envelope-exclamation"></i> Expired invitations</span><strong><?= adash_num($expiredInvites) ?></strong></a>
        <a href="/admin/users.php" class="stat-row"><span><i class="bi bi-person-slash"></i> Inactive accounts</span><strong><?= adash_num($inactiveUsers) ?></strong></a>
        <a href="/admin/users.php" class="stat-row"><span><i class="bi bi-shield-check"></i> Active administrators</span><strong><?= adash_num($activeAdmins) ?></strong></a>
    </div>
</article>
