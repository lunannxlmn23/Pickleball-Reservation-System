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
                ? 'Showing ' . ($data['offset'] + 1) . ' to ' . ($data['offset'] + count($data['rows'])) . ' of ' . $data['total'] . ' results'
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

function adminDateFields(): void
{
    foreach (['from' => 'From Date', 'to' => 'Through Date'] as $key => $label) {
        ?>
        <label class="pr-field">
            <span><?= h($label) ?></span>
            <input class="pr-input" type="date" name="<?= h($key) ?>" value="<?= h(adminFilter($key)) ?>">
        </label>
        <?php
    }
}

function adminSelect(string $key, string $label, array $values): void
{
    ?>
    <label class="pr-field">
        <span><?= h($label) ?></span>
        <select class="pr-select" name="<?= h($key) ?>">
            <option value="">All <?= h($label) ?>s</option>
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | PickleReserve</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .admin-inline-form { display: inline-flex; align-items: flex-end; flex-wrap: wrap; gap: 8px; }
        .admin-stack-form { display: grid; gap: 12px; }
        .doc-link { display: inline-flex; align-items: center; gap: 5px; font-size: 12.5px; font-weight: 600; margin-bottom: 4px; }
        .action-row { display: inline-flex; align-items: center; flex-wrap: wrap; gap: 6px; }
        .access-wrap { max-width: 480px; margin: 64px auto; padding: 0 16px; }
        .facility-review-bar { padding: 18px 22px; border-bottom: 1px solid var(--pr-border); background: var(--pr-surface-subtle); display: grid; gap: 12px; }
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
    <?php dashboardLayoutStart('admin', $view, true, [], $account['fullname'] ?? null, $notifications ?? null); ?>
    <div class="pr-wrap" id="dashboardContent">

        <div id="adminFeedback" class="pr-notice pr-notice--info" role="status" hidden>
            <?= pr_icon('info') ?>
            <span data-feedback-text></span>
        </div>

        <?php if ($error): ?>
            <div class="pr-page-head">
                <h1 class="pr-page-title"><?= h(DASHBOARD_MENUS['admin'][$view][0]) ?></h1>
            </div>
            <div class="pr-notice pr-notice--error" role="alert">
                <?= pr_icon('alert-circle') ?>
                <span><?= h($error) ?></span>
            </div>

        <?php elseif ($view === 'dashboard'): ?>
            <h1 class="pr-sr-only">Admin Dashboard</h1>
            <section class="pr-metrics" aria-label="Platform governance overview">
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
                        <span class="pr-metric-label">Pending Owner Applications</span>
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

            <section class="pr-card">
                <div class="pr-card-head">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <h2 class="pr-card-title">Recent Owner Applications</h2>
                        <span class="pr-count-pill"><?= count($latestApplications) ?> Pending</span>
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
                        <table class="pr-table">
                            <thead>
                                <tr>
                                    <th scope="col">Applicant</th>
                                    <th scope="col">Business / Facility</th>
                                    <th scope="col">Status</th>
                                    <th scope="col" style="text-align:right;">Actions</th>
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
                                        <td><?= adminBadge('pending') ?></td>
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

            <section class="pr-card">
                <div class="pr-card-head">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <h2 class="pr-card-title">Recent Open Disputes</h2>
                        <?php if ($latestDisputes !== null): ?><span class="pr-count-pill"><?= count($latestDisputes) ?> Open</span><?php endif; ?>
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
                        <table class="pr-table">
                            <thead>
                                <tr>
                                    <th scope="col">Dispute</th>
                                    <th scope="col">Facility</th>
                                    <th scope="col">Status</th>
                                    <th scope="col" style="text-align:right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($latestDisputes as $row): ?>
                                    <tr>
                                        <td class="pr-mono"><strong>#<?= (int) $row['dispute_id'] ?></strong></td>
                                        <td><?= h($row['facility_name']) ?></td>
                                        <td><?= adminBadge('Open') ?></td>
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

        <?php elseif ($view === 'users'): ?>
            <div class="pr-page-head">
                <div>
                    <h1 class="pr-page-title">Users</h1>
                    <p class="pr-page-subtitle">Manage registered Player, Owner, and Admin accounts and moderation status.</p>
                </div>
            </div>

            <form class="pr-filter-bar" method="get">
                <input type="hidden" name="view" value="users">
                <label class="pr-field pr-field--grow">
                    <span>Search accounts</span>
                    <span class="pr-input-icon-wrap">
                        <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                        <input class="pr-input" id="userSearch" type="search" name="search" maxlength="200" placeholder="Search name, username, or email…" value="<?= h($search) ?>">
                    </span>
                </label>
                <?php adminSelect('role', 'Role', ['admin', 'owner', 'player']); ?>
                <?php adminSelect('account_status', 'Status', ['Active', 'Suspended']); ?>
                <button class="pr-btn pr-btn--primary" type="submit">
                    <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                    <span>Search</span>
                </button>
            </form>

            <section class="pr-card">
                <div class="pr-card-head">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <h2 class="pr-card-title">All Users</h2>
                        <span class="pr-count-pill"><?= (int) $users['total'] ?> Total</span>
                    </div>
                    <?php if ($search !== '' || adminFilter('role') !== '' || adminFilter('account_status') !== ''): ?>
                        <a class="pr-btn pr-btn--ghost pr-btn--sm" href="<?= h(adminUrl(['view' => 'users'])) ?>">
                            <?= pr_icon('rotate-ccw', 'pr-icon pr-icon--sm') ?>
                            <span>Reset Filters</span>
                        </a>
                    <?php endif; ?>
                </div>
                <?php adminTable($users, ['User', 'Username', 'Email', 'Role', 'Status', 'Actions'], $params, static function ($row) use ($adminId) { ?>
                    <td>
                        <div class="pr-cell-entity">
                            <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                            <div>
                                <strong><?= h($row['fullname']) ?></strong>
                                <span class="pr-cell-sub pr-mono">ID #<?= (int) $row['id'] ?></span>
                            </div>
                        </div>
                    </td>
                    <td class="pr-mono"><?= h($row['username']) ?></td>
                    <td><?= h($row['email'] ?? '—') ?></td>
                    <td><span class="pr-tag"><?= h(ucfirst((string) $row['role'])) ?></span></td>
                    <td><?= adminBadge($row['account_status']) ?></td>
                    <td>
                        <div class="action-row">
                            <details class="pr-details">
                                <summary class="pr-action-icon pr-action-icon--edit" title="Edit profile" aria-label="Edit profile for <?= h($row['fullname']) ?>">
                                    <?= pr_icon('edit') ?>
                                </summary>
                                <div class="pr-details-panel">
                                    <?php adminForm('edit_profile', (int) $row['id'], 'admin-stack-form'); ?>
                                        <label class="pr-field"><span>Full Name</span><input class="pr-input" name="fullname" required maxlength="200" value="<?= h($row['fullname']) ?>"></label>
                                        <label class="pr-field"><span>Username</span><input class="pr-input" name="username" required maxlength="50" pattern="[A-Za-z0-9_]{3,50}" value="<?= h($row['username']) ?>"></label>
                                        <label class="pr-field"><span>Email Address</span><input class="pr-input" name="email" type="email" required maxlength="200" value="<?= h($row['email']) ?>"></label>
                                        <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">Save Profile</button>
                                    </form>
                                </div>
                            </details>
                            <?php if ((int) $row['id'] !== $adminId): ?>
                                <?php $suspend = $row['account_status'] === 'Active'; ?>
                                <details class="pr-details">
                                    <summary class="pr-btn <?= $suspend ? 'pr-btn--danger' : 'pr-btn--secondary' ?> pr-btn--sm"><?= $suspend ? 'Suspend' : 'Reactivate' ?></summary>
                                    <div class="pr-details-panel">
                                        <?php adminForm($suspend ? 'suspend_user' : 'reactivate_user', (int) $row['id'], 'admin-stack-form', $suspend ? 'Suspend this user account?' : 'Reactivate this user account?'); ?>
                                            <?php adminReason($suspend ? 'Reason for suspension' : 'Reason for reactivation'); ?>
                                            <button class="pr-btn <?= $suspend ? 'pr-btn--danger-solid' : 'pr-btn--primary' ?> pr-btn--sm" type="submit">Confirm</button>
                                        </form>
                                    </div>
                                </details>
                            <?php endif; ?>
                        </div>
                    </td>
                <?php }, 'No matching accounts found.'); ?>
            </section>

        <?php elseif ($view === 'applications'): ?>
            <div class="pr-page-head">
                <div>
                    <h1 class="pr-page-title">Owner Applications</h1>
                    <p class="pr-page-subtitle">Review submitted business and facility verification documents before granting Owner access.</p>
                </div>
                <?php if (isset($_GET['application'])): ?>
                    <a class="pr-btn pr-btn--secondary" href="<?= h(adminUrl(['view' => 'applications'])) ?>">
                        <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                        <span>All Applications</span>
                    </a>
                <?php endif; ?>
            </div>

            <form class="pr-filter-bar" method="get">
                <input type="hidden" name="view" value="applications">
                <label class="pr-field pr-field--grow">
                    <span>Search Applications</span>
                    <span class="pr-input-icon-wrap">
                        <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                        <input class="pr-input" name="search" placeholder="Applicant, username, or business…" value="<?= h(adminFilter('search')) ?>">
                    </span>
                </label>
                <?php adminSelect('status', 'Status', ['pending', 'approved', 'rejected']); adminDateFields(); ?>
                <button class="pr-btn pr-btn--primary" type="submit">
                    <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                    <span>Search</span>
                </button>
            </form>

            <section class="pr-card">
                <div class="pr-card-head">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <h2 class="pr-card-title">Applications</h2>
                        <span class="pr-count-pill"><?= (int) $applications['total'] ?> Total</span>
                    </div>
                    <?php if (adminFilter('search') !== '' || adminFilter('status') !== '' || adminFilter('from') !== '' || adminFilter('to') !== ''): ?>
                        <a class="pr-btn pr-btn--ghost pr-btn--sm" href="<?= h(adminUrl(['view' => 'applications'])) ?>">
                            <?= pr_icon('rotate-ccw', 'pr-icon pr-icon--sm') ?>
                            <span>Reset Filters</span>
                        </a>
                    <?php endif; ?>
                </div>
                <?php adminTable($applications, ['Applicant', 'Submitted (Manila)', 'Business Details', 'Documents', 'Status', 'Review'], $params, static function ($row) use ($applicationBarangays) { ?>
                    <td>
                        <div class="pr-cell-entity">
                            <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                            <div>
                                <a href="?view=applications&amp;application=<?= (int) $row['application_id'] ?>"><strong><?= h($row['fullname']) ?></strong></a>
                                <span class="pr-cell-sub pr-mono">@<?= h($row['username']) ?> · <?= h($row['email']) ?></span>
                            </div>
                        </div>
                    </td>
                    <td class="pr-mono"><?= h(adminDate($row['application_date'])) ?></td>
                    <td>
                        <strong><?= h($row['business_name'] ?? 'Legacy application') ?></strong>
                        <span class="pr-cell-sub"><?= h(ucfirst((string) ($row['business_type'] ?? '—'))) ?> · <?= h($row['business_address'] ?? '—') ?></span>
                        <span class="pr-cell-sub"><?= h($row['contact_number'] ?? '—') ?></span>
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
                        <?php if ($row['application_status'] === 'pending' || ($row['application_status'] === 'approved' && !empty($row['can_provision']))): ?>
                            <div class="action-row">
                                <?php $repair = $row['application_status'] === 'approved'; ?>
                                <?php if (!$repair): ?>
                                    <?php adminForm('approve_application', (int) $row['application_id'],
                                        'pr-form-stack', 'Approve this documented Owner application? The Owner will enter the facility location during setup.'); ?>
                                        <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">Approve Application</button>
                                    </form>
                                <?php elseif ($applicationBarangays): ?>
                                    <?php adminForm('repair_application_assignment', (int) $row['application_id'],
                                        'pr-form-stack', 'Confirm that the application documents support creating this facility?'); ?>
                                    <label class="pr-field"><span>Verified barangay</span>
                                        <select name="barangay_id" class="pr-select" required><option value="">Choose barangay</option>
                                            <?php foreach ($applicationBarangays as $barangay): ?>
                                                <option value="<?= (int) $barangay['barangay_id'] ?>"><?= h($barangay['barangay_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label class="pr-field"><span>Verified facility classification</span>
                                        <select name="facility_type" class="pr-select" required><option value="">Choose classification</option>
                                            <option>Public</option><option>Private</option>
                                        </select>
                                    </label>
                                    <?php adminReason('Why is a new listing required?'); ?>
                                    <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">
                                        <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                        <span>Provision Missing Facility</span>
                                    </button>
                                </form>
                                <?php else: ?>
                                    <p class="pr-small">No verified barangays are configured. Seed the approved location records before assigning a facility.</p>
                                <?php endif; ?>
                                <?php if (!$repair): ?><details class="pr-details">
                                    <summary class="pr-btn pr-btn--danger pr-btn--sm">
                                        <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                        <span>Reject</span>
                                    </summary>
                                    <div class="pr-details-panel">
                                        <?php adminForm('reject_application', (int) $row['application_id'], 'admin-stack-form', 'Reject this Owner application?'); ?>
                                            <label class="pr-field"><span>Rejection Reason</span><input class="pr-input" name="reason" required maxlength="500" placeholder="Reason visible to the applicant"></label>
                                            <button class="pr-btn pr-btn--danger-solid pr-btn--sm" type="submit">Confirm Rejection</button>
                                        </form>
                                    </div>
                                </details><?php endif; ?>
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

        <?php elseif ($view === 'listings'): ?>
            <div class="pr-page-head">
                <div>
                    <h1 class="pr-page-title">Facility Listings</h1>
                    <p class="pr-page-subtitle">Oversee published facilities, moderation status, and audited Owner assignments.</p>
                </div>
                <?php if ($facility): ?>
                    <a class="pr-btn pr-btn--secondary" href="<?= h(adminUrl(['view' => 'listings'])) ?>">
                        <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                        <span>All Facilities</span>
                    </a>
                <?php endif; ?>
            </div>

            <section class="pr-card">
                <div class="pr-card-head">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <h2 class="pr-card-title">All Facilities</h2>
                        <span class="pr-count-pill"><?= (int) $facilities['total'] ?> Total</span>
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

            <?php if ($facility): ?>
                <section class="pr-card">
                    <div class="pr-card-head">
                        <h2 class="pr-card-title">
                            <?= pr_icon('shield-check') ?>
                            <span><?= h($facility['facility_name']) ?> — Governance &amp; Moderation</span>
                        </h2>
                        <?= adminBadge($facility['listing_status']) ?>
                    </div>
                    <div class="facility-review-bar">
                        <p class="pr-small"><strong><?= h($facility['facility_type']) ?> Facility</strong> · <?= h($facility['barangay_name']) ?> · <?= h($facility['address']) ?></p>
                        <?php if (in_array($facility['listing_status'], ['Active', 'Suspended', 'Rejected'], true)): ?>
                            <?php $suspend = $facility['listing_status'] === 'Active'; ?>
                            <?php if ($suspend): ?>
                                <div class="pr-notice pr-notice--warn" style="margin-bottom:0;">
                                    <?= pr_icon('alert-circle') ?>
                                    <span>Suspending this facility stops new bookings and cancels future Held and Confirmed reservations (Confirmed reservations are flagged for full refunds).</span>
                                </div>
                            <?php endif; ?>
                            <?php adminForm($suspend ? 'suspend_listing' : 'reinstate_listing', $facilityId, 'admin-inline-form', $suspend ? 'Suspend this facility listing and cancel future Held and Confirmed bookings?' : 'Reinstate this facility listing?'); ?>
                                <?php adminReason($suspend ? 'Suspension reason' : 'Reinstatement reason'); ?>
                                <button class="pr-btn <?= $suspend ? 'pr-btn--danger-solid' : 'pr-btn--primary' ?> pr-btn--sm" type="submit">
                                    <?= $suspend ? 'Suspend Listing' : 'Reinstate Listing' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php adminTable($permissions, ['Historical Authorization', 'Status', 'Valid Until', 'Evidence', 'Verified At'], $params, static function ($row) use ($today) { ?>
                        <td><strong><?= h($row['permission_type']) ?></strong></td>
                        <td><?= adminBadge($row['permission_status']) ?></td>
                        <td class="pr-mono">
                            <?= h($row['valid_until'] ?? 'Date pending clarification') ?>
                            <?php if ($row['valid_until'] && $row['valid_until'] < $today): ?>
                                <span style="color:var(--pr-danger-text);font-weight:600;"> (Expired)</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $row['has_evidence'] ? 'Evidence reference on record' : 'Missing evidence' ?></td>
                        <td class="pr-mono pr-small"><?= h(adminDate($row['verified_at'])) ?></td>
                    <?php }, 'No historical authorization records found.'); ?>
                </section>

                <section class="pr-card">
                    <div class="pr-card-head">
                        <h2 class="pr-card-title">
                            <?= pr_icon('users') ?>
                            <span>Assigned Owners</span>
                        </h2>
                    </div>
                    <div class="facility-review-bar">
                        <?php adminForm('assign_owner', $facilityId, 'admin-inline-form', 'Assign this Owner to the facility?'); ?>
                            <label class="pr-field">
                                <span>Owner User ID</span>
                                <input class="pr-input" id="ownerIdInput" type="number" min="1" max="2147483647" name="owner_id" placeholder="User ID" style="width:140px;" required>
                            </label>
                            <?php adminReason('Audit reason for assignment'); ?>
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
                                <details class="pr-details">
                                    <summary class="pr-btn pr-btn--danger pr-btn--sm">Deactivate</summary>
                                    <div class="pr-details-panel">
                                        <?php adminForm('deactivate_assignment', (int) $row['facility_owner_id'], 'admin-stack-form', 'Deactivate this Owner assignment?'); ?>
                                            <input type="hidden" name="facility_id" value="<?= $facilityId ?>">
                                            <?php adminReason('Reason for deactivation'); ?>
                                            <button class="pr-btn pr-btn--danger-solid pr-btn--sm" type="submit">Confirm Deactivation</button>
                                        </form>
                                    </div>
                                </details>
                            <?php else: ?>
                                <span class="pr-muted">—</span>
                            <?php endif; ?>
                        </td>
                    <?php }, 'No Owners assigned to this facility.'); ?>
                </section>
            <?php endif; ?>

        <?php elseif ($view === 'platform_rules'): ?>
            <div class="pr-page-head">
                <div>
                    <h1 class="pr-page-title">Platform Rules</h1>
                    <p class="pr-page-subtitle">Configure global hold durations, deposit bounds, dispute windows, and overdue thresholds.</p>
                </div>
            </div>

            <section class="pr-card">
                <div class="pr-card-head">
                    <h2 class="pr-card-title">
                        <?= pr_icon('sliders') ?>
                        <span>Booking, Deposit &amp; Moderation Parameters</span>
                    </h2>
                </div>
                <div class="pr-card-body">
                    <div class="pr-notice pr-notice--info" style="margin-bottom:20px;">
                        <?= pr_icon('info') ?>
                        <span>Updated values apply to new reservations only. Existing reservations retain their booking-time snapshots.</span>
                    </div>

                    <form class="pr-form-stack" style="max-width:780px;" method="post" action="actions.php" data-admin-action data-confirm="Save updated platform rules? These apply to new reservations only.">
                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="save_platform_settings">

                        <div class="pr-form-grid-2">
                            <label class="pr-field">
                                <span>Unpaid Slot Hold (minutes)</span>
                                <input class="pr-input pr-mono" type="number" name="slot_hold_minutes" min="1" max="60" required value="<?= h($platformSettings['slot_hold_minutes'] ?? '15') ?>">
                            </label>

                            <label class="pr-field">
                                <span>Provisional Free-Cancellation Window (hours)</span>
                                <input class="pr-input pr-mono" type="number" name="cancellation_window_hours" min="0" max="720" required value="<?= h($platformSettings['cancellation_window_hours'] ?? '24') ?>">
                            </label>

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

                        <div class="pr-form-actions" style="padding-top:16px;border-top:1px solid var(--pr-border);">
                            <button class="pr-btn pr-btn--primary" type="submit">
                                <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                <span>Save Platform Rules</span>
                            </button>
                        </div>
                    </form>

                    <p class="pr-small" style="margin-top:16px;">Commission and payout rules are out of scope for v1. No platform earnings or payouts are calculated.</p>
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
    <?php dashboardLayoutEnd('admin'); ?>

    <script>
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
            feedback.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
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
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
            if (form.dataset.busy) return;
            form.dataset.busy = 'true';
            form.setAttribute('aria-busy', 'true');
            const button = form.querySelector('button[type="submit"]') || form.querySelector('button');
            if (button) button.disabled = true;
            showFeedback('Saving…');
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
                showFeedback(result.message + ' Reload to see the updated record.');
            }
        });
    </script>
<?php endif; ?>
</body>
</html>
