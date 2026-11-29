<?php

require_once __DIR__ . '/../authentication/guard.php';
require_access('user_management', 'view', 'all', ['admin']);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../classes/Rbac.php';
require_once __DIR__ . '/_dashboard_data.php';

$cssPageOverride = 'admin_dashboard';
date_default_timezone_set('Asia/Manila');

// One call runs every query; the same data feeds the live-refresh endpoint.
$dash = adash_collect($pdo, true);
extract($dash, EXTR_SKIP);

/**
 * Variables supplied by adash_collect() through adash_render() (extract()).
 * These annotations only help the editor; they do not change behaviour.
 *
 * @var int    $activeEmployees
 * @var string $adminName
 * @var int    $agendaVisible
 * @var mixed  $auditFailed
 * @var mixed  $auditLabels
 * @var string $auditMark
 * @var mixed  $auditTotals
 * @var mixed  $birthdayByDay
 * @var mixed  $birthdayByDayJson
 * @var int    $calDays
 * @var int    $calFirstDay
 * @var string $calMonthName
 * @var int    $calToday
 * @var mixed  $compositionMax
 * @var int    $day
 * @var array  $employmentMix
 * @var string $greeting
 * @var bool   $growthChartType
 * @var array  $growthData
 * @var array  $growthLabels
 * @var mixed  $growthPeakLabel
 * @var mixed  $growthPeakValue
 * @var string $growthSubtitle
 * @var string $growthTitle
 * @var int    $growthTotal
 * @var mixed  $holidayByDay
 * @var mixed  $holidayByDayJson
 * @var mixed  $jsonFlags
 * @var mixed  $leaveByDay
 * @var mixed  $leaveByDayJson
 * @var array  $monthOptions
 * @var mixed  $nextHref
 * @var mixed  $prevHref
 * @var array  $scheduleEvents
 * @var array  $shortcuts
 * @var array  $tenureMix
 * @var bool   $trendMode
 * @var int    $trendYear
 * @var array  $trendYears
 * @var array  $yearOptions
 */

require __DIR__ . '/../templates/adminTemplates/header.php';
?>

<section class="adash-shell">

    <header class="adash-intro">
        <div>
            <p class="adash-eyebrow"><i class="bi bi-command"></i> Administrator control center</p>
            <h1><?= h($greeting) ?>, <?= h($adminName) ?></h1>
            <p class="adash-subtitle">People, approvals, payroll, security and system resilience at a glance.</p>
        </div>
        <div class="adash-intro-tools">
            <span class="adash-intro-meta"><span class="adash-live-dot"></span> <span data-adash-updated>Updated <?= h(date('M j, Y · g:i A')) ?></span></span>
            <span class="adash-live" data-realtime-status data-state="connecting" title="Real-time updates are connecting">Connecting…</span>
            <a class="adash-btn" id="adashRefresh" href="<?= h(adash_url()) ?>"><i class="bi bi-arrow-clockwise"></i> Refresh</a>
        </div>
    </header>

    <nav class="adash-shortcuts" aria-label="Administrator shortcuts">
        <?php foreach ($shortcuts as [$href, $icon, $label]): ?>
            <a href="<?= h($href) ?>"><i class="bi <?= h($icon) ?>"></i><span><?= h($label) ?></span></a>
        <?php endforeach; ?>
    </nav>

    <div class="live-panel" data-live-panel="alerts"><?= adash_render('alerts', $dash) ?></div>

    <div class="live-panel" data-live-panel="kpis"><?= adash_render('kpis', $dash) ?></div>

    <div class="adash-main-grid">

        <div class="live-panel" data-live-panel="today"><?= adash_render('today', $dash) ?></div>
        <div class="live-panel" data-live-panel="queues"><?= adash_render('queues', $dash) ?></div>

        <!-- Hiring trend -->
        <article class="adash-panel adash-chart-panel" id="adash-trend">
            <div class="panel-heading trend-heading">
                <div>
                    <p class="panel-kicker">Workforce movement</p>
                    <h2><?= h($growthTitle) ?></h2>
                    <span class="panel-note"><?= h($growthSubtitle) ?> · <?= adash_num($growthTotal) ?> hires<?= $growthPeakLabel !== '' ? ' · peak ' . h($growthPeakLabel) . ' (' . adash_num($growthPeakValue) . ')' : '' ?></span>
                </div>
                <form class="trend-controls" method="get" action="?#adash-trend">
                    <?php if (isset($_GET['m']) && is_string($_GET['m'])): ?><input type="hidden" name="m" value="<?= h($_GET['m']) ?>"><?php endif; ?>
                    <select name="trend" aria-label="Hiring trend view" onchange="this.form.submit()">
                        <option value="monthly" <?= $trendMode === 'monthly' ? 'selected' : '' ?>>Monthly</option>
                        <option value="yearly" <?= $trendMode === 'yearly' ? 'selected' : '' ?>>Yearly</option>
                    </select>
                    <select name="year" aria-label="Hiring trend year" onchange="this.form.submit()">
                        <?php foreach ($trendYears as $year): ?><option value="<?= $year ?>" <?= $year === $trendYear ? 'selected' : '' ?>><?= $year ?></option><?php endforeach; ?>
                    </select>
                    <noscript><button type="submit" class="trend-apply">Apply</button></noscript>
                </form>
            </div>
            <div class="chart-wrap"><canvas id="growthChart" aria-label="<?= h($growthTitle) ?> chart" role="img"></canvas></div>
            <div class="composition-snapshot">
                <div class="composition-heading"><strong><i class="bi bi-diagram-3"></i> Workforce composition</strong><span><?= adash_num($activeEmployees) ?> active employees</span></div>
                <div class="composition-columns">
                    <div>
                        <small>Employment type</small>
                        <?php if (empty($employmentMix)): ?><p class="adash-empty">No composition data available.</p><?php else: foreach ($employmentMix as $mix): ?>
                            <div class="composition-row"><span><?= h($mix['label']) ?></span><div><i style="width:<?= adash_pct((int)$mix['total'], $compositionMax) ?>%"></i></div><b><?= adash_num($mix['total']) ?></b></div>
                        <?php endforeach; endif; ?>
                    </div>
                    <div>
                        <small>Tenure profile</small>
                        <?php foreach ($tenureMix as $label => $total): ?>
                            <div class="composition-row"><span><?= h($label) ?></span><div><i style="width:<?= adash_pct($total, $compositionMax) ?>%"></i></div><b><?= adash_num($total) ?></b></div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </article>

        <!-- Calendar -->
        <article class="adash-panel adash-calendar-panel" id="adash-calendar">
            <div class="panel-heading">
                <div>
                    <p class="panel-kicker">Schedule visibility</p>
                    <h2><?= h($calMonthName) ?></h2>
                </div>
                <a class="panel-link" href="/hr/leave_management.php">Manage leave <i class="bi bi-arrow-up-right"></i></a>
            </div>
            <div class="cal-controls">
                <a href="<?= h($prevHref) ?>" class="cal-nav-btn" aria-label="Previous month"><i class="bi bi-chevron-left"></i></a>
                <select id="calMonthSelect" class="cal-month-select" aria-label="Calendar month" onchange="updateCalendar()">
                    <?php foreach ($monthOptions as $opt): ?><option value="<?= h($opt['val']) ?>" <?= (int)$opt['val'] === $calMonth ? 'selected' : '' ?>><?= h($opt['lbl']) ?></option><?php endforeach; ?>
                </select>
                <select id="calYearSelect" class="cal-month-select" aria-label="Calendar year" onchange="updateCalendar()">
                    <?php foreach ($yearOptions as $year): ?><option value="<?= $year ?>" <?= $year === $calYear ? 'selected' : '' ?>><?= $year ?></option><?php endforeach; ?>
                </select>
                <a href="<?= h($nextHref) ?>" class="cal-nav-btn" aria-label="Next month"><i class="bi bi-chevron-right"></i></a>
            </div>
            <div class="cal-grid">
                <?php foreach (['S', 'M', 'T', 'W', 'T', 'F', 'S'] as $d): ?><div class="cal-dow"><?= $d ?></div><?php endforeach; ?>
                <?php for ($blank = 0; $blank < $calFirstDay; $blank++): ?><div></div><?php endfor; ?>
                <?php for ($day = 1; $day <= $calDays; $day++):
                    $hasLeave = isset($leaveByDay[$day]);
                    $hasHoliday = isset($holidayByDay[$day]);
                    $hasBirthday = isset($birthdayByDay[$day]);
                    $hasEvent = $hasLeave || $hasHoliday || $hasBirthday;
                    $classes = 'cal-day' . ($day === $calToday ? ' cal-today' : '') . ($hasEvent ? ' cal-event-day' : '');
                ?>
                    <?php if ($hasEvent): ?>
                        <button type="button" class="<?= $classes ?>" data-day="<?= $day ?>" data-bs-toggle="modal" data-bs-target="#leaveModal" aria-label="View events for <?= h(date('F', mktime(0, 0, 0, $calMonth, 1, $calYear))) ?> <?= $day ?>"><?= $day ?><span class="cal-dots"><?php if ($hasLeave): ?><span class="cal-dot violet"></span><?php endif; ?><?php if ($hasHoliday): ?><span class="cal-dot teal"></span><?php endif; ?><?php if ($hasBirthday): ?><span class="cal-dot amber"></span><?php endif; ?></span></button>
                    <?php else: ?>
                        <div class="<?= $classes ?>"><?= $day ?></div>
                    <?php endif; ?>
                <?php endfor; ?>
            </div>
            <div class="cal-legend"><span><i class="cal-dot violet"></i> Leave</span><span><i class="cal-dot teal"></i> Holiday</span><span><i class="cal-dot amber"></i> Birthday</span><span class="cal-today-key">Today</span></div>
            <div class="schedule-agenda">
                <div class="agenda-heading"><strong><i class="bi bi-list-check"></i> Month agenda</strong><span><?= adash_num(count($scheduleEvents)) ?> events</span></div>
                <div class="agenda-list">
                    <?php if (empty($scheduleEvents)): ?>
                        <p class="adash-empty">No leave, holidays, or birthdays are recorded for this month.</p>
                    <?php else: foreach ($scheduleEvents as $index => $event): ?>
                        <div class="agenda-row <?= $index >= $agendaVisible ? 'agenda-extra' : '' ?>" <?= $index >= $agendaVisible ? 'hidden' : '' ?>>
                            <time datetime="<?= h($event['date']) ?>"><b><?= h(date('j', strtotime((string)$event['date']))) ?></b><span><?= h(date('M', strtotime((string)$event['date']))) ?></span></time>
                            <span class="agenda-icon <?= h(strtolower($event['kind'])) ?>"><i class="bi <?= $event['kind'] === 'Holiday' ? 'bi-sun' : ($event['kind'] === 'Birthday' ? 'bi-gift' : 'bi-calendar-check') ?>"></i></span>
                            <div><strong><?= h($event['title']) ?></strong><small><?= h($event['kind']) ?> · <?= h($event['detail']) ?></small></div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
                <?php if (count($scheduleEvents) > $agendaVisible): ?>
                    <button type="button" class="agenda-more" id="agendaToggle" aria-expanded="false">Show all <?= adash_num(count($scheduleEvents)) ?> events</button>
                <?php endif; ?>
            </div>
        </article>

        <div class="live-panel" data-live-panel="access"><?= adash_render('access', $dash) ?></div>
        <div class="live-panel" data-live-panel="payroll"><?= adash_render('payroll', $dash) ?></div>
        <div class="live-panel" data-live-panel="dept"><?= adash_render('dept', $dash) ?></div>
        <div class="live-panel" data-live-panel="health"><?= adash_render('health', $dash) ?></div>
        <div class="live-panel" data-live-panel="activity"><?= adash_render('activity', $dash) ?></div>
    </div>
</section>

<div class="modal fade" id="leaveModal" tabindex="-1" aria-labelledby="leaveModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content adash-modal">
            <div class="modal-header">
                <h5 class="modal-title" id="leaveModalLabel"><i class="bi bi-calendar-event me-2"></i>Calendar events — <span id="leaveModalDate"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="leaveModalBody"></div>
            <div class="modal-footer"><a href="/hr/leave_management.php" class="adash-modal-btn">View all leave requests <i class="bi bi-arrow-up-right"></i></a></div>
        </div>
    </div>
</div>

<script src="../asset/js/realtime.js?v=<?= (int)@filemtime(__DIR__ . '/../asset/js/realtime.js') ?>" data-refresh="none" defer></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
    (function() {
        'use strict';
        const css = getComputedStyle(document.documentElement);
        const color = (name, fallback) => (css.getPropertyValue(name) || fallback).trim() || fallback;
        const teal = color('--teal', '#76f5e8'),
            danger = color('--danger', '#fb7185'),
            muted = color('--muted', '#9aa6cf'),
            moon = color('--moon', '#aadcff');
        const grid = 'rgba(42,53,102,.55)';
        const hasChart = typeof Chart !== 'undefined';

        /* ---------------- Charts ---------------- */
        const auditState = <?= json_encode(['labels' => $auditLabels, 'totals' => $auditTotals, 'failed' => $auditFailed], $jsonFlags) ?>;
        let auditChart = null;

        function drawAudit(animate) {
            const canvas = document.getElementById('auditChart');
            if (!hasChart || !canvas) return;
            if (auditChart) {
                auditChart.destroy();
                auditChart = null;
            }
            auditChart = new Chart(canvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: auditState.labels,
                    datasets: [{
                            label: 'Events',
                            data: auditState.totals,
                            backgroundColor: 'rgba(59,130,246,.75)',
                            borderRadius: 5,
                            borderSkipped: false
                        },
                        {
                            label: 'Failed sign-ins',
                            data: auditState.failed,
                            backgroundColor: danger,
                            borderRadius: 5,
                            borderSkipped: false
                        }
                    ]
                },
                options: {
                    animation: animate ? {} : false,
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                boxWidth: 10,
                                boxHeight: 10,
                                font: {
                                    size: 11
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: {
                                display: false
                            }
                        },
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: grid
                            },
                            ticks: {
                                precision: 0
                            }
                        }
                    }
                }
            });
        }

        if (hasChart) {
            Chart.defaults.font.family = 'Inter, Arial, sans-serif';
            Chart.defaults.color = muted;

            const growth = document.getElementById('growthChart');
            if (growth) {
                const ctx = growth.getContext('2d');
                const gradient = ctx.createLinearGradient(0, 0, 0, 240);
                gradient.addColorStop(0, 'rgba(118,245,232,.35)');
                gradient.addColorStop(1, 'rgba(59,130,246,.02)');
                const isLine = <?= json_encode($growthChartType) ?> === 'line';
                new Chart(ctx, {
                    type: <?= json_encode($growthChartType) ?>,
                    data: {
                        labels: <?= json_encode($growthLabels, $jsonFlags) ?>,
                        datasets: [{
                            data: <?= json_encode($growthData) ?>,
                            backgroundColor: isLine ? gradient : 'rgba(118,245,232,.78)',
                            borderColor: teal,
                            pointBackgroundColor: teal,
                            pointRadius: isLine ? 4 : 0,
                            tension: .35,
                            fill: isLine,
                            hoverBackgroundColor: moon,
                            borderRadius: 6,
                            borderSkipped: false
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: c => ` ${c.raw} hired`
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: {
                                    display: false
                                },
                                ticks: {
                                    font: {
                                        size: 11
                                    }
                                }
                            },
                            y: {
                                beginAtZero: true,
                                grid: {
                                    color: grid
                                },
                                ticks: {
                                    precision: 0
                                }
                            }
                        }
                    }
                });
            }
            drawAudit(true);
        } else {
            document.querySelectorAll('.chart-wrap').forEach(el => el.insertAdjacentHTML('beforeend', '<p class="adash-empty">Charts could not load. Check your internet connection.</p>'));
        }

        /* ---------------- Calendar modal ---------------- */
        const leaveByDay = <?= $leaveByDayJson ?>,
            holidayByDay = <?= $holidayByDayJson ?>,
            birthdayByDay = <?= $birthdayByDayJson ?>,
            monthName = <?= json_encode($calMonthName, $jsonFlags) ?>;
        const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        } [c]));
        const modal = document.getElementById('leaveModal');
        if (modal) modal.addEventListener('show.bs.modal', event => {
            const day = Number(event.relatedTarget?.dataset.day || 0);
            document.getElementById('leaveModalDate').textContent = `${monthName.replace(/\s\d{4}$/, '')} ${day}`;
            let html = '';
            (holidayByDay[day] || []).forEach(x => html += `<div class="adash-modal-row"><span class="modal-avatar teal"><i class="bi bi-sun"></i></span><div><strong>${esc(x.name)}</strong><small>${esc(x.type)}</small></div></div>`);
            (leaveByDay[day] || []).forEach(l => html += `<div class="adash-modal-row"><span class="modal-avatar violet"><i class="bi bi-person"></i></span><div><strong>${esc(l.name)}</strong><small>${esc(l.leave_type)} · ${esc(l.start)} → ${esc(l.end)}</small></div><b>${esc(l.days)} day${Number(l.days) !== 1 ? 's' : ''}</b></div>`);
            (birthdayByDay[day] || []).forEach(b => html += `<div class="adash-modal-row"><span class="modal-avatar amber"><i class="bi bi-gift"></i></span><div><strong>${esc(b.name)}</strong><small>Birthday · ${esc(b.dept)}</small></div></div>`);
            document.getElementById('leaveModalBody').innerHTML = html || '<p class="adash-modal-empty">No calendar records for this day.</p>';
        });

        /* ---------------- Agenda expand / collapse ---------------- */
        const agendaToggle = document.getElementById('agendaToggle');
        if (agendaToggle) agendaToggle.addEventListener('click', () => {
            const expand = agendaToggle.getAttribute('aria-expanded') !== 'true';
            document.querySelectorAll('.agenda-extra').forEach(row => row.hidden = !expand);
            agendaToggle.setAttribute('aria-expanded', String(expand));
            agendaToggle.textContent = expand ? 'Show fewer' : `Show all ${document.querySelectorAll('.agenda-row').length} events`;
        });

        /* ---------------- Live updates ----------------
         * Three layers keep the page current:
         *  1. WebSocket events (realtime.js -> "hris:realtime"): instant.
         *  2. A tiny "has anything changed?" check every 30 s while live,
         *     which also catches changes made outside PHP (cron, backups).
         *  3. A full refresh every 2 min while live, every 60 s if offline.
         */
        const FRAGMENT_URL = 'dashboard_fragment.php';
        const DEBOUNCE_MS = 800; // let a burst of events settle
        const MIN_GAP_MS = 3000; // never refresh more than once per 3 s
        const PROBE_MS = 30000;
        const SAFETY_LIVE_MS = 120000;
        const SAFETY_OFFLINE_MS = 60000;

        const live = {
            busy: false,
            queued: false,
            stopped: false,
            timer: null,
            lastRun: Date.now(),
            lastProbe: Date.now(),
            mark: <?= json_encode((string)$auditMark) ?>,
            html: {}
        };
        const isLive = () => !!(window.HRISRealtime && window.HRISRealtime.connected);
        const updatedEl = document.querySelector('[data-adash-updated]');
        const refreshBtn = document.getElementById('adashRefresh');

        async function getJson(url) {
            const res = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json'
                }
            });
            const type = res.headers.get('content-type') || '';
            if (!res.ok || !type.includes('application/json')) {
                const err = new Error('Unexpected response');
                err.status = res.status;
                err.notJson = res.ok; // 200 HTML usually means "redirected to login"
                throw err;
            }
            return res.json();
        }

        function flashChanges(el, before) {
            const nodes = Array.from(el.querySelectorAll('strong'));
            if (nodes.length !== before.length) return;
            nodes.forEach((node, i) => {
                if (node.textContent === before[i]) return;
                node.classList.add('adash-flash');
                setTimeout(() => node.classList.remove('adash-flash'), 1800);
            });
        }

        function applyPanels(panels) {
            const changed = [];
            Object.keys(panels).forEach(name => {
                const el = document.querySelector('[data-live-panel="' + name + '"]');
                if (!el || live.html[name] === panels[name]) return;
                const before = Array.from(el.querySelectorAll('strong')).map(n => n.textContent);
                el.innerHTML = panels[name];
                live.html[name] = panels[name];
                flashChanges(el, before);
                changed.push(name);
            });
            return changed;
        }

        function setBusy(on) {
            if (refreshBtn) refreshBtn.classList.toggle('is-busy', on);
        }

        function schedule(delay) {
            clearTimeout(live.timer);
            const wait = delay !== undefined ? delay : Math.max(DEBOUNCE_MS, MIN_GAP_MS - (Date.now() - live.lastRun));
            live.timer = setTimeout(refresh, wait);
        }

        async function refresh() {
            if (live.stopped) return;
            if (live.busy) {
                live.queued = true;
                return;
            }
            live.busy = true;
            setBusy(true);
            try {
                const data = await getJson(FRAGMENT_URL);
                if (!data.ok) throw new Error('Refresh failed');
                const changed = applyPanels(data.panels || {});
                if (data.audit) Object.assign(auditState, data.audit);
                if (changed.includes('activity')) drawAudit(false);
                if (data.mark !== undefined) live.mark = String(data.mark);
                if (updatedEl && data.updated) {
                    updatedEl.textContent = 'Updated ' + data.updated;
                    updatedEl.classList.remove('is-stale');
                }
            } catch (err) {
                if (err.status === 401 || err.status === 403 || err.notJson) {
                    live.stopped = true; // session ended: stop polling quietly
                    if (updatedEl) {
                        updatedEl.textContent = 'Session ended. Reload to continue.';
                        updatedEl.classList.add('is-stale');
                    }
                } else if (updatedEl) {
                    updatedEl.textContent = 'Update failed. Retrying…';
                    updatedEl.classList.add('is-stale');
                }
            } finally {
                live.busy = false;
                live.lastRun = Date.now();
                setBusy(false);
                if (live.queued) {
                    live.queued = false;
                    schedule();
                }
            }
        }

        async function probe() {
            live.lastProbe = Date.now();
            try {
                const data = await getJson(FRAGMENT_URL + '?probe=1');
                if (data.mark !== undefined && String(data.mark) !== live.mark) schedule(300);
            } catch (err) {
                /* the next refresh reports problems */
            }
        }

        // 1. WebSocket events from realtime.js
        window.addEventListener('hris:realtime', event => {
            const type = String((event.detail || {}).type || '');
            if (type.startsWith('leave.') || type.startsWith('audit.') || type === 'dashboard.changed') schedule();
        });

        // 2 + 3. Safety nets
        setInterval(() => {
            if (live.stopped || document.hidden || live.busy) return;
            const age = Date.now() - live.lastRun;
            if (isLive()) {
                if (age >= SAFETY_LIVE_MS) schedule(0);
                else if (Date.now() - live.lastProbe >= PROBE_MS) probe();
            } else if (age >= SAFETY_OFFLINE_MS) {
                schedule(0);
            }
        }, 5000);

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && Date.now() - live.lastRun > 15000) schedule(0);
        });

        if (refreshBtn) refreshBtn.addEventListener('click', event => {
            event.preventDefault();
            schedule(0);
        });
    })();

    function updateCalendar() {
        const m = document.getElementById('calMonthSelect').value,
            y = document.getElementById('calYearSelect').value;
        const params = new URLSearchParams(window.location.search);
        params.set('m', `${y}-${m}`);
        window.location.href = `?${params.toString()}#adash-calendar`;
    }
</script>

</section>
</main>
</body>

</html>
