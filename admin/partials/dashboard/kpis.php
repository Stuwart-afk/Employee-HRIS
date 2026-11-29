<?php /* Admin dashboard panel: kpis. Variables come from adash_collect(). */ ?>
<div class="adash-kpis">
    <a class="adash-kpi kpi-teal" href="/hr/employees.php">
        <span class="kpi-icon"><i class="bi bi-people"></i></span>
        <span class="kpi-label">Active workforce</span>
        <strong><?= adash_num($activeEmployees) ?></strong>
        <small><?= adash_num($totalEmployees) ?> total · <?= $hireDelta >= 0 ? '+' : '−' ?><?= adash_num(abs($hireDelta)) ?> hires vs last month</small>
    </a>
    <a class="adash-kpi kpi-blue" href="/admin/users.php">
        <span class="kpi-icon"><i class="bi bi-person-check"></i></span>
        <span class="kpi-label">Active accounts</span>
        <strong><?= adash_num($activeUsers) ?></strong>
        <small><?= adash_num($onlineUsers) ?> online now · <?= adash_num($pendingSetupUsers) ?> awaiting setup</small>
    </a>
    <a class="adash-kpi kpi-violet" href="/hr/leave_management.php">
        <span class="kpi-icon"><i class="bi bi-inbox"></i></span>
        <span class="kpi-label">Approval queue</span>
        <strong><?= adash_num($totalQueue) ?></strong>
        <small><?= $staleQueue > 0 ? adash_num($staleQueue) . ' waiting over 3 days' : ($totalQueue > 0 ? 'All within 3 days' : 'Nothing pending') ?></small>
    </a>
    <a class="adash-kpi kpi-green" href="/hr/attendance.php">
        <span class="kpi-icon"><i class="bi bi-clock-history"></i></span>
        <span class="kpi-label">Present today</span>
        <strong><?= adash_num($presentToday) ?></strong>
        <small><?= adash_num($attendanceCoverage) ?>% of active workforce</small>
        <span class="kpi-bar"><i style="width:<?= $attendanceCoverage ?>%"></i></span>
    </a>
</div>
