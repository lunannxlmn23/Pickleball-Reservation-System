<?php
require_once __DIR__ . '/admin_data.php';
require_once __DIR__ . '/../assets/icons.php';

header('Cache-Control: no-store');

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function adminUrl(array $params): string
{
    return '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

function adminDate(?string $value, string $format = 'M j, Y g:i A'): string
{
    return $value ? (new DateTimeImmutable($value, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Asia/Manila'))->format($format) : '—';
}

function adminBadge(string $value): string
{
    $class = match ($value) {
        'Confirmed', 'Approved', 'approved', 'Active', 'Available' => 'pr-badge--success',
        'Pending', 'pending', 'Pending Approval', 'Held' => 'pr-badge--warn',
        'Cancelled', 'Rejected', 'rejected', 'Expired', 'Inactive', 'Blocked' => 'pr-badge--danger',
        default => '',
    };
    return '<span class="pr-badge ' . $class . '">' . h($value) . '</span>';
}

function adminTable(array $data, array $headings, array $params, callable $render, string $empty): void
{
    ?>
    <div class="pr-table-wrap">
        <table class="pr-table">
            <thead>
                <tr>
                    <?php foreach ($headings as $heading): ?>
                        <th scope="col"><?= h($heading) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!$data['rows']): ?>
                    <tr>
                        <td colspan="<?= count($headings) ?>" style="text-align:center;padding:32px 18px;color:var(--pr-muted);"><?= h($empty) ?></td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($data['rows'] as $row): ?>
                    <tr><?php $render($row); ?></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <footer class="pr-table-footer">
        <span class="pr-mono">
            <?= $data['rows']
                ? 'Showing ' . ($data['offset'] + 1) . '–' . ($data['offset'] + count($data['rows'])) . ' of ' . $data['total'] . ' results'
                : 'Showing 0 results' ?>
        </span>
        <?php if ($data['pages'] > 1): ?>
            <nav class="pr-pagination" aria-label="Pagination">
                <?php if ($data['page'] > 1): ?>
                    <a class="pr-page-btn" aria-label="Previous page" href="<?= h(adminUrl(array_replace($params, [$data['key'] => $data['page'] - 1]))) ?>">
                        <?= pr_icon('chevron-left', 'pr-icon pr-icon--sm') ?>
                    </a>
                <?php endif; ?>
                <?php for ($page = max(1, $data['page'] - 1); $page <= min($data['pages'], $data['page'] + 1); $page++): ?>
                    <a class="pr-page-btn<?= $page === $data['page'] ? ' is-active' : '' ?>" <?= $page === $data['page'] ? 'aria-current="page"' : '' ?>
                       href="<?= h(adminUrl(array_replace($params, [$data['key'] => $page]))) ?>"><?= $page ?></a>
                <?php endfor; ?>
                <?php if ($data['page'] < $data['pages']): ?>
                    <a class="pr-page-btn" aria-label="Next page" href="<?= h(adminUrl(array_replace($params, [$data['key'] => $data['page'] + 1]))) ?>">
                        <?= pr_icon('chevron-right', 'pr-icon pr-icon--sm') ?>
                    </a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </footer>
    <?php
}

function adminForm(string $action, int $id, string $class = 'admin-inline-form'): void
{
    ?>
    <form class="<?= h($class) ?>" method="post" action="actions.php" data-admin-action>
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="<?= h($action) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
    <?php
}

$views = [
    'dashboard' => ['label' => 'Dashboard', 'icon' => 'grid'],
    'reservations' => ['label' => 'Reservations', 'icon' => 'calendar'],
    'courts' => ['label' => 'Courts', 'icon' => 'court'],
    'users' => ['label' => 'Users', 'icon' => 'users'],
    'schedule' => ['label' => 'Schedule', 'icon' => 'clock'],
    'reports' => ['label' => 'Reports', 'icon' => 'chart'],
    'settings' => ['label' => 'Settings', 'icon' => 'settings'],
];
$requested = $_GET['view'] ?? null;
$view = is_string($requested) && isset($views[$requested]) ? $requested : 'dashboard';
$params = ['view' => $view];
foreach (['page', 'applications', 'courts', 'facilities', 'permissions', 'assignments'] as $pageKey) {
    $pageValue = filter_var($_GET[$pageKey] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($pageValue !== false) {
        $params[$pageKey] = $pageValue;
    }
}
$today = adminToday();
$account = null;
$error = null;
$search = '';
$facility = null;

try {
    $adminId = adminSessionId();
    $db = adminDb();
    $account = adminAccount($db, $adminId);
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    switch ($view) {
        case 'dashboard':
            $metrics = adminMetrics($db);
            $reservations = adminReservations($db, 4);
            break;
        case 'reservations':
            $reservations = adminReservations($db, 20);
            break;
        case 'users':
            $value = $_GET['search'] ?? '';
            $search = is_string($value) && mb_check_encoding($value, 'UTF-8') ? mb_substr(trim($value), 0, 200, 'UTF-8') : '';
            $params['search'] = $search;
            $users = adminUsers($db, $search);
            $applications = adminApplications($db);
            break;
        case 'courts':
            $courts = adminCourts($db);
            $facilities = adminFacilities($db);
            if (isset($_GET['facility'])) {
                $facilityId = adminId($_GET['facility']);
                $facility = adminFacility($db, $facilityId);
                $facility['can_approve'] = adminListingReady($db, $facilityId);
                $facility['needs_review'] = !$facility['can_approve'];
                $params['facility'] = $facilityId;
                $permissions = adminPermissions($db, $facilityId);
                $assignments = adminAssignments($db, $facilityId);
            }
            break;
        case 'schedule':
            $schedules = adminSchedules($db);
            break;
        case 'settings':
            $platformSettings = adminSettings($db);
            break;
    }
} catch (AdminError $exception) {
    http_response_code($exception->getCode());
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    http_response_code(503);
    error_log('PickleReserve Admin dashboard error (' . get_class($exception) . ').');
    $error = 'The dashboard data could not be loaded. Try again.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PickleReserve | Admin</title>
    <link rel="stylesheet" href="../assets/ui.css">
    <style>
        .admin-shell {
            min-height: 100vh;
            display: flex;
        }
        .sidebar {
            width: 232px;
            min-height: 100vh;
            position: fixed;
            inset: 0 auto 0 0;
            z-index: 25;
            display: flex;
            flex-direction: column;
            padding: 20px 14px;
            background: var(--pr-forest);
            color: #C7D8CE;
            border-right: 1px solid rgba(255, 255, 255, 0.06);
        }
        .sidebar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 4px 8px 24px;
            margin-bottom: 12px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            color: #FFFFFF;
            text-decoration: none;
        }
        .sidebar-brand-name {
            display: block;
            font-family: var(--pr-font-display);
            font-size: 15.5px;
            font-weight: 700;
            letter-spacing: -0.02em;
            line-height: 1.15;
        }
        .sidebar-brand-sub {
            display: block;
            margin-top: 2px;
            color: #9BB8A8;
            font-size: 11px;
            font-weight: 500;
        }
        .sidebar-nav {
            display: grid;
            gap: 4px;
        }
        .sidebar-nav a,
        .sidebar-logout {
            display: flex;
            align-items: center;
            gap: 11px;
            min-height: 40px;
            padding: 0 12px;
            border-radius: var(--pr-radius-md);
            color: #C9DBD1;
            font-size: 13.5px;
            font-weight: 500;
            text-decoration: none;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .sidebar-nav a:hover {
            background: rgba(255, 255, 255, 0.08);
            color: #FFFFFF;
        }
        .sidebar-nav a.active {
            background: #FFFFFF;
            color: var(--pr-forest-deep);
            font-weight: 600;
        }
        .sidebar-nav a.active .pr-icon {
            color: var(--pr-forest);
        }
        .sidebar-bottom {
            margin-top: auto;
            padding-top: 16px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }
        .sidebar-logout {
            width: 100%;
            border: 1px solid rgba(255, 255, 255, 0.18);
            background: transparent;
            font-family: inherit;
            cursor: pointer;
        }
        .sidebar-logout:hover {
            background: rgba(255, 255, 255, 0.1);
            color: #FFFFFF;
        }

        .admin-main {
            width: calc(100% - 232px);
            min-height: 100vh;
            margin-left: 232px;
            padding: 24px 32px 44px;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            min-height: 62px;
            margin-bottom: 24px;
            padding: 10px 20px;
            border: 1px solid var(--pr-border);
            border-radius: var(--pr-radius-lg);
            background: var(--pr-surface);
            box-shadow: var(--pr-shadow-xs);
        }
        .topbar h1 {
            font-size: 21px;
            font-weight: 700;
        }
        .top-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .popover-wrap {
            position: relative;
        }
        .top-icon-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 36px;
            padding: 0 10px;
            border: 1px solid transparent;
            border-radius: var(--pr-radius-md);
            background: transparent;
            color: var(--pr-ink-secondary);
            font: inherit;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .top-icon-btn:hover {
            background: var(--pr-surface-subtle);
            color: var(--pr-forest);
        }
        .account-btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 4px 6px 4px 10px;
            border: 1px solid var(--pr-border);
            border-radius: 999px;
            background: var(--pr-surface);
            cursor: pointer;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        .account-btn:hover {
            border-color: var(--pr-border-strong);
            background: var(--pr-surface-subtle);
        }
        .account-text {
            text-align: right;
            line-height: 1.2;
            font-size: 11.5px;
            color: var(--pr-muted);
        }
        .account-text strong {
            display: block;
            color: var(--pr-ink);
            font-size: 12.5px;
            font-weight: 600;
        }
        .account-avatar {
            display: grid;
            place-items: center;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: var(--pr-forest);
            color: #FFFFFF;
            font-family: var(--pr-font-display);
            font-size: 12px;
            font-weight: 700;
        }
        .popover-menu {
            position: absolute;
            z-index: 30;
            top: calc(100% + 8px);
            right: 0;
            display: none;
            width: 256px;
            padding: 14px 16px;
            border: 1px solid var(--pr-border);
            border-radius: var(--pr-radius-lg);
            background: var(--pr-surface);
            box-shadow: var(--pr-shadow-md);
            color: var(--pr-ink);
        }
        .popover-menu.open {
            display: block;
        }
        .popover-menu strong {
            display: block;
            margin-bottom: 6px;
            font-size: 13px;
        }
        .popover-menu p {
            color: var(--pr-muted);
            font-size: 12.5px;
            line-height: 1.5;
        }
        .notification-item {
            padding-top: 10px;
            margin-top: 8px;
            border-top: 1px solid var(--pr-border);
            font-size: 12.5px;
            color: var(--pr-muted);
        }

        /* KPI Stats */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .stat-card {
            padding: 20px;
            border: 1px solid var(--pr-border);
            border-radius: var(--pr-radius-lg);
            background: var(--pr-surface);
            box-shadow: var(--pr-shadow-xs);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 16px;
        }
        .stat-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .stat-label {
            color: var(--pr-muted);
            font-size: 13px;
            font-weight: 600;
        }
        .stat-icon-box {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            background: var(--pr-surface-subtle);
            border: 1px solid var(--pr-border);
            color: var(--pr-green);
            display: grid;
            place-items: center;
        }
        .stat-value {
            font-family: var(--pr-font-display);
            font-size: 28px;
            font-weight: 700;
            line-height: 1.05;
            letter-spacing: -0.02em;
            color: var(--pr-ink);
        }
        .stat-detail {
            margin-top: 5px;
            color: var(--pr-muted);
            font-size: 12.5px;
        }
        .stat-card--accent {
            background: var(--pr-forest);
            border-color: var(--pr-forest);
            color: #FFFFFF;
        }
        .stat-card--accent .stat-label,
        .stat-card--accent .stat-detail {
            color: #C2D7CC;
        }
        .stat-card--accent .stat-value {
            color: #FFFFFF;
        }
        .stat-card--accent .stat-icon-box {
            background: rgba(255, 255, 255, 0.12);
            border-color: rgba(255, 255, 255, 0.12);
            color: var(--pr-lime);
        }

        /* Admin Forms & Controls */
        .admin-inline-form {
            display: inline-flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }
        .admin-stack-form {
            display: grid;
            gap: 10px;
        }
        .search-bar {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .search-bar .pr-input {
            width: 240px;
            min-height: 34px;
            padding: 5px 10px;
        }
        .settings-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            max-width: 720px;
        }
        .settings-footer {
            grid-column: 1 / -1;
            display: flex;
            align-items: center;
            justify-content: flex-start;
            padding-top: 12px;
            border-top: 1px solid var(--pr-border);
        }
        .facility-review-bar {
            padding: 16px 22px;
            border-bottom: 1px solid var(--pr-border);
            background: var(--pr-surface-subtle);
            display: grid;
            gap: 10px;
        }
        .facility-review-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
        }
        .doc-link {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 12.5px;
            font-weight: 600;
            margin-bottom: 4px;
        }
        .action-stack {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 6px;
        }
        .access-wrap {
            max-width: 480px;
            margin: 64px auto;
            padding: 0 16px;
        }

        @media (max-width: 1100px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .admin-main {
                padding: 20px 22px 36px;
            }
        }
        @media (max-width: 760px) {
            .sidebar {
                width: 64px;
                padding: 16px 8px;
            }
            .sidebar-brand {
                justify-content: center;
                padding: 4px 0 18px;
            }
            .sidebar-brand-copy,
            .sidebar-nav a span,
            .sidebar-logout span {
                display: none;
            }
            .sidebar-nav a,
            .sidebar-logout {
                justify-content: center;
                padding: 0;
            }
            .admin-main {
                width: calc(100% - 64px);
                margin-left: 64px;
                padding: 16px 14px 32px;
            }
            .top-icon-btn span,
            .account-text {
                display: none;
            }
            .account-btn {
                padding: 3px;
            }
            .settings-grid {
                grid-template-columns: 1fr;
            }
            .search-bar .pr-input {
                width: 100%;
            }
        }
        @media (max-width: 520px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="pr-app">
<?php if (!$account): ?>
    <main class="access-wrap">
        <div class="pr-notice pr-notice--error" role="alert">
            <?= pr_icon('alert-circle') ?>
            <div>
                <p style="margin-bottom:10px;"><?= h($error) ?></p>
                <a class="pr-btn pr-btn--primary pr-btn--sm" href="../login.php">Sign in</a>
            </div>
        </div>
    </main>
<?php else: ?>
    <div class="admin-shell">
        <aside class="sidebar">
            <a class="sidebar-brand" href="<?= h(adminUrl(['view' => 'dashboard'])) ?>">
                <?= pr_brand_mark('dark') ?>
                <span class="sidebar-brand-copy">
                    <span class="sidebar-brand-name">PickleReserve</span>
                    <span class="sidebar-brand-sub">Admin Console</span>
                </span>
            </a>

            <nav class="sidebar-nav" aria-label="Main navigation">
                <?php foreach ($views as $key => $meta): ?>
                    <a data-view="<?= h($key) ?>"
                       href="<?= h(adminUrl(['view' => $key])) ?>"
                       <?= $view === $key ? 'class="active" aria-current="page"' : '' ?>
                       title="<?= h($meta['label']) ?>">
                        <?= pr_icon($meta['icon']) ?>
                        <span><?= h($meta['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="sidebar-bottom">
                <form action="../logout.php" method="post">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                    <button class="sidebar-logout" type="submit" title="Log out">
                        <?= pr_icon('log-out') ?>
                        <span>Logout</span>
                    </button>
                </form>
            </div>
        </aside>

        <main class="admin-main" id="dashboard">
            <div id="dashboardContent">
                <header class="topbar">
                    <h1><?= $view === 'dashboard' ? 'Hello, ' . h($account['fullname']) : h($views[$view]['label']) ?></h1>
                    <div class="top-actions">
                        <div class="popover-wrap support-wrap">
                            <button class="top-icon-btn" id="supportButton" type="button" aria-expanded="false">
                                <?= pr_icon('help') ?>
                                <span>Support</span>
                            </button>
                            <div class="popover-menu" id="supportMenu">
                                <strong>Need assistance?</strong>
                                <p>Contact the PickleReserve support team for help with facilities, reservations, or admin accounts.</p>
                            </div>
                        </div>

                        <div class="popover-wrap notification-wrap">
                            <button class="top-icon-btn" id="notificationButton" type="button" aria-label="Open notifications" aria-expanded="false">
                                <?= pr_icon('bell') ?>
                            </button>
                            <div class="popover-menu" id="notificationMenu">
                                <strong>Notifications</strong>
                                <div class="notification-item">No notifications to display.</div>
                            </div>
                        </div>

                        <div class="popover-wrap profile-wrap">
                            <button class="account-btn" id="profileButton" type="button" aria-expanded="false">
                                <span class="account-text">
                                    <strong><?= h($account['fullname']) ?></strong>
                                    Admin
                                </span>
                                <span class="account-avatar"><?= h(mb_strtoupper(mb_substr($account['fullname'], 0, 1))) ?></span>
                            </button>
                            <div class="popover-menu" id="profileMenu">
                                <strong><?= h($account['fullname']) ?></strong>
                                <p>Administrator account</p>
                            </div>
                        </div>
                    </div>
                </header>

                <div id="adminFeedback" class="pr-notice pr-notice--info" role="status" hidden>
                    <?= pr_icon('info') ?>
                    <span data-feedback-text></span>
                </div>

                <?php if ($error): ?>
                    <div class="pr-notice pr-notice--error" role="alert">
                        <?= pr_icon('alert-circle') ?>
                        <span><?= h($error) ?></span>
                    </div>
                <?php elseif ($view === 'dashboard'): ?>
                    <section class="stats-grid" aria-label="System overview">
                        <article class="stat-card">
                            <div class="stat-top">
                                <span class="stat-label">Total Reservations</span>
                                <span class="stat-icon-box"><?= pr_icon('calendar') ?></span>
                            </div>
                            <div>
                                <p class="stat-value pr-mono"><?= number_format($metrics['reservations']) ?></p>
                                <p class="stat-detail">All recorded bookings</p>
                            </div>
                        </article>

                        <article class="stat-card">
                            <div class="stat-top">
                                <span class="stat-label">Active Reservations</span>
                                <span class="stat-icon-box"><?= pr_icon('clock') ?></span>
                            </div>
                            <div>
                                <p class="stat-value pr-mono"><?= number_format($metrics['active_reservations']) ?></p>
                                <p class="stat-detail">Holding a schedule slot</p>
                            </div>
                        </article>

                        <article class="stat-card">
                            <div class="stat-top">
                                <span class="stat-label">Total Users</span>
                                <span class="stat-icon-box"><?= pr_icon('users') ?></span>
                            </div>
                            <div>
                                <p class="stat-value pr-mono"><?= number_format($metrics['users']) ?></p>
                                <p class="stat-detail">Registered accounts</p>
                            </div>
                        </article>

                        <article class="stat-card stat-card--accent">
                            <div class="stat-top">
                                <span class="stat-label">Active Courts</span>
                                <span class="stat-icon-box"><?= pr_icon('court') ?></span>
                            </div>
                            <div>
                                <p class="stat-value pr-mono"><?= number_format($metrics['active_courts']) ?></p>
                                <p class="stat-detail">Out of <?= number_format($metrics['courts']) ?> total courts</p>
                            </div>
                        </article>
                    </section>
                <?php endif; ?>

                <?php if (!$error && in_array($view, ['dashboard', 'reservations'], true)): ?>
                    <section class="pr-card" id="reservations">
                        <div class="pr-card-head">
                            <h2 class="pr-card-title">
                                <?= pr_icon('calendar') ?>
                                <span><?= $view === 'dashboard' ? 'Recent Reservations' : 'All Reservations' ?></span>
                            </h2>
                            <a class="pr-btn pr-btn--secondary pr-btn--sm" href="<?= h(adminUrl(['view' => $view === 'dashboard' ? 'reservations' : 'dashboard'])) ?>">
                                <?php if ($view === 'dashboard'): ?>
                                    <span>View all</span>
                                    <?= pr_icon('arrow-right', 'pr-icon pr-icon--sm') ?>
                                <?php else: ?>
                                    <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                                    <span>Back to overview</span>
                                <?php endif; ?>
                            </a>
                        </div>
                        <?php adminTable($reservations, ['Reference', 'Player', 'Facility', 'Court', 'Start (Manila)', 'End (Manila)', 'Status'], $params, static function ($row) { ?>
                            <td class="pr-mono"><strong><?= h($row['booking_reference']) ?></strong></td>
                            <td><?= h($row['fullname']) ?></td>
                            <td><?= h($row['facility_name']) ?></td>
                            <td><?= h($row['court_name']) ?></td>
                            <td class="pr-mono"><?= h(adminDate($row['start_time'])) ?></td>
                            <td class="pr-mono"><?= h(adminDate($row['end_time'])) ?></td>
                            <td><?= adminBadge($row['reservation_status']) ?></td>
                        <?php }, 'No reservations found.'); ?>
                    </section>

                <?php elseif (!$error && $view === 'users'): ?>
                    <section class="pr-card">
                        <div class="pr-card-head">
                            <h2 class="pr-card-title">
                                <?= pr_icon('users') ?>
                                <span>Users</span>
                            </h2>
                            <form class="search-bar" method="get">
                                <input type="hidden" name="view" value="users">
                                <label class="sr-only" for="userSearch" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);">Search accounts</label>
                                <input class="pr-input" id="userSearch" type="search" name="search" maxlength="200" placeholder="Search name, username, or email" value="<?= h($search) ?>">
                                <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit">
                                    <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                                    <span>Search</span>
                                </button>
                            </form>
                        </div>
                        <?php adminTable($users, ['ID', 'Full Name', 'Username', 'Email', 'Role', 'Profile'], $params, static function ($row) { ?>
                            <td class="pr-mono">#<?= (int) $row['id'] ?></td>
                            <td><strong><?= h($row['fullname']) ?></strong></td>
                            <td class="pr-mono"><?= h($row['username']) ?></td>
                            <td><?= h($row['email'] ?? '—') ?></td>
                            <td><span class="pr-badge"><?= h(ucfirst((string) $row['role'])) ?></span></td>
                            <td>
                                <details class="pr-details">
                                    <summary class="pr-btn pr-btn--secondary pr-btn--sm">
                                        <?= pr_icon('edit', 'pr-icon pr-icon--sm') ?>
                                        <span>Edit profile</span>
                                    </summary>
                                    <div class="pr-details-panel">
                                        <?php adminForm('edit_profile', (int) $row['id'], 'admin-stack-form'); ?>
                                            <label class="pr-field"><span>Full name</span><input class="pr-input" name="fullname" required maxlength="200" value="<?= h($row['fullname']) ?>"></label>
                                            <label class="pr-field"><span>Username</span><input class="pr-input" name="username" required maxlength="50" pattern="[A-Za-z0-9_]{3,50}" value="<?= h($row['username']) ?>"></label>
                                            <label class="pr-field"><span>Email</span><input class="pr-input" name="email" type="email" required maxlength="200" value="<?= h($row['email']) ?>"></label>
                                            <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">Save profile</button>
                                        </form>
                                    </div>
                                </details>
                            </td>
                        <?php }, 'No matching accounts.'); ?>
                    </section>

                    <section class="pr-card">
                        <div class="pr-card-head">
                            <h2 class="pr-card-title">
                                <?= pr_icon('briefcase') ?>
                                <span>Owner Applications</span>
                            </h2>
                        </div>
                        <?php adminTable($applications, ['Applicant', 'Username', 'Submitted (Manila)', 'Business Details', 'Documents', 'Status', 'Review'], $params, static function ($row) { ?>
                            <td><strong><?= h($row['fullname']) ?></strong></td>
                            <td class="pr-mono"><?= h($row['username']) ?></td>
                            <td class="pr-mono"><?= h(adminDate($row['application_date'])) ?></td>
                            <td>
                                <strong><?= h($row['business_name'] ?? 'Legacy application') ?></strong>
                                <div class="pr-small"><?= h($row['business_type'] ?? '—') ?> · <?= h($row['business_address'] ?? '—') ?></div>
                                <div class="pr-small"><?= h($row['contact_number'] ?? '—') ?></div>
                            </td>
                            <td>
                                <?php $docIds = array_filter(explode(',', (string) ($row['document_ids'] ?? ''))); ?>
                                <?php if (!$docIds): ?>
                                    <span class="pr-muted">—</span>
                                <?php else: ?>
                                    <?php foreach ($docIds as $index => $documentId): ?>
                                        <div>
                                            <a class="doc-link" href="application_document.php?id=<?= (int) $documentId ?>">
                                                <?= pr_icon('file-text', 'pr-icon pr-icon--sm') ?>
                                                <span>Document <?= $index + 1 ?></span>
                                            </a>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                            <td><?= adminBadge($row['application_status']) ?></td>
                            <td>
                                <?php if ($row['application_status'] === 'pending'): ?>
                                    <div class="action-stack">
                                        <?php adminForm('approve_application', (int) $row['application_id']); ?>
                                            <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">
                                                <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                                <span>Approve</span>
                                            </button>
                                        </form>
                                        <details class="pr-details">
                                            <summary class="pr-btn pr-btn--danger pr-btn--sm">
                                                <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                                <span>Reject</span>
                                            </summary>
                                            <div class="pr-details-panel">
                                                <?php adminForm('reject_application', (int) $row['application_id'], 'admin-stack-form'); ?>
                                                    <label class="pr-field"><span>Rejection reason</span><input class="pr-input" name="reason" required maxlength="500" placeholder="Reason for rejection"></label>
                                                    <button class="pr-btn pr-btn--danger-solid pr-btn--sm" type="submit">Confirm rejection</button>
                                                </form>
                                            </div>
                                        </details>
                                    </div>
                                <?php else: ?>
                                    <div class="pr-small"><?= h($row['reviewer'] ?? '—') ?> · <?= h(adminDate($row['reviewed_at'])) ?></div>
                                    <?php if ($row['rejection_reason'] !== null): ?>
                                        <div class="pr-small" style="color:var(--pr-danger-text);margin-top:3px;"><?= h($row['rejection_reason']) ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        <?php }, 'No Owner applications submitted.'); ?>
                    </section>

                <?php elseif (!$error && $view === 'courts'): ?>
                    <section class="pr-card">
                        <div class="pr-card-head">
                            <h2 class="pr-card-title">
                                <?= pr_icon('building') ?>
                                <span>Facility Listings</span>
                            </h2>
                        </div>
                        <?php adminTable($facilities, ['Facility', 'Type', 'Barangay', 'Listing Status', 'Review'], $params, static function ($row) { ?>
                            <td><strong><?= h($row['facility_name']) ?></strong></td>
                            <td><?= h($row['facility_type']) ?></td>
                            <td><?= h($row['barangay_name']) ?></td>
                            <td><?= adminBadge($row['listing_status']) ?></td>
                            <td>
                                <?php if ($row['needs_review']): ?>
                                    <div class="pr-small" style="color:var(--pr-warn-text);margin-bottom:5px;">Authorization needs review</div>
                                <?php endif; ?>
                                <a class="pr-btn pr-btn--secondary pr-btn--sm" href="<?= h(adminUrl(['view' => 'courts', 'facility' => $row['facility_id']])) ?>">
                                    <?= pr_icon('shield-check', 'pr-icon pr-icon--sm') ?>
                                    <span>Review facility</span>
                                </a>
                            </td>
                        <?php }, 'No facilities found.'); ?>
                    </section>

                    <?php if ($facility): ?>
                        <section class="pr-card">
                            <div class="pr-card-head">
                                <h2 class="pr-card-title">
                                    <?= pr_icon('shield-check') ?>
                                    <span><?= h($facility['facility_name']) ?> — Authorization &amp; Listing</span>
                                </h2>
                                <?= adminBadge($facility['listing_status']) ?>
                            </div>
                            <div class="facility-review-bar">
                                <p class="pr-small"><?= h($facility['facility_type']) ?> · <?= h($facility['barangay_name']) ?></p>
                                <?php if ($facility['listing_status'] === 'Active' && $facility['needs_review']): ?>
                                    <div class="pr-notice pr-notice--warn" role="status" style="margin-bottom:0;">
                                        <?= pr_icon('alert-circle') ?>
                                        <span>Published listing requires authorization review.</span>
                                    </div>
                                <?php endif; ?>
                                <?php if ($facility['listing_status'] === 'Pending Approval'): ?>
                                    <?php if (!$facility['can_approve']): ?>
                                        <p class="pr-small">A matching, verified authorization with evidence and a current validity date is required before approving.</p>
                                    <?php endif; ?>
                                    <div class="facility-review-actions">
                                        <?php adminForm('approve_listing', $facilityId); ?>
                                            <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit" <?= $facility['can_approve'] ? '' : 'disabled' ?>>
                                                <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                                <span>Approve listing</span>
                                            </button>
                                        </form>
                                        <?php adminForm('reject_listing', $facilityId); ?>
                                            <button class="pr-btn pr-btn--danger pr-btn--sm" type="submit">
                                                <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                                <span>Reject listing</span>
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                                <p class="pr-small">Evidence preview and approval of pending evidence require approved document storage.</p>
                            </div>
                            <?php adminTable($permissions, ['Authorization', 'Status', 'Valid Until', 'Evidence', 'Review'], $params, static function ($row) use ($today) { ?>
                                <td><strong><?= h($row['permission_type']) ?></strong></td>
                                <td><?= adminBadge($row['permission_status']) ?></td>
                                <td class="pr-mono">
                                    <?= h($row['valid_until'] ?? 'Date pending clarification') ?>
                                    <?php if ($row['valid_until'] && $row['valid_until'] < $today): ?>
                                        <span style="color:var(--pr-danger-text);font-weight:600;"> (Expired)</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $row['has_evidence'] ? 'Evidence reference on record' : 'Missing evidence' ?></td>
                                <td>
                                    <?php if ($row['permission_status'] === 'Pending'): ?>
                                        <?php adminForm('reject_permission', (int) $row['permission_id']); ?>
                                            <button class="pr-btn pr-btn--danger pr-btn--sm" type="submit">Reject authorization</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="pr-mono pr-small"><?= h(adminDate($row['verified_at'])) ?></span>
                                    <?php endif; ?>
                                </td>
                            <?php }, 'No authorization records found.'); ?>
                        </section>

                        <section class="pr-card">
                            <div class="pr-card-head">
                                <h2 class="pr-card-title">
                                    <?= pr_icon('users') ?>
                                    <span>Assigned Owners</span>
                                </h2>
                                <?php adminForm('assign_owner', $facilityId, 'search-bar'); ?>
                                    <label class="pr-small" for="ownerIdInput" style="font-weight:600;">Owner ID</label>
                                    <input class="pr-input" id="ownerIdInput" type="number" min="1" max="2147483647" name="owner_id" placeholder="User ID" style="width:130px;" required>
                                    <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">
                                        <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                                        <span>Assign Owner</span>
                                    </button>
                                </form>
                            </div>
                            <?php adminTable($assignments, ['Owner ID', 'Full Name', 'Username', 'Assignment', 'Action'], $params, static function ($row) use ($facilityId) { ?>
                                <td class="pr-mono">#<?= (int) $row['owner_id'] ?></td>
                                <td><strong><?= h($row['fullname']) ?></strong></td>
                                <td class="pr-mono"><?= h($row['username']) ?></td>
                                <td><?= adminBadge($row['assignment_status']) ?></td>
                                <td>
                                    <?php if ($row['assignment_status'] === 'Active'): ?>
                                        <?php adminForm('deactivate_assignment', (int) $row['facility_owner_id']); ?>
                                            <input type="hidden" name="facility_id" value="<?= $facilityId ?>">
                                            <button class="pr-btn pr-btn--danger pr-btn--sm" type="submit">Deactivate</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="pr-muted">—</span>
                                    <?php endif; ?>
                                </td>
                            <?php }, 'No Owners assigned to this facility.'); ?>
                        </section>
                    <?php endif; ?>

                    <section class="pr-card">
                        <div class="pr-card-head">
                            <h2 class="pr-card-title">
                                <?= pr_icon('court') ?>
                                <span>Courts</span>
                            </h2>
                        </div>
                        <?php adminTable($courts, ['Facility', 'Court', 'Hourly Rate', 'Status'], $params, static function ($row) { ?>
                            <td><?= h($row['facility_name']) ?></td>
                            <td><strong><?= h($row['court_name']) ?></strong></td>
                            <td class="pr-mono">₱<?= h(number_format((float) $row['hourly_rate'], 2)) ?></td>
                            <td><?= adminBadge($row['court_status']) ?></td>
                        <?php }, 'No courts found.'); ?>
                    </section>

                <?php elseif (!$error && $view === 'schedule'): ?>
                    <section class="pr-card">
                        <div class="pr-card-head">
                            <h2 class="pr-card-title">
                                <?= pr_icon('clock') ?>
                                <span>Court Schedules</span>
                            </h2>
                        </div>
                        <?php adminTable($schedules, ['Facility', 'Court', 'Start (Manila)', 'End (Manila)', 'Status'], $params, static function ($row) { ?>
                            <td><?= h($row['facility_name']) ?></td>
                            <td><strong><?= h($row['court_name']) ?></strong></td>
                            <td class="pr-mono"><?= h(adminDate($row['start_time'])) ?></td>
                            <td class="pr-mono"><?= h(adminDate($row['end_time'])) ?></td>
                            <td><?= adminBadge($row['schedule_status']) ?></td>
                        <?php }, 'No schedules found.'); ?>
                    </section>

                <?php elseif (!$error && $view === 'settings'): ?>
                    <section class="pr-card">
                        <div class="pr-card-head">
                            <h2 class="pr-card-title">
                                <?= pr_icon('sliders') ?>
                                <span>Booking &amp; Deposit Rules</span>
                            </h2>
                        </div>
                        <div class="pr-card-body">
                            <div class="pr-notice pr-notice--info" style="margin-bottom:20px;">
                                <?= pr_icon('info') ?>
                                <span>These values apply to new reservations only. Existing reservations retain their booking-time snapshots. The 24-hour cancellation value is a proposed default and needs production policy approval.</span>
                            </div>

                            <form class="settings-grid" method="post" action="actions.php" data-admin-action>
                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="save_platform_settings">

                                <label class="pr-field">
                                    <span>Unpaid slot hold (minutes)</span>
                                    <input class="pr-input pr-mono" type="number" name="slot_hold_minutes" min="1" max="60" required value="<?= h($platformSettings['slot_hold_minutes'] ?? '15') ?>">
                                </label>

                                <label class="pr-field">
                                    <span>Proposed free-cancellation window (hours)</span>
                                    <input class="pr-input pr-mono" type="number" name="cancellation_window_hours" min="0" max="720" required value="<?= h($platformSettings['cancellation_window_hours'] ?? '24') ?>">
                                </label>

                                <label class="pr-field">
                                    <span>Minimum deposit (%)</span>
                                    <input class="pr-input pr-mono" type="number" name="deposit_min_percent" min="20" max="100" required value="<?= h($platformSettings['deposit_min_percent'] ?? '20') ?>">
                                </label>

                                <label class="pr-field">
                                    <span>Maximum deposit (%)</span>
                                    <input class="pr-input pr-mono" type="number" name="deposit_max_percent" min="20" max="100" required value="<?= h($platformSettings['deposit_max_percent'] ?? '100') ?>">
                                </label>

                                <label class="pr-field">
                                    <span>Default deposit (%)</span>
                                    <input class="pr-input pr-mono" type="number" name="default_deposit_percent" min="20" max="100" required value="<?= h($platformSettings['default_deposit_percent'] ?? '20') ?>">
                                </label>

                                <div class="settings-footer">
                                    <button class="pr-btn pr-btn--primary" type="submit">
                                        <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                        <span>Save settings</span>
                                    </button>
                                </div>
                            </form>

                            <p class="pr-small" style="margin-top:16px;">Commission and payout rules are not configured. No production earnings or payouts are calculated.</p>
                        </div>
                    </section>

                <?php elseif (!$error && $view === 'reports'): ?>
                    <section class="pr-card">
                        <div class="pr-card-head">
                            <h2 class="pr-card-title">
                                <?= pr_icon('chart') ?>
                                <span>Reports &amp; Analytics</span>
                            </h2>
                        </div>
                        <div class="pr-empty">
                            <div class="pr-empty-icon"><?= pr_icon('chart', 'pr-icon pr-icon--lg') ?></div>
                            <p>Reports and analytics are not available yet. Booking summaries will appear here once reporting is enabled.</p>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script>
        const menus = [
            [document.querySelector('#supportButton'), document.querySelector('#supportMenu'), '.support-wrap'],
            [document.querySelector('#notificationButton'), document.querySelector('#notificationMenu'), '.notification-wrap'],
            [document.querySelector('#profileButton'), document.querySelector('#profileMenu'), '.profile-wrap']
        ];
        menus.forEach(([button, menu]) => button.addEventListener('click', () => {
            const isOpen = menu.classList.toggle('open');
            button.setAttribute('aria-expanded', String(isOpen));
            menus.forEach(([otherBtn, otherMenu]) => {
                if (otherMenu !== menu) {
                    otherMenu.classList.remove('open');
                    otherBtn.setAttribute('aria-expanded', 'false');
                }
            });
        }));
        document.addEventListener('click', (event) => menus.forEach(([button, menu, wrapper]) => {
            if (!event.target.closest(wrapper)) {
                menu.classList.remove('open');
                button.setAttribute('aria-expanded', 'false');
            }
        }));

        const feedback = document.querySelector('#adminFeedback');
        const feedbackText = feedback ? feedback.querySelector('[data-feedback-text]') : null;
        const flashKey = 'pickleReserveAdminFeedback';

        function showFeedback(message, isError = false) {
            if (!feedback || !feedbackText) return;
            feedbackText.textContent = message;
            feedback.classList.toggle('pr-notice--error', isError);
            feedback.classList.toggle('pr-notice--success', !isError && message !== 'Saving…');
            feedback.classList.toggle('pr-notice--info', !isError && message === 'Saving…');
            feedback.hidden = false;
        }

        try {
            const message = sessionStorage.getItem(flashKey);
            if (message) {
                sessionStorage.removeItem(flashKey);
                showFeedback(message);
            }
        } catch {
            // The dashboard still works when browser storage is disabled.
        }

        document.addEventListener('submit', async (event) => {
            const form = event.target;
            if (!form.matches('form[data-admin-action]')) return;
            event.preventDefault();
            if (form.dataset.busy) return;
            form.dataset.busy = 'true';
            form.setAttribute('aria-busy', 'true');
            const button = form.querySelector('button[type="submit"]') || form.querySelector('button');
            if (button) button.disabled = true;
            showFeedback('Saving…');
            let result;
            try {
                const response = await fetch(form.action, { method: 'POST', body: new FormData(form) });
                result = await response.json();
                if (!response.ok || !result.success) {
                    showFeedback(result.message || 'The change could not be saved.', true);
                    return;
                }
            } catch {
                showFeedback('The server could not confirm the change. Reload the dashboard before retrying.', true);
                return;
            } finally {
                delete form.dataset.busy;
                form.removeAttribute('aria-busy');
                if (button) button.disabled = false;
            }
            try {
                sessionStorage.setItem(flashKey, result.message);
                window.location.reload();
            } catch {
                showFeedback(result.message + ' Reload to see the updated record.');
            }
        });
    </script>
<?php endif; ?>
</body>
</html>
