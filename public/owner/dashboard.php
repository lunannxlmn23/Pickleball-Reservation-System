<?php

require_once __DIR__ . '/../../app/owner/schedule_calendar.php';
require_once __DIR__ . '/../../app/views/owner/controls.php';
require_once __DIR__ . '/../../app/shared/notifications.php';
require_once __DIR__ . '/../../app/shared/reviews.php';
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
                Showing 0 <?= ownerEscape($noun) ?>
            <?php else: ?>
                Showing <?= number_format($start) ?> to <?= number_format($end) ?> of <?= number_format($total) ?> <?= ownerEscape($noun) ?>
            <?php endif; ?>
        </span>
        <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
            <?php if ($extraLinkHref !== null && $extraLinkLabel !== null): ?>
                <a href="<?= ownerEscape($extraLinkHref) ?>" style="font-weight:600;"><?= ownerEscape($extraLinkLabel) ?></a>
            <?php endif; ?>
            <?php if ($pages > 1): ?>
                <nav class="pr-pagination" aria-label="<?= ownerEscape($label) ?>">
                    <?php if ($page > 1): ?>
                        <a class="pr-page-btn" aria-label="Previous page" href="?<?= ownerEscape(http_build_query(array_replace($cleanParams, [$key => $page - 1]))) ?>">
                            <?= pr_icon('chevron-left', 'pr-icon pr-icon--sm') ?>
                        </a>
                    <?php endif; ?>
                    <?php for ($p = max(1, $page - 1); $p <= min($pages, $page + 1); $p++): ?>
                        <a class="pr-page-btn<?= $p === $page ? ' is-active' : '' ?>" <?= $p === $page ? 'aria-current="page"' : '' ?>
                           href="?<?= ownerEscape(http_build_query(array_replace($cleanParams, [$key => $p]))) ?>"><?= $p ?></a>
                    <?php endfor; ?>
                    <?php if ($page < $pages): ?>
                        <a class="pr-page-btn" aria-label="Next page" href="?<?= ownerEscape(http_build_query(array_replace($cleanParams, [$key => $page + 1]))) ?>">
                            <?= pr_icon('chevron-right', 'pr-icon pr-icon--sm') ?>
                        </a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    </footer>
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
        'search', 'status', 'from', 'to', 'page', 'type', 'rating', 'reservation', 'mode'])) {
        throw new OwnerError('This dashboard does not recognize that request.', 400);
    }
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
    if ($facility) {
        $facilityId = (int) $facility['facility_id'];
        $courts = array_column(ownerCourts($db, $ownerId, $facilityId), null, 'court_id');
        if ($selectedCourt !== null && !isset($courts[$selectedCourt])) {
            throw new OwnerError('Court not available.', 404);
        }
        $activeCourtsCount = count(array_filter($courts, static fn (array $c): bool => $c['court_status'] === 'Active'));
        $grace = (int) $facility['no_show_grace_minutes'];
        if ($view === 'settings') {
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
            $courtPage = ownerCourtPage($db, $ownerId, $facilityId, $search, $reportStatus, $courtType, $reportPage);
        }
        if ($view === 'schedules') {
            $schedules = ownerSchedules($db, $ownerId, $facilityId, $schedulePage, $selectedCourt, $date, $search);
            $calendarCourt = $selectedCourt ?? array_key_first($courts);
            if ($calendarCourt !== null) {
                $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
                $calendar = ownerCalendarSettings($db, $ownerId, $calendarCourt, $today);
            }
        }
        if ($view === 'reservations' || $view === 'dashboard') {
            $reservations = ownerReservations($db, $ownerId, $facilityId, $reservationPage,
                $view === 'dashboard' || $reservationStatus === '' ? null : $reservationStatus,
                $view === 'reservations' ? $selectedCourt : null, $view === 'reservations' ? $date : null,
                $view === 'reservations' ? $search : '', $view === 'dashboard' ? 5 : 20, $focusedReservation);
            if ($focusedReservation !== null && !$reservations['rows']) {
                throw new OwnerError('Reservation not available.', 404);
            }
        }
        if ($view === 'dashboard') {
            $metrics = ownerDashboardMetrics($db, $ownerId, $facilityId, $grace);
            $portfolio = ownerPortfolioMetrics($db, $ownerId);
        }
        if (in_array($view, ['refunds_due', 'earnings'], true)) {
            [$reportTotals, $report] = ownerFinancialReport($db, $ownerId, $facilityId, $view === 'refunds_due',
                ['page' => $reportPage, 'search' => $search, 'status' => $reportStatus] + $reportDates);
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

$pageMeta = [
    'dashboard' => ['Owner Dashboard', 'Overview of bookings, active sessions, and court availability across your assigned facilities.'],
    'reservations' => ['Reservations', 'Verify manual deposit receipts, record attendance, and manage facility bookings.'],
    'courts' => ['Manage Courts', 'View and configure courts, hourly pricing, deposit percentages, and availability status.'],
    'schedules' => ['Manage Schedules', 'Configure court operating hours, date overrides, closures, and one-hour time slots.'],
    'refunds_due' => ['Refunds Due', 'Track outstanding manual refunds and record completed transfer references.'],
    'earnings' => ['Recorded Payments', 'Summary of manually verified reservation payments and completed refunds.'],
    'settings' => ['Settings', 'Manage your Owner account, facility information, publication readiness, and payment instructions.'],
    'reviews' => ['Reviews', 'Read verified Player reviews for this facility, reply once, or report inappropriate content.'],
];
[$pageTitle, $pageSub] = $pageMeta[$view] ?? ['Owner Dashboard', 'Facility operations'];
if ($view === 'courts' && $mode === 'add') {
    $pageTitle = 'Add Court';
    $pageSub = 'Create a new pickleball court with hourly pricing, deposit settings, and availability status.';
} elseif ($view === 'courts' && $mode === 'edit') {
    $pageTitle = 'Edit Court';
    $pageSub = 'Update court name, hourly rate, deposit rules, or availability status.';
} elseif ($view === 'schedules' && $mode === 'add') {
    $pageTitle = 'Add Schedule';
    $pageSub = 'Configure date-specific operating hours, full-day closures, or weekly schedules.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ownerEscape($pageTitle) ?> | PickleReserve</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .amount-unknown {
            color: var(--pr-muted);
            font-style: italic;
            font-size: 12.5px;
        }
        .receipt-link {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-top: 4px;
            font-size: 12.5px;
            font-weight: 600;
        }
        .schedule-inline {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: flex-end;
            gap: 6px;
        }
        .schedule-inline .pr-input {
            min-height: 36px;
            padding: 4px 10px;
            width: 175px;
            font-size: 12.5px;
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
<body class="pr-app">
<?php dashboardLayoutStart('owner', $view, $account !== null, $facility ? ['facility' => $facilityId] : [], $account['fullname'] ?? null, $notifications ?? null); ?>
    <div class="pr-wrap">
        <?php if ($view !== 'dashboard'): ?>
            <div class="pr-page-head">
                <div>
                    <h1 class="pr-page-title"><?= ownerEscape($pageTitle) ?></h1>
                    <p class="pr-page-subtitle"><?= ownerEscape($pageSub) ?></p>
                </div>
                <?php if ($facility && !$error): ?>
                    <?php if ($view === 'courts' && $mode === ''): ?>
                        <a class="pr-btn pr-btn--primary" href="?view=courts&amp;facility=<?= $facilityId ?>&amp;mode=add">
                            <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                            <span>Add Court</span>
                        </a>
                    <?php elseif ($view === 'courts' && $mode !== ''): ?>
                        <a class="pr-btn pr-btn--secondary" href="?view=courts&amp;facility=<?= $facilityId ?>">
                            <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                            <span>Back to Courts</span>
                        </a>
                    <?php elseif ($view === 'schedules' && $mode === ''): ?>
                        <a class="pr-btn pr-btn--primary" href="?<?= ownerEscape(http_build_query(array_filter(['view' => 'schedules', 'facility' => $facilityId, 'mode' => 'add', 'court' => $selectedCourt]))) ?>">
                            <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                            <span>Add Schedule</span>
                        </a>
                    <?php elseif ($view === 'schedules' && $mode === 'add'): ?>
                        <a class="pr-btn pr-btn--secondary" href="?<?= ownerEscape(http_build_query(array_filter(['view' => 'schedules', 'facility' => $facilityId, 'court' => $selectedCourt]))) ?>">
                            <?= pr_icon('arrow-left', 'pr-icon pr-icon--sm') ?>
                            <span>Back to Schedules</span>
                        </a>
                    <?php elseif ($view === 'reservations'): ?>
                        <a class="pr-btn pr-btn--secondary" href="?view=refunds_due&amp;facility=<?= $facilityId ?>">
                            <?= pr_icon('credit-card', 'pr-icon pr-icon--sm') ?>
                            <span>Refunds Due</span>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <h1 class="pr-sr-only">Owner Dashboard</h1>
        <?php endif; ?>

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

            <?php if ($view === 'settings'): ?>
                <div class="pr-two-col" style="margin-bottom:20px;">
                    <section class="pr-card pr-card-body" aria-labelledby="owner-profile-heading">
                        <div class="pr-profile-banner">
                            <span class="pr-profile-circle"><?= pr_icon('user', 'pr-icon pr-icon--lg') ?></span>
                            <div>
                                <h2 id="owner-profile-heading" style="font-size:17px;">Profile Information</h2>
                                <span class="pr-small">Update your Owner account name, username, and email address.</span>
                            </div>
                        </div>

                        <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                            <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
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
                    </section>

                    <section class="pr-card pr-card-body" aria-labelledby="owner-password-heading">
                        <h2 id="owner-password-heading" style="font-size:17px;margin-bottom:4px;">Change Password</h2>
                        <p class="pr-small" style="margin-bottom:20px;">Update your account password. Use at least 8 characters.</p>

                        <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                            <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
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
                    </section>
                </div>
            <?php endif; ?>

            <?php if (!$facility): ?>
                <section class="pr-card">
                    <?php ownerEmptyState(
                        'building',
                        'No Assigned Facility Yet',
                        'Your Owner account does not have an active facility assignment yet. Ask an Admin to review your approved Owner application and assign your facility.' . ($view !== 'settings' ? ' You can still update your account profile and password in Settings.' : ''),
                        $view !== 'settings' ? [['label' => 'Open Account Settings', 'href' => '?view=settings', 'variant' => 'primary', 'icon' => 'settings']] : [],
                        'warn'
                    ); ?>
                </section>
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

                <div class="pr-facility-banner">
                    <div class="pr-facility-banner-main">
                        <span class="pr-cell-icon"><?= pr_icon('building') ?></span>
                        <div>
                            <div class="pr-facility-banner-title">
                                <strong style="font-size:15px;"><?= ownerEscape($facility['facility_name']) ?></strong>
                                <span class="pr-badge <?= ownerBadgeClass((string) $facility['listing_status']) ?> pr-badge--dot"><?= ownerEscape($facility['listing_status']) ?></span>
                                <span class="pr-tag"><?= ownerEscape($facility['facility_type']) ?></span>
                            </div>
                            <p class="pr-small" style="display:flex;align-items:center;gap:5px;margin-top:2px;">
                                <?= pr_icon('map-pin', 'pr-icon pr-icon--sm') ?>
                                <span><?= ownerEscape($facility['address']) ?> · <?= ownerEscape($facility['barangay_name']) ?></span>
                            </p>
                        </div>
                    </div>
                    <div class="pr-facility-banner-meta">
                        <span class="pr-small pr-mono"><strong><?= $activeCourtsCount ?></strong> of <?= count($courts) ?> courts active</span>
                        <?php if ($facility['listing_status'] === 'Pending Approval' && $view !== 'settings'): ?>
                            <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?view=settings&amp;facility=<?= $facilityId ?>">
                                <?= pr_icon('settings', 'pr-icon pr-icon--sm') ?>
                                <span>Complete Setup</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($facility['listing_status'] === 'Pending Approval' && $view !== 'settings'): ?>
                    <div class="pr-notice pr-notice--info">
                        <?= pr_icon('info') ?>
                        <span><strong>Unpublished facility:</strong> Configure your courts, operating schedules, and payment instructions, then publish your facility in <a href="?view=settings&amp;facility=<?= $facilityId ?>" style="text-decoration:underline;font-weight:600;">Settings</a> so Players can discover and book it.</span>
                    </div>
                <?php elseif (in_array($facility['listing_status'], ['Suspended', 'Rejected'], true)): ?>
                    <div class="pr-notice pr-notice--warn">
                        <?= pr_icon('alert-circle') ?>
                        <span><strong>Listing <?= ownerEscape($facility['listing_status']) ?>:</strong> This facility is hidden from Players and schedule or profile edits are locked until an Admin reinstates the listing.</span>
                    </div>
                <?php endif; ?>

                <?php if ($notice !== null && $view !== 'settings'): ?>
                    <div class="pr-notice pr-notice--success" role="status">
                        <?= pr_icon('check-circle') ?>
                        <span><?= ownerEscape($notice) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($view === 'dashboard'): ?>
                    <section class="pr-metrics" aria-label="Facility overview metrics">
                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Total Reservations</span>
                                <span class="pr-metric-icon"><?= pr_icon('calendar') ?></span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $portfolio['total']) ?></p>
                                <p class="pr-metric-sub">Across assigned facilities</p>
                            </div>
                        </article>

                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Active Bookings</span>
                                <span class="pr-metric-icon"><?= pr_icon('clock') ?></span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $portfolio['active']) ?></p>
                                <p class="pr-metric-sub">Active sessions not yet ended</p>
                            </div>
                        </article>

                        <article class="pr-metric-card">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Unique Players</span>
                                <span class="pr-metric-icon"><?= pr_icon('users') ?></span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $portfolio['players']) ?></p>
                                <p class="pr-metric-sub">Distinct Players with bookings</p>
                            </div>
                        </article>

                        <article class="pr-metric-card pr-metric-card--highlight">
                            <div class="pr-metric-top">
                                <span class="pr-metric-label">Available Courts</span>
                                <span class="pr-metric-icon"><?= pr_icon('paddle') ?></span>
                            </div>
                            <div>
                                <p class="pr-metric-value"><?= number_format((int) $portfolio['available']) ?> / <?= number_format((int) $portfolio['courts']) ?></p>
                                <p class="pr-metric-sub"><?= number_format((int) $portfolio['active_courts']) ?> active · Bookable next 30 days</p>
                            </div>
                        </article>
                    </section>

                    <?php if ((int) $metrics['receipts_due'] > 0 || (int) $metrics['results_due'] > 0): ?>
                        <div class="pr-notice pr-notice--warn" style="align-items:center;justify-content:space-between;flex-wrap:wrap;">
                            <span style="display:inline-flex;align-items:center;gap:10px;">
                                <?= pr_icon('alert-circle') ?>
                                <span><strong>Attention needed:</strong> <?= (int) $metrics['receipts_due'] ?> deposit receipt<?= (int) $metrics['receipts_due'] === 1 ? '' : 's' ?> awaiting verification and <?= (int) $metrics['results_due'] ?> attendance result<?= (int) $metrics['results_due'] === 1 ? '' : 's' ?> due at <?= ownerEscape($facility['facility_name']) ?>.</span>
                            </span>
                            <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?view=reservations&amp;facility=<?= $facilityId ?>">Review Reservations</a>
                        </div>
                    <?php endif; ?>

                    <section class="pr-card">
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
                                <table class="pr-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Player</th>
                                            <th scope="col">Court</th>
                                            <th scope="col">Date &amp; Time</th>
                                            <th scope="col">Status</th>
                                            <th scope="col" style="text-align:right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentRows as $booking): ?>
                                            <tr>
                                                <td>
                                                    <div class="pr-cell-entity">
                                                        <span class="pr-cell-avatar"><?= pr_icon('user', 'pr-icon pr-icon--sm') ?></span>
                                                        <div>
                                                            <strong><?= ownerEscape($booking['player_name']) ?></strong>
                                                            <span class="pr-cell-sub pr-mono"><?= ownerEscape($booking['booking_reference']) ?></span>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td><strong><?= ownerEscape($booking['court_name']) ?></strong></td>
                                                <td class="pr-mono">
                                                    <strong><?= ownerEscape(ownerManilaDateLabel($booking['start_time'])) ?></strong>
                                                    <span class="pr-cell-sub"><?= ownerEscape(ownerManilaTimeRange($booking['start_time'], $booking['end_time'])) ?></span>
                                                </td>
                                                <td><span class="pr-badge <?= ownerBadgeClass((string) $booking['reservation_status']) ?> pr-badge--dot"><?= ownerEscape($booking['reservation_status']) ?></span></td>
                                                <td style="text-align:right;">
                                                    <a class="pr-action-icon pr-action-icon--view" href="?view=reservations&amp;facility=<?= $facilityId ?>&amp;reservation=<?= (int) $booking['reservation_id'] ?>" title="View Reservation Details" aria-label="View reservation <?= ownerEscape($booking['booking_reference']) ?>">
                                                        <?= pr_icon('eye') ?>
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
                                5,
                                '?view=reservations&facility=' . $facilityId,
                                'View all reservations →'
                            ); ?>
                        <?php endif; ?>
                    </section>

                <?php elseif ($view === 'courts' && $mode === 'add'): ?>
                    <section class="pr-card pr-form-card" aria-labelledby="add-court-heading">
                        <div class="pr-card-head">
                            <div>
                                <h2 id="add-court-heading" class="pr-card-title"><?= pr_icon('paddle') ?><span>Court Information</span></h2>
                                <p class="pr-small" style="margin-top:2px;">Configure the court name, hourly pricing, deposit requirement, and initial availability status.</p>
                            </div>
                        </div>
                        <div class="pr-card-body">
                            <?php ownerCourtForm($facilityId, $depositBounds, null, $facility, '?view=courts&facility=' . $facilityId); ?>
                        </div>
                    </section>

                <?php elseif ($view === 'courts' && $mode === 'edit'): ?>
                    <section class="pr-card pr-form-card" aria-labelledby="edit-court-heading">
                        <div class="pr-card-head">
                            <div>
                                <h2 id="edit-court-heading" class="pr-card-title"><?= pr_icon('paddle') ?><span>Court Information</span></h2>
                                <p class="pr-small" style="margin-top:2px;">Editing <strong><?= ownerEscape($courts[$selectedCourt]['court_name']) ?></strong>. Pricing changes apply to new reservations only.</p>
                            </div>
                            <span class="pr-badge <?= ownerBadgeClass((string) $courts[$selectedCourt]['court_status']) ?> pr-badge--dot">
                                <?= ownerEscape($courts[$selectedCourt]['court_status']) ?>
                            </span>
                        </div>
                        <div class="pr-card-body">
                            <?php ownerCourtForm($facilityId, $depositBounds, $courts[$selectedCourt], $facility, '?view=courts&facility=' . $facilityId); ?>
                        </div>
                    </section>

                <?php elseif ($view === 'courts'): ?>
                    <?php $hasCourtFilters = $search !== '' || $reportStatus !== '' || $courtType !== ''; ?>
                    <form method="get" class="pr-filter-bar">
                        <input type="hidden" name="view" value="courts">
                        <input type="hidden" name="facility" value="<?= $facilityId ?>">
                        <label class="pr-field pr-field--grow">
                            <span>Search Courts</span>
                            <span class="pr-input-icon-wrap">
                                <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                                <input name="search" class="pr-input" maxlength="100" placeholder="Search by court name or location…" value="<?= ownerEscape($search) ?>">
                            </span>
                        </label>
                        <label class="pr-field">
                            <span>Facility Classification</span>
                            <select class="pr-select" name="type">
                                <option value="">All Classifications</option>
                                <?php foreach (['Public', 'Private'] as $choice): ?>
                                    <option value="<?= $choice ?>"<?= $choice === $courtType ? ' selected' : '' ?>><?= $choice ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="pr-field">
                            <span>Status</span>
                            <select class="pr-select" name="status">
                                <option value="">All Statuses</option>
                                <?php foreach (['Active', 'Inactive', 'Maintenance'] as $choice): ?>
                                    <option value="<?= $choice ?>"<?= $choice === $reportStatus ? ' selected' : '' ?>><?= $choice ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button type="submit" class="pr-btn pr-btn--primary">
                            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                            <span>Search</span>
                        </button>
                    </form>

                    <section class="pr-card">
                        <div class="pr-card-head">
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <h2 class="pr-card-title">All Courts</h2>
                                <span class="pr-count-pill"><?= number_format((int) $courtPage['total']) ?> Total</span>
                            </div>
                            <?php if ($hasCourtFilters): ?>
                                <a class="pr-btn pr-btn--ghost pr-btn--sm" href="?view=courts&amp;facility=<?= $facilityId ?>">
                                    <?= pr_icon('rotate-ccw', 'pr-icon pr-icon--sm') ?>
                                    <span>Reset Filters</span>
                                </a>
                            <?php endif; ?>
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
                                            <th scope="col">Location</th>
                                            <th scope="col">Classification</th>
                                            <th scope="col">Rate &amp; Deposit</th>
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
                                                        <span class="pr-cell-icon"><?= pr_icon('paddle', 'pr-icon pr-icon--sm') ?></span>
                                                        <strong><?= ownerEscape($court['court_name']) ?></strong>
                                                    </div>
                                                </td>
                                                <td>
                                                    <strong><?= ownerEscape($facility['barangay_name']) ?></strong>
                                                    <span class="pr-cell-sub"><?= ownerEscape($facility['address']) ?></span>
                                                </td>
                                                <td><span class="pr-tag"><?= ownerEscape($facility['facility_type']) ?></span></td>
                                                <td class="pr-mono">
                                                    <strong>₱<?= ownerEscape(number_format((float) $court['hourly_rate'], 2)) ?></strong> / hr
                                                    <span class="pr-cell-sub"><?= $court['deposit_percent'] !== null ? (int) $court['deposit_percent'] . '% deposit' : 'Platform default deposit' ?></span>
                                                </td>
                                                <td>
                                                    <span class="pr-badge <?= ownerBadgeClass((string) $court['court_status']) ?> pr-badge--dot">
                                                        <?= ownerEscape($court['court_status']) ?>
                                                    </span>
                                                </td>
                                                <td style="text-align:right;">
                                                    <div class="pr-action-group">
                                                        <button type="button" class="pr-action-icon pr-action-icon--view" data-dialog-open="<?= ownerEscape($cDialogId) ?>" title="View Court Details" aria-label="View details for <?= ownerEscape($court['court_name']) ?>">
                                                            <?= pr_icon('eye') ?>
                                                        </button>
                                                        <a class="pr-action-icon pr-action-icon--edit" href="?view=courts&amp;facility=<?= $facilityId ?>&amp;mode=edit&amp;court=<?= $cId ?>" title="Edit Court" aria-label="Edit <?= ownerEscape($court['court_name']) ?>">
                                                            <?= pr_icon('edit') ?>
                                                        </a>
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
                                'courts'
                            ); ?>

                            <?php foreach ($courtDialogs as [$cDialogId, $court]): ?>
                                <?php $cId = (int) $court['court_id']; ?>
                                <dialog id="<?= ownerEscape($cDialogId) ?>" class="pr-dialog" aria-labelledby="<?= ownerEscape($cDialogId) ?>-title">
                                    <div class="pr-dialog-head">
                                        <div>
                                            <h3 id="<?= ownerEscape($cDialogId) ?>-title"><?= ownerEscape($court['court_name']) ?></h3>
                                            <p class="pr-small" style="margin-top:2px;"><?= ownerEscape($facility['facility_name']) ?></p>
                                        </div>
                                        <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog">
                                            <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                        </button>
                                    </div>
                                    <div class="pr-dialog-body">
                                        <dl class="pr-dl">
                                            <dt>Court Name</dt><dd><strong><?= ownerEscape($court['court_name']) ?></strong></dd>
                                            <dt>Status</dt><dd><span class="pr-badge <?= ownerBadgeClass((string) $court['court_status']) ?> pr-badge--dot"><?= ownerEscape($court['court_status']) ?></span></dd>
                                            <dt>Facility Location</dt><dd><?= ownerEscape($facility['address']) ?>, <?= ownerEscape($facility['barangay_name']) ?></dd>
                                            <dt>Classification</dt><dd><span class="pr-tag"><?= ownerEscape($facility['facility_type']) ?></span></dd>
                                            <dt>Hourly Rate</dt><dd class="pr-mono"><strong>₱<?= ownerEscape(number_format((float) $court['hourly_rate'], 2)) ?></strong> / hour</dd>
                                            <dt>Deposit Setting</dt><dd class="pr-mono"><?= $court['deposit_percent'] !== null ? (int) $court['deposit_percent'] . '% court-specific deposit' : 'Platform default deposit' ?></dd>
                                            <dt>Slot Duration</dt><dd>1 Hour (Fixed)</dd>
                                        </dl>
                                    </div>
                                    <div class="pr-dialog-foot">
                                        <button type="button" class="pr-btn pr-btn--secondary pr-btn--sm" data-dialog-close>Close</button>
                                        <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?view=schedules&amp;facility=<?= $facilityId ?>&amp;court=<?= $cId ?>">
                                            <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                                            <span>Schedules</span>
                                        </a>
                                        <a class="pr-btn pr-btn--primary pr-btn--sm" href="?view=courts&amp;facility=<?= $facilityId ?>&amp;mode=edit&amp;court=<?= $cId ?>">
                                            <?= pr_icon('edit', 'pr-icon pr-icon--sm') ?>
                                            <span>Edit Court</span>
                                        </a>
                                    </div>
                                </dialog>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </section>

                <?php elseif ($view === 'schedules' && $mode === 'add'): ?>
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
                            $canManage
                        ); ?>
                    <?php endif; ?>

                <?php elseif ($view === 'schedules'): ?>
                    <?php $hasScheduleFilters = $selectedCourt !== null || $date !== null || $search !== ''; ?>
                    <form method="get" class="pr-filter-bar">
                        <input type="hidden" name="view" value="schedules">
                        <input type="hidden" name="facility" value="<?= $facilityId ?>">
                        <label class="pr-field pr-field--grow">
                            <span>Search by Court</span>
                            <span class="pr-input-icon-wrap">
                                <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                                <input class="pr-input" name="search" maxlength="100" placeholder="Search court name…" value="<?= ownerEscape($search) ?>">
                            </span>
                        </label>
                        <label class="pr-field">
                            <span>Court</span>
                            <select class="pr-select" name="court">
                                <option value="">All Courts</option>
                                <?php foreach ($courts as $courtId => $court): ?>
                                    <option value="<?= (int) $courtId ?>"<?= $selectedCourt === (int) $courtId ? ' selected' : '' ?>><?= ownerEscape($court['court_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="pr-field">
                            <span>Date (Manila)</span>
                            <input class="pr-input" type="date" name="date" value="<?= ownerEscape($date?->format('Y-m-d') ?? '') ?>">
                        </label>
                        <button class="pr-btn pr-btn--primary" type="submit">
                            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                            <span>Search</span>
                        </button>
                    </form>

                    <?php if ($calendarCourt !== null): ?>
                        <?php
                        $weeklyDaysConfigured = count($calendar['weekly'] ?? []);
                        $overrideCount = count($calendar['dates'] ?? []);
                        ?>
                        <div class="pr-info-strip" style="margin-bottom:20px;">
                            <span style="display:inline-flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <?= pr_icon('clock', 'pr-icon pr-icon--sm') ?>
                                <span>
                                    <strong><?= ownerEscape($courts[$calendarCourt]['court_name']) ?> Calendar:</strong>
                                    <?= $weeklyDaysConfigured ?> open weekday<?= $weeklyDaysConfigured === 1 ? '' : 's' ?> configured ·
                                    <?= $overrideCount ?> upcoming date override<?= $overrideCount === 1 ? '' : 's' ?> ·
                                    Fixed 1-hour slots
                                </span>
                            </span>
                            <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?view=schedules&amp;facility=<?= $facilityId ?>&amp;mode=add&amp;court=<?= (int) $calendarCourt ?>">
                                <?= pr_icon('edit', 'pr-icon pr-icon--sm') ?>
                                <span>Configure Weekly Hours &amp; Overrides</span>
                            </a>
                        </div>
                    <?php endif; ?>

                    <section class="pr-card">
                        <div class="pr-card-head">
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <h2 class="pr-card-title">Court Schedules</h2>
                                <span class="pr-count-pill"><?= number_format((int) $schedules['total']) ?> Total</span>
                            </div>
                            <?php if ($hasScheduleFilters): ?>
                                <a class="pr-btn pr-btn--ghost pr-btn--sm" href="?view=schedules&amp;facility=<?= $facilityId ?>">
                                    <?= pr_icon('rotate-ccw', 'pr-icon pr-icon--sm') ?>
                                    <span>Reset Filters</span>
                                </a>
                            <?php endif; ?>
                        </div>

                        <?php if (!$schedules['rows']): ?>
                            <?php if (count($courts) === 0): ?>
                                <?php ownerEmptyState(
                                    'paddle',
                                    'Add a Court First',
                                    'Create at least one court before configuring weekly operating hours or date schedules.',
                                    [['label' => 'Add Your First Court', 'href' => '?view=courts&facility=' . $facilityId . '&mode=add', 'variant' => 'primary', 'icon' => 'plus']]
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
                                    [['label' => 'Configure Court Schedules', 'href' => '?view=schedules&facility=' . $facilityId . '&mode=add', 'variant' => 'primary', 'icon' => 'plus']]
                                ); ?>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="pr-table-wrap">
                                <table class="pr-table pr-table--compact">
                                    <thead>
                                        <tr>
                                            <th scope="col">Court</th>
                                            <th scope="col">Date</th>
                                            <th scope="col">Operating Hours</th>
                                            <th scope="col">Slot Duration</th>
                                            <th scope="col">Status</th>
                                            <th scope="col" style="text-align:right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($schedules['rows'] as $slot): ?>
                                            <?php $slotLabel = $slot['held'] ? 'Reserved' : ($slot['calendar_closed'] ? 'Closed by calendar' : $slot['schedule_status']); ?>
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
                                                <td class="pr-mono"><?= ownerEscape(ownerManilaTimeRange($slot['start_time'], $slot['end_time'])) ?></td>
                                                <td>1 Hour</td>
                                                <td>
                                                    <span class="pr-badge <?= ownerBadgeClass((string) $slotLabel) ?> pr-badge--dot"><?= ownerEscape($slotLabel) ?></span>
                                                    <?php if ($slot['held']): ?>
                                                        <span class="pr-cell-sub">Protected by active booking</span>
                                                    <?php endif; ?>
                                                    <?php if ($slot['schedule_status'] === 'Blocked'): ?>
                                                        <span class="pr-cell-sub"><?= ownerEscape($slot['block_reason'] ?? 'Blocked') ?></span>
                                                    <?php endif; ?>
                                                    <?php if ($slot['court_status'] !== 'Active'): ?>
                                                        <span class="pr-cell-sub">Court <?= ownerEscape($slot['court_status']) ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="text-align:right;">
                                                    <?php if ($canManage && !$slot['calendar_closed'] && !$slot['has_reservations'] && $slot['start_time'] > $nowUtc
                                                        && ($slot['schedule_status'] === 'Available' || $slot['court_status'] === 'Active')): ?>
                                                        <?php if ($slot['schedule_status'] === 'Available'): ?>
                                                            <details class="pr-details" style="text-align:left;">
                                                                <summary class="pr-btn pr-btn--danger pr-btn--sm">
                                                                    <?= pr_icon('lock', 'pr-icon pr-icon--sm') ?>
                                                                    <span>Block</span>
                                                                </summary>
                                                                <div class="pr-details-panel">
                                                                    <form method="post" action="actions.php" class="pr-form-stack" data-schedule-action>
                                                                        <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                                                                        <input type="hidden" name="schedule_id" value="<?= (int) $slot['schedule_id'] ?>">
                                                                        <input type="hidden" name="action" value="block_schedule">
                                                                        <?php ownerFormFeedback(); ?>
                                                                        <label class="pr-field">
                                                                            <span>Block Reason</span>
                                                                            <input class="pr-input" name="reason" required maxlength="255" placeholder="e.g. Court maintenance">
                                                                        </label>
                                                                        <button class="pr-btn pr-btn--danger-solid pr-btn--sm" type="submit">Confirm Block</button>
                                                                    </form>
                                                                </div>
                                                            </details>
                                                        <?php else: ?>
                                                            <form method="post" action="actions.php" class="schedule-inline" data-schedule-action>
                                                                <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                                                                <input type="hidden" name="schedule_id" value="<?= (int) $slot['schedule_id'] ?>">
                                                                <input type="hidden" name="action" value="reopen_schedule">
                                                                <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit">
                                                                    <?= pr_icon('unlock', 'pr-icon pr-icon--sm') ?>
                                                                    <span>Reopen</span>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="pr-muted">—</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php ownerPagination($schedules, $params, 'schedule_page', 'Schedule pages', 'schedules'); ?>
                        <?php endif; ?>
                    </section>

                <?php elseif ($view === 'reservations'): ?>
                    <?php $hasReservationFilters = $reservationStatus !== '' || $selectedCourt !== null || $date !== null || $search !== '' || $focusedReservation !== null; ?>
                    <form method="get" class="pr-filter-bar">
                        <input type="hidden" name="view" value="reservations">
                        <input type="hidden" name="facility" value="<?= $facilityId ?>">
                        <label class="pr-field pr-field--grow">
                            <span>Search by Player or Court</span>
                            <span class="pr-input-icon-wrap">
                                <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                                <input class="pr-input" name="search" maxlength="100" placeholder="Search player name or court…" value="<?= ownerEscape($search) ?>">
                            </span>
                        </label>
                        <label class="pr-field">
                            <span>Court</span>
                            <select class="pr-select" name="court">
                                <option value="">All Courts</option>
                                <?php foreach ($courts as $courtId => $court): ?>
                                    <option value="<?= (int) $courtId ?>"<?= $selectedCourt === (int) $courtId ? ' selected' : '' ?>><?= ownerEscape($court['court_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="pr-field">
                            <span>Status</span>
                            <select class="pr-select" name="reservation_status">
                                <option value="">All Statuses</option>
                                <?php foreach ($reservationStatuses as $status): ?>
                                    <option value="<?= ownerEscape($status) ?>"<?= $reservationStatus === $status ? ' selected' : '' ?>><?= ownerEscape($status) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="pr-field">
                            <span>Date (Manila)</span>
                            <input class="pr-input" type="date" name="date" value="<?= ownerEscape($date?->format('Y-m-d') ?? '') ?>">
                        </label>
                        <button class="pr-btn pr-btn--primary" type="submit">
                            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                            <span>Search</span>
                        </button>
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
                            <?php if ($hasReservationFilters): ?>
                                <a class="pr-btn pr-btn--ghost pr-btn--sm" href="?view=reservations&amp;facility=<?= $facilityId ?>">
                                    <?= pr_icon('rotate-ccw', 'pr-icon pr-icon--sm') ?>
                                    <span>Reset Filters</span>
                                </a>
                            <?php endif; ?>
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
                                            <th scope="col">Payment &amp; Deposit</th>
                                            <th scope="col">Status</th>
                                            <th scope="col" style="text-align:right;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($reservations['rows'] as $booking): ?>
                                            <?php
                                            $resId = (int) $booking['reservation_id'];
                                            $resDialogId = 'reservation-dialog-' . $resId;
                                            $canCancel = ownerCanCancelReservation($booking['reservation_status'], $booking['hold_expires_at'], $booking['start_time'], $nowUtc);
                                            $resultActions = array_filter([
                                                'check_in' => 'Check In',
                                                'mark_completed' => 'Mark Completed',
                                                'mark_no_show' => 'Mark No-Show',
                                            ], fn ($action) => ownerResultAllowed($action, $booking['reservation_status'], $booking['check_in'],
                                                $booking['start_time'], (int) ($booking['no_show_grace_snapshot'] ?? $grace), $nowUtc), ARRAY_FILTER_USE_KEY);

                                            $isPendingOrHeld = in_array($booking['reservation_status'], ['Pending', 'Held'], true);
                                            $free = $booking['agreed_amount'] !== null && (float) $booking['agreed_amount'] === 0.0;
                                            $newReceipt = $booking['reservation_status'] === 'Pending' && $booking['payment_status'] === 'Pending Verification'
                                                && $booking['receipt_path'] !== null && $booking['submitted_at'] !== null
                                                && $booking['agreed_amount'] !== null && $booking['deposit_amount_snapshot'] !== null
                                                && (float) $booking['payment_amount'] === (float) $booking['deposit_amount_snapshot'];
                                            $paid = $booking['agreed_amount'] !== null && (float) $booking['agreed_amount'] > 0.0
                                                && $booking['payment_status'] === 'Paid' && $booking['verified_by'] !== null
                                                && $booking['verified_at'] !== null && (float) $booking['payment_amount'] === (float) $booking['agreed_amount'];
                                            $canConfirm = $isPendingOrHeld && ($free || $newReceipt || $paid);

                                            $reservationDialogs[] = [
                                                'id' => $resDialogId,
                                                'booking' => $booking,
                                                'canCancel' => $canCancel,
                                                'resultActions' => $resultActions,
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
                                                            <span class="pr-cell-sub pr-mono"><?= ownerEscape($booking['booking_reference']) ?></span>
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
                                                            <span class="amount-unknown">Amount unavailable</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="pr-small">
                                                        <?= ownerEscape($booking['payment_status'] ?? 'No payment') ?>
                                                        <?php if ($booking['deposit_amount_snapshot'] !== null): ?>
                                                            · Dep <span class="pr-mono"><?= ownerEscape(ownerAmount($booking['deposit_amount_snapshot'])) ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php if ($booking['receipt_path'] !== null && $booking['payment_id'] !== null): ?>
                                                        <a class="receipt-link" href="payment_receipt.php?id=<?= (int) $booking['payment_id'] ?>">
                                                            <?= pr_icon('file-text', 'pr-icon pr-icon--sm') ?>
                                                            <span>View Receipt</span>
                                                        </a>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="pr-badge <?= ownerBadgeClass((string) $booking['reservation_status']) ?> pr-badge--dot"><?= ownerEscape($booking['reservation_status']) ?></span>
                                                    <?php if ($booking['check_out'] !== null): ?>
                                                        <span class="pr-cell-sub">Checked out</span>
                                                    <?php elseif ($booking['check_in'] !== null): ?>
                                                        <span class="pr-cell-sub">Checked in</span>
                                                    <?php endif; ?>
                                                    <?php if ($booking['refund_status'] !== null): ?>
                                                        <span class="pr-cell-sub">Refund: <strong><?= ownerEscape($booking['refund_status']) ?></strong></span>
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
                                                            <form method="post" action="actions.php" data-owner-action data-confirm="Mark this reservation as Completed?">
                                                                <?php ownerActionFields('mark_completed', 'reservation_id', $resId); ?>
                                                                <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">Complete</button>
                                                            </form>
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
                            <?php ownerPagination($reservations, $params, 'reservation_page', 'Reservation pages', 'reservations'); ?>

                            <?php foreach ($reservationDialogs as $item): ?>
                                <?php
                                $booking = $item['booking'];
                                $resId = (int) $booking['reservation_id'];
                                $verifiedPaidAmount = $booking['verified_at'] !== null
                                    && in_array($booking['payment_status'], ['Paid', 'Refund Pending', 'Refunded'], true)
                                    ? $booking['payment_amount']
                                    : null;
                                $remainingBalance = $booking['agreed_amount'] === null
                                    ? null
                                    : number_format(max(0, (float) $booking['agreed_amount'] - ($verifiedPaidAmount !== null ? (float) $verifiedPaidAmount : 0.0)), 2, '.', '');
                                ?>
                                <dialog id="<?= ownerEscape($item['id']) ?>" class="pr-dialog" aria-labelledby="<?= ownerEscape($item['id']) ?>-title"<?= $focusedReservation === $resId ? ' data-auto-open="true"' : '' ?>>
                                    <div class="pr-dialog-head">
                                        <div>
                                            <h3 id="<?= ownerEscape($item['id']) ?>-title">Reservation Details</h3>
                                            <p class="pr-small pr-mono" style="margin-top:2px;"><?= ownerEscape($booking['booking_reference']) ?> · <?= ownerEscape($booking['player_name']) ?></p>
                                        </div>
                                        <button type="button" class="pr-dialog-close" data-dialog-close aria-label="Close dialog">
                                            <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                        </button>
                                    </div>
                                    <div class="pr-dialog-body">
                                        <dl class="pr-dl">
                                            <dt>Reference</dt><dd class="pr-mono"><strong><?= ownerEscape($booking['booking_reference']) ?></strong></dd>
                                            <dt>Reservation Status</dt><dd><span class="pr-badge <?= ownerBadgeClass((string) $booking['reservation_status']) ?> pr-badge--dot"><?= ownerEscape($booking['reservation_status']) ?></span></dd>
                                            <dt>Player</dt><dd><?= ownerEscape($booking['player_name']) ?></dd>
                                            <dt>Court</dt><dd><?= ownerEscape($booking['court_name']) ?></dd>
                                            <dt>Schedule (Manila)</dt><dd class="pr-mono"><?= ownerEscape(ownerManilaDateLabel($booking['start_time'])) ?> · <?= ownerEscape(ownerManilaTimeRange($booking['start_time'], $booking['end_time'])) ?></dd>
                                            <dt>Duration</dt><dd>60 minutes (Fixed)</dd>
                                            <dt>Booking Rate</dt><dd class="pr-mono"><?= ownerEscape(ownerAmount($booking['agreed_amount'])) ?></dd>
                                            <dt>Required Deposit</dt><dd class="pr-mono"><?= ownerEscape(ownerAmount($booking['deposit_amount_snapshot'])) ?></dd>
                                            <dt>Verified Payment</dt><dd class="pr-mono"><?= $verifiedPaidAmount !== null ? ownerEscape(ownerAmount($verifiedPaidAmount)) : 'None verified' ?></dd>
                                            <dt>Remaining Balance</dt><dd class="pr-mono"><?= ownerEscape(ownerAmount($remainingBalance)) ?></dd>
                                            <dt>Payment Status</dt><dd><?= ownerEscape($booking['payment_status'] ?? 'No payment') ?></dd>
                                            <dt>Attendance</dt>
                                            <dd class="pr-mono">
                                                <?php if ($booking['check_out'] !== null): ?>
                                                    Checked in <?= ownerEscape(ownerManilaTime($booking['check_in'])) ?> · Out <?= ownerEscape(ownerManilaTime($booking['check_out'])) ?>
                                                <?php elseif ($booking['check_in'] !== null): ?>
                                                    Checked in <?= ownerEscape(ownerManilaTime($booking['check_in'])) ?>
                                                <?php else: ?>
                                                    No check-in recorded
                                                <?php endif; ?>
                                            </dd>
                                            <?php if ($booking['rejection_reason'] !== null): ?>
                                                <dt>Rejection Reason</dt><dd><?= ownerEscape($booking['rejection_reason']) ?></dd>
                                            <?php endif; ?>
                                            <?php if ($booking['cancelled_at'] !== null): ?>
                                                <dt>Cancelled At</dt><dd class="pr-mono"><?= ownerEscape(ownerManilaTime($booking['cancelled_at'])) ?></dd>
                                                <dt>Cancellation Reason</dt><dd><?= ownerEscape($booking['cancellation_reason']) ?></dd>
                                            <?php endif; ?>
                                            <?php if ($booking['refund_status'] !== null): ?>
                                                <dt>Refund Status</dt>
                                                <dd>
                                                    <strong><?= ownerEscape($booking['refund_status']) ?></strong>
                                                    <?php if ($booking['refund_status'] === 'Required'): ?>
                                                        · <a href="?view=refunds_due&amp;facility=<?= $facilityId ?>" style="font-weight:600;text-decoration:underline;">Manage in Refunds Due</a>
                                                    <?php endif; ?>
                                                </dd>
                                            <?php endif; ?>
                                        </dl>

                                        <?php if ($booking['receipt_path'] !== null && $booking['payment_id'] !== null): ?>
                                            <div>
                                                <a class="pr-btn pr-btn--secondary pr-btn--sm" href="payment_receipt.php?id=<?= (int) $booking['payment_id'] ?>">
                                                    <?= pr_icon('file-text', 'pr-icon pr-icon--sm') ?>
                                                    <span>View Uploaded Payment Receipt</span>
                                                </a>
                                            </div>
                                        <?php endif; ?>

                                        <?php if ($item['isPendingOrHeld'] || $item['resultActions'] || $item['canCancel']): ?>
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
                                                            <form method="post" action="actions.php" data-owner-action data-confirm="<?= ownerEscape($resLabel . '?') ?>">
                                                                <?php ownerActionFields($resAction, 'reservation_id', $resId); ?>
                                                                <?php ownerFormFeedback(); ?>
                                                                <button class="pr-btn <?= $resAction === 'mark_no_show' ? 'pr-btn--danger' : ($resAction === 'mark_completed' ? 'pr-btn--primary' : 'pr-btn--secondary') ?>" type="submit">
                                                                    <?= ownerEscape($resLabel) ?>
                                                                </button>
                                                            </form>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>

                                                <?php if ($item['canCancel']): ?>
                                                    <form method="post" action="actions.php" class="res-reject-form" data-owner-action
                                                          data-confirm="<?= $booking['reservation_status'] === 'Confirmed' ? 'Cancel this Confirmed reservation and record a full refund requirement?' : 'Cancel this unpaid hold?' ?>">
                                                        <?php ownerActionFields('cancel_reservation', 'reservation_id', $resId); ?>
                                                        <?php ownerFormFeedback(); ?>
                                                        <label class="pr-field">
                                                            <span>Cancel Reservation (Reason Required)</span>
                                                            <textarea class="pr-textarea" name="reason" required maxlength="1000" placeholder="<?= $booking['reservation_status'] === 'Confirmed' ? 'Required reason (Confirmed bookings are flagged for a full manual refund)…' : 'Required reason for cancelling this hold…' ?>"></textarea>
                                                        </label>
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
                    <div class="pr-two-col" style="margin-bottom:20px;">
                        <section class="pr-card" aria-labelledby="facility-info-heading">
                            <div class="pr-card-head">
                                <h2 id="facility-info-heading" class="pr-card-title"><?= pr_icon('building') ?><span>Facility Information</span></h2>
                                <span class="pr-badge <?= ownerBadgeClass((string) $facility['listing_status']) ?> pr-badge--dot"><?= ownerEscape($facility['listing_status']) ?></span>
                            </div>
                            <div class="pr-card-body">
                                <div class="pr-info-strip" style="margin-bottom:18px;">
                                    <span><strong>Barangay:</strong> <?= ownerEscape($facility['barangay_name']) ?></span>
                                    <span class="pr-tag"><?= ownerEscape($facility['facility_type']) ?> Facility</span>
                                </div>
                                <p class="pr-small" style="margin-bottom:16px;">Verified barangay, Public/Private classification, and application documents are managed through Admin verification and remain read-only here.</p>

                                <?php if ($canManage): ?>
                                    <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                                        <?php ownerActionFields('save_facility_profile', 'facility_id', $facilityId); ?>
                                        <?php ownerFormFeedback(); ?>
                                        <label class="pr-field">
                                            <span>Facility Name</span>
                                            <input class="pr-input" name="facility_name" maxlength="150" required value="<?= ownerEscape($facility['facility_name'] ?? '') ?>">
                                        </label>
                                        <label class="pr-field">
                                            <span>Address</span>
                                            <input class="pr-input" name="address" maxlength="500" required value="<?= ownerEscape($facility['address'] ?? '') ?>">
                                        </label>
                                        <label class="pr-field">
                                            <span>Contact Number</span>
                                            <input class="pr-input" name="contact_number" maxlength="20" placeholder="e.g. +63 917 000 0000" value="<?= ownerEscape($facility['contact_number'] ?? '') ?>">
                                        </label>
                                        <label class="pr-field">
                                            <span>Description</span>
                                            <textarea class="pr-textarea" name="description" maxlength="2000" placeholder="Describe your facility, parking, lighting, or arrival notes…"><?= ownerEscape($facility['description'] ?? '') ?></textarea>
                                        </label>
                                        <div class="pr-form-actions">
                                            <button class="pr-btn pr-btn--primary" type="submit">Save Changes</button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    <dl class="pr-dl">
                                        <dt>Facility Name</dt><dd><?= ownerEscape($facility['facility_name']) ?></dd>
                                        <dt>Address</dt><dd><?= ownerEscape($facility['address']) ?></dd>
                                        <dt>Contact Number</dt><dd><?= ownerEscape(($facility['contact_number'] ?? '') !== '' ? $facility['contact_number'] : 'Not provided') ?></dd>
                                        <dt>Description</dt><dd><?= ownerEscape(($facility['description'] ?? '') !== '' ? $facility['description'] : 'No description provided.') ?></dd>
                                    </dl>
                                <?php endif; ?>
                            </div>
                        </section>

                        <div style="display:grid;gap:20px;align-content:start;">
                            <section class="pr-card" aria-labelledby="publication-heading">
                                <div class="pr-card-head">
                                    <h2 id="publication-heading" class="pr-card-title"><?= pr_icon('shield-check') ?><span>Facility Publication</span></h2>
                                    <span class="pr-badge <?= ownerBadgeClass((string) $facility['listing_status']) ?> pr-badge--dot"><?= ownerEscape($facility['listing_status']) ?></span>
                                </div>
                                <div class="pr-card-body" style="display:grid;gap:16px;">
                                    <?php
                                    $hasName = trim((string) ($facility['facility_name'] ?? '')) !== '';
                                    $hasAddress = trim((string) ($facility['address'] ?? '')) !== '' && trim((string) ($facility['barangay_name'] ?? '')) !== '';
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
                                            <span>Address and verified barangay on record</span>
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

                                    <?php if (ownerCanPublishListing($facility['listing_status'])): ?>
                                        <form method="post" action="actions.php" class="pr-form-stack" data-owner-action data-confirm="Publish this facility listing so Players can discover and book courts?">
                                            <?php ownerActionFields('publish_listing', 'facility_id', $facilityId); ?>
                                            <?php ownerFormFeedback(); ?>
                                            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                                                <?php if (!$hasActiveCourt): ?>
                                                    <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?view=courts&amp;facility=<?= $facilityId ?>&amp;mode=add">
                                                        <?= pr_icon('plus', 'pr-icon pr-icon--sm') ?>
                                                        <span>Add Active Court</span>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="pr-small">Ready to appear in Player court discovery.</span>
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
                                            <span>This facility is published and visible to Players when active courts have bookable slots.</span>
                                        </div>
                                    <?php else: ?>
                                        <div class="pr-notice pr-notice--warn" style="margin-bottom:0;">
                                            <?= pr_icon('alert-circle') ?>
                                            <span>An Admin must reinstate this listing before it can return to Player discovery.</span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </section>

                            <section class="pr-card" aria-labelledby="attendance-heading">
                                <div class="pr-card-head">
                                    <h2 id="attendance-heading" class="pr-card-title"><?= pr_icon('clock') ?><span>Attendance &amp; No-Show Policy</span></h2>
                                </div>
                                <div class="pr-card-body">
                                    <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                                        <?php ownerActionFields('save_no_show_grace', 'facility_id', $facilityId); ?>
                                        <?php ownerFormFeedback(); ?>
                                        <label class="pr-field">
                                            <span>No-Show Grace Period After Slot Start (minutes)</span>
                                            <input class="pr-input pr-mono" type="number" name="grace_minutes" required min="0" max="1440" value="<?= $grace ?>">
                                            <span class="pr-field-help">Default is 15 minutes (0–1440 allowed). No-Show can only be marked after this window with no check-in.</span>
                                        </label>
                                        <div class="pr-form-actions">
                                            <button class="pr-btn pr-btn--primary" type="submit">Save Grace Period</button>
                                        </div>
                                    </form>
                                </div>
                            </section>
                        </div>
                    </div>

                    <section class="pr-card" aria-labelledby="payment-instructions-heading">
                        <div class="pr-card-head">
                            <div>
                                <h2 id="payment-instructions-heading" class="pr-card-title"><?= pr_icon('credit-card') ?><span>Payment Instructions</span></h2>
                                <p class="pr-small" style="margin-top:2px;">Displayed directly to Players on the Pay Deposit screen so they know where to send their manual GCash or bank transfer.</p>
                            </div>
                        </div>
                        <div class="pr-card-body">
                            <?php if ($paymentInstructions !== null): ?>
                                <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                                    <?php ownerActionFields('save_payment_instructions', 'facility_id', $facilityId); ?>
                                    <?php ownerFormFeedback(); ?>
                                    <label class="pr-field">
                                        <span>Facility-Specific Deposit Payment Instructions</span>
                                        <textarea class="pr-textarea" style="min-height:130px;" name="instructions" maxlength="1000" placeholder="Example: Send your deposit via GCash to 0917-000-0000 (Account Name: Sogod Pickleball Club) and include your booking reference in the transfer note."><?= ownerEscape($paymentInstructions) ?></textarea>
                                        <span class="pr-field-help">Up to 1,000 characters. Players upload their receipt for your manual verification.</span>
                                    </label>
                                    <div class="pr-form-actions">
                                        <button class="pr-btn pr-btn--primary" type="submit">Save Changes</button>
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

                    <section class="pr-metrics" aria-label="Review summary metrics">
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

                    <form method="get" class="pr-filter-bar">
                        <input type="hidden" name="view" value="reviews">
                        <input type="hidden" name="facility" value="<?= $facilityId ?>">
                        <label class="pr-field pr-field--grow">
                            <span>Search Reviews</span>
                            <span class="pr-input-icon-wrap">
                                <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                                <input class="pr-input" name="search" maxlength="100" placeholder="Search by court, booking reference, or review text…" value="<?= ownerEscape($search) ?>">
                            </span>
                        </label>
                        <label class="pr-field">
                            <span>Rating</span>
                            <select class="pr-select" name="rating">
                                <option value="">All Ratings</option>
                                <?php for ($score = 5; $score >= 1; --$score): ?>
                                    <option value="<?= $score ?>"<?= $rating === $score ? ' selected' : '' ?>><?= $score ?> Star<?= $score === 1 ? '' : 's' ?> (<?= $score ?>/5)</option>
                                <?php endfor; ?>
                            </select>
                        </label>
                        <button class="pr-btn pr-btn--primary" type="submit">
                            <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                            <span>Search</span>
                        </button>
                        <?php if ($hasReviewFilters): ?>
                            <a class="pr-btn pr-btn--secondary" href="?view=reviews&amp;facility=<?= $facilityId ?>">Reset Filters</a>
                        <?php endif; ?>
                    </form>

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
                                                <span class="pr-cell-sub pr-mono">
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
<?php dashboardLayoutEnd('owner', $account !== null); ?>

<?php if (!$error && $account !== null): ?>
<script>
    (() => {
        const globalFeedback = document.querySelector('#schedule-feedback');
        const globalFeedbackText = globalFeedback ? globalFeedback.querySelector('[data-feedback-text]') : null;

        const showFormError = (form, message) => {
            const inline = form.querySelector('[data-form-feedback]');
            const inlineText = inline ? inline.querySelector('[data-form-feedback-text]') : null;
            if (inline && inlineText) {
                inlineText.textContent = message;
                inline.hidden = false;
                inline.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                return;
            }
            if (globalFeedback && globalFeedbackText) {
                globalFeedbackText.textContent = message;
                globalFeedback.hidden = false;
                globalFeedback.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        };

        for (const form of document.querySelectorAll('[data-schedule-action], [data-owner-action]')) {
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                if (form.getAttribute('aria-busy') === 'true') return;
                if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
                form.setAttribute('aria-busy', 'true');
                const button = form.querySelector('button[type="submit"]');
                const inline = form.querySelector('[data-form-feedback]');
                if (button) button.disabled = true;
                if (inline) inline.hidden = true;
                if (globalFeedback) globalFeedback.hidden = true;
                try {
                    const response = await fetch(form.getAttribute('action'), {
                        method: 'POST',
                        body: new FormData(form),
                        headers: { Accept: 'application/json' }
                    });
                    const result = await response.json();
                    if (!response.ok || !result.success || typeof result.redirect !== 'string' || !result.redirect) {
                        throw new Error(result.message || 'The Owner request could not be completed.');
                    }
                    window.location.assign(result.redirect);
                } catch (error) {
                    const msg = error instanceof SyntaxError ? 'The Owner request could not be completed.' : error.message;
                    showFormError(form, msg);
                    form.removeAttribute('aria-busy');
                    if (button) button.disabled = false;
                }
            });
        }

        // Add Schedule: sync Status dropdown (Open vs Full-Day Closure) with Opening/Closing time selects
        const dateForm = document.querySelector('[data-date-schedule-form]');
        if (dateForm) {
            const statusSelect = dateForm.querySelector('[data-date-status-mode]');
            const opensSelect = dateForm.querySelector('[data-date-opens]');
            const closesSelect = dateForm.querySelector('[data-date-closes]');
            if (statusSelect && opensSelect && closesSelect) {
                statusSelect.addEventListener('change', () => {
                    if (statusSelect.value === 'closed') {
                        opensSelect.value = '';
                        closesSelect.value = '';
                    } else {
                        if (!opensSelect.value) opensSelect.value = '08:00';
                        if (!closesSelect.value) closesSelect.value = '20:00';
                    }
                });
                const syncStatusFromTimes = () => {
                    statusSelect.value = (opensSelect.value === '' && closesSelect.value === '') ? 'closed' : 'open';
                };
                opensSelect.addEventListener('change', syncStatusFromTimes);
                closesSelect.addEventListener('change', syncStatusFromTimes);
            }

            const courtSwitch = dateForm.querySelector('[data-schedule-court-switch]');
            if (courtSwitch) {
                courtSwitch.addEventListener('change', () => {
                    const fac = courtSwitch.getAttribute('data-facility-id');
                    const url = new URL(window.location.href);
                    url.searchParams.set('view', 'schedules');
                    url.searchParams.set('mode', 'add');
                    if (fac) url.searchParams.set('facility', fac);
                    url.searchParams.set('court', courtSwitch.value);
                    window.location.assign(url.toString());
                });
            }
        }

        // Auto-open focused reservation dialog when navigating from Dashboard
        const autoDialog = document.querySelector('dialog.pr-dialog[data-auto-open="true"]');
        if (autoDialog && typeof autoDialog.showModal === 'function' && !autoDialog.open) {
            autoDialog.showModal();
        }
    })();
</script>
<?php endif; ?>
</body>
</html>
