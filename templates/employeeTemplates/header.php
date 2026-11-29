<?php
// templates/employeeTemplates/header.php
//
// Shared app shell for the Employee portal. It uses the same sidebar
// design as the HR and Admin shell (templates/hrTemplates/header.php),
// so moving between portals never changes the layout.
//
// Pages set these before requiring this file (all optional):
//   $title        string  Page title shown in the browser tab + topbar.
//   $eyebrow      string  Small uppercase label above the topbar title.
//   $subtitle     string  Short line under the topbar title.
//   $pageCss      string  Base name of a per-page stylesheet in assets/css/pages.
//   $user         array   ['full_name','email','avatar'] for the sidebar footer.
//   $realtime     bool    When true, renders the realtime status badge.
//   $topbarExtra  string  Extra HTML injected into the topbar actions area.
//   $embedded     bool    Hide sidebar + topbar (also ?embedded=1).
//
// This file only renders navigation and styles; each page keeps its own
// request handling and database logic.
//
// To add a menu item, add one entry to $navSections below.

require_once __DIR__ . '/../../classes/Rbac.php';

$navEsc = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

$currentPage = basename($_SERVER['PHP_SELF'] ?? 'dashboard.php', '.php');
$navPdo      = (isset($pdo) && $pdo instanceof PDO) ? $pdo : null;

// ==================================================
// ROLE AND RANK
// ==================================================

$employeeRole = Rbac::normalizeRole($_SESSION['role'] ?? 'employee');
$employeeRank = 'employee';

if ($navPdo !== null && !empty($_SESSION['employee_id'])) {
    try {
        $rankStatement = $navPdo->prepare(
            'SELECT `rank` FROM employees WHERE id = :id LIMIT 1'
        );
        $rankStatement->execute(['id' => $_SESSION['employee_id']]);
        $employeeRank = Rbac::normalizeRank($rankStatement->fetchColumn());
    } catch (Throwable $e) {
        $employeeRank = 'employee';
    }
}

$isSupervisor        = in_array($employeeRank, ['team_leader', 'manager'], true);
$isDepartmentManager = $employeeRank === 'manager';

// Rank overrides are evaluated before system-role permissions.
$employeeCan = static function (
    string $module,
    string $ability
) use ($navPdo, $employeeRole, $employeeRank): bool {
    return $navPdo !== null
        && Rbac::can($navPdo, $employeeRole, $module, $ability, $employeeRank);
};

// ==================================================
// PAGE TITLE / CSS
// ==================================================

$pageTitles = [
    'dashboard'          => 'Employee Dashboard',
    'profile'            => 'My Profile',
    'attendance'         => 'Attendance',
    'overtime'           => 'Overtime',
    'file_leave'         => 'Leave Management',
    'leave_history'      => 'Leave History',
    'leave_balance'      => 'Leave Balance',
    'payslips'           => 'Payslips',
    'payslip_view'       => 'Payslip',
    'team'               => 'My Team',
    'team_leave'         => 'Team Leave',
    'promotion_requests' => 'Promotion Recommendations',
    'settings'           => 'Settings',
];

$pageTitle    = $title ?? ($pageTitles[$currentPage] ?? 'Employee Portal');
$eyebrowText  = $eyebrow ?? 'EMPLOYEE PORTAL';
$subtitleText = $subtitle ?? '';
$cssPage      = preg_replace('/[^a-z0-9_-]/', '', $pageCss ?? $currentPage);

// Embedded mode: when a page is shown inside another page's iframe/panel
// (e.g. Leave History inside the Leave Management slide-over), hide the
// sidebar + topbar so the shell is not duplicated.
$embedded = !empty($embedded) || (($_GET['embedded'] ?? '') === '1');

// ==================================================
// SIDEBAR IDENTITY + POCKET PROFILE
// ==================================================

$navUser     = $user ?? [];
$navName     = $navUser['full_name'] ?? ($navUser['name'] ?? 'Employee');
$navEmail    = $navUser['email'] ?? '';
$navAvatar   = $navUser['avatar'] ?? ('https://ui-avatars.com/api/?name=' . urlencode($navName) . '&background=4763ff&color=fff');
$navInitials = strtoupper(mb_substr($navName, 0, 2));

// The "About Me" pop-up shows the same full details on EVERY page, so
// fetch the employee record here when the page didn't already provide it.
if (!isset($pocketProfile) || !is_array($pocketProfile)) {
    $pocketProfile = [];
    $pocketEmpId   = $_SESSION['employee_id'] ?? null;

    if ($pocketEmpId && $navPdo !== null) {
        try {
            require_once __DIR__ . '/../../classes/Avatar.php';
            Avatar::ensureColumn($navPdo);

            $pocketStmt = $navPdo->prepare(
                'SELECT id, first_name, last_name, email, phone, employment_status, avatar
                 FROM employees WHERE id = :id LIMIT 1'
            );
            $pocketStmt->execute([':id' => $pocketEmpId]);
            $pocketEmp = $pocketStmt->fetch(PDO::FETCH_ASSOC);

            if ($pocketEmp) {
                $pocketFull   = trim(($pocketEmp['first_name'] ?? '') . ' ' . ($pocketEmp['last_name'] ?? ''));
                $pocketAvatar = Avatar::url($pocketEmp);

                $pocketProfile = [
                    'id'     => $pocketEmp['id'],
                    'name'   => $pocketFull,
                    'email'  => $pocketEmp['email'] ?? $navEmail,
                    'phone'  => $pocketEmp['phone'] ?? 'Not Provided',
                    'status' => $pocketEmp['employment_status'] ?? 'Active',
                    'avatar' => $pocketAvatar,
                ];

                $navAvatar = $pocketAvatar;

                if (($navUser['full_name'] ?? '') === '' && $pocketFull !== '') {
                    $navName     = $pocketFull;
                    $navInitials = strtoupper(mb_substr($pocketFull, 0, 2));
                }

                if ($navEmail === '') {
                    $navEmail = $pocketEmp['email'] ?? '';
                }
            }
        } catch (Throwable $e) {
            // Non-fatal: pocket profile falls back to name/email only.
        }
    }
}

$sidebarAvatar   = $pocketProfile['avatar'] ?? $navAvatar;
$sidebarHasPhoto = $sidebarAvatar !== '' && strpos($sidebarAvatar, '/uploads/avatars/') !== false;

// ==================================================
// MENU
// ==================================================
//
//   href     link target
//   label    text shown in the menu
//   icon     Bootstrap Icons class
//   pages    page names (file name without .php) that mark it active
//   visible  false hides the entry (a section with no visible entry hides too)

$navSections = [
    [
        'label' => 'Overview',
        'items' => [
            [
                'href'    => '/employee/dashboard.php',
                'label'   => 'Dashboard',
                'icon'    => 'bi-grid-1x2',
                'pages'   => ['dashboard'],
                'visible' => true,
            ],
            [
                'href'    => '/employee/profile.php',
                'label'   => 'My Profile',
                'icon'    => 'bi-person-circle',
                'pages'   => ['profile'],
                'visible' => true,
            ],
        ],
    ],
    [
        'label' => 'Time and leave',
        'items' => [
            [
                'href'    => '/employee/attendance.php',
                'label'   => 'Attendance',
                'icon'    => 'bi-clock-history',
                'pages'   => ['attendance'],
                'visible' => true,
            ],
            [
                // Leave pages share one active state.
                'href'    => '/employee/file_leave.php',
                'label'   => 'Leave',
                'icon'    => 'bi-calendar-check',
                'pages'   => ['file_leave', 'leave_history', 'leave_balance'],
                'visible' => true,
            ],
            [
                'href'    => '/employee/overtime.php',
                'label'   => 'Overtime',
                'icon'    => 'bi-hourglass-split',
                'pages'   => ['overtime'],
                'visible' => true,
            ],
        ],
    ],
    [
        'label' => 'Pay',
        'items' => [
            [
                'href'    => '/employee/payslips.php',
                'label'   => 'Payslips',
                'icon'    => 'bi-cash-stack',
                'pages'   => ['payslips', 'payslip_view'],
                'visible' => true,
            ],
        ],
    ],
    [
        'label' => $isDepartmentManager ? 'My department' : 'My team',
        'items' => [
            [
                'href'    => '/employee/team.php',
                'label'   => $isDepartmentManager ? 'Department' : 'My Team',
                'icon'    => 'bi-people',
                'pages'   => ['team'],
                'visible' => $isSupervisor && $employeeCan('employee_records', 'view'),
            ],
            [
                'href'    => '/employee/team_leave.php',
                'label'   => 'Team Leave',
                'icon'    => 'bi-calendar2-week',
                'pages'   => ['team_leave'],
                'visible' => $isSupervisor && $employeeCan('leave_requests', 'view'),
            ],
            [
                'href'    => '/employee/promotion_requests.php',
                'label'   => 'Promotions',
                'icon'    => 'bi-graph-up-arrow',
                'pages'   => ['promotion_requests'],
                'visible' => $isSupervisor && $employeeCan('promotion_management', 'approve'),
            ],
        ],
    ],
    [
        'label' => 'Account',
        'items' => [
            [
                'href'    => '/employee/settings.php',
                'label'   => 'Settings',
                'icon'    => 'bi-gear',
                'pages'   => ['settings'],
                'visible' => true,
            ],
        ],
    ],
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= $navEsc($pageTitle) ?> | HRIS</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Icon font: used by the sidebar (same as the HR shell). -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet" href="/assets/css/hris-base.css">
    <link rel="stylesheet" href="/assets/css/pages/employee-sidebar.css">
    <!-- Pocket Profile modal styles live in <head> so the overlay is hidden on
         first paint (prevents a flash of the modal during page load). -->
    <link rel="stylesheet" href="/assets/css/pocket-profile.css">
    <link rel="stylesheet" href="/assets/css/welcome.css">
    <?php if ($cssPage !== ''): ?>
        <link rel="stylesheet" href="/assets/css/pages/<?= $navEsc($cssPage) ?>.css">
    <?php endif; ?>
</head>

<body class="hris-app page-<?= $navEsc($cssPage) ?><?= $embedded ? ' is-embedded' : '' ?>">

    <?php if (!$embedded): ?>

        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

        <!-- =========================================
             SIDEBAR
        ========================================== -->

        <aside class="sidebar hidden" id="employeeSidebar">

            <a class="logo-group" href="/employee/dashboard.php" aria-label="Employee dashboard">
                <span class="logo-mark">H</span>
                <span class="logo-text">
                    <strong>HRIS</strong>
                    <small>Employee Portal</small>
                </span>
            </a>

            <nav class="nav-list" aria-label="Main navigation">

                <?php foreach ($navSections as $navSection): ?>

                    <?php
                    $navVisible = array_values(array_filter(
                        $navSection['items'],
                        static fn(array $navEntry): bool => !empty($navEntry['visible'])
                    ));

                    if (!$navVisible) {
                        continue;
                    }
                    ?>

                    <div class="nav-section">

                        <p class="nav-section-label"><?= $navEsc($navSection['label']) ?></p>

                        <?php foreach ($navVisible as $navEntry): ?>

                            <?php $navActive = in_array($currentPage, $navEntry['pages'], true); ?>

                            <a
                                class="nav-item <?= $navActive ? 'active' : '' ?>"
                                href="<?= $navEsc($navEntry['href']) ?>"
                                <?= $navActive ? 'aria-current="page"' : '' ?>>
                                <span class="nav-icon"><i class="bi <?= $navEsc($navEntry['icon']) ?>" aria-hidden="true"></i></span>
                                <span class="nav-text"><?= $navEsc($navEntry['label']) ?></span>
                            </a>

                        <?php endforeach; ?>

                    </div>

                <?php endforeach; ?>

            </nav>

            <!-- SIDEBAR FOOTER -->

            <div class="sidebar-footer">

                <div class="footer-line"></div>

                <!-- Opens the Pocket Profile modal (wired in footer.php). -->
                <div
                    class="admin-profile"
                    id="sidebarProfile"
                    role="button"
                    tabindex="0"
                    data-pocket-trigger="1"
                    title="View your pocket profile">

                    <?php if ($sidebarHasPhoto): ?>
                        <span class="avatar avatar-img"><img src="<?= $navEsc($sidebarAvatar) ?>" alt=""></span>
                    <?php else: ?>
                        <span class="avatar"><?= $navEsc($navInitials) ?></span>
                    <?php endif; ?>

                    <span class="admin-info">
                        <strong><?= $navEsc($navName) ?></strong>
                        <span><?= $navEsc($navEmail) ?></span>
                    </span>

                </div>

                <a class="logout-btn" href="/authentication/logout.php">
                    <svg class="logout-ico" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span>Log Out</span>
                </a>

            </div>

        </aside>

    <?php endif; ?>

    <!-- =========================================
         MAIN CONTENT
    ========================================== -->

    <main class="main">

        <?php if (!$embedded): ?>

            <header class="topbar">

                <div class="topbar-title">

                    <span class="eyebrow"><?= $navEsc($eyebrowText) ?></span>

                    <div class="title-row">

                        <button
                            type="button"
                            class="sidebar-toggle"
                            id="sidebarToggle"
                            aria-label="Open navigation"
                            aria-expanded="false"
                            aria-controls="employeeSidebar">
                            <span class="hb-line"></span>
                            <span class="hb-line"></span>
                            <span class="hb-line"></span>
                        </button>

                        <strong><?= $navEsc($pageTitle) ?></strong>

                    </div>

                    <?php if ($subtitleText !== ''): ?>
                        <span class="muted" style="font-size:12px"><?= $navEsc($subtitleText) ?></span>
                    <?php endif; ?>

                </div>

                <div class="topbar-actions">

                    <span
                        id="live-datetime"
                        class="system-status"
                        style="font-variant-numeric:tabular-nums"></span>

                    <?php if (!empty($realtime)): ?>
                        <span class="system-status" data-realtime-status>
                            <span class="status-dot" style="background:var(--muted);box-shadow:none"></span>
                            Offline
                        </span>
                    <?php endif; ?>

                    <?= $topbarExtra ?? '' ?>

                </div>

            </header>

        <?php endif; ?>

        <section class="content">

            <?php if (!$embedded): ?>
                <script>
                    (function() {

                        var sidebar = document.getElementById('employeeSidebar');
                        var backdrop = document.getElementById('sidebarBackdrop');
                        var toggle = document.getElementById('sidebarToggle');

                        if (!sidebar) {
                            return;
                        }

                        // Same breakpoint as the pinned sidebar in employee-sidebar.css.
                        var pinned = window.matchMedia('(min-width: 1200px)');

                        // A closed drawer must not be reachable with Tab.
                        function syncInert() {
                            var closedDrawer = !pinned.matches && sidebar.classList.contains('hidden');

                            if (closedDrawer) {
                                sidebar.setAttribute('inert', '');
                            } else {
                                sidebar.removeAttribute('inert');
                            }
                        }

                        function openSidebar() {
                            sidebar.classList.remove('hidden');
                            document.body.classList.add('sidebar-open');
                            if (backdrop) {
                                backdrop.classList.add('active');
                            }
                            if (toggle) {
                                toggle.setAttribute('aria-expanded', 'true');
                                toggle.setAttribute('aria-label', 'Close navigation');
                            }
                            syncInert();
                        }

                        function closeSidebar() {
                            sidebar.classList.add('hidden');
                            document.body.classList.remove('sidebar-open');
                            if (backdrop) {
                                backdrop.classList.remove('active');
                            }
                            if (toggle) {
                                toggle.setAttribute('aria-expanded', 'false');
                                toggle.setAttribute('aria-label', 'Open navigation');
                            }
                            syncInert();
                        }

                        if (toggle) {
                            toggle.addEventListener('click', function() {
                                if (sidebar.classList.contains('hidden')) {
                                    openSidebar();
                                } else {
                                    closeSidebar();
                                }
                            });
                        }

                        if (backdrop) {
                            backdrop.addEventListener('click', closeSidebar);
                        }

                        document.addEventListener('keydown', function(event) {
                            if (event.key === 'Escape') {
                                closeSidebar();
                            }
                        });

                        sidebar.querySelectorAll('a.nav-item').forEach(function(link) {
                            link.addEventListener('click', closeSidebar);
                        });

                        // Resizing to a wide screen resets the drawer state.
                        pinned.addEventListener('change', closeSidebar);

                        syncInert();

                        // Keep the current page visible in a long menu.
                        var current = sidebar.querySelector('[aria-current="page"]');

                        if (current) {
                            var offset = current.getBoundingClientRect().top - sidebar.getBoundingClientRect().top;
                            sidebar.scrollTop = Math.max(0, offset - sidebar.clientHeight / 2);
                        }

                    })();
                </script>
            <?php endif; ?>
