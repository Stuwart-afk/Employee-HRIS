<?php /* Admin dashboard panel: alerts. Variables come from adash_collect(). */ ?>
<section class="adash-attention <?= !empty($alerts) ? 'has-items' : 'is-clear' ?>" aria-label="Items needing attention">
    <div class="attention-head">
        <div>
            <p class="panel-kicker">Needs attention</p>
            <h2><?= empty($alerts) ? 'Everything looks healthy' : adash_num(count($alerts)) . ' item' . (count($alerts) === 1 ? '' : 's') . ' to review' ?></h2>
        </div>
        <?php if (empty($alerts)): ?><span class="attention-ok"><i class="bi bi-check-circle-fill"></i> No open issues</span><?php endif; ?>
    </div>
    <?php if (!empty($alerts)): ?>
        <div class="attention-list">
            <?php foreach ($alerts as $alert): ?>
                <a class="attention-item <?= h($alert['level']) ?>" href="<?= h($alert['href']) ?>">
                    <span class="attention-icon"><i class="bi <?= h($alert['icon']) ?>"></i></span>
                    <span class="attention-text"><strong><?= h($alert['title']) ?></strong><small><?= h($alert['detail']) ?></small></span>
                    <i class="bi bi-chevron-right attention-go"></i>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
