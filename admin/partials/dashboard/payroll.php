<?php /* Admin dashboard panel: payroll. Variables come from adash_collect(). */ ?>
<?php if ($canPayroll): ?>
    <article class="adash-panel adash-payroll-panel">
        <div class="panel-heading">
            <div>
                <p class="panel-kicker">Compensation operations</p>
                <h2>Payroll &amp; benefits</h2>
            </div>
            <a class="panel-link" href="/hr/payroll.php">Open payroll <i class="bi bi-arrow-up-right"></i></a>
        </div>
        <?php if (empty($latestPeriod)): ?>
            <p class="adash-empty">No payroll period has been created yet.</p>
        <?php else: ?>
            <div class="payroll-period">
                <span>Latest period</span>
                <strong><?= h($latestPeriod['period_name']) ?></strong>
                <b class="status-chip <?= h(strtolower((string)$latestPeriod['status'])) ?>"><?= h($latestPeriod['status']) ?></b>
                <small><?= h(date('M j', strtotime((string)$latestPeriod['start_date']))) ?> – <?= h(date('M j, Y', strtotime((string)$latestPeriod['end_date']))) ?> · pay date <?= h(date('M j', strtotime((string)$latestPeriod['pay_date']))) ?><?php if ($payDays !== null): ?> (<?= $payDays > 0 ? 'in ' . adash_num($payDays) . ' d' : ($payDays === 0 ? 'today' : adash_num(abs($payDays)) . ' d ago') ?>)<?php endif; ?></small>
            </div>
            <div class="progress-line"><div><span>Payslips finalized or paid</span><b><?= $payslipDone ?>%</b></div><div class="progress-track"><i style="width:<?= $payslipDone ?>%"></i></div></div>
        <?php endif; ?>
        <div class="payroll-stats">
            <div><strong><?= adash_num($draftPayslips) ?></strong><span>draft</span></div>
            <div><strong><?= adash_num($finalizedPayslips) ?></strong><span>finalized</span></div>
            <div><strong><?= adash_num($paidPayslips) ?></strong><span>paid</span></div>
            <div><strong><?= adash_num($activeBenefits) ?></strong><span>active benefits</span></div>
        </div>
    </article>
<?php endif; ?>
