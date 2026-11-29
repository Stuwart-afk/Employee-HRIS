<?php /* Admin dashboard panel: queues. Variables come from adash_collect(). */ ?>
<article class="adash-panel adash-queue-panel">
    <div class="panel-heading">
        <div>
            <p class="panel-kicker">Pending decisions</p>
            <h2>Approval queues</h2>
        </div>
        <span class="panel-badge"><?= adash_num($totalQueue) ?> open</span>
    </div>
    <div class="queue-list">
        <?php foreach ($queues as $q): ?>
            <a href="<?= h($q['href']) ?>" class="queue-row">
                <span class="queue-dot <?= h($q['tone']) ?>"></span>
                <span class="queue-label"><?= h($q['label']) ?><?php if ($q['note'] !== ''): ?><small><?= h($q['note']) ?></small><?php endif; ?></span>
                <strong><?= adash_num($q['count']) ?></strong>
                <span class="queue-bar"><i class="<?= h($q['tone']) ?>" style="width:<?= adash_pct((int)$q['count'], $queueMax) ?>%"></i></span>
            </a>
        <?php endforeach; ?>
    </div>
    <?php if ($totalQueue === 0): ?><p class="adash-empty"><i class="bi bi-check2-circle"></i> All tracked approval queues are clear.</p><?php endif; ?>
</article>
