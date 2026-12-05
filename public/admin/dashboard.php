<?php
require_once __DIR__ . '/../../app/admin/operations.php';
requireRouteRole('admin', __FILE__);
require_once __DIR__ . '/../../app/views/shared/dashboard_layout.php';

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
        'Confirmed', 'Approved', 'approved', 'Active', 'Available', 'Verified' => 'pr-badge--success',
        'Completed' => 'pr-badge--completed',
        'Pending', 'pending', 'Pending Approval', 'Due' => 'pr-badge--warn',
        'Held' => 'pr-badge--info',
        'Open', 'Disputed' => 'pr-badge--disputed',
        'No-Show' => 'pr-badge--noshow',
        'Rejected', 'rejected' => 'pr-badge--rejected',
        'Cancelled', 'Suspended', 'Inactive', 'Blocked', 'Overdue' => 'pr-badge--danger',
        'Expired' => 'pr-badge--neutral',
        default => 'pr-badge--neutral',
    };
    $label = in_array($value, ['pending', 'approved', 'rejected'], true) ? ucfirst($value) : $value;
    return '<span class="pr-badge ' . $class . '">' . h($label) . '</span>';
}

function adminTable(array $data, array $headings, array $params, callable $render, string $empty): void
{
    $page = (int) $data['page'];
    $pages = (int) $data['pages'];
    $windowStart = max(1, $page - 1);
    $windowEnd = min($pages, $page + 1);
    ?>
    <div class="pr-table-wrap">
        <table class="pr-table pr-table--compact">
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
                        <td colspan="<?= count($headings) ?>" style="text-align:center;padding:36px 20px;color:var(--pr-muted);"><?= h($empty) ?></td>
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
                ? 'Showing ' . ($data['offset'] + 1) . ' to ' . ($data['offset'] + count($data['rows'])) . ' of ' . number_format((int) $data['total']) . ' results'
                : 'Showing 0 results' ?>
        </span>
        <?php if ($pages > 1): ?>
            <nav class="pr-pagination" aria-label="Pagination">
                <?php if ($page > 1): ?>
                    <a class="pr-page-btn" aria-label="Previous page" href="<?= h(adminUrl(array_replace($params, [$data['key'] => $page - 1]))) ?>">
                        <?= pr_icon('chevron-left', 'pr-icon pr-icon--sm') ?>
                    </a>
                <?php endif; ?>
                <?php if ($windowStart > 1): ?>
                    <a class="pr-page-btn" href="<?= h(adminUrl(array_replace($params, [$data['key'] => 1]))) ?>">1</a>
                    <?php if ($windowStart > 2): ?><span class="pr-page-ellipsis" aria-hidden="true">…</span><?php endif; ?>
                <?php endif; ?>
                <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
                    <a class="pr-page-btn<?= $p === $page ? ' is-active' : '' ?>" <?= $p === $page ? 'aria-current="page"' : '' ?>
                       href="<?= h(adminUrl(array_replace($params, [$data['key'] => $p]))) ?>"><?= $p ?></a>
                <?php endfor; ?>
                <?php if ($windowEnd < $pages): ?>
                    <?php if ($windowEnd < $pages - 1): ?><span class="pr-page-ellipsis" aria-hidden="true">…</span><?php endif; ?>
                    <a class="pr-page-btn" href="<?= h(adminUrl(array_replace($params, [$data['key'] => $pages]))) ?>"><?= $pages ?></a>
                <?php endif; ?>
                <?php if ($page < $pages): ?>
                    <a class="pr-page-btn" aria-label="Next page" href="<?= h(adminUrl(array_replace($params, [$data['key'] => $page + 1]))) ?>">
                        <?= pr_icon('chevron-right', 'pr-icon pr-icon--sm') ?>
                    </a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </footer>
    <?php
}

function adminForm(string $action, int $id, string $class = 'admin-inline-form', string $confirm = ''): void
{
    ?>
    <form class="<?= h($class) ?>" method="post" action="actions.php" data-admin-action<?= $confirm !== '' ? ' data-confirm="' . h($confirm) . '"' : '' ?>>
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="<?= h($action) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
    <?php
}

function adminReason(string $placeholder = 'Enter required reason'): void
{
    ?>
    <label class="pr-field">
        <span>Reason</span>
        <input class="pr-input" name="reason" maxlength="500" placeholder="<?= h($placeholder) ?>" required>
    </label>
    <?php
}

function adminDateFields(bool $compact = true): void
{
    foreach (['from' => 'From Date', 'to' => 'Through Date'] as $key => $label) {
        ?>
        <label class="pr-field">
            <span<?= $compact ? ' class="pr-sr-only"' : '' ?>><?= h($label) ?></span>
            <input class="pr-input" type="date" name="<?= h($key) ?>" aria-label="<?= h($label) ?>" value="<?= h(adminFilter($key)) ?>">
        </label>
        <?php
    }
}

function adminSelect(string $key, string $label, array $values, bool $compact = true): void
{
    $plural = str_ends_with(strtolower($label), 's') ? $label . 'es' : $label . 's';
    ?>
    <label class="pr-field">
        <span<?= $compact ? ' class="pr-sr-only"' : '' ?>><?= h($label) ?></span>
        <select class="pr-select" name="<?= h($key) ?>" aria-label="Filter by <?= h(strtolower($label)) ?>">
            <option value="">All <?= h($plural) ?></option>
            <?php foreach ($values as $value): ?>
                <option value="<?= h($value) ?>"<?= adminFilter($key) === $value ? ' selected' : '' ?>><?= h(ucfirst($value)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <?php
}

$view = dashboardView('admin', $_GET['view'] ?? null);
if ($view === null) {
    http_response_code(404);
    echo 'Page not found.';
    exit;
}
$params = ['view' => $view];
foreach (['search', 'status', 'role', 'account_status', 'from', 'to', 'actor', 'operation'] as $filter) {
    if (adminFilter($filter) !== '') $params[$filter] = adminFilter($filter);
}
foreach (['page', 'applications', 'facilities', 'permissions', 'assignments'] as $pageKey) {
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
    $notifications = dashboardNotifications($db, $adminId);
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    switch ($view) {
        case 'dashboard':
            $metrics = adminMetrics($db);
            [$overview, $latestApplications, $latestDisputes] = adminOverview($db);
            break;
        case 'users':
            $value = $_GET['search'] ?? '';
            $search = is_string($value) && mb_check_encoding($value, 'UTF-8') ? mb_substr(trim($value), 0, 200, 'UTF-8') : '';
            $params['search'] = $search;
            $users = adminUsers($db, $search);
            break;
        case 'applications':
            $applicationId = isset($_GET['application']) ? adminId($_GET['application']) : null;
            if ($applicationId !== null) $params['application'] = $applicationId;
            $applications = adminApplications($db, $applicationId);
            $applicationBarangays = barangayOptions($db);
            if ($applicationId !== null && !$applications['rows']) throw new AdminError('Application not found.', 404);
            break;
        case 'listings':
            $facilities = adminFacilities($db);
            if (isset($_GET['facility'])) {
                $facilityId = adminId($_GET['facility']);
                $facility = adminFacility($db, $facilityId);
                $params['facility'] = $facilityId;
                $permissions = adminPermissions($db, $facilityId);
                $assignments = adminAssignments($db, $facilityId);
            }
            break;
        case 'platform_rules':
            $platformSettings = adminSettings($db);
            break;
        case 'disputes':
            $dispute = isset($_GET['dispute']) ? adminDisputes($db, adminId($_GET['dispute'])) : null;
            $disputes = $dispute === null ? adminDisputes($db) : null;
            break;
        case 'payments':
            $filterFacility = isset($_GET['facility']) && $_GET['facility'] !== '' ? adminId($_GET['facility']) : null;
            if ($filterFacility !== null) {
                adminFacility($db, $filterFacility);
                $params['facility'] = $filterFacility;
            }
            $facilityOptions = adminRows($db, 'SELECT facility_id, facility_name FROM facilities ORDER BY facility_name');
            [$paymentSummary, $refundOverview] = adminPaymentsOverview($db, $filterFacility);
            break;
        case 'audit_log':
            $audit = adminAuditPage($db);
            break;
        case 'reports':
            $reportStatus = adminFilter('status') ?: 'open';
            if (!in_array($reportStatus, ['open', 'hidden', 'dismissed', 'all'], true)) {
                throw new AdminError('Choose a valid review report status.', 400);
            }
            $reviewReports = adminReviewReports($db, $reportStatus);
            break;
    }
} catch (AdminError $exception) {
    http_response_code($exception->getCode());
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    http_response_code(503);
    $error = dashboardLoadError($exception, 'Admin', $view);
}
$adminFirstName = dashboardFirstName($account['fullname'] ?? '');
$adminMeta = [
    'dashboard' => [$adminFirstName !== '' ? 'Welcome, ' . $adminFirstName : 'Admin Dashboard', 'See players, owner requests, facilities, and open disputes.'],
    'applications' => ['Owner Applications', 'Check owner requests and uploaded documents.'],
    'listings' => ['Facility Listings', 'View facilities, change status, and manage owners.'],
    'users' => ['Users', 'View and manage player, owner, and admin accounts.'],
    'disputes' => ['Disputes', 'Review player complaints and record your decision.'],
    'payments' => ['Payments & Refunds', 'Check recorded payments and unpaid refunds.'],
    'platform_rules' => ['Platform Rules', 'Set booking hold time, deposit limits, and grace periods.'],
    'audit_log' => ['Audit Log', 'See a record of past admin and owner actions.'],
    'settings' => ['Settings', 'Update your name, email, and password.'],
    'reports' => ['Reviews & Reports', 'Check reported reviews and choose whether to hide or keep them.'],
];
[$pageTitle, $pageSub] = $adminMeta[$view] ?? ['Admin Dashboard', 'Manage platform activity'];
if ($view === 'disputes' && !empty($dispute)) {
    $pageTitle = 'Dispute #' . (int) $dispute['dispute_id'];
    $pageSub = 'Check booking details and decide this dispute.';
} elseif ($view === 'listings' && !empty($facility)) {
    $pageTitle = (string) $facility['facility_name'];
    $pageSub = 'Manage status, permits, and owners for this facility.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($pageTitle) ?> | PickleReserve</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .admin-inline-form { display: inline-flex; align-items: flex-end; flex-wrap: wrap; gap: 8px; }
        .admin-stack-form { display: grid; gap: 12px; }
        .doc-link { display: inline-flex; align-items: center; gap: 5px; font-size: 12.5px; font-weight: 600; margin-bottom: 4px; }
        .action-row { display: inline-flex; align-items: center; flex-wrap: wrap; gap: 6px; }
        .access-wrap { max-width: 480px; margin: 64px auto; padding: 0 16px; }
        .facility-review-bar { padding: 16px 22px; border-bottom: 1px solid var(--pr-border); background: var(--pr-surface-subtle); display: grid; gap: 12px; }
        .admin-dashboard-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; align-items: start; }
        @media (max-width: 1024px) { .admin-dashboard-grid { grid-template-columns: 1fr; } }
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
    <?php dashboardLayoutStart('admin', $view, true, [], $account['fullname'] ?? null, $notifications ?? null, null, 'dashboard.php', $pageTitle, $pageSub); ?>
    <div class="pr-wrap" id="dashboardContent">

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
            <section class="pr-metrics" aria-label="Platform governance overview" style="margin-top:-6px;">
                <article class="pr-metric-card">
                    <div class="pr-metric-top">
                        <span class="pr-metric-label">Registered Players</span>
                        <span class="pr-metric-icon"><?= pr_icon('users') ?></span>
                    </div>
                    <div>
                        <p class="pr-metric-value"><?= number_format((int) $overview['players']) ?></p>
                        <p class="pr-metric-sub"><?= number_format((int) $metrics['users']) ?> total platform accounts</p>
                    </div>
                </article>

                <article class="pr-metric-card">
                    <div class="pr-metric-top">
                        <span class="pr-metric-label">Pending Applications</span>
                        <span class="pr-metric-icon"><?= pr_icon('briefcase') ?></span>
                    </div>
                    <div>
                        <p class="pr-metric-value"><?= number_format((int) $overview['pending']) ?></p>
                        <p class="pr-metric-sub">Awaiting document verification</p>
                    </div>
                </article>

                <article class="pr-metric-card">
                    <div class="pr-metric-top">
                        <span class="pr-metric-label">Published Facilities</span>
                        <span class="pr-metric-icon"><?= pr_icon('building') ?></span>
                    </div>
                    <div>
                        <p class="pr-metric-value"><?= number_format((int) $overview['live']) ?></p>
                        <p class="pr-metric-sub"><?= number_format((int) $metrics['active_courts']) ?> active courts platform-wide</p>
                    </div>
                </article>

                <article class="pr-metric-card pr-metric-card--highlight">
                    <div class="pr-metric-top">
                        <span class="pr-metric-label">Open Disputes</span>
                        <span class="pr-metric-icon"><?= pr_icon('alert-circle') ?></span>
                    </div>
                    <div>
                        <p class="pr-metric-value"><?= $overview['disputes'] === null ? 'Unavailable' : number_format((int) $overview['disputes']) ?></p>
                        <p class="pr-metric-sub">Requiring Admin decision</p>
                    </div>
                </article>
            </section>

            <div class="admin-dashboard-grid">
                <section class="pr-card" style="margin-bottom:0;">
                    <div class="pr-card-head">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <h2 class="pr-card-title">Pending Applications</h2>
                            <span class="pr-count-pill"><?= count($latestApplications) ?></span>
                        </div>
                        <a class="pr-btn pr-btn--secondary pr-btn--sm" href="<?= h(adminUrl(['view' => 'applications'])) ?>">
                            <span>View All</span>
                            <?= pr_icon('arrow-right', 'pr-icon pr-icon--sm') ?>
                        </a>
                    </div>
                    <?php if (!$latestApplications): ?>
                        <div class="pr-empty">
                            <div class="pr-empty-icon"><?= pr_icon('briefcase', 'pr-icon pr-icon--lg') ?></div>
                            <p>No pending Owner applications awaiting review.</p>
                        </div>
                    <?php else: ?>
                        <div class="pr-table-wrap">
                            <table class="pr-table pr-table--compact">
                                <thead>
                                    <tr>
                                        <th scope="col">Applicant</th>
                                        <th scope="col">Facility</th>
                                        <th scope="col" style="text-align:right;">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($latestApplications as $row): ?>
                                        <tr>
                                            <td>
                                                <div class="pr-cell-entity">
                                                    <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                                                    <strong><?= h($row['fullname']) ?></strong>
                                                </div>
                                            </td>
                                            <td><?= h($row['business_name'] ?? '—') ?></td>
                                            <td style="text-align:right;">
                                                <a class="pr-action-icon pr-action-icon--view" href="?view=applications&amp;application=<?= (int) $row['application_id'] ?>" title="Review application" aria-label="Review application for <?= h($row['fullname']) ?>">
                                                    <?= pr_icon('eye') ?>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="pr-card" style="margin-bottom:0;">
                    <div class="pr-card-head">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <h2 class="pr-card-title">Open Disputes</h2>
                            <?php if ($latestDisputes !== null): ?><span class="pr-count-pill"><?= count($latestDisputes) ?></span><?php endif; ?>
                        </div>
                        <a class="pr-btn pr-btn--secondary pr-btn--sm" href="<?= h(adminUrl(['view' => 'disputes'])) ?>">
                            <span>View All</span>
                            <?= pr_icon('arrow-right', 'pr-icon pr-icon--sm') ?>
                        </a>
                    </div>
                    <?php if ($latestDisputes === null): ?>
                        <p class="pr-card-body">Dispute data requires a database upgrade.</p>
                    <?php elseif (!$latestDisputes): ?>
                        <div class="pr-empty">
                            <div class="pr-empty-icon"><?= pr_icon('shield-check', 'pr-icon pr-icon--lg') ?></div>
                            <p>No open disputes require attention right now.</p>
                        </div>
                    <?php else: ?>
                        <div class="pr-table-wrap">
                            <table class="pr-table pr-table--compact">
                                <thead>
                                    <tr>
                                        <th scope="col">Dispute</th>
                                        <th scope="col">Facility</th>
                                        <th scope="col" style="text-align:right;">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($latestDisputes as $row): ?>
                                        <tr>
                                            <td class="pr-mono"><strong>#<?= (int) $row['dispute_id'] ?></strong></td>
                                            <td><?= h($row['facility_name']) ?></td>
                                            <td style="text-align:right;">
                                                <a class="pr-action-icon pr-action-icon--view" href="?view=disputes&amp;dispute=<?= (int) $row['dispute_id'] ?>" title="Inspect dispute" aria-label="Inspect dispute #<?= (int) $row['dispute_id'] ?>">
                                                    <?= pr_icon('eye') ?>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

        <?php elseif ($view === 'users'): ?>
            <?php
            $activeUserStatus = adminFilter('account_status');
            $activeUserRole = adminFilter('role');
            $hasUserFilters = $search !== '' || $activeUserRole !== '' || $activeUserStatus !== '';
            $userDialogs = [];
            ?>
            <form class="pr-filter-bar pr-filter-bar--compact" style="margin-bottom:12px;" method="get">
                <input type="hidden" name="view" value="users">
                <?php if ($activeUserStatus !== ''): ?><input type="hidden" name="account_status" value="<?= h($activeUserStatus) ?>"><?php endif; ?>
                <label class="pr-field pr-field--grow">
                    <span class="pr-sr-only">Search accounts</span>
                    <span class="pr-input-icon-wrap">
                        <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                        <input class="pr-input" id="userSearch" type="search" name="search" maxlength="200" placeholder="Search name, username, or email…" value="<?= h($search) ?>">
                    </span>
                </label>
                <?php adminSelect('role', 'Role', ['admin', 'owner', 'player']); ?>
                <button class="pr-btn pr-btn--primary" type="submit">
                    <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                    <span>Search</span>
                </button>
                <?php if ($hasUserFilters): ?>
                    <a class="pr-btn pr-btn--ghost" href="<?= h(adminUrl(['view' => 'users'])) ?>">Reset</a>
                <?php endif; ?>
            </form>

            <nav class="pr-pill-strip" aria-label="Filter users by status">
                <?php foreach (['' => 'All Statuses', 'Active' => 'Active', 'Suspended' => 'Suspended'] as $stVal => $stLabel): ?>
                    <?php $pillParams = array_filter(['view' => 'users', 'search' => $search, 'role' => $activeUserRole, 'account_status' => $stVal], static fn ($v) => $v !== ''); ?>
                    <a class="pr-pill-tab<?= $activeUserStatus === $stVal ? ' is-active' : '' ?>" href="<?= h(adminUrl($pillParams)) ?>"><?= h($stLabel) ?></a>
                <?php endforeach; ?>
            </nav>

            <section class="pr-card">
                <div class="pr-card-head">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <h2 class="pr-card-title">All Users</h2>
                        <span class="pr-count-pill"><?= number_format((int) $users['total']) ?> Total</span>
                    </div>
                </div>
                <?php adminTable($users, ['User', 'Username', 'Email', 'Role', 'Status', 'Actions'], $params, static function ($row) use ($adminId, &$userDialogs) {
                    $uid = (int) $row['id'];
                    $userDialogs[] = $row;
                    ?>
                    <td>
                        <div class="pr-cell-entity">
                            <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                            <div>
                                <strong><?= h($row['fullname']) ?></strong>
                                <span class="pr-cell-sub pr-mono">ID #<?= $uid ?></span>
                            </div>
                        </div>
                    </td>
                    <td class="pr-mono"><?= h($row['username']) ?></td>
                    <td><?= h($row['email'] ?? '—') ?></td>
                    <td><span class="pr-tag"><?= h(ucfirst((string) $row['role'])) ?></span></td>
                    <td><?= adminBadge($row['account_status']) ?></td>
                    <td>
                        <div class="pr-action-group">
                            <button type="button" class="pr-action-icon pr-action-icon--edit" data-dialog-open="edit-user-<?= $uid ?>" title="Edit profile" aria-label="Edit profile for <?= h($row['fullname']) ?>">
                                <?= pr_icon('edit') ?>
                            </button>
                            <?php if ($uid !== $adminId): ?>
                                <?php $suspend = $row['account_status'] === 'Active'; ?>
                                <button type="button" class="pr-btn <?= $suspend ? 'pr-btn--danger' : 'pr-btn--secondary' ?> pr-btn--sm" data-dialog-open="status-user-<?= $uid ?>">
                                    <?= $suspend ? 'Suspend' : 'Reactivate' ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </td>
                <?php }, 'No matching accounts found.'); ?>
            </section>

            <?php foreach ($userDialogs as $row): ?>
                <?php $uid = (int) $row['id']; $suspend = $row['account_status'] === 'Active'; ?>
                <dialog id="edit-user-<?= $uid ?>" class="pr-dialog" aria-labelledby="edit-user-<?= $uid ?>-title">
                    <div class="pr-dialog-head">
                        <h3 id="edit-user-<?= $uid ?>-title">Edit User Profile</h3>
                        <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog"><?= pr_icon('x', 'pr-icon pr-icon--sm') ?></button>
                    </div>
                    <div class="pr-dialog-body">
                        <?php adminForm('edit_profile', $uid, 'pr-form-stack'); ?>
                            <div class="pr-form-grid-2">
                                <label class="pr-field"><span>Full Name</span><input class="pr-input" name="fullname" required maxlength="200" value="<?= h($row['fullname']) ?>"></label>
                                <label class="pr-field"><span>Username</span><input class="pr-input" name="username" required maxlength="50" pattern="[A-Za-z0-9_]{3,50}" value="<?= h($row['username']) ?>"></label>
                            </div>
                            <label class="pr-field"><span>Email Address</span><input class="pr-input" name="email" type="email" required maxlength="200" value="<?= h($row['email']) ?>"></label>
                            <div class="pr-form-actions" style="padding-top:12px;border-top:1px solid var(--pr-border);">
                                <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>
                                <button class="pr-btn pr-btn--primary" type="submit">Save Profile</button>
                            </div>
                        </form>
                    </div>
                </dialog>

                <?php if ($uid !== $adminId): ?>
                    <dialog id="status-user-<?= $uid ?>" class="pr-dialog" aria-labelledby="status-user-<?= $uid ?>-title">
                        <div class="pr-dialog-head">
                            <div>
                                <h3 id="status-user-<?= $uid ?>-title"><?= $suspend ? 'Suspend Account' : 'Reactivate Account' ?></h3>
                                <p class="pr-small" style="margin-top:2px;"><?= h($row['fullname']) ?> (@<?= h($row['username']) ?>)</p>
                            </div>
                            <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog"><?= pr_icon('x', 'pr-icon pr-icon--sm') ?></button>
                        </div>
                        <div class="pr-dialog-body">
                            <?php adminForm($suspend ? 'suspend_user' : 'reactivate_user', $uid, 'pr-form-stack', $suspend ? 'Suspend this user account?' : 'Reactivate this user account?'); ?>
                                <?php adminReason($suspend ? 'Reason for suspension' : 'Reason for reactivation'); ?>
                                <div class="pr-form-actions" style="padding-top:12px;border-top:1px solid var(--pr-border);">
                                    <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>
                                    <button class="pr-btn <?= $suspend ? 'pr-btn--danger-solid' : 'pr-btn--primary' ?>" type="submit"><?= $suspend ? 'Confirm Suspension' : 'Confirm Reactivation' ?></button>
                                </div>
                            </form>
                        </div>
                    </dialog>
                <?php endif; ?>
            <?php endforeach; ?>

        <?php elseif ($view === 'applications'): ?>
            <?php
            $activeAppStatus = adminFilter('status');
            $hasAppFilters = adminFilter('search') !== '' || $activeAppStatus !== '' || adminFilter('from') !== '' || adminFilter('to') !== '';
            $appDialogs = [];
            ?>
            <?php if (isset($_GET['application'])): ?>
                <div class="pr-back-bar">
                    <a class="pr-back-link" href="<?= h(adminUrl(['view' => 'applications'])) ?>">
                        <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                        <span>Back to All Applications</span>
                    </a>
                </div>
            <?php else: ?>
                <form class="pr-filter-bar pr-filter-bar--compact" style="margin-bottom:12px;" method="get">
                    <input type="hidden" name="view" value="applications">
                    <?php if ($activeAppStatus !== ''): ?><input type="hidden" name="status" value="<?= h($activeAppStatus) ?>"><?php endif; ?>
                    <label class="pr-field pr-field--grow">
                        <span class="pr-sr-only">Search Applications</span>
                        <span class="pr-input-icon-wrap">
                            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                            <input class="pr-input" name="search" placeholder="Applicant, username, or business…" value="<?= h(adminFilter('search')) ?>">
                        </span>
                    </label>
                    <?php adminDateFields(); ?>
                    <button class="pr-btn pr-btn--primary" type="submit">
                        <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                        <span>Search</span>
                    </button>
                    <?php if ($hasAppFilters): ?>
                        <a class="pr-btn pr-btn--ghost" href="<?= h(adminUrl(['view' => 'applications'])) ?>">Reset</a>
                    <?php endif; ?>
                </form>

                <nav class="pr-pill-strip" aria-label="Filter applications by status">
                    <?php foreach (['' => 'All Statuses', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $stVal => $stLabel): ?>
                        <?php $pillParams = array_filter(['view' => 'applications', 'search' => adminFilter('search'), 'from' => adminFilter('from'), 'to' => adminFilter('to'), 'status' => $stVal], static fn ($v) => $v !== ''); ?>
                        <a class="pr-pill-tab<?= $activeAppStatus === $stVal ? ' is-active' : '' ?>" href="<?= h(adminUrl($pillParams)) ?>"><?= h($stLabel) ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <section class="pr-card">
                <div class="pr-card-head">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <h2 class="pr-card-title">Applications</h2>
                        <span class="pr-count-pill"><?= number_format((int) $applications['total']) ?> Total</span>
                    </div>
                </div>
                <?php adminTable($applications, ['Applicant', 'Submitted', 'Business Details', 'Documents', 'Status', 'Review'], $params, static function ($row) use ($applicationBarangays, &$appDialogs) {
                    $appId = (int) $row['application_id'];
                    ?>
                    <td>
                        <div class="pr-cell-entity">
                            <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                            <div>
                                <a href="?view=applications&amp;application=<?= $appId ?>"><strong><?= h($row['fullname']) ?></strong></a>
                                <span class="pr-cell-sub pr-mono">@<?= h($row['username']) ?> · <?= h($row['email']) ?></span>
                            </div>
                        </div>
                    </td>
                    <td class="pr-mono"><?= h(adminDate($row['application_date'])) ?></td>
                    <td>
                        <strong><?= h($row['business_name'] ?? 'Legacy application') ?></strong>
                        <span class="pr-cell-sub"><?= h(ucfirst((string) ($row['business_type'] ?? '—'))) ?> · <?= h($row['business_address'] ?? '—') ?></span>
                        <span class="pr-cell-sub pr-mono"><?= h($row['contact_number'] ?? '—') ?></span>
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
                            <?php $appDialogs[] = ['type' => 'reject', 'row' => $row]; ?>
                            <div class="pr-action-group">
                                <?php adminForm('approve_application', $appId, 'admin-inline-form', 'Approve this documented Owner application? The Owner will enter the facility location during setup.'); ?>
                                    <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">
                                        <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                        <span>Approve</span>
                                    </button>
                                </form>
                                <button type="button" class="pr-btn pr-btn--danger pr-btn--sm" data-dialog-open="reject-app-<?= $appId ?>">
                                    <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                    <span>Reject</span>
                                </button>
                            </div>
                        <?php elseif ($row['application_status'] === 'approved' && !empty($row['can_provision'])): ?>
                            <?php if ($applicationBarangays): ?>
                                <?php $appDialogs[] = ['type' => 'provision', 'row' => $row]; ?>
                                <button type="button" class="pr-btn pr-btn--primary pr-btn--sm" data-dialog-open="provision-app-<?= $appId ?>">
                                    <?= pr_icon('building', 'pr-icon pr-icon--sm') ?>
                                    <span>Provision Facility</span>
                                </button>
                            <?php else: ?>
                                <p class="pr-small">No verified barangays configured yet.</p>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="pr-small"><?= h($row['reviewer'] ?? '—') ?> · <?= h(adminDate($row['reviewed_at'])) ?></div>
                            <?php if ($row['rejection_reason'] !== null): ?>
                                <div class="pr-small" style="color:var(--pr-danger-text);margin-top:3px;"><?= h($row['rejection_reason']) ?></div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                <?php }, 'No Owner applications submitted.'); ?>
            </section>

            <?php foreach ($appDialogs as $item): ?>
                <?php $row = $item['row']; $appId = (int) $row['application_id']; ?>
                <?php if ($item['type'] === 'reject'): ?>
                    <dialog id="reject-app-<?= $appId ?>" class="pr-dialog" aria-labelledby="reject-app-<?= $appId ?>-title">
                        <div class="pr-dialog-head">
                            <div>
                                <h3 id="reject-app-<?= $appId ?>-title">Reject Owner Application</h3>
                                <p class="pr-small" style="margin-top:2px;"><?= h($row['fullname']) ?> · <?= h($row['business_name'] ?? 'Application') ?></p>
                            </div>
                            <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog"><?= pr_icon('x', 'pr-icon pr-icon--sm') ?></button>
                        </div>
                        <div class="pr-dialog-body">
                            <?php adminForm('reject_application', $appId, 'pr-form-stack', 'Reject this Owner application?'); ?>
                                <label class="pr-field">
                                    <span>Rejection Reason</span>
                                    <textarea class="pr-textarea" name="reason" required maxlength="500" placeholder="Explain what is missing or needs correction (visible to the applicant)"></textarea>
                                </label>
                                <div class="pr-form-actions" style="padding-top:12px;border-top:1px solid var(--pr-border);">
                                    <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>
                                    <button class="pr-btn pr-btn--danger-solid" type="submit">Confirm Rejection</button>
                                </div>
                            </form>
                        </div>
                    </dialog>
                <?php else: ?>
                    <dialog id="provision-app-<?= $appId ?>" class="pr-dialog" aria-labelledby="provision-app-<?= $appId ?>-title">
                        <div class="pr-dialog-head">
                            <div>
                                <h3 id="provision-app-<?= $appId ?>-title">Provision Missing Facility</h3>
                                <p class="pr-small" style="margin-top:2px;"><?= h($row['business_name'] ?? $row['fullname']) ?></p>
                            </div>
                            <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog"><?= pr_icon('x', 'pr-icon pr-icon--sm') ?></button>
                        </div>
                        <div class="pr-dialog-body">
                            <?php adminForm('repair_application_assignment', $appId, 'pr-form-stack', 'Confirm that the application documents support creating this facility?'); ?>
                                <div class="pr-form-grid-2">
                                    <label class="pr-field">
                                        <span>Verified Barangay</span>
                                        <select name="barangay_id" class="pr-select" required>
                                            <option value="">Choose barangay</option>
                                            <?php foreach ($applicationBarangays as $barangay): ?>
                                                <option value="<?= (int) $barangay['barangay_id'] ?>"><?= h($barangay['barangay_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label class="pr-field">
                                        <span>Facility Classification</span>
                                        <select name="facility_type" class="pr-select" required>
                                            <option value="">Choose classification</option>
                                            <option>Public</option>
                                            <option>Private</option>
                                        </select>
                                    </label>
                                </div>
                                <?php adminReason('Why is a new listing required?'); ?>
                                <div class="pr-form-actions" style="padding-top:12px;border-top:1px solid var(--pr-border);">
                                    <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>
                                    <button class="pr-btn pr-btn--primary" type="submit">
                                        <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                        <span>Provision Missing Facility</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </dialog>
                <?php endif; ?>
            <?php endforeach; ?>

        <?php elseif ($view === 'listings'): ?>
            <?php if (!$facility): ?>
                <section class="pr-card">
                    <div class="pr-card-head">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <h2 class="pr-card-title">All Facilities</h2>
                            <span class="pr-count-pill"><?= number_format((int) $facilities['total']) ?> Total</span>
                        </div>
                    </div>
                    <?php adminTable($facilities, ['Facility', 'Location', 'Type', 'Assigned Owners', 'Courts', 'Status', 'Actions'], $params, static function ($row) { ?>
                        <td>
                            <div class="pr-cell-entity">
                                <span class="pr-cell-icon"><?= pr_icon('building', 'pr-icon pr-icon--sm') ?></span>
                                <strong><?= h($row['facility_name']) ?></strong>
                            </div>
                        </td>
                        <td>
                            <strong><?= h($row['barangay_name']) ?></strong>
                            <span class="pr-cell-sub"><?= h($row['address']) ?></span>
                        </td>
                        <td><span class="pr-tag"><?= h($row['facility_type']) ?></span></td>
                        <td><?= h($row['owners'] ?? 'Unassigned') ?></td>
                        <td class="pr-mono"><?= (int) $row['court_count'] ?></td>
                        <td><?= adminBadge($row['listing_status']) ?></td>
                        <td>
                            <a class="pr-btn pr-btn--secondary pr-btn--sm" href="<?= h(adminUrl(['view' => 'listings', 'facility' => $row['facility_id']])) ?>">
                                <?= pr_icon('eye', 'pr-icon pr-icon--sm') ?>
                                <span>Inspect</span>
                            </a>
                        </td>
                    <?php }, 'No facilities found.'); ?>
                </section>
            <?php else: ?>
                <?php
                $assignmentDialogs = [];
                $canModerate = in_array($facility['listing_status'], ['Active', 'Suspended', 'Rejected'], true);
                $isSuspend = $facility['listing_status'] === 'Active';
                ?>
                <div class="pr-back-bar">
                    <a class="pr-back-link" href="<?= h(adminUrl(['view' => 'listings'])) ?>">
                        <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                        <span>Back to All Facilities</span>
                    </a>
                </div>

                <!-- 1. Facility Status & Moderation Summary -->
                <section class="pr-card" aria-labelledby="facility-moderation-heading">
                    <div class="pr-card-head">
                        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                            <span class="pr-cell-icon"><?= pr_icon('shield-check', 'pr-icon pr-icon--sm') ?></span>
                            <div>
                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                    <h2 id="facility-moderation-heading" class="pr-card-title">Status &amp; Moderation</h2>
                                    <?= adminBadge($facility['listing_status']) ?>
                                    <span class="pr-tag"><?= h($facility['facility_type']) ?></span>
                                </div>
                                <p class="pr-small" style="margin-top:3px;"><?= h($facility['barangay_name']) ?> · <?= h($facility['address']) ?></p>
                            </div>
                        </div>
                        <?php if ($canModerate): ?>
                            <button type="button" class="pr-btn <?= $isSuspend ? 'pr-btn--danger' : 'pr-btn--primary' ?> pr-btn--sm" data-dialog-open="moderate-facility-modal">
                                <?= pr_icon($isSuspend ? 'alert-circle' : 'check-circle', 'pr-icon pr-icon--sm') ?>
                                <span><?= $isSuspend ? 'Suspend Listing' : 'Reinstate Listing' ?></span>
                            </button>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- 2. Assigned Owners -->
                <section class="pr-card" aria-labelledby="assigned-owners-heading">
                    <div class="pr-card-head">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <h2 id="assigned-owners-heading" class="pr-card-title">
                                <?= pr_icon('users') ?>
                                <span>Assigned Owners</span>
                            </h2>
                            <span class="pr-count-pill"><?= number_format((int) $assignments['total']) ?> Total</span>
                        </div>
                        <button type="button" class="pr-btn pr-btn--primary pr-btn--sm" data-dialog-open="assign-owner-modal">
                            <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                            <span>Assign Owner</span>
                        </button>
                    </div>
                    <?php adminTable($assignments, ['Owner ID', 'Full Name', 'Username', 'Status', 'Action'], $params, static function ($row) use (&$assignmentDialogs) {
                        $assignId = (int) $row['facility_owner_id'];
                        ?>
                        <td class="pr-mono">#<?= (int) $row['owner_id'] ?></td>
                        <td>
                            <div class="pr-cell-entity">
                                <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                                <strong><?= h($row['fullname']) ?></strong>
                            </div>
                        </td>
                        <td class="pr-mono"><?= h($row['username']) ?></td>
                        <td><?= adminBadge($row['assignment_status']) ?></td>
                        <td>
                            <?php if ($row['assignment_status'] === 'Active'): ?>
                                <?php $assignmentDialogs[] = $row; ?>
                                <button type="button" class="pr-btn pr-btn--danger pr-btn--sm" data-dialog-open="deact-assign-<?= $assignId ?>">Deactivate</button>
                            <?php else: ?>
                                <span class="pr-muted">—</span>
                            <?php endif; ?>
                        </td>
                    <?php }, 'No owners are assigned to this facility yet.'); ?>
                </section>

                <!-- 3. Past Permits & Records -->
                <section class="pr-card" aria-labelledby="facility-permits-heading">
                    <div class="pr-card-head">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <h2 id="facility-permits-heading" class="pr-card-title">
                                <?= pr_icon('file-text') ?>
                                <span>Past Permits &amp; Records</span>
                            </h2>
                            <span class="pr-count-pill"><?= number_format((int) $permissions['total']) ?> Total</span>
                        </div>
                    </div>
                    <?php adminTable($permissions, ['Permit Type', 'Status', 'Valid Until', 'Document', 'Verified At'], $params, static function ($row) use ($today) { ?>
                        <td><strong><?= h($row['permission_type']) ?></strong></td>
                        <td><?= adminBadge($row['permission_status']) ?></td>
                        <td class="pr-mono">
                            <?= h($row['valid_until'] ?? 'Not set') ?>
                            <?php if ($row['valid_until'] && $row['valid_until'] < $today): ?>
                                <span style="color:var(--pr-danger-text);font-weight:600;"> (Expired)</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $row['has_evidence'] ? 'Document on file' : 'No document' ?></td>
                        <td class="pr-mono pr-small"><?= h(adminDate($row['verified_at'])) ?></td>
                    <?php }, 'No past permit records for this facility.'); ?>
                </section>

                <?php if ($canModerate): ?>
                    <dialog id="moderate-facility-modal" class="pr-dialog" aria-labelledby="moderate-facility-title">
                        <div class="pr-dialog-head">
                            <div>
                                <h3 id="moderate-facility-title"><?= $isSuspend ? 'Suspend Facility Listing' : 'Reinstate Facility Listing' ?></h3>
                                <p class="pr-small" style="margin-top:2px;"><?= h($facility['facility_name']) ?></p>
                            </div>
                            <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog"><?= pr_icon('x', 'pr-icon pr-icon--sm') ?></button>
                        </div>
                        <div class="pr-dialog-body">
                            <?php if ($isSuspend): ?>
                                <div class="pr-notice pr-notice--warn" style="margin-bottom:0;">
                                    <?= pr_icon('alert-circle') ?>
                                    <span>Suspending stops new bookings and cancels upcoming reservations. Paid bookings will be marked for a full refund.</span>
                                </div>
                            <?php endif; ?>
                            <?php adminForm($isSuspend ? 'suspend_listing' : 'reinstate_listing', $facilityId, 'pr-form-stack', $isSuspend ? 'Suspend this facility and cancel upcoming bookings?' : 'Make this facility active again?'); ?>
                                <?php adminReason($isSuspend ? 'Why are you suspending this facility?' : 'Why are you reinstating this facility?'); ?>
                                <div class="pr-form-actions" style="padding-top:12px;border-top:1px solid var(--pr-border);">
                                    <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>
                                    <button class="pr-btn <?= $isSuspend ? 'pr-btn--danger-solid' : 'pr-btn--primary' ?>" type="submit">
                                        <?= $isSuspend ? 'Confirm Suspension' : 'Confirm Reinstatement' ?>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </dialog>
                <?php endif; ?>

                <dialog id="assign-owner-modal" class="pr-dialog" aria-labelledby="assign-owner-title">
                    <div class="pr-dialog-head">
                        <div>
                            <h3 id="assign-owner-title">Assign Owner</h3>
                            <p class="pr-small" style="margin-top:2px;"><?= h($facility['facility_name']) ?></p>
                        </div>
                        <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog"><?= pr_icon('x', 'pr-icon pr-icon--sm') ?></button>
                    </div>
                    <div class="pr-dialog-body">
                        <?php adminForm('assign_owner', $facilityId, 'pr-form-stack', 'Assign this owner to the facility?'); ?>
                            <label class="pr-field">
                                <span>Owner User ID</span>
                                <input class="pr-input" id="ownerIdInput" type="number" min="1" max="2147483647" name="owner_id" placeholder="e.g. 21" required>
                            </label>
                            <?php adminReason('Why are you assigning this owner?'); ?>
                            <div class="pr-form-actions" style="padding-top:12px;border-top:1px solid var(--pr-border);">
                                <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>
                                <button class="pr-btn pr-btn--primary" type="submit">
                                    <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                                    <span>Assign Owner</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </dialog>

                <?php foreach ($assignmentDialogs as $row): ?>
                    <?php $assignId = (int) $row['facility_owner_id']; ?>
                    <dialog id="deact-assign-<?= $assignId ?>" class="pr-dialog" aria-labelledby="deact-assign-<?= $assignId ?>-title">
                        <div class="pr-dialog-head">
                            <div>
                                <h3 id="deact-assign-<?= $assignId ?>-title">Remove Owner Access</h3>
                                <p class="pr-small" style="margin-top:2px;"><?= h($row['fullname']) ?> (@<?= h($row['username']) ?>)</p>
                            </div>
                            <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog"><?= pr_icon('x', 'pr-icon pr-icon--sm') ?></button>
                        </div>
                        <div class="pr-dialog-body">
                            <?php adminForm('deactivate_assignment', $assignId, 'pr-form-stack', 'Remove this owner from the facility?'); ?>
                                <input type="hidden" name="facility_id" value="<?= $facilityId ?>">
                                <?php adminReason('Why are you removing this owner?'); ?>
                                <div class="pr-form-actions" style="padding-top:12px;border-top:1px solid var(--pr-border);">
                                    <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>
                                    <button class="pr-btn pr-btn--danger-solid" type="submit">Confirm Removal</button>
                                </div>
                            </form>
                        </div>
                    </dialog>
                <?php endforeach; ?>
            <?php endif; ?>

        <?php elseif ($view === 'platform_rules'): ?>
            <section class="pr-card pr-form-card" style="max-width:860px;">
                <div class="pr-card-head">
                    <div>
                        <h2 class="pr-card-title"><?= pr_icon('sliders') ?><span>Global Booking &amp; Moderation Rules</span></h2>
                        <p class="pr-small" style="margin-top:2px;">Updated values apply to new reservations only; existing bookings keep their original snapshots.</p>
                    </div>
                </div>
                <div class="pr-card-body">
                    <form class="pr-form-stack" method="post" action="actions.php" data-admin-action data-confirm="Save updated platform rules? These apply to new reservations only.">
                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="save_platform_settings">

                        <div class="pr-form-section">
                            <div class="pr-form-section-head">
                                <h3 class="pr-form-section-title">1. Hold &amp; Cancellation Timing</h3>
                            </div>
                            <div class="pr-form-grid-2">
                                <label class="pr-field">
                                    <span>Unpaid Slot Hold (minutes)</span>
                                    <input class="pr-input pr-mono" type="number" name="slot_hold_minutes" min="1" max="60" required value="<?= h($platformSettings['slot_hold_minutes'] ?? '15') ?>">
                                </label>
                                <label class="pr-field">
                                    <span>Free-Cancellation Window (hours)</span>
                                    <input class="pr-input pr-mono" type="number" name="cancellation_window_hours" min="0" max="720" required value="<?= h($platformSettings['cancellation_window_hours'] ?? '24') ?>">
                                </label>
                            </div>
                        </div>

                        <div class="pr-form-section">
                            <div class="pr-form-section-head">
                                <h3 class="pr-form-section-title">2. Deposit Bounds</h3>
                            </div>
                            <div class="pr-form-grid-2">
                                <label class="pr-field">
                                    <span>Minimum Deposit (%)</span>
                                    <input class="pr-input pr-mono" type="number" name="deposit_min_percent" min="20" max="100" required value="<?= h($platformSettings['deposit_min_percent'] ?? '20') ?>">
                                </label>
                                <label class="pr-field">
                                    <span>Maximum Deposit (%)</span>
                                    <input class="pr-input pr-mono" type="number" name="deposit_max_percent" min="20" max="100" required value="<?= h($platformSettings['deposit_max_percent'] ?? '100') ?>">
                                </label>
                                <label class="pr-field">
                                    <span>Default Deposit (%)</span>
                                    <input class="pr-input pr-mono" type="number" name="default_deposit_percent" min="20" max="100" required value="<?= h($platformSettings['default_deposit_percent'] ?? '20') ?>">
                                </label>
                            </div>
                        </div>

                        <div class="pr-form-section">
                            <div class="pr-form-section-head">
                                <h3 class="pr-form-section-title">3. Attendance, Disputes &amp; Refunds</h3>
                            </div>
                            <div class="pr-form-grid-2">
                                <?php foreach ([
                                    'default_no_show_grace_minutes' => 'Default No-Show Grace (minutes)',
                                    'dispute_window_hours' => 'Dispute Window (hours)',
                                    'overdue_refund_days' => 'Overdue Refund Threshold (days)',
                                ] as $key => $label): ?>
                                    <label class="pr-field">
                                        <span><?= h($label) ?></span>
                                        <input class="pr-input pr-mono" type="number" name="<?= h($key) ?>"
                                               min="<?= ADMIN_RULE_LIMITS[$key][0] ?>" max="<?= ADMIN_RULE_LIMITS[$key][1] ?>"
                                               value="<?= h($platformSettings[$key] ?? '') ?>" required>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="pr-form-actions" style="padding-top:4px;justify-content:space-between;">
                            <span class="pr-small">No platform commission or payouts are calculated in v1.</span>
                            <button class="pr-btn pr-btn--primary" type="submit">
                                <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                <span>Save Platform Rules</span>
                            </button>
                        </div>
                    </form>
                </div>
            </section>

        <?php elseif (in_array($view, ['disputes', 'payments', 'audit_log', 'settings', 'reports'], true)): ?>
            <?php require __DIR__ . '/../../app/views/admin/operations.php'; ?>

        <?php else: ?>
            <section class="pr-card">
                <div class="pr-empty"><p>This section is not available yet.</p></div>
            </section>
        <?php endif; ?>
    </div>
    <div id="pr-toast-stack" class="pr-toast-stack" aria-live="polite" aria-atomic="true"></div>
    <?php dashboardLayoutEnd('admin'); ?>

    <script>
        const feedback = document.querySelector('#adminFeedback');
        const feedbackText = feedback ? feedback.querySelector('[data-feedback-text]') : null;
        const toastStack = document.querySelector('#pr-toast-stack');
        const flashKey = 'pickleReserveAdminFeedback';

        function showAdminToast(message, isError = false) {
            if (!toastStack) return;
            const toast = document.createElement('div');
            toast.className = `pr-toast${isError ? ' pr-toast--error' : ''}`;
            toast.setAttribute('role', isError ? 'alert' : 'status');
            const badge = document.createElement('span');
            badge.className = 'pr-toast-badge';
            badge.textContent = isError ? '!' : '✓';
            badge.style.fontWeight = '700';
            const body = document.createElement('div');
            body.className = 'pr-toast-body';
            const titleEl = document.createElement('strong');
            titleEl.className = 'pr-toast-title';
            titleEl.textContent = isError ? 'Action Could Not Be Completed' : 'Changes Saved';
            const msgEl = document.createElement('span');
            msgEl.className = 'pr-toast-msg';
            msgEl.textContent = message;
            body.append(titleEl, msgEl);
            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'pr-toast-close';
            closeBtn.setAttribute('aria-label', 'Dismiss confirmation');
            closeBtn.textContent = '×';
            closeBtn.style.fontSize = '18px';
            const remove = () => { toast.classList.add('is-leaving'); window.setTimeout(() => toast.remove(), 200); };
            closeBtn.addEventListener('click', remove);
            toast.append(badge, body, closeBtn);
            toastStack.appendChild(toast);
            let timer = window.setTimeout(remove, 5000);
            toast.addEventListener('mouseenter', () => window.clearTimeout(timer));
            toast.addEventListener('mouseleave', () => { timer = window.setTimeout(remove, 5000); });
        }

        function showFeedback(message, isError = false) {
            if (isError && document.querySelector('dialog.pr-dialog[open]') && feedback && feedbackText) {
                feedbackText.textContent = message;
                feedback.classList.toggle('pr-notice--error', true);
                feedback.classList.remove('pr-notice--success', 'pr-notice--info');
                feedback.hidden = false;
                return;
            }
            if (message !== 'Saving…') {
                showAdminToast(message, isError);
            }
        }

        try {
            const message = sessionStorage.getItem(flashKey);
            if (message) {
                sessionStorage.removeItem(flashKey);
                showAdminToast(message, false);
            }
        } catch {}

        document.addEventListener('submit', async (event) => {
            const form = event.target;
            if (!form.matches('form[data-admin-action]')) return;
            event.preventDefault();
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
            if (form.dataset.busy) return;
            form.dataset.busy = 'true';
            form.setAttribute('aria-busy', 'true');
            const button = form.querySelector('button[type="submit"]') || form.querySelector('button');
            if (button) button.disabled = true;
            let result;
            try {
                const response = await fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form) });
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
                showAdminToast(result.message + ' Reload to see the updated record.', false);
            }
        });
    </script>
<?php endif; ?>
</body>
</html>
