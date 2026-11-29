<?php /* Admin dashboard panel: today. Variables come from adash_collect(). */ ?>
<article class="adash-panel adash-today-panel">
    <div class="panel-heading">
        <div>
            <p class="panel-kicker">Today</p>
            <h2>Workforce &amp; attendance</h2>
        </div>
        <a class="panel-link" href="/hr/attendance.php">Open attendance <i class="bi bi-arrow-up-right"></i></a>
    </div>
    <div class="today-tiles">
        <div class="today-tile green"><strong><?= adash_num($presentToday) ?></strong><span>Present</span></div>
        <div class="today-tile amber"><strong><?= adash_num($lateToday) ?></strong><span>Late</span></div>
        <div class="today-tile violet"><strong><?= adash_num($onLeaveEmployees) ?></strong><span>On approved leave</span></div>
        <div class="today-tile blue"><strong><?= adash_num($notClockedIn) ?></strong><span>Not clocked in</span></div>
        <div class="today-tile danger"><strong><?= adash_num($missingClockOut) ?></strong><span>Missing clock-out</span></div>
    </div>
    <div class="stack-bar" role="img" aria-label="Present <?= $barPresent ?>%, on leave <?= $barLeave ?>%, not clocked in <?= $barAbsent ?>%">
        <i class="seg-green" style="width:<?= $barPresent ?>%"></i><i class="seg-violet" style="width:<?= $barLeave ?>%"></i><i class="seg-muted" style="width:<?= $barAbsent ?>%"></i>
    </div>
    <div class="stack-legend"><span><i class="seg-green"></i> Present <?= $barPresent ?>%</span><span><i class="seg-violet"></i> On leave <?= $barLeave ?>%</span><span><i class="seg-muted"></i> Not clocked in <?= $barAbsent ?>%</span></div>
    <div class="glance-grid">
        <div>
            <h3><i class="bi bi-calendar2-x"></i> Away today</h3>
            <?php if (empty($todayLeaves)): ?><p class="adash-empty">No one is on approved leave.</p><?php else: foreach ($todayLeaves as $l): ?>
                <div class="glance-row"><span><?= h(trim($l['first_name'] . ' ' . $l['last_name'])) ?></span><small><?= h($l['leave_name']) ?> · until <?= h(date('M j', strtotime((string)$l['end_date']))) ?></small></div>
            <?php endforeach; endif; ?>
        </div>
        <div>
            <h3><i class="bi bi-gift"></i> Birthdays today</h3>
            <?php if (empty($todayBirthdays)): ?><p class="adash-empty">No birthdays today.</p><?php else: foreach ($todayBirthdays as $b): ?>
                <div class="glance-row"><span><?= h(trim($b['first_name'] . ' ' . $b['last_name'])) ?></span><small><?= h($b['department_name'] ?: 'Employee') ?></small></div>
            <?php endforeach; endif; ?>
        </div>
        <div>
            <h3><i class="bi bi-sun"></i> Upcoming holidays</h3>
            <?php if (empty($upcomingHolidays)): ?><p class="adash-empty">None in the next 45 days.</p><?php else: foreach ($upcomingHolidays as $hd): ?>
                <div class="glance-row"><span><?= h($hd['holiday_name']) ?></span><small><?= h(date('M j', strtotime((string)$hd['holiday_date']))) ?> · <?= h($hd['holiday_type']) ?></small></div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</article>
