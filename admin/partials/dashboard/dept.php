<?php /* Admin dashboard panel: dept. Variables come from adash_collect(). */ ?>
<article class="adash-panel adash-dept-panel">
    <div class="panel-heading">
        <div>
            <p class="panel-kicker">Organization structure</p>
            <h2>Department mix</h2>
        </div>
        <span class="panel-note"><?= adash_num($totalDepartments) ?> active departments</span>
    </div>
    <div class="dept-summary"><strong><?= adash_num($activeEmployees) ?></strong><span>active employees across the organization</span></div>
    <div class="dept-list">
        <?php if (empty($deptDist)): ?><p class="adash-empty">No department data available.</p><?php else: foreach ($deptDist as $dept): $count = (int)$dept['total']; ?>
            <div class="dept-row"><span title="<?= h($dept['name']) ?>"><?= h($dept['name']) ?></span><div class="dept-track"><i style="width:<?= adash_pct($count, $maxDeptCount) ?>%"></i></div><strong><?= adash_num($count) ?></strong></div>
        <?php endforeach; endif; ?>
    </div>
</article>
