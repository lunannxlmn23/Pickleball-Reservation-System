<?php

require_once __DIR__ . '/../../app/owner/schedule_calendar.php';
require_once __DIR__ . '/../../app/views/owner/controls.php';
require_once __DIR__ . '/../../app/shared/notifications.php';
require_once __DIR__ . '/../../app/shared/reviews.php';
require_once __DIR__ . '/../../app/shared/payment_receipt.php';
require_once __DIR__ . '/../../app/owner/reporting.php';
require_once __DIR__ . '/../../app/player/player_data.php';
requireRouteRole('owner', __FILE__);
require_once __DIR__ . '/../../app/views/shared/dashboard_layout.php';

ini_set('display_errors', '0');
header('Cache-Control: private, no-store');

function ownerEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ownerManilaTime(?string $value): string
{
    return $value === null ? '—' : (new DateTimeImmutable($value, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Asia/Manila'))->format('M j, Y g:i A');
}

function ownerAmount(?string $amount): string
{
    return $amount === null ? 'Historical amount unavailable' : '₱' . number_format((float) $amount, 2);
}

function ownerBadgeClass(string $status): string
{
    return match ($status) {
        'Confirmed', 'Approved', 'Active', 'Available', 'Paid', 'Checked In' => 'pr-badge--success',
        'Completed' => 'pr-badge--completed',
        'Pending', 'Pending Approval', 'Pending Verification', 'Reserved', 'Refund Pending', 'Due' => 'pr-badge--warn',
        'Held', 'Refunded' => 'pr-badge--info',
        'No-Show' => 'pr-badge--noshow',
        'Rejected' => 'pr-badge--rejected',
        'Cancelled', 'Blocked', 'Inactive', 'Closed by calendar', 'Maintenance', 'Suspended', 'Overdue' => 'pr-badge--danger',
        'Expired', 'Unpaid' => 'pr-badge--neutral',
        default => 'pr-badge--neutral',
    };
}

function ownerPagination(
    array $result,
    array $params,
    string $key,
    string $label,
    string $noun = 'records',
    int $pageSize = 20,
    ?string $extraLinkHref = null,
    ?string $extraLinkLabel = null
): void {
    $page = max(1, (int) ($result['page'] ?? 1));
    $pages = max(1, (int) ($result['pages'] ?? 1));
    $total = (int) ($result['total'] ?? 0);
    $count = count($result['rows'] ?? []);
    $start = $total === 0 ? 0 : (($page - 1) * $pageSize) + 1;
    $end = $total === 0 ? 0 : min($total, $start + $count - 1);
    $cleanParams = array_filter($params, static fn ($v): bool => $v !== null && $v !== '');
    ?>
    <footer class="pr-table-footer">
        <span class="pr-mono">
            <?php if ($total === 0): ?>
                Showing <strong>0</strong> <?= ownerEscape($noun) ?>
            <?php else: ?>
                Showing <strong><?= number_format($start) ?></strong> to <strong><?= number_format($end) ?></strong> of <strong><?= number_format($total) ?></strong> <?= ownerEscape($noun) ?>
            <?php endif; ?>
        </span>
        <div class="pr-table-footer-right">
            <?php if ($extraLinkHref !== null && $extraLinkLabel !== null): ?>
                <a href="<?= ownerEscape($extraLinkHref) ?>" style="font-weight:600;"><?= ownerEscape($extraLinkLabel) ?></a>
            <?php endif; ?>
            <?php if ($total > 0): ?>
                <nav class="pr-pagination" aria-label="<?= ownerEscape($label) ?>">
                    <?php if ($page > 1): ?>
                        <a class="pr-page-btn" aria-label="Previous page" href="?<?= ownerEscape(http_build_query(array_replace($cleanParams, [$key => $page - 1]))) ?>">
                            <?= pr_icon('chevron-left', 'pr-icon pr-icon--sm') ?>
                        </a>
                    <?php else: ?>
                        <span class="pr-page-btn is-disabled" aria-disabled="true" aria-label="Previous page">
                            <?= pr_icon('chevron-left', 'pr-icon pr-icon--sm') ?>
                        </span>
                    <?php endif; ?>
                    <?php
                    if ($pages <= 5) {
                        $windowStart = 1;
                        $windowEnd = $pages;
                    } else {
                        $windowStart = max(1, $page - 1);
                        $windowEnd = min($pages, $page + 1);
                    }
                    if ($windowStart > 1): ?>
                        <a class="pr-page-btn" href="?<?= ownerEscape(http_build_query(array_replace($cleanParams, [$key => 1]))) ?>">1</a>
                        <?php if ($windowStart > 2): ?><span class="pr-page-ellipsis" aria-hidden="true">…</span><?php endif; ?>
                    <?php endif; ?>
                    <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
                        <a class="pr-page-btn<?= $p === $page ? ' is-active' : '' ?>" <?= $p === $page ? 'aria-current="page"' : '' ?>
                           href="?<?= ownerEscape(http_build_query(array_replace($cleanParams, [$key => $p]))) ?>"><?= $p ?></a>
                    <?php endfor; ?>
                    <?php if ($windowEnd < $pages): ?>
                        <?php if ($windowEnd < $pages - 1): ?><span class="pr-page-ellipsis" aria-hidden="true">…</span><?php endif; ?>
                        <a class="pr-page-btn" href="?<?= ownerEscape(http_build_query(array_replace($cleanParams, [$key => $pages]))) ?>"><?= $pages ?></a>
                    <?php endif; ?>
                    <?php if ($page < $pages): ?>
                        <a class="pr-page-btn" aria-label="Next page" href="?<?= ownerEscape(http_build_query(array_replace($cleanParams, [$key => $page + 1]))) ?>">
                            <?= pr_icon('chevron-right', 'pr-icon pr-icon--sm') ?>
                        </a>
                    <?php else: ?>
                        <span class="pr-page-btn is-disabled" aria-disabled="true" aria-label="Next page">
                            <?= pr_icon('chevron-right', 'pr-icon pr-icon--sm') ?>
                        </span>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    </footer>
    <?php
}

function ownerAccountSettingsGrid(array $profile, string $csrfToken, string $marginBottom = '0'): void
{
    ?>
    <div class="pr-settings-grid"<?= $marginBottom !== '0' ? ' style="margin-bottom:' . ownerEscape($marginBottom) . ';"' : '' ?>>
        <section class="pr-card" aria-labelledby="owner-profile-heading">
            <div class="pr-card-head">
                <div>
                    <h2 id="owner-profile-heading" class="pr-card-title"><?= pr_icon('user') ?><span>Profile Information</span></h2>
                    <p class="pr-small" style="margin-top:2px;">Update your Owner account name, username, and email address.</p>
                </div>
            </div>
            <div class="pr-card-body">
                <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                    <input type="hidden" name="csrf_token" value="<?= ownerEscape($csrfToken) ?>">
                    <input type="hidden" name="action" value="save_profile">
                    <?php ownerFormFeedback(); ?>
                    <div class="pr-form-grid-2">
                        <label class="pr-field">
                            <span>Full Name</span>
                            <input class="pr-input" type="text" name="fullname" maxlength="200" required value="<?= ownerEscape($profile['fullname'] ?? '') ?>">
                        </label>
                        <label class="pr-field">
                            <span>Username</span>
                            <input class="pr-input" type="text" name="username" maxlength="50" pattern="[A-Za-z0-9_]{3,50}" required value="<?= ownerEscape($profile['username'] ?? '') ?>">
                        </label>
                    </div>
                    <label class="pr-field">
                        <span>Email Address</span>
                        <input class="pr-input" type="email" name="email" maxlength="200" required value="<?= ownerEscape($profile['email'] ?? '') ?>">
                    </label>
                    <div class="pr-form-actions">
                        <button class="pr-btn pr-btn--primary" type="submit">Save Changes</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="pr-card" aria-labelledby="owner-password-heading">
            <div class="pr-card-head">
                <div>
                    <h2 id="owner-password-heading" class="pr-card-title"><?= pr_icon('lock') ?><span>Change Password</span></h2>
                    <p class="pr-small" style="margin-top:2px;">Update your account password. Use at least 8 characters.</p>
                </div>
            </div>
            <div class="pr-card-body">
                <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                    <input type="hidden" name="csrf_token" value="<?= ownerEscape($csrfToken) ?>">
                    <input type="hidden" name="action" value="change_password">
                    <?php ownerFormFeedback(); ?>
                    <?php foreach ([
                        'current_password' => ['Current Password', 'current-password'],
                        'new_password' => ['New Password', 'new-password'],
                        'confirm_password' => ['Confirm New Password', 'new-password'],
                    ] as $field => [$label, $autocomplete]): ?>
                        <label class="pr-field">
                            <span><?= ownerEscape($label) ?></span>
                            <span class="pr-password-wrap">
                                <input class="pr-input" id="owner_<?= ownerEscape($field) ?>" type="password" name="<?= ownerEscape($field) ?>" autocomplete="<?= ownerEscape($autocomplete) ?>" placeholder="••••••••" required>
                                <button type="button" class="pr-eye-btn" data-toggle-password="owner_<?= ownerEscape($field) ?>" aria-label="Show password" aria-pressed="false">
                                    <?= pr_icon('eye', 'pr-icon pr-eye-on') ?>
                                    <?= pr_icon('eye-off', 'pr-icon pr-eye-off') ?>
                                </button>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <div class="pr-form-actions">
                        <button class="pr-btn pr-btn--primary" type="submit">Update Password</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
    <?php
}

$error = null;
$facility = null;
$notice = null;
$account = null;
$accountNotice = null;
$mode = '';
$view = ($_GET['view'] ?? null) === 'refunds_due' ? 'refunds_due' : dashboardView('owner', $_GET['view'] ?? null);
if ($view === null) {
    http_response_code(404);
    echo 'Page not found.';
    exit;
}

try {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        throw new OwnerError('This dashboard accepts read-only requests.', 405);
    }
    $ownerId = ownerSessionId();
    $db = ownerDb();
    $account = ownerAccount($db, $ownerId);
    if ($view === 'settings') {
        $profile = ownerRows($db, 'SELECT fullname, username, email FROM users WHERE id = ?', [$ownerId])[0];
        $accountNotice = $_SESSION['owner_notice'] ?? null;
        unset($_SESSION['owner_notice']);
    }
    $notifications = dashboardNotifications($db, $ownerId);
    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

    if (array_diff(array_keys($_GET), ['view', 'facility', 'court', 'date', 'schedule_page', 'reservation_page', 'reservation_status',
        'search', 'status', 'from', 'to', 'page', 'type', 'rating', 'reservation', 'mode', 'tab'])
        || (array_key_exists('tab', $_GET) && ($view !== 'settings' || $_GET['tab'] !== 'facility'))) {
        throw new OwnerError('This dashboard does not recognize that request.', 400);
    }
    $showFacilitySettings = ($_GET['tab'] ?? null) === 'facility';
    $modeInput = $_GET['mode'] ?? '';
    if (!is_string($modeInput)) {
        throw new OwnerError('This dashboard does not recognize that request.', 400);
    }
    $allowedModes = match ($view) {
        'courts' => ['', 'add', 'edit'],
        'schedules' => ['', 'add'],
        default => [''],
    };
    if (!in_array($modeInput, $allowedModes, true)) {
        throw new OwnerError('This dashboard does not recognize that request.', 400);
    }
    $mode = $modeInput;

    $selected = ownerInteger($_GET['facility'] ?? null);
    $focusedReservation = ownerInteger($_GET['reservation'] ?? null);
    if (isset($_GET['reservation']) && ($view !== 'reservations' || $focusedReservation === null)) {
        throw new OwnerError('Select a valid reservation.', 400);
    }
    $schedulePage = ownerInteger($_GET['schedule_page'] ?? 1);
    $reservationPage = ownerInteger($_GET['reservation_page'] ?? 1);
    $courtInput = $_GET['court'] ?? '';
    $selectedCourt = ownerInteger($courtInput);
    if ($view === 'courts' && $mode === 'edit' && $selectedCourt === null) {
        throw new OwnerError('Select a valid court to edit.', 400);
    }
    $dateInput = $_GET['date'] ?? '';
    $reservationStatus = $_GET['reservation_status'] ?? '';
    $search = is_string($_GET['search'] ?? null) ? mb_substr(trim($_GET['search']), 0, 100) : '';
    $reportStatus = $_GET['status'] ?? ($view === 'refunds_due' ? 'Due' : '');
    $reportStatuses = $view === 'refunds_due' ? ['Due', 'Completed'] :
        ['Unpaid', 'Pending Verification', 'Paid', 'Rejected', 'Refund Pending', 'Refunded'];
    $reportPage = ownerInteger($_GET['page'] ?? 1);
    $reportDates = [];
    foreach (['from', 'to'] as $field) {
        $value = $_GET[$field] ?? '';
        $reportDates[$field] = $value === '' ? null : ownerManilaDate($value, 'Y-m-d');
    }
    if (in_array($view, ['earnings', 'refunds_due'], true) && ($reportPage === null
        || !in_array($reportStatus, ['', ...$reportStatuses], true)
        || ($reportDates['from'] && $reportDates['to'] && $reportDates['from'] > $reportDates['to']))) {
        throw new OwnerError('Choose a valid report status, page, and date range.', 400);
    }
    $reservationStatuses = ['Held', 'Pending', 'Approved', 'Confirmed', 'Checked In', 'Completed', 'No-Show', 'Cancelled', 'Expired', 'Rejected'];
    $date = $dateInput === '' ? null : ownerManilaDate($dateInput, 'Y-m-d');
    if ((isset($_GET['facility']) && $selected === null) || ($courtInput !== '' && $selectedCourt === null)
        || $schedulePage === null || $reservationPage === null
        || (!is_string($reservationStatus) || ($reservationStatus !== '' && !in_array($reservationStatus, $reservationStatuses, true)))) {
        throw new OwnerError('Select a valid facility and page.', 400);
    }

    $facilities = array_column(ownerFacilities($db, $ownerId), null, 'facility_id');
    if ($selected !== null && !isset($facilities[$selected])) {
        throw new OwnerError('Facility not available.', 404);
    }
    $facility = $selected === null ? reset($facilities) : $facilities[$selected];
    $setupApplication = null;
    $courtBarangays = $view === 'courts' ? barangayOptions($db) : [];
    if (!$facility) {
        $setupApplication = ownerFirstFacilityApplication($db, $ownerId);
        if ($view === 'dashboard') {
            $portfolio = ownerPortfolioMetrics($db, $ownerId);
        }
        if ($view === 'courts' && $mode === 'add' && $setupApplication === null) {
            throw new OwnerError('First facility setup requires an approved application and no previous assignment.', 404);
        }
        if ($view === 'courts' && $setupApplication !== null) {
            $depositBounds = ownerDepositBounds($db);
        }
        if ($view === 'courts' && $mode === 'edit') {
            throw new OwnerError('Court not available.', 404);
        }
    }
    if ($facility) {
        $facilityId = (int) $facility['facility_id'];
        $courts = array_column(ownerCourts($db, $ownerId, $facilityId), null, 'court_id');
        $courtPhotosByCourt = $view === 'courts' ? ownerCourtPhotosByCourt($db, array_keys($courts)) : [];
        if ($selectedCourt !== null && !isset($courts[$selectedCourt])) {
            throw new OwnerError('Court not available.', 404);
        }
        $activeCourtsCount = count(array_filter($courts, static fn (array $c): bool => $c['court_status'] === 'Active'));
        if ($view === 'settings') {
            $hasBookingRules = playerHasColumn(playerSchemaCapabilities($db), 'facilities', 'booking_rules');
            if ($hasBookingRules) {
                $facility['booking_rules'] = ownerRows($db, 'SELECT booking_rules FROM facilities WHERE facility_id = ?', [$facilityId])[0]['booking_rules'];
            }
            try {
                $paymentInstructions = $db->execute_query("SELECT i.instructions FROM facility_payment_instructions i
                    JOIN facility_owners a ON a.facility_id=i.facility_id
                    WHERE i.facility_id=? AND a.owner_id=? AND a.assignment_status='Active'",
                    [$facilityId, $ownerId])->fetch_assoc()['instructions'] ?? '';
            } catch (mysqli_sql_exception $error) {
                if ($error->getCode() !== 1146) throw $error;
                $paymentInstructions = null;
            }
        }
        $canManage = in_array($facility['listing_status'], ['Active', 'Pending Approval'], true);
        if ($view === 'courts') {
            $depositBounds = ownerDepositBounds($db);
            $courtType = $_GET['type'] ?? '';
            if ($reportPage === null || !in_array($reportStatus, ['', 'Active', 'Inactive', 'Maintenance'], true)
                || !in_array($courtType, ['', 'Public', 'Private'], true)) {
                throw new OwnerError('Choose a valid court status and facility classification.', 400);
            }
            $courtPage = ownerCourtPage($db, $ownerId, $facilityId, $search, $reportStatus, $courtType, $reportPage, 5);
        }
        if ($view === 'schedules') {
            $schedules = ownerSchedules($db, $ownerId, $facilityId, $schedulePage, $selectedCourt, $date, $search, 5);
            $calendarCourt = $selectedCourt ?? array_key_first($courts);
            $courtCalendars = [];
            if ($calendarCourt !== null) {
                $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
                foreach ($courts as $cId => $_court) {
                    $courtCalendars[(int) $cId] = ownerCalendarSettings($db, $ownerId, (int) $cId, $today);
                }
                $calendar = $courtCalendars[(int) $calendarCourt] ?? ownerCalendarSettings($db, $ownerId, (int) $calendarCourt, $today);
            }
        }
        if ($view === 'reservations' || $view === 'dashboard') {
            $reservations = ownerReservations($db, $ownerId, $facilityId, $reservationPage,
                $view === 'dashboard' || $reservationStatus === '' ? null : $reservationStatus,
                $view === 'reservations' ? $selectedCourt : null, $view === 'reservations' ? $date : null,
                $view === 'reservations' ? $search : '', 5, $focusedReservation);
            if ($focusedReservation !== null && !$reservations['rows']) {
                throw new OwnerError('Reservation not available.', 404);
            }
        }
        if ($view === 'dashboard') {
            $metrics = ownerDashboardMetrics($db, $ownerId, $facilityId);
            $portfolio = ownerPortfolioMetrics($db, $ownerId);
        }
        if (in_array($view, ['refunds_due', 'earnings'], true)) {
            $reportPageSize = $view === 'earnings' ? 5 : 20;
            [$reportTotals, $report] = ownerFinancialReport($db, $ownerId, $facilityId, $view === 'refunds_due',
                ['page' => $reportPage, 'search' => $search, 'status' => $reportStatus] + $reportDates, $reportPageSize);
        }
        if ($view === 'reviews') {
            $rating = ($_GET['rating'] ?? '') === '' ? null : ownerInteger($_GET['rating']);
            if ($reportPage === null || (($rating === null || $rating > 5) && ($_GET['rating'] ?? '') !== '')) {
                throw new OwnerError('Choose a rating from 1 to 5 and a valid page.', 400);
            }
            $reviews = ownerReviewRows($db, $ownerId, $facilityId, $reportPage, $search, $rating);
        }
        $params = ['view' => $view, 'facility' => $facilityId, 'court' => $selectedCourt,
            'date' => $date?->format('Y-m-d'), 'reservation_status' => $reservationStatus, 'search' => $search];
        if (in_array($view, ['refunds_due', 'earnings'], true)) {
            $params = ['view' => $view, 'facility' => $facilityId, 'search' => $search, 'status' => $reportStatus,
                'from' => $reportDates['from']?->format('Y-m-d'), 'to' => $reportDates['to']?->format('Y-m-d')];
        }
        $notice = $_SESSION['owner_notice'] ?? ($_SESSION['owner_schedule_notice'] ?? null);
        unset($_SESSION['owner_notice'], $_SESSION['owner_schedule_notice']);
        $nowUtc = gmdate('Y-m-d H:i:s');
    }
} catch (OwnerError $exception) {
    http_response_code($exception->getCode());
    $error = $exception->getMessage();
} catch (Throwable $exception) {
    http_response_code(503);
    $error = dashboardLoadError($exception, 'Owner', $view);
}

$firstName = dashboardFirstName($account['fullname'] ?? '');
$pageMeta = [
    'dashboard' => [$firstName !== '' ? 'Welcome, ' . $firstName : 'Owner Dashboard', 'Overview of bookings, active sessions, and court availability.'],
    'reservations' => ['Reservations', 'Verify deposit receipts, record attendance, and manage bookings.'],
    'courts' => ['Courts', 'Configure courts, hourly rates, deposit rules, and availability.'],
    'schedules' => ['Schedules', 'Manage weekly operating hours, special dates, and 1-hour slots.'],
    'refunds_due' => ['Refunds Due', 'Track outstanding manual refunds and record completed transfers.'],
    'earnings' => ['Recorded Payments', 'Summary of manually verified payments and completed refunds.'],
    'settings' => ['Settings', 'Account security, facility profile, publication, and payment instructions.'],
    'reviews' => ['Reviews', 'Verified Player feedback, replies, and moderation status.'],
];
[$pageTitle, $pageSub] = $pageMeta[$view] ?? ['Owner Dashboard', 'Facility operations'];
if ($view === 'courts' && $mode === 'add') {
    $pageTitle = 'Add Court';
    $pageSub = 'Create a new court with pricing, deposit percentage, and status.';
} elseif ($view === 'courts' && $mode === 'edit') {
    $pageTitle = 'Edit Court';
    $pageSub = 'Update court details, pricing, deposit rules, or status.';
} elseif ($view === 'schedules' && $mode === 'add') {
    $pageTitle = isset($courts[$calendarCourt]) ? 'Schedule for ' . $courts[$calendarCourt]['court_name'] : 'Configure Schedule';
    $pageSub = 'Set weekly operating hours, special dates, or full-day closures.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ownerEscape($pageTitle) ?> | PickleReserve</title>
    <link rel="icon" type="image/svg+xml" href="../assets/images/favicon.svg">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <?php if ($account !== null): ?>
        <link rel="stylesheet" href="../assets/css/dashboard-workspace.css?v=2">
    <?php endif; ?>
    <style>
        .amount-unknown {
            color: var(--pr-muted);
            font-style: italic;
            font-size: 12.5px;
        }
        .pr-receipt-links {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 4px;
        }
        .receipt-link {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 12px;
            font-weight: 600;
        }
        .res-reject-form {
            display: grid;
            gap: 10px;
        }
        .res-reject-form .pr-textarea {
            min-height: 76px;
            font-size: 13px;
        }
    </style>
</head>
<body class="pr-app<?= $account !== null ? ' pr-workspace' : '' ?>">
<?php dashboardLayoutStart(
    'owner',
    $view,
    $account !== null,
    $facility ? ['facility' => $facilityId] : [],
    $account['fullname'] ?? null,
    $notifications ?? null,
    null,
    'dashboard.php',
    $pageTitle,
    $pageSub
); ?>
    <div class="pr-wrap">
        <?php if ($error): ?>
            <div class="pr-notice pr-notice--error" role="alert">
                <?= pr_icon('alert-circle') ?>
                <div>
                    <?= ownerEscape($error) ?>
                    <?php if (http_response_code() === 401): ?>
                        <div style="margin-top:8px;"><a class="pr-btn pr-btn--primary pr-btn--sm" href="../login.php">Sign in</a></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <?php if ($view === 'settings' && $accountNotice !== null): ?>
                <div class="pr-notice pr-notice--success" role="status">
                    <?= pr_icon('check-circle') ?>
                    <span><?= ownerEscape($accountNotice) ?></span>
                </div>
            <?php endif; ?>

            <div id="schedule-feedback" class="pr-notice pr-notice--error" role="alert" hidden>
                <?= pr_icon('alert-circle') ?>
                <span data-feedback-text></span>
            </div>

            <?php if ($view === 'settings' && !$facility): ?>
                <?php ownerAccountSettingsGrid($profile, $_SESSION['csrf_token'], '20px'); ?>
            <?php endif; ?>

            <?php if (!$facility): ?>
                <?php if ($view === 'dashboard'): ?>
                    <section class="pr-card pr-workspace-focus">
                        <div class="pr-card-head">
                            <div style="display:flex;align-items:center;gap:10px;">
                                <h2 class="pr-card-title">Recent Reservations</h2>
                                <span class="pr-count-pill">0 Total</span>
                            </div>
                        </div>
                        <?php ownerEmptyState(
                            'calendar',
                            'No Reservations Yet',
                            $setupApplication !== null
                                ? 'Add your first court in the Courts section to start receiving bookings.'
                                : 'Your account has no active facility assignment yet. Ask an Admin to review your approved application.'
                        ); ?>
                    </section>
                    <section class="pr-metrics pr-workspace-metrics" aria-label="Facility overview metrics">
                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Total Reservations</span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $portfolio['total']) ?></p>
                                <p class="pr-metric-sub">Across assigned facilities</p>
                            </div>
                        </article>
                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Active Bookings</span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $portfolio['active']) ?></p>
                                <p class="pr-metric-sub">Active sessions not yet ended</p>
                            </div>
                        </article>
                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Unique Players</span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $portfolio['players']) ?></p>
                                <p class="pr-metric-sub">Distinct Players with bookings</p>
                            </div>
                        </article>
                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Available Courts</span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $portfolio['available']) ?> / <?= number_format((int) $portfolio['courts']) ?></p>
                                <p class="pr-metric-sub"><?= number_format((int) $portfolio['active_courts']) ?> active · Bookable next 30 days</p>
                            </div>
                        </article>
                    </section>

                <?php elseif ($view === 'courts' && $mode === 'add' && $setupApplication !== null): ?>
                    <div class="pr-back-bar">
                        <a class="pr-back-link" href="?view=courts">
                            <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                            <span>Back to Courts</span>
                        </a>
                    </div>
                    <section class="pr-card pr-form-card" aria-labelledby="first-court-heading">
                        <div class="pr-card-head">
                            <div>
                                <h2 id="first-court-heading" class="pr-card-title"><?= pr_icon('paddle') ?><span>First Court &amp; Facility Setup</span></h2>
                                <p class="pr-small" style="margin-top:2px;">Create your first pickleball court using your registered facility details.</p>
                            </div>
                        </div>
                        <div class="pr-card-body">
                            <?php ownerCourtForm(0, $depositBounds, null, null, '?view=courts', $setupApplication, $courtBarangays); ?>
                        </div>
                    </section>
                <?php elseif ($view === 'courts'): ?>
                    <section class="pr-card">
                        <div class="pr-card-head">
                            <div style="display:flex;align-items:center;gap:10px;">
                                <h2 class="pr-card-title">All Courts</h2>
                                <span class="pr-count-pill">0 Total</span>
                            </div>
                            <?php if ($setupApplication !== null): ?>
                                <button class="pr-btn pr-btn--primary pr-btn--sm" type="button" data-dialog-open="add-court-modal">
                                    <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                                    <span>Add Court</span>
                                </button>
                            <?php else: ?>
                                <button class="pr-btn pr-btn--primary pr-btn--sm" type="button" disabled>
                                    <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                                    <span>Add Court</span>
                                </button>
                            <?php endif; ?>
                        </div>
                        <?php ownerEmptyState(
                            'paddle',
                            'No Courts Added Yet',
                            $setupApplication !== null
                                ? 'Add your first court to configure schedules and publish your listing.'
                                : 'Your account has no active facility assignment yet. Ask an Admin to review your approved application.'
                        ); ?>
                    </section>
                    <?php if ($setupApplication !== null): ?>
                        <dialog id="add-court-modal" class="pr-dialog pr-dialog--court" aria-labelledby="add-court-modal-title">
                            <div class="pr-dialog-head">
                                <h2 id="add-court-modal-title">Add First Court</h2>
                                <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close Add Court modal">
                                    <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                </button>
                            </div>
                            <div class="pr-dialog-body">
                                <?php ownerCourtForm(0, $depositBounds, null, null, null, $setupApplication, $courtBarangays, true); ?>
                            </div>
                        </dialog>
                    <?php endif; ?>
                <?php elseif ($view === 'schedules'): ?>
                    <section class="pr-card">
                        <div class="pr-card-head">
                            <div style="display:flex;align-items:center;gap:10px;">
                                <h2 class="pr-card-title">Generated Time Slots</h2>
                                <span class="pr-count-pill">0 Total</span>
                            </div>
                            <button class="pr-btn pr-btn--primary pr-btn--sm" type="button" disabled>
                                <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                                <span>Add Schedule</span>
                            </button>
                        </div>
                        <?php ownerEmptyState(
                            'clock',
                            'No Eligible Court Yet',
                            'Add a court in the Courts section first to configure weekly operating hours and time slots.'
                        ); ?>
                    </section>
                <?php else: ?>
                    <section class="pr-card">
                        <?php ownerEmptyState(
                            'building',
                            'No Assigned Facility Yet',
                            $setupApplication !== null
                                ? 'Add your first court in the Courts section to create your unpublished facility listing.'
                                : 'Your Owner account does not have an active facility assignment yet. Ask an Admin to review your approved Owner application and assign your facility.',
                            $view !== 'settings' && $setupApplication === null ? [['label' => 'Open Account Settings', 'href' => '?view=settings', 'variant' => 'primary', 'icon' => 'settings']] : [],
                            'warn'
                        ); ?>
                    </section>
                <?php endif; ?>
            <?php else: ?>
                <?php if (count($facilities) > 1): ?>
                    <nav class="pr-facility-tabs" aria-label="Assigned facilities">
                        <?php foreach ($facilities as $item): ?>
                            <a class="pr-facility-tab" href="?<?= ownerEscape(http_build_query(['view' => $view, 'facility' => (int) $item['facility_id']])) ?>"<?= (int) $item['facility_id'] === $facilityId ? ' aria-current="page"' : '' ?>>
                                <?= pr_icon('building', 'pr-icon pr-icon--sm') ?>
                                <span><?= ownerEscape($item['facility_name']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>

                <div class="pr-facility-banner pr-workspace-facility">
                    <div class="pr-facility-banner-main">
                        <?= pr_icon('building') ?>
                        <strong class="pr-facility-banner-title"><?= ownerEscape($facility['facility_name']) ?></strong>
                    </div>
                    <div class="pr-facility-banner-meta">
                        <?= ownerEscape($facility['facility_type']) ?>
                        <span class="pr-badge <?= ownerBadgeClass((string) $facility['listing_status']) ?>"><?= ownerEscape($facility['listing_status']) ?></span>
                    </div>
                </div>

                <?php if ($view === 'dashboard'): ?>
                    <section class="pr-metrics pr-workspace-metrics" aria-label="Facility overview metrics">
                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Total Reservations</span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $portfolio['total']) ?></p>
                                <p class="pr-metric-sub">Across assigned facilities</p>
                            </div>
                        </article>

                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Active Bookings</span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $portfolio['active']) ?></p>
                                <p class="pr-metric-sub">Active sessions not yet ended</p>
                            </div>
                        </article>

                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Unique Players</span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $portfolio['players']) ?></p>
                                <p class="pr-metric-sub">Distinct Players with bookings</p>
                            </div>
                        </article>

                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Available Courts</span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $portfolio['available']) ?> / <?= number_format((int) $portfolio['courts']) ?></p>
                                <p class="pr-metric-sub"><?= number_format((int) $portfolio['active_courts']) ?> active · Bookable next 30 days</p>
                            </div>
                        </article>
                    </section>
                <?php endif; ?>

                <?php if ($facility['listing_status'] === 'Pending Approval' && $view !== 'settings'): ?>
                    <div class="pr-notice pr-notice--info" style="align-items:center;justify-content:space-between;flex-wrap:wrap;">
                        <span style="display:inline-flex;align-items:center;gap:10px;">
                            <?= pr_icon('info') ?>
                            <span><strong>Unpublished facility:</strong> Complete court setup and payment instructions, then publish in Settings so Players can book.</span>
                        </span>
                        <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?view=settings&amp;facility=<?= $facilityId ?>">Complete Setup</a>
                    </div>
                <?php elseif (in_array($facility['listing_status'], ['Suspended', 'Rejected'], true)): ?>
                    <div class="pr-notice pr-notice--warn">
                        <?= pr_icon('alert-circle') ?>
                        <span><strong>Listing <?= ownerEscape($facility['listing_status']) ?>:</strong> Schedule and profile edits are locked until an Admin reinstates this listing.</span>
                    </div>
                <?php endif; ?>

                <?php if ($notice !== null && $view !== 'settings'): ?>
                    <div class="pr-notice pr-notice--success" role="status" data-server-notice style="align-items:center;justify-content:space-between;">
                        <span style="display:inline-flex;align-items:center;gap:10px;">
                            <?= pr_icon('check-circle') ?>
                            <span><?= ownerEscape($notice) ?></span>
                        </span>
                        <button type="button" class="pr-inline-feedback-close" data-dismiss-notice aria-label="Dismiss notification">
                            <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                        </button>
                    </div>
                <?php endif; ?>

                <?php if ($view === 'dashboard'): ?>
                    <?php if ((int) $metrics['receipts_due'] > 0 || (int) $metrics['results_due'] > 0): ?>
                        <div class="pr-notice pr-notice--warn" style="align-items:center;justify-content:space-between;flex-wrap:wrap;">
                            <span style="display:inline-flex;align-items:center;gap:10px;">
                                <?= pr_icon('alert-circle') ?>
                                <span><strong>Attention needed:</strong> <?= (int) $metrics['receipts_due'] ?> deposit receipt<?= (int) $metrics['receipts_due'] === 1 ? '' : 's' ?> awaiting verification and <?= (int) $metrics['results_due'] ?> attendance result<?= (int) $metrics['results_due'] === 1 ? '' : 's' ?> due.</span>
                            </span>
                            <a class="pr-btn pr-btn--primary pr-btn--sm" href="?view=reservations&amp;facility=<?= $facilityId ?>">Review Reservations</a>
                        </div>
                    <?php endif; ?>

                    <section class="pr-card pr-workspace-focus">
                        <div class="pr-card-head">
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <h2 class="pr-card-title">Recent Reservations</h2>
                                <span class="pr-count-pill"><?= number_format((int) $reservations['total']) ?> Total</span>
                            </div>
                            <a class="pr-btn pr-btn--primary pr-btn--sm" href="?view=reservations&amp;facility=<?= $facilityId ?>">
                                <span>View All Reservations</span>
                                <?= pr_icon('arrow-right', 'pr-icon pr-icon--sm') ?>
                            </a>
                        </div>
                        <?php $recentRows = $reservations['rows'] ?? []; ?>
                        <?php if (!$recentRows): ?>
                            <?php
                            $emptyActions = [];
                            if (count($courts) === 0) {
                                $emptyActions[] = ['label' => 'Add Your First Court', 'href' => '?view=courts&facility=' . $facilityId . '&mode=add', 'variant' => 'primary', 'icon' => 'plus'];
                            } elseif ($facility['listing_status'] === 'Pending Approval') {
                                $emptyActions[] = ['label' => 'Complete Facility Setup', 'href' => '?view=settings&facility=' . $facilityId, 'variant' => 'primary', 'icon' => 'settings'];
                            }
                            ownerEmptyState(
                                'calendar',
                                'No Reservations Yet',
                                'Reservations will appear here once Players book your courts.',
                                $emptyActions
                            );
                            ?>
                        <?php else: ?>
                            <div class="pr-table-wrap">
                                <table class="pr-table pr-workspace-reservations" role="table">
                                    <thead role="rowgroup">
                                        <tr role="row">
                                            <th scope="col" role="columnheader">Player</th>
                                            <th scope="col" role="columnheader">Court</th>
                                            <th scope="col" role="columnheader">Date &amp; Time</th>
                                            <th scope="col" role="columnheader">Status</th>
                                            <th scope="col" role="columnheader" style="text-align:right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody role="rowgroup">
                                        <?php foreach ($recentRows as $booking): ?>
                                            <tr role="row">
                                                <td role="cell">
                                                    <div class="pr-cell-entity">
                                                        <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                                                        <div>
                                                            <strong><?= ownerEscape($booking['player_name']) ?></strong>
                                                            <span class="pr-ref-mono"><?= ownerEscape($booking['booking_reference']) ?></span>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td role="cell" data-label="Court"><strong><?= ownerEscape($booking['court_name']) ?></strong></td>
                                                <td role="cell" class="pr-mono" data-label="Date &amp; Time">
                                                    <strong><?= ownerEscape(ownerManilaDateLabel($booking['start_time'])) ?></strong>
                                                    <span class="pr-cell-sub"><?= ownerEscape(ownerManilaTimeRange($booking['start_time'], $booking['end_time'])) ?></span>
                                                </td>
                                                <td role="cell" data-label="Status"><span class="pr-badge <?= ownerBadgeClass((string) $booking['reservation_status']) ?> pr-badge--dot"><?= ownerEscape($booking['reservation_status']) ?></span></td>
                                                <td role="cell" style="text-align:right;">
                                                    <a class="pr-workspace-row-link" href="?view=reservations&amp;facility=<?= $facilityId ?>&amp;reservation=<?= (int) $booking['reservation_id'] ?>" aria-label="View reservation <?= ownerEscape($booking['booking_reference']) ?>">
                                                        View reservation
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php ownerPagination(
                                $reservations,
                                ['view' => 'dashboard', 'facility' => $facilityId],
                                'reservation_page',
                                'Recent reservation pages',
                                'reservations',
                                5
                            ); ?>
                        <?php endif; ?>
                    </section>

                <?php elseif ($view === 'courts' && $mode === 'add'): ?>
                    <div class="pr-back-bar">
                        <a class="pr-back-link" href="?view=courts&amp;facility=<?= $facilityId ?>">
                            <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                            <span>Back to Courts</span>
                        </a>
                    </div>
                    <section class="pr-card pr-form-card" aria-labelledby="add-court-heading">
                        <div class="pr-card-head">
                            <div>
                                <h2 id="add-court-heading" class="pr-card-title"><?= pr_icon('paddle') ?><span>New Court Setup</span></h2>
                                <p class="pr-small" style="margin-top:2px;">Add a court to configure weekly schedules and accept Player reservations.</p>
                            </div>
                        </div>
                        <div class="pr-card-body">
                            <?php ownerCourtForm($facilityId, $depositBounds, null, $facility, '?view=courts&facility=' . $facilityId, null, $courtBarangays); ?>
                        </div>
                    </section>

                <?php elseif ($view === 'courts' && $mode === 'edit'): ?>
                    <div class="pr-back-bar">
                        <a class="pr-back-link" href="?view=courts&amp;facility=<?= $facilityId ?>">
                            <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                            <span>Back to Courts</span>
                        </a>
                        <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?view=schedules&amp;facility=<?= $facilityId ?>&amp;court=<?= (int) $selectedCourt ?>">
                            <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                            <span>Manage Court Schedule</span>
                        </a>
                    </div>
                    <section class="pr-card pr-form-card" aria-labelledby="edit-court-heading">
                        <div class="pr-card-head">
                            <div>
                                <h2 id="edit-court-heading" class="pr-card-title"><?= pr_icon('paddle') ?><span><?= ownerEscape($courts[$selectedCourt]['court_name']) ?></span></h2>
                                <p class="pr-small" style="margin-top:2px;">Changes to hourly rate or deposit apply to new bookings only.</p>
                            </div>
                            <span class="pr-badge <?= ownerBadgeClass((string) $courts[$selectedCourt]['court_status']) ?> pr-badge--dot">
                                <?= ownerEscape($courts[$selectedCourt]['court_status']) ?>
                            </span>
                        </div>
                        <div class="pr-card-body">
                            <?php ownerCourtForm($facilityId, $depositBounds, $courts[$selectedCourt], $facility, '?view=courts&facility=' . $facilityId, null, $courtBarangays, false, $courtPhotosByCourt[$selectedCourt] ?? []); ?>
                        </div>
                    </section>

                <?php elseif ($view === 'courts'): ?>
                    <?php $hasCourtFilters = $search !== '' || $reportStatus !== '' || $courtType !== ''; ?>
                    <form method="get" class="pr-filter-bar pr-filter-bar--compact">
                        <input type="hidden" name="view" value="courts">
                        <input type="hidden" name="facility" value="<?= $facilityId ?>">
                        <label class="pr-field pr-field--grow">
                            <span class="pr-sr-only">Search Courts</span>
                            <span class="pr-input-icon-wrap">
                                <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                                <input name="search" class="pr-input" maxlength="100" placeholder="Search court name…" value="<?= ownerEscape($search) ?>">
                            </span>
                        </label>
                        <label class="pr-field">
                            <span class="pr-sr-only">Court Status</span>
                            <select class="pr-select" name="status" aria-label="Filter by court status">
                                <option value="">All Statuses</option>
                                <?php foreach (['Active', 'Inactive', 'Maintenance'] as $choice): ?>
                                    <option value="<?= $choice ?>"<?= $choice === $reportStatus ? ' selected' : '' ?>><?= $choice ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="pr-field">
                            <span class="pr-sr-only">Facility Classification</span>
                            <select class="pr-select" name="type" aria-label="Filter by classification">
                                <option value="">All Classifications</option>
                                <?php foreach (['Public', 'Private'] as $choice): ?>
                                    <option value="<?= $choice ?>"<?= $choice === $courtType ? ' selected' : '' ?>><?= $choice ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button type="submit" class="pr-btn pr-btn--primary">
                            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                            <span>Search</span>
                        </button>
                        <?php if ($hasCourtFilters): ?>
                            <a class="pr-btn pr-btn--ghost" href="?view=courts&amp;facility=<?= $facilityId ?>">Reset</a>
                        <?php endif; ?>
                    </form>

                    <section class="pr-card">
                        <div class="pr-card-head">
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <h2 class="pr-card-title">All Courts</h2>
                                <span class="pr-count-pill"><?= number_format((int) $courtPage['total']) ?> Total</span>
                            </div>
                            <button class="pr-btn pr-btn--primary pr-btn--sm" type="button" data-dialog-open="add-court-modal">
                                <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                                <span>Add Court</span>
                            </button>
                        </div>

                        <?php if (!$courtPage['rows']): ?>
                            <?php if ($hasCourtFilters): ?>
                                <?php ownerEmptyState(
                                    'search',
                                    'No Matching Courts',
                                    'No courts match your current search or filter criteria.',
                                    [['label' => 'Reset Filters', 'href' => '?view=courts&facility=' . $facilityId, 'variant' => 'secondary', 'icon' => 'rotate-ccw']]
                                ); ?>
                            <?php else: ?>
                                <?php ownerEmptyState(
                                    'paddle',
                                    'No Courts Added Yet',
                                    'Add your first pickleball court with hourly pricing and deposit rules to begin configuring schedules.',
                                    [['label' => 'Add Your First Court', 'href' => '?view=courts&facility=' . $facilityId . '&mode=add', 'variant' => 'primary', 'icon' => 'plus']]
                                ); ?>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php $courtDialogs = []; ?>
                            <div class="pr-table-wrap">
                                <table class="pr-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Court</th>
                                            <th scope="col">Pricing &amp; Deposit</th>
                                            <th scope="col">Location &amp; Type</th>
                                            <th scope="col">Status</th>
                                            <th scope="col" style="text-align:right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($courtPage['rows'] as $court): ?>
                                            <?php
                                            $cId = (int) $court['court_id'];
                                            $cDialogId = 'court-dialog-' . $cId;
                                            $courtDialogs[] = [$cDialogId, $court];
                                            ?>
                                            <tr>
                                                <td>
                                                    <div class="pr-cell-entity">
                                                        <?php if (!empty($court['photo_path'])): ?>
                                                            <img class="pr-cell-thumb" src="../<?= ownerEscape((string) $court['photo_path']) ?>" alt="<?= ownerEscape($court['court_name']) ?>">
                                                        <?php else: ?>
                                                            <span class="pr-cell-icon"><?= pr_icon('paddle', 'pr-icon pr-icon--sm') ?></span>
                                                        <?php endif; ?>
                                                        <div>
                                                            <strong><?= ownerEscape($court['court_name']) ?></strong>
                                                            <span class="pr-cell-sub">1-hour fixed slots</span>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="pr-mono">
                                                    <strong>₱<?= ownerEscape(number_format((float) $court['hourly_rate'], 2)) ?></strong> / hr
                                                    <span class="pr-cell-sub"><?= $court['deposit_percent'] !== null ? (int) $court['deposit_percent'] . '% deposit' : 'Platform default deposit' ?></span>
                                                </td>
                                                <td>
                                                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                                        <span class="pr-tag"><?= ownerEscape($facility['facility_type']) ?></span>
                                                        <span class="pr-small"><?= ownerEscape(!empty($court['barangay_name']) && !empty($court['address'])
                                                            ? $court['barangay_name'] . ' · ' . $court['address'] : 'Add court location') ?></span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div style="display:inline-flex;align-items:center;gap:10px;">
                                                        <?php if ($canManage): ?>
                                                            <form method="post" action="actions.php" style="display:inline-flex;align-items:center;" data-owner-action data-status-toggle-form>
                                                                <?php ownerActionFields('set_court_status', 'court_id', $cId); ?>
                                                                <input type="hidden" name="court_status" value="<?= $court['court_status'] === 'Active' ? 'Inactive' : 'Active' ?>">
                                                                <label class="pr-switch" title="<?= $court['court_status'] === 'Active' ? 'Set Inactive' : 'Set Active' ?>">
                                                                    <input type="checkbox" <?= $court['court_status'] === 'Active' ? 'checked' : '' ?> data-court-quick-toggle aria-label="Toggle <?= ownerEscape($court['court_name']) ?> availability">
                                                                </label>
                                                            </form>
                                                        <?php endif; ?>
                                                        <span class="pr-badge <?= ownerBadgeClass((string) $court['court_status']) ?> pr-badge--dot">
                                                            <?= ownerEscape($court['court_status']) ?>
                                                        </span>
                                                    </div>
                                                </td>
                                                <td style="text-align:right;">
                                                    <div class="pr-action-group">
                                                        <a class="pr-action-icon" href="?view=schedules&amp;facility=<?= $facilityId ?>&amp;court=<?= $cId ?>" title="Manage Schedule" aria-label="Manage schedule for <?= ownerEscape($court['court_name']) ?>">
                                                            <?= pr_icon('clock') ?>
                                                        </a>
                                                        <button type="button" class="pr-action-icon pr-action-icon--view" data-dialog-open="<?= ownerEscape($cDialogId) ?>" title="View Court Details" aria-label="View details for <?= ownerEscape($court['court_name']) ?>">
                                                            <?= pr_icon('eye') ?>
                                                        </button>
                                                        <button type="button" class="pr-action-icon pr-action-icon--edit" data-dialog-open="edit-court-modal-<?= $cId ?>" title="Edit Court" aria-label="Edit <?= ownerEscape($court['court_name']) ?>">
                                                            <?= pr_icon('edit') ?>
                                                        </button>
                                                        <?php if ($canManage): ?>
                                                            <button type="button" class="pr-action-icon pr-action-icon--danger" data-dialog-open="delete-court-modal-<?= $cId ?>" title="Delete Court" aria-label="Delete <?= ownerEscape($court['court_name']) ?>">
                                                                <?= pr_icon('trash') ?>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php ownerPagination(
                                $courtPage,
                                ['view' => 'courts', 'facility' => $facilityId, 'search' => $search, 'status' => $reportStatus, 'type' => $courtType],
                                'page',
                                'Court pages',
                                'courts',
                                5
                            ); ?>

                            <?php foreach ($courtDialogs as [$cDialogId, $court]): ?>
                                <?php $cId = (int) $court['court_id']; ?>
                                <dialog id="<?= ownerEscape($cDialogId) ?>" class="pr-dialog" aria-labelledby="<?= ownerEscape($cDialogId) ?>-title">
                                    <div class="pr-dialog-head">
                                        <div>
                                            <h3 id="<?= ownerEscape($cDialogId) ?>-title"><?= ownerEscape($court['court_name']) ?></h3>
                                            <p class="pr-small" style="margin-top:2px;"><?= ownerEscape($facility['facility_name']) ?> · <?= ownerEscape($facility['facility_type']) ?> Facility</p>
                                        </div>
                                        <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog">
                                            <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                        </button>
                                    </div>
                                    <div class="pr-dialog-body">
                                        <?php
                                        $dialogPhotos = $courtPhotosByCourt[$cId] ?? [];
                                        if (!$dialogPhotos && !empty($court['photo_path'])) {
                                            $dialogPhotos = [['photo_path' => (string) $court['photo_path']]];
                                        }
                                        ?>
                                        <?php if ($dialogPhotos): ?>
                                            <div class="pr-carousel pr-carousel--modal" data-carousel>
                                                <div class="pr-carousel-viewport">
                                                    <div class="pr-carousel-track" data-carousel-track>
                                                        <?php foreach ($dialogPhotos as $pIdx => $pRow): ?>
                                                            <figure class="pr-carousel-slide">
                                                                <img src="../<?= ownerEscape((string) $pRow['photo_path']) ?>" alt="<?= ownerEscape($court['court_name'] . ' photo ' . ($pIdx + 1)) ?>">
                                                            </figure>
                                                        <?php endforeach; ?>
                                                    </div>
                                                    <?php if (count($dialogPhotos) > 1): ?>
                                                        <button type="button" class="pr-carousel-btn pr-carousel-btn--prev" data-carousel-prev aria-label="Previous photo">
                                                            <?= pr_icon('chevron-left', 'pr-icon pr-icon--sm') ?>
                                                        </button>
                                                        <button type="button" class="pr-carousel-btn pr-carousel-btn--next" data-carousel-next aria-label="Next photo">
                                                            <?= pr_icon('chevron-right', 'pr-icon pr-icon--sm') ?>
                                                        </button>
                                                        <span class="pr-carousel-counter" data-carousel-counter>1 / <?= count($dialogPhotos) ?></span>
                                                        <div class="pr-carousel-dots" role="tablist" aria-label="Court photos">
                                                            <?php foreach ($dialogPhotos as $pIdx => $_): ?>
                                                                <button type="button" class="pr-carousel-dot" data-carousel-dot="<?= $pIdx ?>" aria-selected="<?= $pIdx === 0 ? 'true' : 'false' ?>" aria-label="Show photo <?= $pIdx + 1 ?>"></button>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        <div class="pr-modal-grid">
                                            <div class="pr-modal-box">
                                                <span class="pr-modal-box-title">Court Info</span>
                                                <div class="pr-kv"><span>Status</span><span class="pr-badge <?= ownerBadgeClass((string) $court['court_status']) ?> pr-badge--dot"><?= ownerEscape($court['court_status']) ?></span></div>
                                                <div class="pr-kv"><span>Duration</span><strong>1 Hour (Fixed)</strong></div>
                                                <div class="pr-kv"><span>Court Location</span><strong><?= ownerEscape(!empty($court['barangay_name']) && !empty($court['address'])
                                                    ? $court['barangay_name'] . ' · ' . $court['address'] : 'Add court location') ?></strong></div>
                                            </div>
                                            <div class="pr-modal-box">
                                                <span class="pr-modal-box-title">Pricing</span>
                                                <div class="pr-kv"><span>Hourly Rate</span><strong class="pr-mono">₱<?= ownerEscape(number_format((float) $court['hourly_rate'], 2)) ?></strong></div>
                                                <div class="pr-kv"><span>Deposit</span><strong class="pr-mono"><?= $court['deposit_percent'] !== null ? (int) $court['deposit_percent'] . '%' : 'Platform default' ?></strong></div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="pr-dialog-foot">
                                        <button type="button" class="pr-btn pr-btn--secondary pr-btn--sm" data-dialog-close>Close</button>
                                        <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?view=schedules&amp;facility=<?= $facilityId ?>&amp;court=<?= $cId ?>">
                                            <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                                            <span>Schedule</span>
                                        </a>
                                        <button type="button" class="pr-btn pr-btn--primary pr-btn--sm" data-dialog-close data-dialog-open="edit-court-modal-<?= $cId ?>">
                                            <?= pr_icon('edit', 'pr-icon pr-icon--sm') ?>
                                            <span>Edit Court</span>
                                        </button>
                                    </div>
                                </dialog>

                                <dialog id="edit-court-modal-<?= $cId ?>" class="pr-dialog pr-dialog--court" aria-labelledby="edit-court-modal-<?= $cId ?>-title">
                                    <div class="pr-dialog-head">
                                        <div>
                                            <h2 id="edit-court-modal-<?= $cId ?>-title">Edit <?= ownerEscape($court['court_name']) ?></h2>
                                            <p class="pr-small" style="margin-top:2px;">Changes to hourly rate or deposit apply to new bookings only.</p>
                                        </div>
                                        <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close Edit Court modal">
                                            <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                        </button>
                                    </div>
                                    <div class="pr-dialog-body">
                                        <?php ownerCourtForm($facilityId, $depositBounds, $court, $facility, null, null, $courtBarangays, true, $courtPhotosByCourt[$cId] ?? []); ?>
                                    </div>
                                </dialog>

                                <?php if ($canManage): ?>
                                    <dialog id="delete-court-modal-<?= $cId ?>" class="pr-dialog" aria-labelledby="delete-court-title-<?= $cId ?>" aria-describedby="delete-court-description-<?= $cId ?>">
                                        <div class="pr-dialog-head">
                                            <h2 id="delete-court-title-<?= $cId ?>">Delete Court</h2>
                                            <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog"><?= pr_icon('x') ?></button>
                                        </div>
                                        <form method="post" action="actions.php" data-owner-action>
                                            <?php ownerActionFields('delete_court', 'court_id', $cId); ?>
                                            <div class="pr-dialog-body">
                                                <?php ownerFormFeedback(); ?>
                                                <p id="delete-court-description-<?= $cId ?>">Permanently delete <strong><?= ownerEscape($court['court_name']) ?></strong>, including its schedule and photos? Courts with reservation records can be set to Inactive instead.</p>
                                            </div>
                                            <div class="pr-dialog-foot">
                                                <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close autofocus>Cancel</button>
                                                <button type="submit" class="pr-btn pr-btn--danger-solid">Delete Court</button>
                                            </div>
                                        </form>
                                    </dialog>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </section>

                    <dialog id="add-court-modal" class="pr-dialog pr-dialog--court" aria-labelledby="add-court-modal-title">
                        <div class="pr-dialog-head">
                            <h2 id="add-court-modal-title">Add Court</h2>
                            <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close Add Court modal">
                                <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                            </button>
                        </div>
                        <div class="pr-dialog-body">
                            <?php ownerCourtForm($facilityId, $depositBounds, null, $facility, null, null, $courtBarangays, true); ?>
                        </div>
                    </dialog>

                <?php elseif ($view === 'schedules' && $mode === 'add'): ?>
                    <div class="pr-back-bar" style="display:flex;gap:16px;flex-wrap:wrap;">
                        <a class="pr-back-link" href="?view=courts&amp;facility=<?= $facilityId ?>">
                            <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                            <span>Back to Courts</span>
                        </a>
                        <a class="pr-back-link" href="?<?= ownerEscape(http_build_query(array_filter(['view' => 'schedules', 'facility' => $facilityId, 'court' => $selectedCourt]))) ?>">
                            <span>Back to Schedules</span>
                        </a>
                    </div>
                    <?php if ($calendarCourt === null): ?>
                        <section class="pr-card">
                            <?php ownerEmptyState(
                                'paddle',
                                'Add a Court First',
                                'Create at least one court for this facility before configuring schedules or operating hours.',
                                [['label' => 'Add Your First Court', 'href' => '?view=courts&facility=' . $facilityId . '&mode=add', 'variant' => 'primary', 'icon' => 'plus']]
                            ); ?>
                        </section>
                    <?php else: ?>
                        <?php ownerScheduleAddForms(
                            $facilityId,
                            $courts,
                            (int) $calendarCourt,
                            $calendar,
                            '?' . http_build_query(array_filter(['view' => 'schedules', 'facility' => $facilityId, 'court' => $selectedCourt])),
                            $canManage,
                            $date?->format('Y-m-d')
                        ); ?>
                    <?php endif; ?>

                <?php elseif ($view === 'schedules'): ?>
                    <?php $hasScheduleFilters = $selectedCourt !== null || $date !== null || $search !== ''; ?>

                    <?php if ($calendarCourt !== null): ?>
                        <?php ownerWeekSummaryStrip(
                            $calendar,
                            $courts[$calendarCourt]['court_name']
                        ); ?>
                    <?php endif; ?>

                    <form method="get" class="pr-filter-bar pr-filter-bar--compact"<?= count($courts) > 1 ? ' style="margin-bottom:12px;"' : '' ?>>
                        <input type="hidden" name="view" value="schedules">
                        <input type="hidden" name="facility" value="<?= $facilityId ?>">
                        <?php if (count($courts) > 1 && $selectedCourt !== null): ?>
                            <input type="hidden" name="court" value="<?= (int) $selectedCourt ?>">
                        <?php endif; ?>
                        <label class="pr-field pr-field--grow">
                            <span class="pr-sr-only">Search by Court</span>
                            <span class="pr-input-icon-wrap">
                                <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                                <input class="pr-input" name="search" maxlength="100" placeholder="Search court name…" value="<?= ownerEscape($search) ?>">
                            </span>
                        </label>
                        <?php if (count($courts) <= 1): ?>
                            <label class="pr-field">
                                <span class="pr-sr-only">Court</span>
                                <select class="pr-select" name="court" aria-label="Filter by court">
                                    <option value="">All Courts</option>
                                    <?php foreach ($courts as $courtId => $court): ?>
                                        <option value="<?= (int) $courtId ?>"<?= $selectedCourt === (int) $courtId ? ' selected' : '' ?>><?= ownerEscape($court['court_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endif; ?>
                        <label class="pr-field">
                            <span class="pr-sr-only">Date</span>
                            <input class="pr-input" type="date" name="date" aria-label="Filter by date" value="<?= ownerEscape($date?->format('Y-m-d') ?? '') ?>">
                        </label>
                        <button class="pr-btn pr-btn--primary" type="submit">
                            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                            <span>Search</span>
                        </button>
                        <?php if ($hasScheduleFilters): ?>
                            <a class="pr-btn pr-btn--ghost" href="?view=schedules&amp;facility=<?= $facilityId ?>">Reset</a>
                        <?php endif; ?>
                    </form>

                    <?php if (count($courts) > 1): ?>
                        <nav class="pr-pill-strip" aria-label="Filter schedules by court">
                            <a class="pr-pill-tab<?= $selectedCourt === null ? ' is-active' : '' ?>" href="?view=schedules&amp;facility=<?= $facilityId ?>">All Courts</a>
                            <?php foreach ($courts as $cId => $courtItem): ?>
                                <a class="pr-pill-tab<?= $selectedCourt === (int) $cId ? ' is-active' : '' ?>" href="?view=schedules&amp;facility=<?= $facilityId ?>&amp;court=<?= (int) $cId ?>">
                                    <?= ownerEscape($courtItem['court_name']) ?>
                                </a>
                            <?php endforeach; ?>
                        </nav>
                    <?php endif; ?>

                    <section class="pr-card">
                        <div class="pr-card-head">
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <h2 class="pr-card-title">Generated Time Slots</h2>
                                <span class="pr-count-pill"><?= number_format((int) $schedules['total']) ?> Total</span>
                            </div>
                            <?php if (count($courts) > 0): ?>
                                <button class="pr-btn pr-btn--primary pr-btn--sm" type="button" data-open-schedule-modal data-dialog-open="add-schedule-modal" data-schedule-tab="panel-weekly" data-schedule-court="<?= (int) $calendarCourt ?>">
                                    <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                                    <span>Add Schedule</span>
                                </button>
                            <?php else: ?>
                                <button class="pr-btn pr-btn--primary pr-btn--sm" type="button" disabled>
                                    <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                                    <span>Add Schedule</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <?php if (!$schedules['rows']): ?>
                            <?php if (count($courts) === 0): ?>
                                <?php ownerEmptyState(
                                    'paddle',
                                    'Add a Court First',
                                    'Add a court in the Courts section first to configure weekly operating hours or date schedules.'
                                ); ?>
                            <?php elseif ($hasScheduleFilters): ?>
                                <?php ownerEmptyState(
                                    'search',
                                    'No Matching Schedules',
                                    'No one-hour schedule slots match your current search, court, or date filters.',
                                    [['label' => 'Reset Filters', 'href' => '?view=schedules&facility=' . $facilityId, 'variant' => 'secondary', 'icon' => 'rotate-ccw']]
                                ); ?>
                            <?php else: ?>
                                <?php ownerEmptyState(
                                    'clock',
                                    'No Schedules Configured Yet',
                                    'Configure weekly operating hours or add a date schedule to generate rolling 30-day one-hour slots.',
                                    [['label' => 'Configure Weekly Hours', 'href' => '?view=schedules&facility=' . $facilityId . '&mode=add', 'variant' => 'primary', 'icon' => 'plus']]
                                ); ?>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php $blockDialogs = []; $slotDetailDialogs = []; ?>
                            <div class="pr-table-wrap">
                                <table class="pr-table pr-table--compact">
                                    <thead>
                                        <tr>
                                            <th scope="col">Court</th>
                                            <th scope="col">Date</th>
                                            <th scope="col">Time Slot</th>
                                            <th scope="col">Status</th>
                                            <th scope="col" style="text-align:right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($schedules['rows'] as $slot): ?>
                                            <?php
                                            $slotId = (int) $slot['schedule_id'];
                                            $slotCourtId = (int) ($slot['court_id'] ?? $calendarCourt ?? 0);
                                            $slotManilaDate = (new DateTimeImmutable($slot['start_time'], new DateTimeZone('UTC')))
                                                ->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d');
                                            $slotLabel = $slot['held'] ? 'Reserved' : ($slot['calendar_closed'] ? 'Closed by calendar' : $slot['schedule_status']);
                                            $canToggleSlot = $canManage && !$slot['calendar_closed'] && !$slot['has_reservations'] && $slot['start_time'] > $nowUtc
                                                && ($slot['schedule_status'] === 'Available' || $slot['court_status'] === 'Active');
                                            if ($canToggleSlot && $slot['schedule_status'] === 'Available') {
                                                $blockDialogs[] = $slot;
                                            }
                                            $slotDetailDialogs[] = [$slot, $slotLabel, $slotCourtId, $slotManilaDate];
                                            ?>
                                            <tr>
                                                <td>
                                                    <div class="pr-cell-entity">
                                                        <span class="pr-cell-icon"><?= pr_icon('paddle', 'pr-icon pr-icon--sm') ?></span>
                                                        <strong><?= ownerEscape($slot['court_name']) ?></strong>
                                                    </div>
                                                </td>
                                                <td class="pr-mono">
                                                    <strong><?= ownerEscape(ownerManilaDateLabel($slot['start_time'])) ?></strong>
                                                    <span class="pr-cell-sub"><?= ownerEscape(ownerManilaWeekday($slot['start_time'])) ?></span>
                                                </td>
                                                <td class="pr-mono">
                                                    <strong><?= ownerEscape(ownerManilaTimeRange($slot['start_time'], $slot['end_time'])) ?></strong>
                                                    <span class="pr-cell-sub">1 Hour</span>
                                                </td>
                                                <td>
                                                    <span class="pr-badge <?= ownerBadgeClass((string) $slotLabel) ?> pr-badge--dot"><?= ownerEscape($slotLabel) ?></span>
                                                    <?php if ($slot['held']): ?>
                                                        <span class="pr-cell-sub">Protected by booking</span>
                                                    <?php elseif ($slot['schedule_status'] === 'Blocked'): ?>
                                                        <span class="pr-cell-sub"><?= ownerEscape($slot['block_reason'] ?? 'Blocked') ?></span>
                                                    <?php elseif ($slot['court_status'] !== 'Active'): ?>
                                                        <span class="pr-cell-sub">Court <?= ownerEscape($slot['court_status']) ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="text-align:right;">
                                                    <div class="pr-action-group">
                                                        <button type="button" class="pr-action-icon pr-action-icon--view" data-dialog-open="slot-detail-<?= $slotId ?>" title="View Slot Details" aria-label="View slot details for <?= ownerEscape($slot['court_name']) ?> on <?= ownerEscape(ownerManilaDateLabel($slot['start_time'])) ?>">
                                                            <?= pr_icon('eye') ?>
                                                        </button>
                                                        <?php if ($canManage && $slotCourtId > 0): ?>
                                                            <button type="button" class="pr-action-icon pr-action-icon--edit" data-open-schedule-modal data-dialog-open="add-schedule-modal" data-schedule-tab="panel-override" data-schedule-court="<?= $slotCourtId ?>" data-schedule-date="<?= ownerEscape($slotManilaDate) ?>" title="Edit Operating Hours for This Date" aria-label="Edit date hours for <?= ownerEscape($slot['court_name']) ?> on <?= ownerEscape($slotManilaDate) ?>">
                                                                <?= pr_icon('edit') ?>
                                                            </button>
                                                        <?php endif; ?>
                                                        <?php if ($canToggleSlot): ?>
                                                            <?php if ($slot['schedule_status'] === 'Available'): ?>
                                                                <button type="button" class="pr-btn pr-btn--danger pr-btn--sm" data-dialog-open="block-slot-<?= $slotId ?>">
                                                                    <?= pr_icon('lock', 'pr-icon pr-icon--sm') ?>
                                                                    <span>Block</span>
                                                                </button>
                                                            <?php else: ?>
                                                                <form method="post" action="actions.php" style="display:inline-flex;" data-schedule-action>
                                                                    <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                                                                    <input type="hidden" name="schedule_id" value="<?= $slotId ?>">
                                                                    <input type="hidden" name="action" value="reopen_schedule">
                                                                    <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit">
                                                                        <?= pr_icon('unlock', 'pr-icon pr-icon--sm') ?>
                                                                        <span>Reopen</span>
                                                                    </button>
                                                                </form>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php ownerPagination($schedules, $params, 'schedule_page', 'Schedule pages', 'slots', 5); ?>

                            <?php foreach ($slotDetailDialogs as [$slot, $slotLabel, $slotCourtId, $slotManilaDate]): ?>
                                <?php $slotId = (int) $slot['schedule_id']; ?>
                                <dialog id="slot-detail-<?= $slotId ?>" class="pr-dialog" aria-labelledby="slot-detail-<?= $slotId ?>-title">
                                    <div class="pr-dialog-head">
                                        <div>
                                            <h3 id="slot-detail-<?= $slotId ?>-title">Schedule Slot Details</h3>
                                            <p class="pr-small" style="margin-top:2px;"><?= ownerEscape($slot['court_name']) ?></p>
                                        </div>
                                        <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog">
                                            <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                        </button>
                                    </div>
                                    <div class="pr-dialog-body">
                                        <div class="pr-modal-box">
                                            <div class="pr-kv"><span>Court</span><strong><?= ownerEscape($slot['court_name']) ?></strong></div>
                                            <div class="pr-kv"><span>Date</span><strong class="pr-mono"><?= ownerEscape(ownerManilaDateLabel($slot['start_time'])) ?> (<?= ownerEscape(ownerManilaWeekday($slot['start_time'])) ?>)</strong></div>
                                            <div class="pr-kv"><span>Time Slot</span><strong class="pr-mono"><?= ownerEscape(ownerManilaTimeRange($slot['start_time'], $slot['end_time'])) ?></strong></div>
                                            <div class="pr-kv"><span>Duration</span><strong>1 Hour (Fixed)</strong></div>
                                            <div class="pr-kv"><span>Status</span><span class="pr-badge <?= ownerBadgeClass((string) $slotLabel) ?> pr-badge--dot"><?= ownerEscape($slotLabel) ?></span></div>
                                            <?php if ($slot['schedule_status'] === 'Blocked' && $slot['block_reason']): ?>
                                                <div class="pr-kv"><span>Block Reason</span><strong><?= ownerEscape($slot['block_reason']) ?></strong></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="pr-dialog-foot">
                                        <button type="button" class="pr-btn pr-btn--secondary pr-btn--sm" data-dialog-close>Close</button>
                                        <?php if ($canManage && $slotCourtId > 0): ?>
                                            <button type="button" class="pr-btn pr-btn--primary pr-btn--sm" data-open-schedule-modal data-dialog-open="add-schedule-modal" data-schedule-tab="panel-override" data-schedule-court="<?= $slotCourtId ?>" data-schedule-date="<?= ownerEscape($slotManilaDate) ?>">
                                                <?= pr_icon('edit', 'pr-icon pr-icon--sm') ?>
                                                <span>Edit Special Date</span>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </dialog>
                            <?php endforeach; ?>

                            <?php foreach ($blockDialogs as $slot): ?>
                                <?php $slotId = (int) $slot['schedule_id']; ?>
                                <dialog id="block-slot-<?= $slotId ?>" class="pr-dialog" aria-labelledby="block-slot-<?= $slotId ?>-title">
                                    <div class="pr-dialog-head">
                                        <div>
                                            <h3 id="block-slot-<?= $slotId ?>-title">Block Time Slot</h3>
                                            <p class="pr-small" style="margin-top:2px;">
                                                <?= ownerEscape($slot['court_name']) ?> · <?= ownerEscape(ownerManilaDateLabel($slot['start_time'])) ?> · <?= ownerEscape(ownerManilaTimeRange($slot['start_time'], $slot['end_time'])) ?>
                                            </p>
                                        </div>
                                        <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog">
                                            <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                        </button>
                                    </div>
                                    <div class="pr-dialog-body">
                                        <form method="post" action="actions.php" class="pr-form-stack" data-schedule-action>
                                            <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="schedule_id" value="<?= $slotId ?>">
                                            <input type="hidden" name="action" value="block_schedule">
                                            <?php ownerFormFeedback(); ?>
                                            <label class="pr-field">
                                                <span>Reason for Blocking Slot</span>
                                                <input class="pr-input" name="reason" required maxlength="255" placeholder="e.g. Net repair, private clinic, maintenance">
                                            </label>
                                            <div class="pr-form-actions">
                                                <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>
                                                <button class="pr-btn pr-btn--danger-solid" type="submit">
                                                    <?= pr_icon('lock', 'pr-icon pr-icon--sm') ?>
                                                    <span>Block Slot</span>
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </dialog>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </section>

                    <?php if (count($courts) > 0 && $calendarCourt !== null): ?>
                        <dialog id="add-schedule-modal" class="pr-dialog pr-dialog--schedule" aria-labelledby="add-schedule-modal-title">
                            <?php ownerScheduleAddForms(
                                $facilityId,
                                $courts,
                                (int) $calendarCourt,
                                $calendar,
                                '?view=schedules&facility=' . $facilityId,
                                $canManage,
                                null,
                                true,
                                $courtCalendars ?? []
                            ); ?>
                        </dialog>
                    <?php endif; ?>

                <?php elseif ($view === 'reservations'): ?>
                    <?php
                    $hasReservationFilters = $reservationStatus !== '' || $selectedCourt !== null || $date !== null || $search !== '' || $focusedReservation !== null;
                    ?>

                    <form method="get" class="pr-filter-bar pr-filter-bar--compact">
                        <input type="hidden" name="view" value="reservations">
                        <input type="hidden" name="facility" value="<?= $facilityId ?>">
                        <label class="pr-field pr-field--grow">
                            <span class="pr-sr-only">Search by Player or Court</span>
                            <span class="pr-input-icon-wrap">
                                <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                                <input class="pr-input" name="search" maxlength="100" placeholder="Search player name or court…" value="<?= ownerEscape($search) ?>">
                            </span>
                        </label>
                        <label class="pr-field">
                            <span class="pr-sr-only">Court</span>
                            <select class="pr-select" name="court" aria-label="Filter by court">
                                <option value="">All Courts</option>
                                <?php foreach ($courts as $courtId => $court): ?>
                                    <option value="<?= (int) $courtId ?>"<?= $selectedCourt === (int) $courtId ? ' selected' : '' ?>><?= ownerEscape($court['court_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="pr-field">
                            <span class="pr-sr-only">Status</span>
                            <select class="pr-select" name="reservation_status" aria-label="Filter by reservation status">
                                <option value="">All Statuses</option>
                                <?php foreach ($reservationStatuses as $status): ?>
                                    <option value="<?= ownerEscape($status) ?>"<?= $reservationStatus === $status ? ' selected' : '' ?>><?= ownerEscape($status) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="pr-field">
                            <span class="pr-sr-only">Date</span>
                            <input class="pr-input" type="date" name="date" aria-label="Filter by date" value="<?= ownerEscape($date?->format('Y-m-d') ?? '') ?>">
                        </label>
                        <button class="pr-btn pr-btn--primary" type="submit">
                            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                            <span>Search</span>
                        </button>
                        <?php if ($hasReservationFilters): ?>
                            <a class="pr-btn pr-btn--ghost" href="?view=reservations&amp;facility=<?= $facilityId ?>">Reset</a>
                        <?php endif; ?>
                    </form>

                    <?php if ($focusedReservation !== null): ?>
                        <div class="pr-notice pr-notice--info" style="align-items:center;justify-content:space-between;flex-wrap:wrap;">
                            <span style="display:inline-flex;align-items:center;gap:8px;">
                                <?= pr_icon('info') ?>
                                <span>Showing selected reservation #<?= (int) $focusedReservation ?>.</span>
                            </span>
                            <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?view=reservations&amp;facility=<?= $facilityId ?>">Show All Reservations</a>
                        </div>
                    <?php endif; ?>

                    <section class="pr-card">
                        <div class="pr-card-head">
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <h2 class="pr-card-title">All Reservations</h2>
                                <span class="pr-count-pill"><?= number_format((int) $reservations['total']) ?> Total</span>
                            </div>
                            <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?view=refunds_due&amp;facility=<?= $facilityId ?>">
                                <?= pr_icon('credit-card', 'pr-icon pr-icon--sm') ?>
                                <span>Refunds Due</span>
                            </a>
                        </div>

                        <?php if (!$reservations['rows']): ?>
                            <?php if ($hasReservationFilters): ?>
                                <?php ownerEmptyState(
                                    'search',
                                    'No Matching Reservations',
                                    'No reservations match your current search, court, status, or date filters.',
                                    [['label' => 'Reset Filters', 'href' => '?view=reservations&facility=' . $facilityId, 'variant' => 'secondary', 'icon' => 'rotate-ccw']]
                                ); ?>
                            <?php else: ?>
                                <?php ownerEmptyState(
                                    'calendar',
                                    'No Reservations Yet',
                                    'Reservations will appear here once Players book your courts.',
                                    $facility['listing_status'] === 'Pending Approval'
                                        ? [['label' => 'Complete Facility Setup', 'href' => '?view=settings&facility=' . $facilityId, 'variant' => 'primary', 'icon' => 'settings']]
                                        : []
                                ); ?>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php $reservationDialogs = []; ?>
                            <div class="pr-table-wrap">
                                <table class="pr-table pr-table--compact">
                                    <thead>
                                        <tr>
                                            <th scope="col">Player</th>
                                            <th scope="col">Court</th>
                                            <th scope="col">Date &amp; Time</th>
                                            <th scope="col">Payment</th>
                                            <th scope="col">Status</th>
                                            <th scope="col" style="text-align:right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($reservations['rows'] as $booking): ?>
                                            <?php
                                            $resId = (int) $booking['reservation_id'];
                                            $resDialogId = 'reservation-dialog-' . $resId;
                                            $protectedHold = !empty($booking['protected_hold']);
                                            $canCancel = !$protectedHold && ownerCanCancelReservation($booking['reservation_status'],
                                                $booking['hold_expires_at'], $booking['start_time'], $booking['end_time'], $nowUtc);
                                            $resultActions = array_filter([
                                                'check_in' => 'Check In',
                                                'mark_completed' => 'Check Out',
                                                'mark_no_show' => 'Mark No-Show',
                                            ], fn ($action) => ownerResultAllowed($action, $booking['reservation_status'], $booking['check_in'],
                                                $booking['start_time'], $booking['end_time'], $nowUtc), ARRAY_FILTER_USE_KEY);
                                            $attendanceLabel = match (true) {
                                                $booking['check_in'] === null => '',
                                                $booking['check_in'] < $booking['start_time'] || $booking['check_in'] >= $booking['end_time'] => 'Check-in outside slot',
                                                $booking['check_out'] !== null => 'Checked out',
                                                default => 'Checked in',
                                            };

                                            $isPending = $booking['reservation_status'] === 'Pending';
                                            $isPendingOrHeld = $isPending || ($booking['reservation_status'] === 'Held'
                                                && ($protectedHold || $booking['hold_expires_at'] > $nowUtc));
                                            $free = $booking['agreed_amount'] !== null && (float) $booking['agreed_amount'] === 0.0;
                                            $newReceipt = ($isPending || $protectedHold) && $booking['payment_status'] === 'Pending Verification'
                                                && !empty($booking['receipt_path']) && $booking['submitted_at'] !== null
                                                && $booking['agreed_amount'] !== null && $booking['deposit_amount_snapshot'] !== null
                                                && (float) $booking['payment_amount'] === (float) $booking['deposit_amount_snapshot'];
                                            $paid = $booking['agreed_amount'] !== null && (float) $booking['agreed_amount'] > 0.0
                                                && $booking['payment_status'] === 'Paid' && $booking['verified_by'] !== null
                                                && $booking['verified_at'] !== null && (float) $booking['payment_amount'] === (float) $booking['agreed_amount'];
                                            $canConfirm = $isPendingOrHeld && ($free || $newReceipt || $paid || ($isPending && !empty($booking['demo_paid_at'])));

                                            $reservationDialogs[] = [
                                                'id' => $resDialogId,
                                                'booking' => $booking,
                                                'canCancel' => $canCancel,
                                                'resultActions' => $resultActions,
                                                'attendanceLabel' => $attendanceLabel,
                                                'isPendingOrHeld' => $isPendingOrHeld,
                                                'free' => $free,
                                                'newReceipt' => $newReceipt,
                                                'canConfirm' => $canConfirm,
                                            ];
                                            ?>
                                            <tr>
                                                <td>
                                                    <div class="pr-cell-entity">
                                                        <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                                                        <div>
                                                            <strong><?= ownerEscape($booking['player_name']) ?></strong>
                                                            <span class="pr-ref-mono"><?= ownerEscape($booking['booking_reference']) ?></span>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td><strong><?= ownerEscape($booking['court_name']) ?></strong></td>
                                                <td class="pr-mono">
                                                    <strong><?= ownerEscape(ownerManilaDateLabel($booking['start_time'])) ?></strong>
                                                    <span class="pr-cell-sub"><?= ownerEscape(ownerManilaTimeRange($booking['start_time'], $booking['end_time'])) ?></span>
                                                </td>
                                                <td>
                                                    <div class="pr-mono">
                                                        <?php if ($booking['agreed_amount'] !== null): ?>
                                                            <strong><?= ownerEscape(ownerAmount($booking['agreed_amount'])) ?></strong>
                                                        <?php else: ?>
                                                            <span class="amount-unknown">Unavailable</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="pr-small">
                                                        <?= ownerEscape(reservationPaymentLabel($booking)) ?>
                                                        <?php if ($booking['deposit_amount_snapshot'] !== null): ?>
                                                            · Dep <span class="pr-mono"><?= ownerEscape(ownerAmount($booking['deposit_amount_snapshot'])) ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php if (paymentReceiptAvailable($booking['payment_status'], !empty($booking['receipt_path']), $booking['demo_paid_at'] ?? null)): ?>
                                                        <div class="pr-receipt-links">
                                                            <a class="receipt-link" href="payment_receipt.php?reservation_id=<?= $resId ?>" target="_blank" rel="noopener">
                                                                <?= pr_icon('file-text', 'pr-icon pr-icon--sm') ?>
                                                                <span>View Receipt</span>
                                                            </a>
                                                            <a class="receipt-link" href="payment_receipt.php?reservation_id=<?= $resId ?>&amp;download=1">
                                                                <?= pr_icon('download', 'pr-icon pr-icon--sm') ?>
                                                                <span>Download PDF</span>
                                                            </a>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="pr-badge <?= ownerBadgeClass((string) $booking['reservation_status']) ?> pr-badge--dot"><?= ownerEscape($booking['reservation_status']) ?></span>
                                                    <?php if ($attendanceLabel !== ''): ?>
                                                        <span class="pr-cell-sub"><?= ownerEscape($attendanceLabel) ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="text-align:right;">
                                                    <div class="pr-action-group">
                                                        <?php if ($canConfirm): ?>
                                                            <form method="post" action="actions.php" data-owner-action data-confirm="Verify the payment evidence and confirm this reservation?">
                                                                <?php ownerActionFields('confirm_reservation', 'reservation_id', $resId); ?>
                                                                <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">
                                                                    <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                                                    <span><?= $newReceipt ? 'Verify & Confirm' : 'Confirm' ?><?= $free ? ' Free' : '' ?></span>
                                                                </button>
                                                            </form>
                                                        <?php elseif (isset($resultActions['check_in'])): ?>
                                                            <form method="post" action="actions.php" data-owner-action data-confirm="Record Player check-in for this reservation?">
                                                                <?php ownerActionFields('check_in', 'reservation_id', $resId); ?>
                                                                <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit">Check In</button>
                                                            </form>
                                                        <?php elseif (isset($resultActions['mark_completed'])): ?>
                                                            <form method="post" action="actions.php" data-owner-action
                                                                  data-confirm="<?= $nowUtc < $booking['end_time'] ? 'Confirm the Player voluntarily finished early and mark the reservation as Completed?' : 'Check out this Player and mark the reservation as Completed?' ?>">
                                                                <?php ownerActionFields('mark_completed', 'reservation_id', $resId); ?>
                                                                <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit" title="Check out player and mark Completed">
                                                                    <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                                                    <span>Check Out</span>
                                                                </button>
                                                            </form>
                                                        <?php elseif (isset($resultActions['mark_no_show'])): ?>
                                                            <form method="post" action="actions.php" data-owner-action data-confirm="Mark this reservation as No-Show?">
                                                                <?php ownerActionFields('mark_no_show', 'reservation_id', $resId); ?>
                                                                <button class="pr-btn pr-btn--danger pr-btn--sm" type="submit">Mark No-Show</button>
                                                            </form>
                                                        <?php elseif ($booking['balance_to_verify'] !== null): ?>
                                                            <button type="button" class="pr-btn pr-btn--secondary pr-btn--sm" data-dialog-open="<?= ownerEscape($resDialogId) ?>">Record On-Site Payment</button>
                                                        <?php endif; ?>
                                                        <button type="button" class="pr-action-icon pr-action-icon--view" data-dialog-open="<?= ownerEscape($resDialogId) ?>" title="View Reservation Details &amp; Actions" aria-label="View reservation details for <?= ownerEscape($booking['booking_reference']) ?>">
                                                            <?= pr_icon('eye') ?>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php ownerPagination($reservations, $params, 'reservation_page', 'Reservation pages', 'reservations', 5); ?>

                            <?php foreach ($reservationDialogs as $item): ?>
                                <?php
                                $booking = $item['booking'];
                                $resId = (int) $booking['reservation_id'];
                                $isTestDeposit = !empty($booking['demo_paid_at']);
                                $verifiedPaidAmount = (float) $booking['verified_payment'] > 0 ? $booking['verified_payment'] : null;
                                $appliedDeposit = $isTestDeposit ? $booking['deposit_amount_snapshot'] : $verifiedPaidAmount;
                                $remainingBalance = $booking['agreed_amount'] === null
                                    ? null
                                    : number_format(max(0, (float) $booking['agreed_amount'] - (float) $appliedDeposit), 2, '.', '');
                                ?>
                                <dialog id="<?= ownerEscape($item['id']) ?>" class="pr-dialog" aria-labelledby="<?= ownerEscape($item['id']) ?>-title"<?= $focusedReservation === $resId ? ' data-auto-open="true"' : '' ?>>
                                    <div class="pr-dialog-head">
                                        <div>
                                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                                <h3 id="<?= ownerEscape($item['id']) ?>-title"><?= ownerEscape($booking['player_name']) ?></h3>
                                                <span class="pr-badge <?= ownerBadgeClass((string) $booking['reservation_status']) ?> pr-badge--dot"><?= ownerEscape($booking['reservation_status']) ?></span>
                                            </div>
                                            <p class="pr-small pr-mono" style="margin-top:3px;"><?= ownerEscape($booking['booking_reference']) ?> · <?= ownerEscape($booking['court_name']) ?></p>
                                        </div>
                                        <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog">
                                            <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                        </button>
                                    </div>
                                    <div class="pr-dialog-body">
                                        <div class="pr-modal-grid">
                                            <div class="pr-modal-box">
                                                <span class="pr-modal-box-title">Booking Summary</span>
                                                <div class="pr-kv"><span>Court</span><strong><?= ownerEscape($booking['court_name']) ?></strong></div>
                                                <div class="pr-kv"><span>Date</span><strong class="pr-mono"><?= ownerEscape(ownerManilaDateLabel($booking['start_time'])) ?></strong></div>
                                                <div class="pr-kv"><span>Time</span><strong class="pr-mono"><?= ownerEscape(ownerManilaTimeRange($booking['start_time'], $booking['end_time'])) ?></strong></div>
                                                <div class="pr-kv"><span>Duration</span><strong>60 minutes</strong></div>
                                                <div class="pr-kv">
                                                    <span>Attendance</span>
                                                    <strong class="pr-mono">
                                                        <?= ownerEscape($item['attendanceLabel'] ?: 'Not checked in') ?>
                                                    </strong>
                                                </div>
                                            </div>
                                            <div class="pr-modal-box">
                                                <span class="pr-modal-box-title">Payment Breakdown</span>
                                                <div class="pr-kv"><span>Booking Rate</span><strong class="pr-mono"><?= ownerEscape(ownerAmount($booking['agreed_amount'])) ?></strong></div>
                                                <div class="pr-kv"><span>Required Deposit</span><strong class="pr-mono"><?= ownerEscape(ownerAmount($booking['deposit_amount_snapshot'])) ?></strong></div>
                                                <div class="pr-kv"><span><?= $isTestDeposit ? 'Test Deposit Paid' : 'Verified Paid' ?></span><strong class="pr-mono"><?= $appliedDeposit !== null ? ownerEscape(ownerAmount($appliedDeposit)) : '₱0.00' ?></strong></div>
                                                <div class="pr-kv"><span><?= $booking['balance_to_verify'] !== null ? 'Due On-Site' : 'Remaining' ?></span><strong class="pr-mono"><?= ownerEscape(ownerAmount($remainingBalance)) ?></strong></div>
                                                <div class="pr-kv"><span>Payment Status</span><strong><?= ownerEscape(reservationPaymentLabel($booking)) ?></strong></div>
                                            </div>
                                        </div>

                                        <?php if ($booking['rejection_reason'] !== null || $booking['cancelled_at'] !== null || $booking['refund_required'] || !empty($booking['refund_status'])): ?>
                                            <div class="pr-modal-box">
                                                <span class="pr-modal-box-title">Status Notes</span>
                                                <?php if ($booking['rejection_reason'] !== null): ?>
                                                    <div class="pr-kv"><span>Rejection Reason</span><strong><?= ownerEscape($booking['rejection_reason']) ?></strong></div>
                                                <?php endif; ?>
                                                <?php if ($booking['cancelled_at'] !== null): ?>
                                                    <div class="pr-kv"><span>Cancelled At</span><strong class="pr-mono"><?= ownerEscape(ownerManilaTime($booking['cancelled_at'])) ?></strong></div>
                                                    <?php $cancellation = json_decode($booking['cancellation_details'] ?? '', true) ?: []; ?>
                                                    <?php if (isset(RESERVATION_CANCELLATION_CATEGORIES[$cancellation['category'] ?? ''])): ?>
                                                        <div class="pr-kv"><span>Category</span><strong><?= ownerEscape(RESERVATION_CANCELLATION_CATEGORIES[$cancellation['category']]) ?></strong></div>
                                                    <?php endif; ?>
                                                    <div class="pr-kv"><span>Reason</span><strong><?= ownerEscape($booking['cancellation_reason']) ?></strong></div>
                                                    <?php if (!empty($cancellation['misconduct_rule'])): ?>
                                                        <div class="pr-kv"><span>Disclosed Rule Cited</span><strong><?= ownerEscape($cancellation['misconduct_rule']) ?></strong></div>
                                                    <?php endif; ?>
                                                    <?php if (!empty($cancellation['refund_withheld'])): ?>
                                                        <div class="pr-kv"><span>Original Refund Decision</span><strong>No new refund recorded at cancellation</strong></div>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                                <?php if ($booking['refund_required'] || $booking['refund_paid_amount'] !== null || $booking['refund_status'] === 'Failed'): ?>
                                                    <div class="pr-kv">
                                                        <span>Refund</span>
                                                        <strong>
                                                            <?php if ($booking['refund_paid_amount'] !== null): ?>
                                                                <?= ownerEscape(ownerAmount($booking['refund_paid_amount'])) ?> refunded
                                                            <?php elseif ($booking['refund_status'] === 'Failed'): ?>
                                                                Refund failed
                                                            <?php elseif ($booking['refund_done_at'] !== null): ?>
                                                                Refund recorded
                                                            <?php endif; ?>
                                                            <?php if ($booking['refund_required']): ?>
                                                                <?php if ($booking['refund_due_amount'] !== null): ?>
                                                                    <?= ownerEscape(ownerAmount($booking['refund_due_amount'])) ?> due
                                                                <?php endif; ?>
                                                                · <a href="?view=refunds_due&amp;facility=<?= $facilityId ?>" style="text-decoration:underline;">Open Refunds Due</a>
                                                            <?php endif; ?>
                                                        </strong>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (paymentReceiptAvailable($booking['payment_status'], !empty($booking['receipt_path']), $booking['demo_paid_at'] ?? null)): ?>
                                            <div class="pr-step-actions">
                                                <a class="pr-btn pr-btn--secondary pr-btn--sm" href="payment_receipt.php?reservation_id=<?= $resId ?>" target="_blank" rel="noopener">
                                                    <?= pr_icon('file-text', 'pr-icon pr-icon--sm') ?>
                                                    <span>View Receipt</span>
                                                </a>
                                                <a class="pr-btn pr-btn--secondary pr-btn--sm" href="payment_receipt.php?reservation_id=<?= $resId ?>&amp;download=1">
                                                    <?= pr_icon('download', 'pr-icon pr-icon--sm') ?>
                                                    <span>Download PDF</span>
                                                </a>
                                                <?php if (!empty($booking['receipt_path'])): ?>
                                                    <a class="pr-btn pr-btn--ghost pr-btn--sm" href="payment_receipt.php?reservation_id=<?= $resId ?>&amp;original=1">
                                                        <span>Download Uploaded Proof</span>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if ($item['isPendingOrHeld'] || $item['resultActions'] || $item['canCancel'] || $booking['balance_to_verify'] !== null): ?>
                                            <div class="pr-dialog-section">
                                                <span class="pr-dialog-section-title">Authorized Actions</span>

                                                <?php if ($item['isPendingOrHeld']): ?>
                                                    <?php if ($item['canConfirm']): ?>
                                                        <form method="post" action="actions.php" class="pr-form-stack" data-owner-action data-confirm="Verify the payment evidence and confirm this reservation?">
                                                            <?php ownerActionFields('confirm_reservation', 'reservation_id', $resId); ?>
                                                            <?php ownerFormFeedback(); ?>
                                                            <button class="pr-btn pr-btn--primary" type="submit">
                                                                <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                                                <span><?= $item['newReceipt'] ? 'Verify Receipt & Confirm Reservation' : 'Confirm Reservation' ?><?= $item['free'] ? ' (Free)' : '' ?></span>
                                                            </button>
                                                        </form>
                                                    <?php elseif ($booking['agreed_amount'] === null): ?>
                                                        <p class="amount-unknown">Historical booking amount unavailable; manual confirmation is disabled.</p>
                                                    <?php else: ?>
                                                        <p class="pr-small">Waiting for a matching Player deposit receipt before confirmation.</p>
                                                    <?php endif; ?>

                                                    <form method="post" action="actions.php" class="res-reject-form" data-owner-action data-confirm="Reject this reservation? This releases the court slot.">
                                                        <?php ownerActionFields('reject_reservation', 'reservation_id', $resId); ?>
                                                        <?php ownerFormFeedback(); ?>
                                                        <label class="pr-field">
                                                            <span>Reject Reservation (Reason Required)</span>
                                                            <textarea class="pr-textarea" name="reason" required maxlength="1000" placeholder="Explain why the receipt or hold is being rejected…"></textarea>
                                                        </label>
                                                        <button class="pr-btn pr-btn--danger" type="submit" style="justify-self:start;">
                                                            <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                                            <span>Reject Reservation</span>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <?php if ($item['resultActions']): ?>
                                                    <div style="display:flex;flex-wrap:wrap;gap:10px;">
                                                        <?php foreach ($item['resultActions'] as $resAction => $resLabel): ?>
                                                            <form method="post" action="actions.php" data-owner-action
                                                                  data-confirm="<?= ownerEscape($resAction === 'mark_completed'
                                                                      ? ($nowUtc < $booking['end_time'] ? 'Confirm the Player voluntarily finished early, then check out and complete the reservation?' : 'Check out this Player and complete the reservation?')
                                                                      : $resLabel . '?') ?>">
                                                                <?php ownerActionFields($resAction, 'reservation_id', $resId); ?>
                                                                <?php ownerFormFeedback(); ?>
                                                                <button class="pr-btn <?= match ($resAction) {
                                                                    'mark_completed' => 'pr-btn--primary',
                                                                    'mark_no_show' => 'pr-btn--danger',
                                                                    default => 'pr-btn--secondary',
                                                                } ?>" type="submit">
                                                                    <?= ownerEscape($resLabel) ?>
                                                                </button>
                                                            </form>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>

                                                <?php if ($booking['balance_to_verify'] !== null): ?>
                                                    <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                                                        <?php ownerActionFields('verify_full_payment', 'reservation_id', $resId); ?>
                                                        <?php ownerFormFeedback(); ?>
                                                        <label class="pr-field">
                                                            <span>On-Site Receipt Reference</span>
                                                            <input class="pr-input" type="text" name="payment_reference" maxlength="500" required>
                                                        </label>
                                                        <label style="display:flex;align-items:flex-start;gap:8px;">
                                                            <input type="checkbox" name="collected_on_site" value="1" required>
                                                            <span>I collected <?= ownerEscape(ownerAmount($booking['balance_to_verify'])) ?> at the facility.</span>
                                                        </label>
                                                        <button class="pr-btn pr-btn--secondary" type="submit" style="justify-self:start;">Record On-Site Payment</button>
                                                    </form>
                                                <?php endif; ?>

                                                <?php if ($item['canCancel']): ?>
                                                    <?php
                                                    $cancelPrompt = match ($booking['reservation_status']) {
                                                        'Held' => 'Cancel this unpaid hold?',
                                                        'Confirmed' => 'Cancel this Confirmed reservation?',
                                                        'Checked In' => 'Cancel this checked-in reservation?',
                                                    };
                                                    ?>
                                                    <form method="post" action="actions.php" class="res-reject-form" data-owner-action data-cancellation-preview
                                                          data-refund-balance="<?= ownerEscape(ownerAmount($booking['refundable_balance'])) ?>"
                                                          data-zero-refund="<?= ownerEscape(ownerAmount('0.00')) ?>"
                                                          data-existing-refund="<?= (int) $booking['existing_refund_obligation'] ?>"
                                                          data-slot-start="<?= strtotime($booking['start_time'] . ' UTC') * 1000 ?>"
                                                          data-confirm="<?= ownerEscape($cancelPrompt) ?>"
                                                          <?php if ($booking['reservation_status'] === 'Checked In'): ?>
                                                              data-cancel-until="<?= strtotime($booking['end_time'] . ' UTC') * 1000 ?>"
                                                          <?php endif; ?>>
                                                        <?php ownerActionFields('cancel_reservation', 'reservation_id', $resId); ?>
                                                        <?php ownerFormFeedback(); ?>
                                                        <label class="pr-field">
                                                            <span>Cancellation Category</span>
                                                            <select class="pr-input" name="cancellation_category" required>
                                                                <option value="">Select a category</option>
                                                                <?php foreach (RESERVATION_CANCELLATION_CATEGORIES as $key => $label): ?>
                                                                    <option value="<?= ownerEscape($key) ?>"><?= ownerEscape($label) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </label>
                                                        <label class="pr-field" data-misconduct-rule hidden>
                                                            <span>Facility Rule Disclosed at Booking</span>
                                                            <select class="pr-input" name="misconduct_rule" disabled>
                                                                <option value="">No applicable disclosed rule</option>
                                                                <?php foreach (reservationDisclosedRules($booking['cancellation_policy_snapshot']) as $index => $rule): ?>
                                                                    <option value="<?= $index + 1 ?>"><?= ownerEscape($rule) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </label>
                                                        <label class="pr-field">
                                                            <span>Cancel Reservation (Detailed Reason Required)</span>
                                                            <textarea class="pr-textarea" name="reason" required maxlength="1000" placeholder="Describe what happened. If citing misconduct, explain how the Player violated the selected rule."></textarea>
                                                        </label>
                                                        <div class="pr-kv"><span>Verified Payment</span><strong><?= ownerEscape(ownerAmount($booking['verified_payment'])) ?></strong></div>
                                                        <div class="pr-kv"><span>Calculated Refund Amount</span><strong data-refund-preview aria-live="polite"><?= ownerEscape(ownerAmount($booking['refundable_balance'])) ?></strong></div>
                                                        <p class="pr-small">Refunds return verified payments less completed refunds. During the slot, documented misconduct involving a rule disclosed before booking can prevent a new refund. Existing refund obligations stay in effect.</p>
                                                        <button class="pr-btn pr-btn--danger-solid" type="submit" style="justify-self:start;">
                                                            <?= pr_icon('ban', 'pr-icon pr-icon--sm') ?>
                                                            <span>Confirm Cancellation</span>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="pr-dialog-foot">
                                        <button type="button" class="pr-btn pr-btn--secondary pr-btn--sm" data-dialog-close>Close</button>
                                    </div>
                                </dialog>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </section>

                <?php elseif (in_array($view, ['refunds_due', 'earnings'], true)): ?>
                    <?php require __DIR__ . '/../../app/views/owner/financial_report.php'; ?>

                <?php elseif ($view === 'settings'): ?>
                    <div data-settings-studio>
                        <div class="pr-settings-bar">
                            <div class="pr-tabs" role="tablist" aria-label="Settings sections">
                                <button type="button" class="pr-tab" role="tab" id="stab-account" aria-selected="<?= $showFacilitySettings ? 'false' : 'true' ?>" aria-controls="spanel-account" data-settings-tab="spanel-account">
                                    <?= pr_icon('user', 'pr-icon pr-icon--sm') ?>
                                    <span>Account</span>
                                </button>
                                <button type="button" class="pr-tab" role="tab" id="stab-facility" aria-selected="<?= $showFacilitySettings ? 'true' : 'false' ?>" aria-controls="spanel-facility" data-settings-tab="spanel-facility">
                                    <?= pr_icon('building', 'pr-icon pr-icon--sm') ?>
                                    <span>Facility &amp; Listing</span>
                                </button>
                                <button type="button" class="pr-tab" role="tab" id="stab-payments" aria-selected="false" aria-controls="spanel-payments" data-settings-tab="spanel-payments">
                                    <?= pr_icon('credit-card', 'pr-icon pr-icon--sm') ?>
                                    <span>Payments &amp; Policy</span>
                                </button>
                            </div>
                        </div>

                        <!-- Tab Panel 1: Account -->
                        <div id="spanel-account" class="pr-tab-panel" role="tabpanel" aria-labelledby="stab-account"<?= $showFacilitySettings ? ' hidden' : '' ?>>
                            <?php ownerAccountSettingsGrid($profile, $_SESSION['csrf_token']); ?>
                        </div>

                        <!-- Tab Panel 2: Facility & Listing -->
                        <div id="spanel-facility" class="pr-tab-panel" role="tabpanel" aria-labelledby="stab-facility"<?= $showFacilitySettings ? '' : ' hidden' ?>>
                        <div class="pr-settings-grid">
                            <section class="pr-card" aria-labelledby="facility-info-heading">
                                <div class="pr-card-head">
                                    <div>
                                        <h2 id="facility-info-heading" class="pr-card-title"><?= pr_icon('building') ?><span>Facility Information</span></h2>
                                        <p class="pr-small" style="margin-top:2px;">Update the facility location, contact details, and description.</p>
                                    </div>
                                    <span class="pr-tag"><?= ownerEscape($facility['facility_type']) ?></span>
                                </div>
                                <div class="pr-card-body">
                                    <?php if ($canManage): ?>
                                        <form method="post" action="actions.php" class="pr-form-stack" data-owner-action data-facility-barangays="barangays.php">
                                            <?php ownerActionFields('save_facility_profile', 'facility_id', $facilityId); ?>
                                            <?php ownerFormFeedback(); ?>
                                            <div class="pr-form-grid-2">
                                                <label class="pr-field">
                                                    <span>Facility Name</span>
                                                    <input class="pr-input" name="facility_name" maxlength="150" required value="<?= ownerEscape($facility['facility_name'] ?? '') ?>">
                                                </label>
                                                <label class="pr-field">
                                                    <span>Contact Number</span>
                                                    <input class="pr-input" name="contact_number" maxlength="20" placeholder="e.g. +63 917 000 0000" value="<?= ownerEscape($facility['contact_number'] ?? '') ?>">
                                                </label>
                                            </div>
                                            <div class="pr-form-grid-2">
                                                <label class="pr-field">
                                                    <span>Barangay (Sogod)</span>
                                                    <select class="pr-select" name="barangay_id" required>
                                                        <option value="<?= (int) $facility['barangay_id'] ?>" selected><?= ownerEscape($facility['barangay_name']) ?></option>
                                                    </select>
                                                </label>
                                                <label class="pr-field">
                                                    <span>Street or Facility Address</span>
                                                    <input class="pr-input" name="address" maxlength="500" placeholder="Street, building, or landmark" required value="<?= ownerEscape($facility['address'] ?? '') ?>">
                                                </label>
                                            </div>
                                            <p class="pr-field-help" data-barangay-status role="status" hidden></p>
                                            <button class="pr-btn pr-btn--secondary pr-btn--sm" type="button" data-barangay-retry style="justify-self:start;" hidden>Retry barangays</button>
                                            <p class="pr-field-help">Use Edit Court to update the address shown in Player search and bookings.</p>
                                            <label class="pr-field">
                                                <span>Description</span>
                                                <textarea class="pr-textarea" name="description" maxlength="2000" placeholder="Describe your facility, parking, lighting, or arrival notes…"><?= ownerEscape($facility['description'] ?? '') ?></textarea>
                                            </label>
                                            <?php if ($hasBookingRules): ?>
                                                <label class="pr-field">
                                                    <span>Facility Rules for Bookings</span>
                                                    <textarea class="pr-textarea" name="booking_rules" maxlength="600"><?= ownerEscape($facility['booking_rules'] ?? '') ?></textarea>
                                                    <span class="pr-small">Enter one rule per line. Players see these rules before booking. Changes apply to new bookings.</span>
                                                </label>
                                            <?php endif; ?>
                                            <div class="pr-form-actions">
                                                <button class="pr-btn pr-btn--primary" type="submit">Save Changes</button>
                                            </div>
                                        </form>
                                    <?php else: ?>
                                        <div class="pr-modal-box">
                                            <div class="pr-kv"><span>Facility Name</span><strong><?= ownerEscape($facility['facility_name']) ?></strong></div>
                                            <div class="pr-kv"><span>Barangay</span><strong><?= ownerEscape($facility['barangay_name']) ?></strong></div>
                                            <div class="pr-kv"><span>Address</span><strong><?= ownerEscape($facility['address']) ?></strong></div>
                                            <div class="pr-kv"><span>Contact</span><strong><?= ownerEscape(($facility['contact_number'] ?? '') !== '' ? $facility['contact_number'] : 'Not provided') ?></strong></div>
                                            <div class="pr-kv"><span>Description</span><strong><?= ownerEscape(($facility['description'] ?? '') !== '' ? $facility['description'] : 'None') ?></strong></div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </section>

                            <section class="pr-card" aria-labelledby="publication-heading">
                                <div class="pr-card-head">
                                    <div>
                                        <h2 id="publication-heading" class="pr-card-title"><?= pr_icon('shield-check') ?><span>Facility Publication</span></h2>
                                        <p class="pr-small" style="margin-top:2px;">Visibility status and listing readiness checklist.</p>
                                    </div>
                                    <span class="pr-badge <?= ownerBadgeClass((string) $facility['listing_status']) ?> pr-badge--dot"><?= ownerEscape($facility['listing_status']) ?></span>
                                </div>
                                <div class="pr-card-body" style="gap:18px;">
                                    <?php
                                    $hasName = trim((string) ($facility['facility_name'] ?? '')) !== '';
                                    $hasAddress = trim((string) ($facility['address'] ?? '')) !== '';
                                    $hasActiveCourt = $activeCourtsCount > 0;
                                    $hasPayInstructions = is_string($paymentInstructions) && trim($paymentInstructions) !== '';
                                    ?>
                                    <ul class="pr-checklist" aria-label="Publication readiness checklist">
                                        <li class="<?= $hasName ? 'is-done' : 'is-missing' ?>">
                                            <?= pr_icon($hasName ? 'check-circle' : 'alert-circle', 'pr-icon pr-icon--sm') ?>
                                            <span>Facility name configured</span>
                                        </li>
                                        <li class="<?= $hasAddress ? 'is-done' : 'is-missing' ?>">
                                            <?= pr_icon($hasAddress ? 'check-circle' : 'alert-circle', 'pr-icon pr-icon--sm') ?>
                                            <span>Facility address on record</span>
                                        </li>
                                        <li class="<?= $hasActiveCourt ? 'is-done' : 'is-missing' ?>">
                                            <?= pr_icon($hasActiveCourt ? 'check-circle' : 'alert-circle', 'pr-icon pr-icon--sm') ?>
                                            <span>At least one active court configured (<?= $activeCourtsCount ?> active)</span>
                                        </li>
                                        <li class="<?= $hasPayInstructions ? 'is-done' : 'is-missing' ?>">
                                            <?= pr_icon($hasPayInstructions ? 'check-circle' : 'info', 'pr-icon pr-icon--sm') ?>
                                            <span>Manual deposit payment instructions <?= $hasPayInstructions ? 'saved' : 'recommended before publishing' ?></span>
                                        </li>
                                    </ul>

                                    <div style="margin-top:auto;">
                                        <?php if (ownerCanPublishListing($facility['listing_status'])): ?>
                                            <form method="post" action="actions.php" class="pr-form-stack" data-owner-action data-confirm="Publish this facility listing so Players can discover and book courts?">
                                                <?php ownerActionFields('publish_listing', 'facility_id', $facilityId); ?>
                                                <?php ownerFormFeedback(); ?>
                                                <div class="pr-form-actions" style="justify-content:space-between;">
                                                    <?php if (!$hasActiveCourt): ?>
                                                        <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?view=courts&amp;facility=<?= $facilityId ?>&amp;mode=add">
                                                            <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                                                            <span>Add Active Court</span>
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="pr-small">Ready for Player court discovery.</span>
                                                    <?php endif; ?>
                                                    <button class="pr-btn pr-btn--primary" type="submit">
                                                        <?= pr_icon('check-circle', 'pr-icon pr-icon--sm') ?>
                                                        <span>Publish Facility</span>
                                                    </button>
                                                </div>
                                            </form>
                                        <?php elseif ($facility['listing_status'] === 'Active'): ?>
                                            <div class="pr-notice pr-notice--success" style="margin-bottom:0;">
                                                <?= pr_icon('check-circle') ?>
                                                <span>This facility is published and visible to Players whenever active courts have bookable slots.</span>
                                            </div>
                                        <?php else: ?>
                                            <div class="pr-notice pr-notice--warn" style="margin-bottom:0;">
                                                <?= pr_icon('alert-circle') ?>
                                                <span>An Admin must reinstate this listing before it can return to Player discovery.</span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </section>
                        </div>
                    </div>

                    <!-- Tab Panel 3: Payments & Policy -->
                    <div id="spanel-payments" class="pr-tab-panel" role="tabpanel" aria-labelledby="stab-payments" hidden>
                        <div class="pr-settings-grid pr-settings-grid--weighted">
                            <section class="pr-card" aria-labelledby="payment-instructions-heading">
                                <div class="pr-card-head">
                                    <div>
                                        <h2 id="payment-instructions-heading" class="pr-card-title"><?= pr_icon('credit-card') ?><span>Payment Instructions</span></h2>
                                        <p class="pr-small" style="margin-top:2px;">Shown to Players on the Pay Deposit screen for GCash or bank transfers.</p>
                                    </div>
                                </div>
                                <div class="pr-card-body">
                                    <?php if ($paymentInstructions !== null): ?>
                                        <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                                            <?php ownerActionFields('save_payment_instructions', 'facility_id', $facilityId); ?>
                                            <?php ownerFormFeedback(); ?>
                                            <label class="pr-field">
                                                <span>Facility Deposit Instructions</span>
                                                <textarea class="pr-textarea" style="min-height:150px;" name="instructions" maxlength="1000" placeholder="Example: Send your deposit via GCash to 0917-000-0000 (Account Name: Sogod Pickleball Club) and include your booking reference in the transfer note."><?= ownerEscape($paymentInstructions) ?></textarea>
                                                <span class="pr-field-help">Up to 1,000 characters. Players upload their receipt for your manual verification.</span>
                                            </label>
                                            <div class="pr-form-actions">
                                                <button class="pr-btn pr-btn--primary" type="submit">Save Instructions</button>
                                            </div>
                                        </form>
                                    <?php else: ?>
                                        <div class="pr-notice pr-notice--info" style="margin-bottom:0;">
                                            <?= pr_icon('info') ?>
                                            <span>Payment instructions become editable once the v3 database migration is applied.</span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </section>

                            <section class="pr-card" aria-labelledby="attendance-heading">
                                <div class="pr-card-head">
                                    <div>
                                        <h2 id="attendance-heading" class="pr-card-title"><?= pr_icon('clock') ?><span>Attendance &amp; No-Show Policy</span></h2>
                                    </div>
                                </div>
                                <div class="pr-card-body">
                                    <p class="pr-small">Check in players during the scheduled slot. Once the slot ends, use Mark No-Show in Reservations for confirmed bookings with no valid check-in.</p>
                                </div>
                            </section>
                        </div>
                    </div>
                </div>

                <?php elseif ($view === 'reviews'): ?>
                    <?php
                    $hasReviewFilters = $search !== '' || $rating !== null;
                    $visibleReviews = array_filter($reviews['rows'] ?? [], static fn (array $r): bool => ($r['decision'] ?? null) !== 'hidden');
                    $visibleCount = count($visibleReviews);
                    $avgRating = $visibleCount > 0
                        ? number_format(array_sum(array_map(static fn (array $r): int => (int) $r['rating'], $visibleReviews)) / $visibleCount, 1)
                        : '—';
                    $repliedCount = count(array_filter($visibleReviews, static fn (array $r): bool => $r['owner_reply'] !== null));
                    $awaitingCount = $visibleCount - $repliedCount;
                    $scopeHint = ($reviews['pages'] ?? 1) > 1 || $hasReviewFilters ? 'On this page' : 'Across visible reviews';
                    ?>

                    <section class="pr-metrics pr-metrics--reviews" aria-label="Review summary metrics">
                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Average Rating</span>
                                <span class="pr-metric-icon"><?= pr_icon('star') ?></span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= $avgRating ?><?= $avgRating !== '—' ? '<span style="font-size:16px;font-weight:600;color:var(--pr-muted);"> / 5</span>' : '' ?></p>
                                <p class="pr-metric-sub"><?= ownerEscape($scopeHint) ?></p>
                            </div>
                        </article>

                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Total Reviews</span>
                                <span class="pr-metric-icon"><?= pr_icon('file-text') ?></span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $reviews['total']) ?></p>
                                <p class="pr-metric-sub"><?= $hasReviewFilters ? 'Matching current filters' : 'Verified Player reviews' ?></p>
                            </div>
                        </article>

                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Reviews Replied To</span>
                                <span class="pr-metric-icon"><?= pr_icon('message-square') ?></span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format($repliedCount) ?></p>
                                <p class="pr-metric-sub"><?= ownerEscape($scopeHint) ?></p>
                            </div>
                        </article>

                        <article class="pr-metric-card pr-metric-card--highlight">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Awaiting Reply</span>
                                <span class="pr-metric-icon"><?= pr_icon('clock') ?></span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format($awaitingCount) ?></p>
                                <p class="pr-metric-sub"><?= ownerEscape($scopeHint) ?></p>
                            </div>
                        </article>
                    </section>

                    <form method="get" class="pr-filter-bar pr-filter-bar--compact" style="margin-bottom:12px;">
                        <input type="hidden" name="view" value="reviews">
                        <input type="hidden" name="facility" value="<?= $facilityId ?>">
                        <?php if ($rating !== null): ?>
                            <input type="hidden" name="rating" value="<?= $rating ?>">
                        <?php endif; ?>
                        <label class="pr-field pr-field--grow">
                            <span class="pr-sr-only">Search Reviews</span>
                            <span class="pr-input-icon-wrap">
                                <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                                <input class="pr-input" name="search" maxlength="100" placeholder="Search by court, reference, or review text…" value="<?= ownerEscape($search) ?>">
                            </span>
                        </label>
                        <button class="pr-btn pr-btn--primary" type="submit">
                            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                            <span>Search</span>
                        </button>
                        <?php if ($hasReviewFilters): ?>
                            <a class="pr-btn pr-btn--ghost" href="?view=reviews&amp;facility=<?= $facilityId ?>">Reset</a>
                        <?php endif; ?>
                    </form>

                    <nav class="pr-pill-strip" aria-label="Quick rating filter">
                        <?php
                        $baseRevParams = ['view' => 'reviews', 'facility' => $facilityId] + ($search !== '' ? ['search' => $search] : []);
                        ?>
                        <a class="pr-pill-tab<?= $rating === null ? ' is-active' : '' ?>" href="?<?= ownerEscape(http_build_query($baseRevParams)) ?>">All Ratings</a>
                        <?php for ($score = 5; $score >= 1; --$score): ?>
                            <a class="pr-pill-tab<?= $rating === $score ? ' is-active' : '' ?>" href="?<?= ownerEscape(http_build_query($baseRevParams + ['rating' => $score])) ?>">
                                <?= $score ?> ★
                            </a>
                        <?php endfor; ?>
                    </nav>

                    <?php if (!$reviews['rows']): ?>
                        <section class="pr-card">
                            <?php if ($hasReviewFilters): ?>
                                <?php ownerEmptyState(
                                    'search',
                                    'No Matching Reviews',
                                    'No reservation reviews match your current search or rating filter.',
                                    [['label' => 'Reset Filters', 'href' => '?view=reviews&facility=' . $facilityId, 'variant' => 'secondary', 'icon' => 'rotate-ccw']]
                                ); ?>
                            <?php else: ?>
                                <?php ownerEmptyState(
                                    'star',
                                    'No Reviews Yet',
                                    'No reviews yet. Eligible Player reviews will appear here after completed reservations.'
                                ); ?>
                            <?php endif; ?>
                        </section>
                    <?php else: ?>
                        <div class="pr-review-list">
                            <?php foreach ($reviews['rows'] as $review): ?>
                                <?php
                                $revId = (int) $review['review_id'];
                                $score = max(1, min(5, (int) $review['rating']));
                                $isHidden = ($review['decision'] ?? null) === 'hidden';
                                ?>
                                <article class="pr-review-card">
                                    <div class="pr-review-head">
                                        <div class="pr-cell-entity">
                                            <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                                            <div>
                                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                                    <strong>Verified Player</strong>
                                                    <span class="pr-tag"><?= ownerEscape($review['court_name']) ?></span>
                                                </div>
                                                <span class="pr-ref-mono">
                                                    <?= ownerEscape($review['booking_reference']) ?> · <?= ownerEscape(ownerManilaTime($review['created_at'])) ?>
                                                </span>
                                            </div>
                                        </div>

                                        <?php if ($isHidden): ?>
                                            <span class="pr-badge pr-badge--neutral pr-badge--dot">Hidden by Moderation</span>
                                        <?php else: ?>
                                            <div class="pr-stars" role="img" aria-label="Rated <?= $score ?> out of 5 stars">
                                                <?php for ($s = 1; $s <= 5; ++$s): ?>
                                                    <?= pr_icon($s <= $score ? 'star-filled' : 'star', 'pr-icon pr-icon--sm' . ($s > $score ? ' is-empty' : '')) ?>
                                                <?php endfor; ?>
                                                <strong class="pr-mono" style="margin-left:5px;color:var(--pr-ink);font-size:13px;"><?= $score ?>.0</strong>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($isHidden): ?>
                                        <div class="pr-notice pr-notice--info" style="margin-bottom:0;">
                                            <?= pr_icon('shield-check') ?>
                                            <span>An Admin hid this review after moderation. Its content and reply are withheld.</span>
                                        </div>
                                    <?php else: ?>
                                        <p class="pr-review-body"><?= nl2br(ownerEscape($review['body'])) ?></p>

                                        <?php if ($review['owner_reply'] !== null): ?>
                                            <div class="pr-owner-reply">
                                                <span class="pr-owner-reply-label">
                                                    <?= pr_icon('message-square', 'pr-icon pr-icon--sm') ?>
                                                    <span>Your Owner Reply</span>
                                                </span>
                                                <p style="font-size:13.5px;color:var(--pr-ink);"><?= nl2br(ownerEscape($review['owner_reply'])) ?></p>
                                            </div>
                                        <?php endif; ?>

                                        <div class="pr-review-foot">
                                            <div>
                                                <?php if ($review['report_id'] !== null): ?>
                                                    <span class="pr-badge <?= $review['decision'] === null ? 'pr-badge--warn' : 'pr-badge--neutral' ?> pr-badge--dot">
                                                        <?= $review['decision'] === null ? 'Report awaiting Admin review' : 'Report dismissed by Admin' ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="pr-small"><?= $review['owner_reply'] === null ? 'You may post one reply to this review.' : 'Owner reply posted.' ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="pr-action-group">
                                                <?php if ($review['owner_reply'] === null): ?>
                                                    <button type="button" class="pr-btn pr-btn--primary pr-btn--sm" data-dialog-open="reply-dialog-<?= $revId ?>">
                                                        <?= pr_icon('message-square', 'pr-icon pr-icon--sm') ?>
                                                        <span>Reply</span>
                                                    </button>
                                                <?php endif; ?>
                                                <?php if ($review['report_id'] === null): ?>
                                                    <button type="button" class="pr-btn pr-btn--danger pr-btn--sm" data-dialog-open="report-dialog-<?= $revId ?>">
                                                        <?= pr_icon('flag', 'pr-icon pr-icon--sm') ?>
                                                        <span>Report Review</span>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <?php if ($review['owner_reply'] === null): ?>
                                            <dialog id="reply-dialog-<?= $revId ?>" class="pr-dialog" aria-labelledby="reply-dialog-<?= $revId ?>-title">
                                                <div class="pr-dialog-head">
                                                    <div>
                                                        <h3 id="reply-dialog-<?= $revId ?>-title">Reply to Review</h3>
                                                        <p class="pr-small" style="margin-top:2px;"><?= ownerEscape($review['court_name']) ?> · <?= $score ?>/5 · <?= ownerEscape($review['booking_reference']) ?></p>
                                                    </div>
                                                    <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog">
                                                        <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                                    </button>
                                                </div>
                                                <div class="pr-dialog-body">
                                                    <div class="pr-info-strip" style="display:block;">
                                                        <span class="pr-small" style="display:block;margin-bottom:4px;font-weight:600;color:var(--pr-ink);">Player Review</span>
                                                        <p style="font-size:13.5px;color:var(--pr-ink-secondary);"><?= nl2br(ownerEscape($review['body'])) ?></p>
                                                    </div>
                                                    <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                                                        <?php ownerActionFields('reply_to_review', 'review_id', $revId); ?>
                                                        <?php ownerFormFeedback(); ?>
                                                        <label class="pr-field">
                                                            <span>Your Reply (One reply allowed per review)</span>
                                                            <textarea class="pr-textarea" name="text" maxlength="1000" required placeholder="Write a polite, helpful response to the Player…"></textarea>
                                                        </label>
                                                        <div class="pr-form-actions">
                                                            <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>
                                                            <button type="submit" class="pr-btn pr-btn--primary">Submit Reply</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </dialog>
                                        <?php endif; ?>

                                        <?php if ($review['report_id'] === null): ?>
                                            <dialog id="report-dialog-<?= $revId ?>" class="pr-dialog" aria-labelledby="report-dialog-<?= $revId ?>-title">
                                                <div class="pr-dialog-head">
                                                    <div>
                                                        <h3 id="report-dialog-<?= $revId ?>-title">Report Review to Admin</h3>
                                                        <p class="pr-small" style="margin-top:2px;"><?= ownerEscape($review['court_name']) ?> · <?= ownerEscape($review['booking_reference']) ?></p>
                                                    </div>
                                                    <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog">
                                                        <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                                    </button>
                                                </div>
                                                <div class="pr-dialog-body">
                                                    <div class="pr-notice pr-notice--info" style="margin-bottom:0;">
                                                        <?= pr_icon('shield-check') ?>
                                                        <span>Owners cannot directly delete or hide Player reviews. Reported reviews are sent to an Admin for moderation.</span>
                                                    </div>
                                                    <form method="post" action="actions.php" class="pr-form-stack" data-owner-action data-confirm="Submit this review report for Admin moderation?">
                                                        <?php ownerActionFields('report_review', 'review_id', $revId); ?>
                                                        <?php ownerFormFeedback(); ?>
                                                        <label class="pr-field">
                                                            <span>Reason for Reporting</span>
                                                            <textarea class="pr-textarea" name="text" maxlength="500" required placeholder="Describe why this review violates policy (e.g. spam, abusive language, off-topic)…"></textarea>
                                                        </label>
                                                        <div class="pr-form-actions">
                                                            <button type="button" class="pr-btn pr-btn--secondary" data-dialog-close>Cancel</button>
                                                            <button type="submit" class="pr-btn pr-btn--danger-solid">Submit Report</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </dialog>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>

                        <?php if (($reviews['pages'] ?? 1) > 1 || ($reviews['total'] ?? 0) > 0): ?>
                            <section class="pr-card">
                                <?php ownerPagination($reviews, ['view' => 'reviews', 'facility' => $facilityId, 'search' => $search, 'rating' => $rating], 'page', 'Review pages', 'reviews'); ?>
                            </section>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <div id="pr-toast-stack" class="pr-toast-stack" aria-live="polite" aria-atomic="true"></div>
<?php dashboardLayoutEnd('owner', $account !== null); ?>

<?php if (!$error && $account !== null): ?>
<script>
    (() => {
        const globalFeedback = document.querySelector('#schedule-feedback');
        const globalFeedbackText = globalFeedback ? globalFeedback.querySelector('[data-feedback-text]') : null;
        const toastStack = document.querySelector('#pr-toast-stack');
        const TOAST_KEY = 'pr_owner_toast';

        const ACTION_TITLES = {
            create_court: ['Court Added Successfully', 'Court Could Not Be Added'],
            create_first_court: ['Court Added Successfully', 'Court Could Not Be Added'],
            edit_court: ['Court Updated Successfully', 'Court Could Not Be Updated'],
            delete_court: ['Court Deleted', 'Court Could Not Be Deleted'],
            set_court_status: ['Court Status Updated', 'Could Not Update Court Status'],
            save_weekly_hours: ['Weekly Schedule Saved', 'Schedule Could Not Be Saved'],
            save_date_hours: ['Special Date Saved', 'Special Date Could Not Be Saved'],
            remove_date_hours: ['Weekly Hours Restored', 'Could Not Restore Weekly Hours'],
            create_schedule: ['Time Slot Added Successfully', 'Time Slot Could Not Be Added'],
            block_schedule: ['Time Slot Blocked', 'Could Not Block Time Slot'],
            reopen_schedule: ['Time Slot Reopened', 'Could Not Reopen Time Slot'],
            mark_no_show: ['Reservation Marked No-Show', 'Could Not Mark No-Show'],
            verify_full_payment: ['On-Site Payment Recorded', 'Could Not Record On-Site Payment'],
            save_profile: ['Profile Updated', 'Could Not Update Profile'],
            change_password: ['Password Updated', 'Could Not Update Password'],
            save_facility_profile: ['Facility Info Saved', 'Could Not Save Facility Info'],
            publish_listing: ['Facility Published', 'Could Not Publish Facility'],
            save_payment_instructions: ['Payment Instructions Saved', 'Could Not Save Instructions'],
            save_no_show_grace: ['Grace Period Saved', 'Could Not Save Grace Period'],
        };

        const makeToastIcon = (type) => {
            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('viewBox', '0 0 24 24');
            svg.setAttribute('width', '16');
            svg.setAttribute('height', '16');
            svg.setAttribute('fill', 'none');
            svg.setAttribute('stroke', 'currentColor');
            svg.setAttribute('stroke-width', '2.2');
            svg.setAttribute('stroke-linecap', 'round');
            svg.setAttribute('stroke-linejoin', 'round');
            svg.setAttribute('aria-hidden', 'true');
            const p = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            p.setAttribute('d', type === 'success'
                ? 'M20 6L9 17l-5-5'
                : 'M12 8v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z');
            svg.appendChild(p);
            return svg;
        };

        const showToast = ({ type = 'success', title, message }) => {
            if (!toastStack) return;
            const toast = document.createElement('div');
            toast.className = `pr-toast${type === 'error' ? ' pr-toast--error' : ''}`;
            toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

            const badge = document.createElement('span');
            badge.className = 'pr-toast-badge';
            badge.appendChild(makeToastIcon(type));

            const body = document.createElement('div');
            body.className = 'pr-toast-body';
            const titleEl = document.createElement('strong');
            titleEl.className = 'pr-toast-title';
            titleEl.textContent = title || (type === 'success' ? 'Saved Successfully' : 'Action Failed');
            const msgEl = document.createElement('span');
            msgEl.className = 'pr-toast-msg';
            msgEl.textContent = message || '';
            body.append(titleEl, msgEl);

            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'pr-toast-close';
            closeBtn.setAttribute('aria-label', 'Dismiss confirmation');
            closeBtn.textContent = '×';
            closeBtn.style.fontSize = '18px';
            closeBtn.style.lineHeight = '1';

            const remove = () => {
                toast.classList.add('is-leaving');
                window.setTimeout(() => toast.remove(), 200);
            };
            closeBtn.addEventListener('click', remove);
            toast.append(badge, body, closeBtn);
            toastStack.appendChild(toast);

            let timer = window.setTimeout(remove, 5000);
            toast.addEventListener('mouseenter', () => window.clearTimeout(timer));
            toast.addEventListener('mouseleave', () => { timer = window.setTimeout(remove, 5000); });
        };

        // Display confirmation toast persisted across form redirect (e.g. after adding court or schedule)
        let showedToast = false;
        try {
            const rawToast = window.sessionStorage.getItem(TOAST_KEY);
            if (rawToast) {
                window.sessionStorage.removeItem(TOAST_KEY);
                const payload = JSON.parse(rawToast);
                if (payload && payload.message) {
                    showToast(payload);
                    showedToast = true;
                    const serverNotice = document.querySelector('[data-server-notice]');
                    if (serverNotice) serverNotice.hidden = true;
                }
            }
        } catch {}

        // Auto-dismiss fallback server notice after 5 seconds if no toast replaced it
        const fallbackNotice = !showedToast ? document.querySelector('[data-server-notice]') : null;
        if (fallbackNotice && !fallbackNotice.hidden) {
            window.setTimeout(() => { fallbackNotice.hidden = true; }, 5000);
        }

        // Dismiss buttons for inline form alerts and server notices
        document.addEventListener('click', (event) => {
            const dismissFeedback = event.target.closest('[data-dismiss-feedback]');
            if (dismissFeedback) {
                const box = dismissFeedback.closest('[data-form-feedback]');
                if (box) box.hidden = true;
                return;
            }
            const dismissNotice = event.target.closest('[data-dismiss-notice]');
            if (dismissNotice) {
                const notice = dismissNotice.closest('[data-server-notice]');
                if (notice) notice.hidden = true;
            }
        });

        // Clear stale inline errors whenever opening the Add Court modal
        document.querySelectorAll('[data-dialog-open="add-court-modal"]').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('#add-court-modal [data-form-feedback]').forEach((el) => { el.hidden = true; });
            });
        });

        const showFormError = (form, message, title) => {
            const inline = form.querySelector('[data-form-feedback]');
            const inlineTitle = inline ? inline.querySelector('[data-form-feedback-title]') : null;
            const inlineText = inline ? inline.querySelector('[data-form-feedback-text]') : null;
            const inOpenDialog = !!form.closest('dialog.pr-dialog[open]');
            if (inline && inlineText) {
                inline.classList.remove('pr-inline-feedback--success');
                if (inlineTitle) {
                    inlineTitle.textContent = title || 'Action Could Not Be Completed';
                    inlineTitle.hidden = false;
                }
                inlineText.textContent = message;
                inline.hidden = false;
                inline.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                if (!inOpenDialog) {
                    showToast({ type: 'error', title: title || 'Action Could Not Be Completed', message });
                }
                return;
            }
            if (!inOpenDialog) {
                showToast({ type: 'error', title: title || 'Action Could Not Be Completed', message });
            }
            if (globalFeedback && globalFeedbackText) {
                globalFeedbackText.textContent = message;
                globalFeedback.hidden = false;
                globalFeedback.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        };

        document.querySelectorAll('[data-cancellation-preview]').forEach((form) => {
            const category = form.elements.cancellation_category;
            const rule = form.elements.misconduct_rule;
            const field = form.querySelector('[data-misconduct-rule]');
            const preview = form.querySelector('[data-refund-preview]');
            const reason = form.elements.reason;
            const update = () => {
                const misconduct = category.value === 'misconduct';
                field.hidden = !misconduct;
                rule.disabled = !misconduct;
                const withheld = misconduct && rule.value && form.dataset.existingRefund === '0'
                    && Date.now() >= Number(form.dataset.slotStart);
                preview.textContent = withheld ? form.dataset.zeroRefund : form.dataset.refundBalance;
            };
            category.addEventListener('change', update);
            rule.addEventListener('change', update);
            reason.addEventListener('input', () => reason.setCustomValidity(reason.value.trim() ? '' : 'Enter a detailed reason.'));
            update();
            const untilStart = Number(form.dataset.slotStart) - Date.now();
            if (untilStart > 0 && untilStart <= 2147483647) window.setTimeout(update, untilStart);
        });

        document.querySelectorAll('[data-cancel-until]').forEach((form) => {
            const removeAtSlotEnd = () => {
                const remaining = Number(form.dataset.cancelUntil) - Date.now();
                if (remaining <= 0) form.remove();
                else window.setTimeout(removeAtSlotEnd, Math.min(remaining, 2147483647));
            };
            removeAtSlotEnd();
        });

        document.addEventListener('submit', async (event) => {
            const form = event.target;
            if (!(form instanceof HTMLFormElement) || !form.matches('[data-schedule-action], [data-owner-action]')) return;
            event.preventDefault();
            if (form.hasAttribute('data-cancellation-preview') && !form.elements.reason.value.trim()) {
                form.elements.reason.setCustomValidity('Enter a detailed reason.');
                form.elements.reason.reportValidity();
                return;
            }
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
            if (form.dataset.cancelUntil && Date.now() >= Number(form.dataset.cancelUntil)) {
                form.remove();
                showToast({ type: 'error', title: 'Cancellation Closed', message: 'The scheduled slot has ended.' });
                return;
            }
            const actionName = form.querySelector('input[name="action"]')?.value || '';
            const [successTitle, errorTitle] = ACTION_TITLES[actionName] || ['Changes Saved', 'Action Could Not Be Completed'];
            const button = form.querySelector('button[type="submit"]');
            const inline = form.querySelector('[data-form-feedback]');
            if (button) {
                button.disabled = true;
                button.classList.add('is-loading');
            }
            if (inline) inline.hidden = true;
            if (globalFeedback) globalFeedback.hidden = true;
            try {
                const response = await fetch(form.getAttribute('action'), {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'application/json' }
                });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'The request could not be completed.');
                try {
                    window.sessionStorage.setItem(TOAST_KEY, JSON.stringify({
                        type: 'success',
                        title: successTitle,
                        message: result.message || 'Saved successfully.',
                    }));
                } catch {}
                window.location.assign(result.redirect);
            } catch (error) {
                const msg = error instanceof SyntaxError ? 'The request could not be completed. Please try again.' : error.message;
                showFormError(form, msg, errorTitle);
                if (button) {
                    button.disabled = false;
                    button.classList.remove('is-loading');
                }
            }
        });

        // Court form: live pricing/deposit calculator + progressive disclosure for disable conflict handling
        document.querySelectorAll('[data-court-form]').forEach((courtForm) => {
            const rateInput = courtForm.querySelector('[data-rate-input]');
            const depInput = courtForm.querySelector('[data-deposit-input]');
            const pRate = courtForm.querySelector('[data-preview-rate]');
            const pDep = courtForm.querySelector('[data-preview-deposit]');
            const pBal = courtForm.querySelector('[data-preview-balance]');
            const fmtPeso = (n) => '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            const updatePricingPreview = () => {
                if (!rateInput || !pRate || !pDep || !pBal) return;
                const rate = Math.max(0, parseFloat(rateInput.value) || 0);
                const depRaw = depInput ? depInput.value.trim() : '';
                pRate.textContent = fmtPeso(rate);
                if (rate <= 0) {
                    pDep.textContent = 'Free (₱0.00)';
                    pBal.textContent = '₱0.00';
                    return;
                }
                if (depRaw === '') {
                    pDep.textContent = 'Platform default';
                    pBal.textContent = 'Calculated at booking';
                    return;
                }
                const pct = Math.max(0, Math.min(100, parseInt(depRaw, 10) || 0));
                const depAmt = Math.round(rate * pct) / 100;
                const balAmt = Math.max(0, Math.round((rate - depAmt) * 100) / 100);
                pDep.textContent = `${fmtPeso(depAmt)} (${pct}%)`;
                pBal.textContent = fmtPeso(balAmt);
            };
            rateInput?.addEventListener('input', updatePricingPreview);
            depInput?.addEventListener('input', updatePricingPreview);

            const photoBox = courtForm.querySelector('[data-court-photo-box]');
            const photoInput = courtForm.querySelector('[data-court-photo-input]');
            const photoGrid = courtForm.querySelector('[data-court-photo-grid]');
            const photoClear = courtForm.querySelector('[data-court-photo-clear]');
            const photoNote = courtForm.querySelector('[data-court-photo-note]');
            const photoCount = courtForm.querySelector('[data-court-photo-count]');
            const removedInputsWrap = courtForm.querySelector('[data-removed-photo-inputs]');
            if (photoBox && photoInput && photoGrid) {
                const maxPhotos = parseInt(photoBox.getAttribute('data-max-photos') || '6', 10);
                const defaultNote = photoNote ? photoNote.textContent : '';
                const allowed = ['image/jpeg', 'image/png', 'image/webp'];
                let queuedFiles = [];
                let previewUrls = [];
                const removedIds = new Set();

                const activeExistingCount = () =>
                    photoGrid.querySelectorAll('[data-existing-photo-tile]:not(.is-removed)').length;

                const syncInputFiles = () => {
                    if (typeof DataTransfer === 'undefined') return;
                    const dt = new DataTransfer();
                    queuedFiles.forEach((f) => dt.items.add(f));
                    photoInput.files = dt.files;
                };

                const renderGalleryState = (noteOverride = null) => {
                    previewUrls.forEach((u) => URL.revokeObjectURL(u));
                    previewUrls = [];
                    photoGrid.querySelectorAll('[data-new-photo-tile]').forEach((el) => el.remove());

                    queuedFiles.forEach((file, idx) => {
                        const url = URL.createObjectURL(file);
                        previewUrls.push(url);
                        const tile = document.createElement('div');
                        tile.className = 'pr-photo-tile';
                        tile.setAttribute('data-new-photo-tile', String(idx));
                        const img = document.createElement('img');
                        img.src = url;
                        img.alt = file.name;
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'pr-photo-tile-remove';
                        btn.title = 'Remove photo';
                        btn.setAttribute('aria-label', `Remove ${file.name}`);
                        btn.textContent = '×';
                        btn.addEventListener('click', () => {
                            queuedFiles.splice(idx, 1);
                            syncInputFiles();
                            renderGalleryState();
                        });
                        tile.append(img, btn);
                        if (activeExistingCount() === 0 && idx === 0) {
                            const badge = document.createElement('span');
                            badge.className = 'pr-photo-tile-badge';
                            badge.textContent = 'Cover';
                            tile.appendChild(badge);
                        }
                        photoGrid.appendChild(tile);
                    });

                    if (removedInputsWrap) {
                        removedInputsWrap.textContent = '';
                        removedIds.forEach((id) => {
                            const hidden = document.createElement('input');
                            hidden.type = 'hidden';
                            hidden.name = 'remove_photo_ids[]';
                            hidden.value = String(id);
                            removedInputsWrap.appendChild(hidden);
                        });
                    }

                    const totalCount = activeExistingCount() + queuedFiles.length;
                    photoGrid.hidden = photoGrid.children.length === 0;
                    if (photoCount) photoCount.textContent = `${totalCount} / ${maxPhotos} photos`;
                    if (photoClear) photoClear.hidden = queuedFiles.length === 0;
                    if (photoNote) photoNote.textContent = noteOverride || defaultNote;
                };

                photoGrid.querySelectorAll('[data-toggle-remove-photo]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const id = btn.getAttribute('data-toggle-remove-photo');
                        const tile = btn.closest('[data-existing-photo-tile]');
                        if (!id || !tile) return;
                        if (removedIds.has(id)) {
                            if (activeExistingCount() + queuedFiles.length >= maxPhotos) {
                                if (photoNote) photoNote.textContent = `Maximum of ${maxPhotos} photos reached. Remove one first.`;
                                return;
                            }
                            removedIds.delete(id);
                            tile.classList.remove('is-removed');
                            btn.textContent = '×';
                            btn.title = 'Remove photo';
                        } else {
                            removedIds.add(id);
                            tile.classList.add('is-removed');
                            btn.textContent = 'Undo';
                            btn.title = 'Keep photo';
                        }
                        renderGalleryState();
                    });
                });

                photoInput.addEventListener('change', () => {
                    const incoming = Array.from(photoInput.files || []);
                    if (!incoming.length) return;
                    let warning = null;
                    for (const file of incoming) {
                        if (activeExistingCount() + queuedFiles.length >= maxPhotos) {
                            warning = `Only up to ${maxPhotos} photos are allowed per court.`;
                            break;
                        }
                        if (file.type && !allowed.includes(file.type)) {
                            warning = 'Some files were skipped. Use JPG, PNG, or WebP only.';
                            continue;
                        }
                        if (file.size > 5 * 1024 * 1024) {
                            warning = 'Some files were skipped. Max size is 5 MB per photo.';
                            continue;
                        }
                        queuedFiles.push(file);
                    }
                    syncInputFiles();
                    renderGalleryState(warning);
                });

                photoClear?.addEventListener('click', () => {
                    queuedFiles = [];
                    syncInputFiles();
                    renderGalleryState();
                });
            }

            document.querySelectorAll('[data-carousel]').forEach((carousel) => {
                if (carousel.dataset.carouselBound === '1') return;
                carousel.dataset.carouselBound = '1';
                const track = carousel.querySelector('[data-carousel-track]');
                const slides = track ? Array.from(track.children) : [];
                if (slides.length <= 1) return;
                let index = 0;
                const counter = carousel.querySelector('[data-carousel-counter]');
                const dots = Array.from(carousel.querySelectorAll('[data-carousel-dot]'));
                const thumbs = Array.from(carousel.querySelectorAll('[data-carousel-thumb]'));
                const goTo = (next) => {
                    index = (next + slides.length) % slides.length;
                    track.style.transform = `translateX(-${index * 100}%)`;
                    if (counter) counter.textContent = `${index + 1} / ${slides.length}`;
                    dots.forEach((d, i) => d.setAttribute('aria-selected', String(i === index)));
                    thumbs.forEach((t, i) => t.setAttribute('aria-selected', String(i === index)));
                };
                carousel.querySelector('[data-carousel-prev]')?.addEventListener('click', () => goTo(index - 1));
                carousel.querySelector('[data-carousel-next]')?.addEventListener('click', () => goTo(index + 1));
                dots.forEach((d, i) => d.addEventListener('click', () => goTo(i)));
                thumbs.forEach((t, i) => t.addEventListener('click', () => goTo(i)));
            });

            const statusSelect = courtForm.querySelector('[data-court-status-select]');
            const disablePanel = courtForm.querySelector('[data-disable-panel]');
            const disableMode = courtForm.querySelector('[data-disable-mode]');
            const reasonWrap = courtForm.querySelector('[data-disable-reason-wrap]');
            const initialStatus = courtForm.getAttribute('data-initial-status');
            if (statusSelect && disablePanel) {
                const syncDisablePanel = () => {
                    const disabling = initialStatus === 'Active' && statusSelect.value !== 'Active';
                    disablePanel.hidden = !disabling;
                    if (!disabling && disableMode) {
                        disableMode.value = '';
                        if (reasonWrap) reasonWrap.hidden = true;
                    }
                };
                statusSelect.addEventListener('change', syncDisablePanel);
                disableMode?.addEventListener('change', () => {
                    if (reasonWrap) reasonWrap.hidden = disableMode.value !== 'cancel';
                });
                syncDisablePanel();
            }
        });

        // Schedule Studio: segmented tabs, live in-modal court switcher, weekly switches/quick-fill, and special date sync
        const studio = document.querySelector('[data-schedule-studio]');
        if (studio) {
            const isModal = studio.dataset.scheduleModal === '1';
            const canManage = studio.dataset.canManage !== '0';
            const csrfToken = studio.dataset.csrf || '';
            let courtCalendars = {};
            if (isModal && studio.dataset.courtCalendars) {
                try { courtCalendars = JSON.parse(studio.dataset.courtCalendars); } catch {}
            }

            const tabs = Array.from(studio.querySelectorAll('[role="tab"]'));
            const panels = Array.from(studio.querySelectorAll('[role="tabpanel"]'));
            const activateScheduleTab = (targetId) => {
                const match = tabs.find((t) => t.getAttribute('data-tab-target') === targetId);
                if (!match) return;
                tabs.forEach((t) => {
                    const selected = t === match;
                    t.setAttribute('aria-selected', String(selected));
                    t.tabIndex = selected ? 0 : -1;
                });
                panels.forEach((p) => { p.hidden = p.id !== targetId; });
            };
            tabs.forEach((tab, idx) => {
                tab.addEventListener('click', () => activateScheduleTab(tab.getAttribute('data-tab-target')));
                tab.addEventListener('keydown', (e) => {
                    if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
                    e.preventDefault();
                    const next = tabs[(idx + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
                    activateScheduleTab(next.getAttribute('data-tab-target'));
                    next.focus();
                });
            });

            const hourNum = (val) => (val && /^\d{2}:00$/.test(val) ? parseInt(val.slice(0, 2), 10) : null);
            const syncDayRow = (day) => {
                const row = studio.querySelector(`[data-day-row="${day}"]`);
                const toggle = studio.querySelector(`[data-day-toggle="${day}"]`);
                const openSel = studio.querySelector(`[data-day-open="${day}"]`);
                const closeSel = studio.querySelector(`[data-day-close="${day}"]`);
                const countEl = studio.querySelector(`[data-day-count="${day}"]`);
                if (!row || !openSel || !closeSel || !countEl) return;
                const o = hourNum(openSel.value);
                const c = hourNum(closeSel.value);
                const open = o !== null && c !== null;
                row.classList.toggle('is-closed', !open);
                if (toggle) toggle.checked = open;
                if (!open) {
                    countEl.textContent = 'Closed';
                } else if (c <= o) {
                    countEl.textContent = 'Check hrs';
                } else {
                    const n = c - o;
                    countEl.textContent = `${n} slot${n === 1 ? '' : 's'}`;
                }
            };

            const applyCourtCalendar = (courtId) => {
                const key = String(courtId);
                const data = courtCalendars[key];
                if (!data) return;
                const switchSel = studio.querySelector('[data-schedule-court-switch]');
                if (switchSel && switchSel.value !== key) switchSel.value = key;
                studio.querySelectorAll('input[name="court_id"]').forEach((inp) => { inp.value = key; });
                studio.querySelectorAll('[data-schedule-court-name]').forEach((el) => { el.textContent = data.name; });
                studio.querySelectorAll('[data-form-feedback]').forEach((el) => { el.hidden = true; });
                for (let d = 1; d <= 7; d++) {
                    const dayCfg = data.weekly?.[d] || { open: '', close: '' };
                    const o = studio.querySelector(`[data-day-open="${d}"]`);
                    const c = studio.querySelector(`[data-day-close="${d}"]`);
                    if (o && c) {
                        o.value = dayCfg.open || '';
                        c.value = dayCfg.close || '';
                        syncDayRow(d);
                    }
                }
                const listWrap = studio.querySelector('[data-override-list]');
                const itemsWrap = studio.querySelector('[data-override-items]');
                if (listWrap && itemsWrap) {
                    itemsWrap.textContent = '';
                    const dates = Array.isArray(data.dates) ? data.dates : [];
                    listWrap.hidden = dates.length === 0;
                    dates.forEach((row) => {
                        const form = document.createElement('form');
                        form.method = 'post';
                        form.action = 'actions.php';
                        form.className = 'pr-override-item';
                        form.setAttribute('data-owner-action', '');
                        [['csrf_token', csrfToken], ['action', 'remove_date_hours'], ['court_id', key], ['local_date', row.local_date]].forEach(([n, v]) => {
                            const h = document.createElement('input');
                            h.type = 'hidden';
                            h.name = n;
                            h.value = v;
                            form.appendChild(h);
                        });
                        const left = document.createElement('div');
                        left.style.cssText = 'display:flex;align-items:center;gap:10px;flex-wrap:wrap;';
                        const dateEl = document.createElement('strong');
                        dateEl.className = 'pr-mono';
                        dateEl.textContent = row.local_date;
                        const badge = document.createElement('span');
                        badge.className = row.closed ? 'pr-badge pr-badge--danger pr-badge--dot' : 'pr-badge pr-badge--info pr-badge--dot pr-mono';
                        badge.textContent = row.label;
                        left.append(dateEl, badge);
                        const btn = document.createElement('button');
                        btn.className = 'pr-btn pr-btn--secondary pr-btn--sm';
                        btn.type = 'submit';
                        btn.disabled = !canManage;
                        btn.textContent = 'Restore Weekly';
                        form.append(left, btn);
                        itemsWrap.appendChild(form);
                    });
                }
            };

            const courtSwitch = studio.querySelector('[data-schedule-court-switch]');
            courtSwitch?.addEventListener('change', () => {
                if (isModal) {
                    applyCourtCalendar(courtSwitch.value);
                    return;
                }
                const fac = courtSwitch.getAttribute('data-facility-id');
                const url = new URL(window.location.href);
                url.searchParams.set('view', 'schedules');
                url.searchParams.set('mode', 'add');
                if (fac) url.searchParams.set('facility', fac);
                url.searchParams.set('court', courtSwitch.value);
                window.location.assign(url.toString());
            });

            if (isModal) {
                document.querySelectorAll('[data-open-schedule-modal]').forEach((trigger) => {
                    trigger.addEventListener('click', () => {
                        const parentDialog = trigger.closest('dialog.pr-dialog');
                        if (parentDialog && parentDialog.id !== 'add-schedule-modal' && parentDialog.open) {
                            parentDialog.close();
                        }
                        const courtId = trigger.getAttribute('data-schedule-court');
                        if (courtId) applyCourtCalendar(courtId);
                        const targetTab = trigger.getAttribute('data-schedule-tab') || 'panel-weekly';
                        activateScheduleTab(targetTab);
                        const targetDate = trigger.getAttribute('data-schedule-date');
                        const dateInput = studio.querySelector('[data-date-schedule-form] input[name="local_date"]');
                        if (dateInput && targetDate !== null) dateInput.value = targetDate;
                    });
                });
            }

            for (let d = 1; d <= 7; d++) {
                const toggle = studio.querySelector(`[data-day-toggle="${d}"]`);
                const openSel = studio.querySelector(`[data-day-open="${d}"]`);
                const closeSel = studio.querySelector(`[data-day-close="${d}"]`);
                toggle?.addEventListener('change', () => {
                    if (!openSel || !closeSel) return;
                    if (toggle.checked) {
                        if (!openSel.value) openSel.value = '08:00';
                        if (!closeSel.value) closeSel.value = '20:00';
                    } else {
                        openSel.value = '';
                        closeSel.value = '';
                    }
                    syncDayRow(d);
                });
                openSel?.addEventListener('change', () => syncDayRow(d));
                closeSel?.addEventListener('change', () => syncDayRow(d));
            }

            studio.querySelectorAll('[data-copy-monday]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const monOpen = studio.querySelector('[data-day-open="1"]')?.value ?? '';
                    const monClose = studio.querySelector('[data-day-close="1"]')?.value ?? '';
                    const limit = btn.getAttribute('data-copy-monday') === 'weekdays' ? 5 : 7;
                    for (let d = 2; d <= limit; d++) {
                        const o = studio.querySelector(`[data-day-open="${d}"]`);
                        const c = studio.querySelector(`[data-day-close="${d}"]`);
                        if (o && c) { o.value = monOpen; c.value = monClose; syncDayRow(d); }
                    }
                });
            });

            studio.querySelector('[data-close-weekends]')?.addEventListener('click', () => {
                for (const d of [6, 7]) {
                    const o = studio.querySelector(`[data-day-open="${d}"]`);
                    const c = studio.querySelector(`[data-day-close="${d}"]`);
                    if (o && c) { o.value = ''; c.value = ''; syncDayRow(d); }
                }
            });

            const dateForm = studio.querySelector('[data-date-schedule-form]');
            if (dateForm) {
                const statusSelect = dateForm.querySelector('[data-date-status-mode]');
                const hoursWrap = dateForm.querySelector('[data-date-hours-wrap]');
                const opensSelect = dateForm.querySelector('[data-date-opens]');
                const closesSelect = dateForm.querySelector('[data-date-closes]');
                if (statusSelect && opensSelect && closesSelect) {
                    const syncOverride = () => {
                        const closed = statusSelect.value === 'closed';
                        if (hoursWrap) hoursWrap.hidden = closed;
                        if (closed) {
                            opensSelect.value = '';
                            closesSelect.value = '';
                        } else {
                            if (!opensSelect.value) opensSelect.value = '08:00';
                            if (!closesSelect.value) closesSelect.value = '20:00';
                        }
                    };
                    statusSelect.addEventListener('change', syncOverride);
                    opensSelect.addEventListener('change', () => {
                        if (opensSelect.value === '' && closesSelect.value === '') statusSelect.value = 'closed';
                    });
                    closesSelect.addEventListener('change', () => {
                        if (opensSelect.value === '' && closesSelect.value === '') statusSelect.value = 'closed';
                    });
                }
            }
        }

        // Settings Studio: 3-tab switcher with keyboard support & sessionStorage persistence across saves
        const settingsStudio = document.querySelector('[data-settings-studio]');
        if (settingsStudio) {
            const sTabs = Array.from(settingsStudio.querySelectorAll('[data-settings-tab]'));
            const sPanels = Array.from(settingsStudio.querySelectorAll('[role="tabpanel"]'));
            const storageKey = 'pr_owner_settings_tab';

            const activateSettingsTab = (targetId, persist = true) => {
                const match = sTabs.find((t) => t.getAttribute('data-settings-tab') === targetId);
                if (!match) return;
                sTabs.forEach((t) => {
                    const selected = t === match;
                    t.setAttribute('aria-selected', String(selected));
                    t.tabIndex = selected ? 0 : -1;
                });
                sPanels.forEach((p) => { p.hidden = p.id !== targetId; });
                if (persist) {
                    try { window.sessionStorage.setItem(storageKey, targetId); } catch {}
                }
            };

            sTabs.forEach((tab, idx) => {
                tab.addEventListener('click', () => activateSettingsTab(tab.getAttribute('data-settings-tab')));
                tab.addEventListener('keydown', (e) => {
                    if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
                    e.preventDefault();
                    const next = sTabs[(idx + (e.key === 'ArrowRight' ? 1 : -1) + sTabs.length) % sTabs.length];
                    activateSettingsTab(next.getAttribute('data-settings-tab'));
                    next.focus();
                });
            });

            if (new URLSearchParams(window.location.search).get('tab') === 'facility') {
                activateSettingsTab('spanel-facility');
            } else {
                try {
                    const savedTab = window.sessionStorage.getItem(storageKey);
                    if (savedTab) activateSettingsTab(savedTab, false);
                } catch {}
            }
        }

        // Court quick availability switch (set_court_status)
        document.querySelectorAll('[data-court-quick-toggle]').forEach((checkbox) => {
            checkbox.addEventListener('change', () => {
                const form = checkbox.closest('form');
                if (form) form.requestSubmit();
            });
        });

        // Auto-open focused reservation dialog when navigating from Dashboard
        const autoDialog = document.querySelector('dialog.pr-dialog[data-auto-open="true"]');
        if (autoDialog && typeof autoDialog.showModal === 'function' && !autoDialog.open) {
            autoDialog.showModal();
        }
    })();
</script>
<?php if ($view === 'settings' && $facility && $canManage): ?>
    <script src="../assets/js/owner_facility_location.js" defer></script>
<?php endif; ?>
<?php endif; ?>
</body>
</html>
