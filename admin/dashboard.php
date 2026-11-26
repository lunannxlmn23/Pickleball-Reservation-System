<?php
require_once __DIR__ . '/admin_data.php';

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
        'Confirmed', 'Approved', 'approved', 'Active', 'Available' => 'confirmed',
        'Pending', 'pending', 'Pending Approval' => 'pending',
        'Cancelled', 'Rejected', 'rejected', 'Expired', 'Inactive', 'Blocked' => 'cancelled',
        default => '',
    };
    return '<span class="badge ' . $class . '">' . h($value) . '</span>';
}

function adminTable(array $data, array $headings, array $params, callable $render, string $empty): void
{
    ?>
    <div class="table-wrap"><table><thead><tr>
        <?php foreach ($headings as $heading): ?><th scope="col"><?= h($heading) ?></th><?php endforeach; ?>
    </tr></thead><tbody>
        <?php if (!$data['rows']): ?><tr><td colspan="<?= count($headings) ?>"><?= h($empty) ?></td></tr><?php endif; ?>
        <?php foreach ($data['rows'] as $row): ?><tr><?php $render($row); ?></tr><?php endforeach; ?>
    </tbody></table></div>
    <footer class="table-footer">
        <span><?= $data['rows']
            ? 'Showing ' . ($data['offset'] + 1) . ' to ' . ($data['offset'] + count($data['rows'])) . ' of ' . $data['total'] . ' results'
            : 'Showing 0 results' ?></span>
        <?php if ($data['pages'] > 1): ?>
        <nav class="pagination" aria-label="Pagination">
            <?php if ($data['page'] > 1): ?><a class="page-btn" aria-label="Previous page" href="<?= h(adminUrl(array_replace($params, [$data['key'] => $data['page'] - 1]))) ?>">&lsaquo;</a><?php endif; ?>
            <?php for ($page = max(1, $data['page'] - 1); $page <= min($data['pages'], $data['page'] + 1); $page++): ?>
                <a class="page-btn<?= $page === $data['page'] ? ' active' : '' ?>" <?= $page === $data['page'] ? 'aria-current="page"' : '' ?>
                   href="<?= h(adminUrl(array_replace($params, [$data['key'] => $page]))) ?>"><?= $page ?></a>
            <?php endfor; ?>
            <?php if ($data['page'] < $data['pages']): ?><a class="page-btn" aria-label="Next page" href="<?= h(adminUrl(array_replace($params, [$data['key'] => $data['page'] + 1]))) ?>">&rsaquo;</a><?php endif; ?>
        </nav>
        <?php endif; ?>
    </footer>
    <?php
}

function adminForm(string $action, int $id): void
{
    ?>
    <form class="admin-form" method="post" action="actions.php" data-admin-action>
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="<?= h($action) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
    <?php
}

$views = ['dashboard' => 'Dashboard', 'reservations' => 'Reservations', 'courts' => 'Courts', 'users' => 'Users',
    'schedule' => 'Schedule', 'reports' => 'Reports', 'settings' => 'Settings'];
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
    <title>PickleReserve Admin</title>
    <style>
        :root { --forest:#0f3d2e; --forest-deep:#0b3225; --ink:#17211d; --muted:#77817c; --line:#e8ece9; --canvas:#f8f9fa; }
        * { box-sizing:border-box; }
        body { margin:0; min-width:320px; background:linear-gradient(135deg,#fafcfa 0%,#f4f7f5 100%); color:var(--ink); font-family:Inter,Helvetica,Arial,sans-serif; font-size:14px; }
        button { font:inherit; }
        .icon { width:20px; height:20px; fill:none; stroke:currentColor; stroke-width:1.9; stroke-linecap:round; stroke-linejoin:round; flex:0 0 auto; }
        .dashboard { min-height:100vh; display:flex; }
        .sidebar { width:220px; min-height:100vh; position:fixed; inset:0 auto 0 0; display:flex; flex-direction:column; padding:28px 14px 20px; background:linear-gradient(165deg,#104633 0%,#0b3728 100%); color:#d2dfd8; box-shadow:4px 0 20px rgba(11,49,36,.09); }
        .brand { display:flex; align-items:center; gap:10px; padding:0 10px 32px; color:#fff; }
        .brand-logo { display:grid; place-items:center; width:34px; height:34px; border-radius:7px; background:#226048; color:#fff; box-shadow:inset 0 1px 0 rgba(255,255,255,.09); }
        .brand-logo svg { width:25px; height:25px; fill:none; stroke:currentColor; stroke-width:2.35; stroke-linecap:round; stroke-linejoin:round; }
        .brand-name { display:block; font-size:15px; font-weight:750; letter-spacing:-.2px; }
        .brand-subtitle { display:block; margin-top:2px; color:#a8c0b4; font-size:11px; }
        .nav { display:grid; gap:5px; }
        .nav a, .logout { display:flex; align-items:center; gap:12px; min-height:43px; padding:0 12px; border-radius:9px; color:#c9d8d1; text-decoration:none; font-weight:500; transition:background-color .18s ease, color .18s ease, transform .18s ease; }
        .nav a:hover { background:#194c3b; color:#fff; transform:translateX(3px); }
        .nav a.active { background:#fff; color:var(--forest-deep); box-shadow:0 4px 12px rgba(0,0,0,.08); font-weight:650; }
        .sidebar-bottom { margin-top:auto; }
        .logout { width:100%; border:1px solid rgba(255,255,255,.24); background:transparent; cursor:pointer; }
        .logout:hover { background:rgba(255,255,255,.1); color:#fff; transform:translateY(-2px); }
        main { width:calc(100% - 220px); min-height:100vh; margin-left:220px; padding:30px 34px 38px; }
        main.empty-view { background:#fff; }
        .topbar { display:flex; align-items:center; justify-content:space-between; min-height:67px; margin-bottom:30px; padding:0 18px 0 21px; border:1px solid rgba(224,231,226,.88); border-radius:13px; background:rgba(255,255,255,.82); box-shadow:0 4px 16px rgba(23,53,39,.035); }
        h1 { margin:0; font-size:25px; letter-spacing:-.7px; font-weight:750; }
        .top-actions { display:flex; align-items:center; gap:23px; }
        .support-wrap, .profile-wrap { position:relative; }
        .support { display:flex; align-items:center; gap:7px; border:0; padding:2px; background:transparent; color:#53615a; text-decoration:none; font-weight:550; cursor:pointer; transition:color .16s ease, transform .16s ease; }
        .support:hover { color:var(--forest); transform:translateY(-1px); }
        .support .icon { width:18px; height:18px; }
        .support-menu, .profile-menu { position:absolute; z-index:5; top:33px; right:0; display:none; width:235px; padding:13px; border:1px solid #e4e9e6; border-radius:9px; background:#fff; box-shadow:0 12px 30px rgba(23,43,33,.16); color:#314039; }
        .support-menu.open, .profile-menu.open { display:block; }
        .support-menu strong, .profile-menu strong { display:block; margin-bottom:7px; font-size:13px; }
        .support-menu p, .profile-menu p { margin:0; color:#6d7972; font-size:12px; line-height:1.45; }
        .notification-wrap { position:relative; }
        .bell { position:relative; display:grid; place-items:center; border:0; padding:2px; background:transparent; color:#e15353; cursor:pointer; transition:transform .18s ease; }
        .bell:hover { transform:rotate(10deg) scale(1.08); }
        .notification-menu { position:absolute; z-index:5; top:33px; right:-55px; display:none; width:265px; padding:13px; border:1px solid #e4e9e6; border-radius:9px; background:#fff; box-shadow:0 12px 30px rgba(23,43,33,.16); color:#314039; }
        .notification-menu.open { display:block; }
        .notification-menu strong { display:block; margin-bottom:9px; font-size:13px; }
        .notification-item { padding:10px 0; border-top:1px solid #edf0ee; font-size:12px; line-height:1.45; color:#64716a; }
        .notification-item b { display:block; color:#27342d; font-size:12px; }
        .account { display:flex; align-items:center; gap:9px; border:0; padding:0; background:transparent; cursor:pointer; transition:transform .16s ease; }
        .account:hover { transform:translateY(-2px); }
        .account-text { text-align:right; line-height:1.25; font-size:12px; color:#7b847f; }
        .account-text strong { display:block; font-weight:650; color:#28342e; }
        .avatar { display:grid; place-items:center; width:35px; height:35px; border-radius:50%; background:#d8ddda; color:#718078; font-weight:700; font-size:12px; }
        .stats { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:18px; margin-bottom:30px; }
        .stat-card { position:relative; min-height:151px; padding:21px; border:1px solid #edf0ee; border-radius:11px; background:#fff; box-shadow:0 5px 15px rgba(26,47,37,.045); overflow:hidden; transition:transform .2s ease, box-shadow .2s ease; }
        .stat-card::after { content:""; position:absolute; bottom:0; left:21px; width:34px; height:3px; border-radius:3px 3px 0 0; background:#73ad85; transition:width .2s ease; }
        .stat-card:hover::after { width:62px; }
        .stat-card:hover { transform:translateY(-4px); box-shadow:0 11px 24px rgba(26,47,37,.1); }
        .stat-card .stat-icon { position:absolute; right:20px; top:20px; color:#7d8982; }
        .stat-label { margin:0 0 21px; color:#6d7872; font-size:13px; font-weight:550; }
        .stat-value { margin:0 0 8px; font-size:29px; line-height:1; letter-spacing:-1px; font-weight:750; }
        .stat-detail { margin:0; color:#89928d; font-size:12px; }
        .trend { color:#2e9360; font-weight:650; }
        .courts { border:1px dashed #d4e1a6; background:linear-gradient(145deg,#15523d,#0d392b); color:#fff; box-shadow:0 7px 16px rgba(15,61,46,.16); }
        .courts::after { background:#d5e58a; }
        .courts .stat-icon, .courts .stat-label, .courts .stat-detail { color:#c0d3ca; }
        .reservation-card { border:1px solid #edf0ee; border-radius:13px; background:#fff; box-shadow:0 8px 22px rgba(26,47,37,.055); overflow:hidden; }
        .section-head { display:flex; align-items:center; justify-content:space-between; padding:22px 23px 18px; }
        .section-head h2 { margin:0; font-size:17px; letter-spacing:-.3px; }
        .view-all { display:inline-flex; align-items:center; gap:6px; padding:8px 12px; border:1px solid #dfe5e1; border-radius:8px; background:#fff; color:#304239; font-size:12px; font-weight:600; cursor:pointer; transition:background-color .18s ease, border-color .18s ease, transform .18s ease; }
        .view-all:hover { background:#f7faf8; border-color:#bfcfc5; transform:translateY(-2px); }
        .table-wrap { overflow-x:auto; }
        table { width:100%; min-width:730px; border-collapse:collapse; text-align:left; }
        th { padding:12px 23px; border-bottom:1px solid var(--line); background:#fbfcfb; color:#929b96; font-size:10px; font-weight:700; letter-spacing:.55px; }
        td { padding:15px 23px; border-bottom:1px solid #f0f2f1; color:#49564f; vertical-align:middle; font-size:13px; }
        tbody tr { transition:background-color .16s ease; }
        tbody tr:hover { background:#f8fbf9; }
        tr:last-child td { border-bottom:0; }
        .person { display:flex; align-items:center; gap:10px; color:#26332c; font-weight:600; }
        .row-avatar { display:grid; place-items:center; width:30px; height:30px; border:2px solid #fff; border-radius:50%; box-shadow:0 2px 5px rgba(31,53,42,.14); color:#fff; font-size:10px; font-weight:700; }
        .sarah { background:#d29c85; } .michael { background:#6c94b0; } .amanda { background:#1d2220; } .david { background:#829b78; }
        .badge { display:inline-block; padding:5px 10px; border-radius:99px; font-size:11px; font-weight:650; }
        .confirmed { color:#238854; background:#e7f6ed; } .pending { color:#b77916; background:#fff4d7; } .cancelled { color:#d24f58; background:#fde9eb; }
        .row-actions { display:flex; align-items:center; gap:7px; }
        .action-btn { display:inline-flex; align-items:center; gap:4px; border:1px solid #e1e7e3; padding:6px 8px; border-radius:6px; background:#fff; color:#64716a; cursor:pointer; font-size:11px; font-weight:600; transition:background-color .16s ease, border-color .16s ease, color .16s ease, transform .16s ease; }
        .action-btn:hover { border-color:#bfcfc5; color:var(--forest); background:#f7faf8; transform:translateY(-1px); }
        .action-btn.delete:hover { border-color:#f1c5c9; color:#c9424c; background:#fff6f6; }
        .action-btn .icon { width:14px; height:14px; }
        .table-footer { display:flex; align-items:center; justify-content:space-between; padding:17px 23px; border-top:1px solid var(--line); color:#84908a; font-size:12px; }
        .pagination { display:flex; align-items:center; gap:5px; }
        .page-btn { display:grid; place-items:center; min-width:28px; height:28px; border:0; border-radius:6px; background:transparent; color:#68746d; cursor:pointer; font-size:12px; transition:background-color .16s ease, color .16s ease, transform .16s ease; }
        .page-btn:hover { background:#eff3f0; transform:translateY(-1px); } .page-btn.active { background:var(--forest); color:#fff; }
        .page-btn .icon { width:16px; height:16px; }
        @media (max-width:1050px) { .stats { grid-template-columns:repeat(2,minmax(0,1fr)); } main { padding:28px 25px; } }
        @media (max-width:700px) { .sidebar { width:64px; padding:18px 8px; } .brand { padding:0 7px 27px; } .brand-copy, .nav a span, .logout span { display:none; } .nav a, .logout { justify-content:center; padding:0; } main { width:calc(100% - 64px); margin-left:64px; padding:22px 16px; } .topbar { margin-bottom:24px; } .top-actions { gap:12px; } .support span, .account-text { display:none; } h1 { font-size:21px; } .section-head, .table-footer { padding-left:16px; padding-right:16px; } th, td { padding-left:16px; padding-right:16px; } .table-wrap { margin:0; -webkit-overflow-scrolling:touch; } }
        @media (max-width:480px) { .sidebar { width:56px; padding-left:6px; padding-right:6px; } .brand { padding-left:5px; padding-right:5px; } .brand-logo { width:34px; height:34px; } main { width:calc(100% - 56px); margin-left:56px; padding:18px 12px; } .stats { grid-template-columns:1fr; gap:12px; } .stat-card { min-height:132px; } .top-actions { gap:9px; } .account { gap:0; } .notification-menu { right:0; } .reservation-card { border-radius:9px; } .table-footer { align-items:flex-start; gap:12px; flex-direction:column; } .section-head { padding-top:18px; padding-bottom:14px; } }
        @media (prefers-reduced-motion:reduce) { *, *::before, *::after { scroll-behavior:auto !important; transition-duration:.01ms !important; animation-duration:.01ms !important; } }
        .page-btn { text-decoration:none; }
        .reservation-card + .reservation-card { margin-top:24px; }
        .admin-form { display:flex; align-items:center; flex-wrap:wrap; gap:8px; }
        .admin-form input, .admin-form textarea { max-width:100%; padding:6px 8px; border:1px solid var(--line); border-radius:6px; font:inherit; }
        td details[open] summary { margin-bottom:8px; }
        .admin-note, .admin-feedback { padding:0 23px 15px; color:var(--muted); }
        .admin-feedback[data-error] { color:#a52330; }
        .access-message { margin:0; padding:30px; }
    </style>
</head>
<body>
    <svg aria-hidden="true" style="display:none"><defs>
        <symbol id="i-grid" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></symbol>
        <symbol id="i-calendar" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></symbol>
        <symbol id="i-pin" viewBox="0 0 24 24"><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></symbol>
        <symbol id="i-users" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></symbol>
        <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
        <symbol id="i-chart" viewBox="0 0 24 24"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></symbol>
        <symbol id="i-settings" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.12 2.12-.06-.06a1.7 1.7 0 0 0-1.88-.34 1.7 1.7 0 0 0-1 1.55V20.3h-3v-.09a1.7 1.7 0 0 0-1-1.55 1.7 1.7 0 0 0-1.88.34l-.06.06-2.12-2.12.06-.06A1.7 1.7 0 0 0 7.08 15a1.7 1.7 0 0 0-1.55-1H5.4v-3h.13a1.7 1.7 0 0 0 1.55-1 1.7 1.7 0 0 0-.34-1.88l-.06-.06 2.12-2.12.06.06a1.7 1.7 0 0 0 1.88.34 1.7 1.7 0 0 0 1-1.55V4.7h3v.09a1.7 1.7 0 0 0 1 1.55 1.7 1.7 0 0 0 1.88-.34l.06-.06 2.12 2.12-.06.06a1.7 1.7 0 0 0-.34 1.88 1.7 1.7 0 0 0 1.55 1h.13v3h-.13a1.7 1.7 0 0 0-1.55 1Z"/></symbol>
        <symbol id="i-log-out" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></symbol>
        <symbol id="i-help" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9.7 9a2.4 2.4 0 1 1 4.25 1.55c-.96 1.2-1.95 1.47-1.95 2.95M12 17h.01"/></symbol>
        <symbol id="i-bell" viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></symbol>
        <symbol id="i-court" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="1"/><path d="M12 4v16M3 12h18M7 8a5 5 0 0 1 0 8M17 8a5 5 0 0 0 0 8"/></symbol>
        <symbol id="i-more" viewBox="0 0 24 24"><circle cx="5" cy="12" r="1" fill="currentColor"/><circle cx="12" cy="12" r="1" fill="currentColor"/><circle cx="19" cy="12" r="1" fill="currentColor"/></symbol>
        <symbol id="i-chevron-left" viewBox="0 0 24 24"><path d="m15 18-6-6 6-6"/></symbol><symbol id="i-chevron-right" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></symbol>
        <symbol id="i-edit" viewBox="0 0 24 24"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/></symbol>
        <symbol id="i-trash" viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 14h10l1-14M9 7V4h6v3"/></symbol>
    </defs></svg>
    <?php if (!$account): ?><main class="access-message"><p role="alert"><?= h($error) ?></p><a href="../login.php">Sign in</a></main><?php else: ?><div class="dashboard">
        <aside class="sidebar">
            <div class="brand"><span class="brand-logo" aria-label="PickleReserve logo"><svg viewBox="0 0 28 28" aria-hidden="true"><path d="M8.5 7.5c2.9-2.9 7.7-2.9 10.6 0s2.9 7.7 0 10.6l-2.2 2.2-10.6-10.6Z"/><path d="m10.2 18.6-3 3M7.5 15.8l-3 3"/><circle cx="19.7" cy="20.1" r="1.35" fill="currentColor" stroke="none"/></svg></span><span class="brand-copy"><span class="brand-name">PickleReserve</span><span class="brand-subtitle">Admin</span></span></div>
            <nav class="nav" aria-label="Main navigation">
                <a data-view="dashboard" href="<?= h(adminUrl(['view' => 'dashboard'])) ?>" <?= $view === 'dashboard' ? 'class="active" aria-current="page"' : '' ?>><svg class="icon"><use href="#i-grid"/></svg><span>Dashboard</span></a><a data-view="reservations" href="<?= h(adminUrl(['view' => 'reservations'])) ?>" <?= $view === 'reservations' ? 'class="active" aria-current="page"' : '' ?>><svg class="icon"><use href="#i-calendar"/></svg><span>Reservations</span></a><a data-view="courts" href="<?= h(adminUrl(['view' => 'courts'])) ?>" <?= $view === 'courts' ? 'class="active" aria-current="page"' : '' ?>><svg class="icon"><use href="#i-pin"/></svg><span>Courts</span></a><a data-view="users" href="<?= h(adminUrl(['view' => 'users'])) ?>" <?= $view === 'users' ? 'class="active" aria-current="page"' : '' ?>><svg class="icon"><use href="#i-users"/></svg><span>Users</span></a><a data-view="schedule" href="<?= h(adminUrl(['view' => 'schedule'])) ?>" <?= $view === 'schedule' ? 'class="active" aria-current="page"' : '' ?>><svg class="icon"><use href="#i-clock"/></svg><span>Schedule</span></a><a data-view="reports" href="<?= h(adminUrl(['view' => 'reports'])) ?>" <?= $view === 'reports' ? 'class="active" aria-current="page"' : '' ?>><svg class="icon"><use href="#i-chart"/></svg><span>Reports</span></a><a data-view="settings" href="<?= h(adminUrl(['view' => 'settings'])) ?>" <?= $view === 'settings' ? 'class="active" aria-current="page"' : '' ?>><svg class="icon"><use href="#i-settings"/></svg><span>Settings</span></a>
            </nav>
            <div class="sidebar-bottom"><form action="../logout.php" method="post"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"><button class="logout" type="submit"><svg class="icon"><use href="#i-log-out"/></svg><span>Logout</span></button></form></div>
        </aside>
        <main id="dashboard">
            <div id="dashboardContent">
            <header class="topbar">
                <h1><?= $view === 'dashboard' ? 'Hello, ' . h($account['fullname']) . '!' : h($views[$view]) ?></h1>
                <div class="top-actions">
                    <div class="support-wrap"><button class="support" id="supportButton" type="button" aria-expanded="false"><svg class="icon"><use href="#i-help"/></svg><span>Support</span></button><div class="support-menu" id="supportMenu"><strong>Need assistance?</strong><p>Contact the PickleReserve support team for help with courts, reservations, or accounts.</p></div></div>
                    <div class="notification-wrap"><button class="bell" id="notificationButton" type="button" aria-label="Open notifications" aria-expanded="false"><svg class="icon"><use href="#i-bell"/></svg></button><div class="notification-menu" id="notificationMenu"><strong>Notifications</strong><div class="notification-item">No notifications to display.</div></div></div>
                    <div class="profile-wrap"><button class="account" id="profileButton" type="button" aria-expanded="false"><span class="account-text"><strong><?= h($account['fullname']) ?></strong>Admin</span><span class="avatar"><?= h(mb_strtoupper(mb_substr($account['fullname'], 0, 1))) ?></span></button><div class="profile-menu" id="profileMenu"><strong><?= h($account['fullname']) ?></strong><p>Admin account</p></div></div>
                </div>
            </header>
            <p id="adminFeedback" class="admin-feedback" role="status" hidden></p>
            <?php if ($error): ?>
                <p class="admin-feedback" data-error role="alert"><?= h($error) ?></p>
            <?php elseif ($view === 'dashboard'): ?>
                <section class="stats" aria-label="System overview">
                    <article class="stat-card"><svg class="icon stat-icon"><use href="#i-calendar"/></svg><p class="stat-label">Total Reservations</p><p class="stat-value"><?= number_format($metrics['reservations']) ?></p></article>
                    <article class="stat-card"><svg class="icon stat-icon"><use href="#i-clock"/></svg><p class="stat-label">Active Reservations</p><p class="stat-value"><?= number_format($metrics['active_reservations']) ?></p><p class="stat-detail">Holding a schedule slot</p></article>
                    <article class="stat-card"><svg class="icon stat-icon"><use href="#i-users"/></svg><p class="stat-label">Total Users</p><p class="stat-value"><?= number_format($metrics['users']) ?></p></article>
                    <article class="stat-card courts"><svg class="icon stat-icon"><use href="#i-court"/></svg><p class="stat-label">Active Courts</p><p class="stat-value"><?= number_format($metrics['active_courts']) ?></p><p class="stat-detail">Out of <?= number_format($metrics['courts']) ?> total</p></article>
                </section>
            <?php endif; ?>

            <?php if (!$error && in_array($view, ['dashboard', 'reservations'], true)): ?>
                <section class="reservation-card" id="reservations">
                    <div class="section-head"><h2><?= $view === 'dashboard' ? 'Recent Reservations' : 'All Reservations' ?></h2>
                        <a class="view-all" href="<?= h(adminUrl(['view' => $view === 'dashboard' ? 'reservations' : 'dashboard'])) ?>"><?= $view === 'dashboard' ? 'View All &rarr;' : 'Show Less &larr;' ?></a>
                    </div>
                    <?php adminTable($reservations, ['REFERENCE', 'PLAYER', 'FACILITY', 'COURT', 'START (MANILA)', 'END (MANILA)', 'STATUS'], $params, static function ($row) { ?>
                        <td><?= h($row['booking_reference']) ?></td><td><?= h($row['fullname']) ?></td><td><?= h($row['facility_name']) ?></td><td><?= h($row['court_name']) ?></td>
                        <td><?= h(adminDate($row['start_time'])) ?></td><td><?= h(adminDate($row['end_time'])) ?></td><td><?= adminBadge($row['reservation_status']) ?></td>
                    <?php }, 'No reservations found.'); ?>
                </section>
            <?php elseif (!$error && $view === 'users'): ?>
                <section class="reservation-card">
                    <div class="section-head"><h2>Users</h2><form class="admin-form" method="get">
                        <input type="hidden" name="view" value="users"><label for="userSearch">Search accounts</label><input id="userSearch" type="search" name="search" maxlength="200" value="<?= h($search) ?>"><button class="view-all">Search</button>
                    </form></div>
                    <?php adminTable($users, ['ID', 'FULL NAME', 'USERNAME', 'EMAIL', 'ROLE', 'PROFILE'], $params, static function ($row) { ?>
                        <td><?= (int) $row['id'] ?></td><td><?= h($row['fullname']) ?></td><td><?= h($row['username']) ?></td>
                        <td><?= h($row['email'] ?? '—') ?></td><td><?= h($row['role']) ?></td>
                        <td><details><summary>Edit profile</summary><?php adminForm('edit_profile', (int) $row['id']); ?>
                            <label>Full name <input name="fullname" required maxlength="200" value="<?= h($row['fullname']) ?>"></label>
                            <label>Username <input name="username" required maxlength="50" pattern="[A-Za-z0-9_]{3,50}" value="<?= h($row['username']) ?>"></label>
                            <label>Email <input name="email" type="email" required maxlength="200" value="<?= h($row['email']) ?>"></label>
                            <button class="action-btn edit">Save profile</button></form></details>
                        </td>
                    <?php }, 'No matching accounts.'); ?>
                </section>
                <section class="reservation-card">
                    <div class="section-head"><h2>Owner Applications</h2></div>
                    <?php adminTable($applications, ['APPLICANT', 'USERNAME', 'SUBMITTED (MANILA)', 'STATUS', 'REVIEW'], $params, static function ($row) { ?>
                        <td><?= h($row['fullname']) ?></td><td><?= h($row['username']) ?></td><td><?= h(adminDate($row['application_date'])) ?></td><td><?= adminBadge($row['application_status']) ?></td>
                        <td>
                        <?php if ($row['application_status'] === 'pending'): ?>
                            <?php adminForm('approve_application', (int) $row['application_id']); ?><button class="action-btn">Approve application</button></form>
                            <details><summary>Reject application</summary><?php adminForm('reject_application', (int) $row['application_id']); ?>
                                <label>Reason <input name="reason" required maxlength="500"></label><button class="action-btn">Reject application</button></form></details>
                        <?php else: ?>
                            <div><?= h($row['reviewer'] ?? '—') ?> · <?= h(adminDate($row['reviewed_at'])) ?></div>
                            <?php if ($row['rejection_reason'] !== null): ?><div><?= h($row['rejection_reason']) ?></div><?php endif; ?>
                        <?php endif; ?>
                        </td>
                    <?php }, 'No Owner applications submitted.'); ?>
                </section>
            <?php elseif (!$error && $view === 'courts'): ?>
                <section class="reservation-card">
                    <div class="section-head"><h2>Facility Listings</h2></div>
                    <?php adminTable($facilities, ['FACILITY', 'TYPE', 'BARANGAY', 'LISTING STATUS', 'REVIEW'], $params, static function ($row) { ?>
                        <td><?= h($row['facility_name']) ?></td><td><?= h($row['facility_type']) ?></td><td><?= h($row['barangay_name']) ?></td><td><?= adminBadge($row['listing_status']) ?></td>
                        <td><?php if ($row['needs_review']): ?><div>Authorization needs review</div><?php endif; ?><a class="action-btn" href="<?= h(adminUrl(['view' => 'courts', 'facility' => $row['facility_id']])) ?>">Review facility</a></td>
                    <?php }, 'No facilities found.'); ?>
                </section>
                <?php if ($facility): ?>
                <section class="reservation-card">
                    <div class="section-head"><h2><?= h($facility['facility_name']) ?> — Authorization and Listing</h2></div>
                    <div class="admin-note">
                        <p><?= h($facility['facility_type']) ?> · <?= h($facility['barangay_name']) ?> · <?= h($facility['listing_status']) ?></p>
                        <?php if ($facility['listing_status'] === 'Active' && $facility['needs_review']): ?><p role="status">Published listing requires authorization review.</p><?php endif; ?>
                        <?php if ($facility['listing_status'] === 'Pending Approval'): ?>
                            <?php if (!$facility['can_approve']): ?><p>A matching, verified authorization with evidence and a current validity date is required.</p><?php endif; ?>
                            <?php adminForm('approve_listing', $facilityId); ?><button class="action-btn" <?= $facility['can_approve'] ? '' : 'disabled' ?>>Approve listing</button></form>
                            <?php adminForm('reject_listing', $facilityId); ?><button class="action-btn">Reject listing</button></form>
                        <?php endif; ?>
                        <p>Evidence preview and approval of pending evidence require approved document storage.</p>
                    </div>
                    <?php adminTable($permissions, ['AUTHORIZATION', 'STATUS', 'VALID UNTIL', 'EVIDENCE', 'REVIEW'], $params, static function ($row) use ($today) { ?>
                        <td><?= h($row['permission_type']) ?></td><td><?= adminBadge($row['permission_status']) ?></td>
                        <td><?= h($row['valid_until'] ?? 'Date pending clarification') ?><?= $row['valid_until'] && $row['valid_until'] < $today ? ' (Expired)' : '' ?></td>
                        <td><?= $row['has_evidence'] ? 'Evidence reference on record' : 'Missing evidence' ?></td>
                        <td><?php if ($row['permission_status'] === 'Pending'): ?>
                            <?php adminForm('reject_permission', (int) $row['permission_id']); ?><button class="action-btn">Reject authorization</button></form>
                        <?php else: ?><?= h(adminDate($row['verified_at'])) ?><?php endif; ?></td>
                    <?php }, 'No authorization records found.'); ?>
                </section>
                <section class="reservation-card">
                    <div class="section-head"><h2>Assigned Owners</h2>
                        <?php adminForm('assign_owner', $facilityId); ?>
                            <label>Owner user ID <input type="number" min="1" max="2147483647" name="owner_id" required></label>
                            <button class="view-all">Assign Owner</button>
                        </form>
                    </div>
                    <?php adminTable($assignments, ['OWNER ID', 'FULL NAME', 'USERNAME', 'ASSIGNMENT', 'ACTION'], $params, static function ($row) use ($facilityId) { ?>
                        <td><?= (int) $row['owner_id'] ?></td><td><?= h($row['fullname']) ?></td><td><?= h($row['username']) ?></td><td><?= adminBadge($row['assignment_status']) ?></td>
                        <td><?php if ($row['assignment_status'] === 'Active'): ?>
                            <?php adminForm('deactivate_assignment', (int) $row['facility_owner_id']); ?>
                            <input type="hidden" name="facility_id" value="<?= $facilityId ?>"><button class="action-btn">Deactivate assignment</button></form>
                        <?php endif; ?></td>
                    <?php }, 'No Owners assigned to this facility.'); ?>
                </section>
                <?php endif; ?>
                <section class="reservation-card">
                    <div class="section-head"><h2>Courts</h2></div>
                    <?php adminTable($courts, ['FACILITY', 'COURT', 'HOURLY RATE', 'STATUS'], $params, static function ($row) { ?>
                        <td><?= h($row['facility_name']) ?></td><td><?= h($row['court_name']) ?></td><td><?= h($row['hourly_rate']) ?></td><td><?= adminBadge($row['court_status']) ?></td>
                    <?php }, 'No courts found.'); ?>
                </section>
            <?php elseif (!$error && $view === 'schedule'): ?>
                <section class="reservation-card">
                    <div class="section-head"><h2>Court Schedules</h2></div>
                    <?php adminTable($schedules, ['FACILITY', 'COURT', 'START (MANILA)', 'END (MANILA)', 'STATUS'], $params, static function ($row) { ?>
                        <td><?= h($row['facility_name']) ?></td><td><?= h($row['court_name']) ?></td>
                        <td><?= h(adminDate($row['start_time'])) ?></td><td><?= h(adminDate($row['end_time'])) ?></td><td><?= adminBadge($row['schedule_status']) ?></td>
                    <?php }, 'No schedules found.'); ?>
                </section>
            <?php elseif (!$error && in_array($view, ['reports', 'settings'], true)): ?>
                <p class="admin-note">This view is not available yet.</p>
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
            button.setAttribute('aria-expanded', String(menu.classList.toggle('open')));
        }));
        document.addEventListener('click', (event) => menus.forEach(([button, menu, wrapper]) => {
            if (!event.target.closest(wrapper)) {
                menu.classList.remove('open');
                button.setAttribute('aria-expanded', 'false');
            }
        }));
        const feedback = document.querySelector('#adminFeedback');
        const flashKey = 'pickleReserveAdminFeedback';
        function showFeedback(message, isError = false) {
            feedback.textContent = message;
            feedback.toggleAttribute('data-error', isError);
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
            const button = form.querySelector('button');
            button.disabled = true;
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
                button.disabled = false;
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
