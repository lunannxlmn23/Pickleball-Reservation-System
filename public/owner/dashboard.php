<?php

require_once __DIR__ . '/../../app/owner/schedule_calendar.php';
require_once __DIR__ . '/../../app/views/owner/controls.php';
require_once __DIR__ . '/../../app/shared/notifications.php';
require_once __DIR__ . '/../../app/shared/reviews.php';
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
        'Pending', 'Pending Approval', 'Pending Verification', 'Reserved' => 'pr-badge--warn',
        'Held' => 'pr-badge--info',
        'No-Show' => 'pr-badge--noshow',
        'Rejected' => 'pr-badge--rejected',
        'Cancelled', 'Blocked', 'Inactive', 'Closed by calendar', 'Maintenance', 'Suspended' => 'pr-badge--danger',
        'Expired' => 'pr-badge--neutral',
        default => 'pr-badge--neutral',
    };
}

function ownerPagination(array $result, array $params, string $key, string $label): void
{
    $page = $result['page'];
    $pages = max(1, (int) $result['pages']);
    ?>
    <footer class="pr-table-footer">
        <span class="pr-mono">Page <?= $page ?> of <?= $pages ?> · <?= (int) $result['total'] ?> records</span>
        <?php if ($pages > 1): ?>
            <nav class="pr-pagination" aria-label="<?= ownerEscape($label) ?>">
                <?php if ($page > 1): ?>
                    <a class="pr-page-btn" aria-label="Previous page" href="?<?= ownerEscape(http_build_query(array_replace($params, [$key => $page - 1]))) ?>">
                        <?= pr_icon('chevron-left', 'pr-icon pr-icon--sm') ?>
                    </a>
                <?php endif; ?>
                <?php for ($p = max(1, $page - 1); $p <= min($pages, $page + 1); $p++): ?>
                    <a class="pr-page-btn<?= $p === $page ? ' is-active' : '' ?>" <?= $p === $page ? 'aria-current="page"' : '' ?>
                       href="?<?= ownerEscape(http_build_query(array_replace($params, [$key => $p]))) ?>"><?= $p ?></a>
                <?php endfor; ?>
                <?php if ($page < $pages): ?>
                    <a class="pr-page-btn" aria-label="Next page" href="?<?= ownerEscape(http_build_query(array_replace($params, [$key => $page + 1]))) ?>">
                        <?= pr_icon('chevron-right', 'pr-icon pr-icon--sm') ?>
                    </a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </footer>
    <?php
}

$error = null;
$facility = null;
$notice = null;
$account = null;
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
    $notifications = dashboardNotifications($db, $ownerId);
    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

    if (array_diff(array_keys($_GET), ['view', 'facility', 'court', 'date', 'schedule_page', 'reservation_page', 'reservation_status'])) {
        throw new OwnerError('This dashboard does not recognize that request.', 400);
    }
    $selected = ownerInteger($_GET['facility'] ?? null);
    $schedulePage = ownerInteger($_GET['schedule_page'] ?? 1);
    $reservationPage = ownerInteger($_GET['reservation_page'] ?? 1);
    $courtInput = $_GET['court'] ?? '';
    $selectedCourt = ownerInteger($courtInput);
    $dateInput = $_GET['date'] ?? '';
    $reservationStatus = $_GET['reservation_status'] ?? '';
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
        $canManage = $facility['listing_status'] === 'Active';
        if ($view === 'courts') {
            $depositBounds = ownerDepositBounds($db);
        }
        if ($view === 'schedules') {
            $schedules = ownerSchedules($db, $ownerId, $facilityId, $schedulePage, $selectedCourt, $date);
            $calendarCourt = $selectedCourt ?? array_key_first($courts);
            if ($calendarCourt !== null) {
                $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
                $calendar = ownerCalendarSettings($db, $ownerId, $calendarCourt, $today);
            }
        }
        if ($view === 'reservations' || $view === 'dashboard') {
            $reservations = ownerReservations($db, $ownerId, $facilityId, $view === 'dashboard' ? 1 : $reservationPage,
                $view === 'dashboard' || $reservationStatus === '' ? null : $reservationStatus);
        }
        if (in_array($view, ['dashboard', 'earnings'], true)) {
            $metrics = ownerDashboardMetrics($db, $ownerId, $facilityId, $grace);
        }
        if ($view === 'refunds_due') {
            $refunds = ownerRefundsDue($db, $ownerId, $facilityId, $reservationPage);
        }
        if ($view === 'reviews') {
            $reviews = ownerReviewRows($db, $ownerId, $facilityId);
        }
        $params = ['view' => $view, 'facility' => $facilityId, 'court' => $selectedCourt,
            'date' => $date?->format('Y-m-d'), 'reservation_status' => $reservationStatus];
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
    'dashboard' => ['Owner Dashboard', 'Overview of bookings, pending actions, and court status for your assigned facility.'],
    'reservations' => ['Reservations', 'Verify manual deposit receipts, record attendance, and manage bookings.'],
    'courts' => ['Manage Courts', 'View and configure courts, hourly rates, deposit rules, and availability.'],
    'schedules' => ['Manage Schedules', 'Configure weekly operating hours, date overrides, and individual one-hour slots.'],
    'refunds_due' => ['Refunds Due', 'Track and record completed manual refunds for cancelled or disputed reservations.'],
    'earnings' => ['Recorded Payments', 'Summary of manually verified deposit and booking payments recorded this month.'],
    'settings' => ['Settings', 'Manage facility publication, no-show grace period, and manual payment instructions.'],
    'reviews' => ['Reviews', 'Read the latest reservation reviews for this facility, reply once, or report abuse.'],
];
[$pageTitle, $pageSub] = $pageMeta[$view] ?? ['Owner Dashboard', 'Facility operations'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ownerEscape($pageTitle) ?> | PickleReserve</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <style>
        .facility-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            padding: 14px 20px;
            margin-bottom: 20px;
            background: var(--pr-surface);
            border: 1px solid var(--pr-border);
            border-radius: var(--pr-radius-lg);
        }
        .schedule-inline {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }
        .schedule-inline .pr-input {
            min-height: 36px;
            padding: 4px 10px;
            width: 175px;
            font-size: 12.5px;
        }
        .res-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }
        .res-reject-form {
            display: grid;
            gap: 8px;
        }
        .res-reject-form .pr-textarea {
            min-height: 70px;
            font-size: 12.5px;
        }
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
                <?php if ($facility && $view === 'reservations'): ?>
                    <a class="pr-btn pr-btn--secondary" href="?view=refunds_due&amp;facility=<?= $facilityId ?>">
                        <?= pr_icon('credit-card', 'pr-icon pr-icon--sm') ?>
                        <span>Refunds Due</span>
                    </a>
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
        <?php elseif (!$facility): ?>
            <div class="pr-card">
                <div class="pr-empty">
                    <div class="pr-empty-icon"><?= pr_icon('building', 'pr-icon pr-icon--lg') ?></div>
                    <p>You have no active facility assignments yet. Contact an Admin once your facility listing is ready.</p>
                </div>
            </div>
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

            <div class="facility-banner">
                <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                    <span class="pr-cell-icon"><?= pr_icon('building') ?></span>
                    <div>
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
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
                <span class="pr-small pr-mono"><strong><?= $activeCourtsCount ?></strong> of <?= count($courts) ?> courts active</span>
            </div>

            <?php if ($notice !== null): ?>
                <div class="pr-notice pr-notice--success" role="status">
                    <?= pr_icon('check-circle') ?>
                    <span><?= ownerEscape($notice) ?></span>
                </div>
            <?php endif; ?>

            <div id="schedule-feedback" class="pr-notice pr-notice--error" role="alert" hidden>
                <?= pr_icon('alert-circle') ?>
                <span data-feedback-text></span>
            </div>

            <?php if ($view === 'dashboard'): ?>
                <section class="pr-metrics" aria-label="Facility overview metrics">
                    <article class="pr-metric-card">
                        <div class="pr-metric-top">
                            <span class="pr-metric-label">Today's Bookings</span>
                            <span class="pr-metric-icon"><?= pr_icon('calendar') ?></span>
                        </div>
                        <div>
                            <p class="pr-metric-value"><?= number_format((int) $metrics['today_count']) ?></p>
                            <p class="pr-metric-sub">Scheduled today (Manila)</p>
                        </div>
                    </article>

                    <article class="pr-metric-card">
                        <div class="pr-metric-top">
                            <span class="pr-metric-label">Upcoming Bookings</span>
                            <span class="pr-metric-icon"><?= pr_icon('clock') ?></span>
                        </div>
                        <div>
                            <p class="pr-metric-value"><?= number_format((int) $metrics['upcoming']) ?></p>
                            <p class="pr-metric-sub">Active future sessions</p>
                        </div>
                    </article>

                    <article class="pr-metric-card">
                        <div class="pr-metric-top">
                            <span class="pr-metric-label">Recorded Payments</span>
                            <span class="pr-metric-icon"><?= pr_icon('credit-card') ?></span>
                        </div>
                        <div>
                            <p class="pr-metric-value" style="font-size:26px;"><?= ownerEscape(ownerAmount((string) $metrics['recorded'])) ?></p>
                            <p class="pr-metric-sub">Verified this month</p>
                        </div>
                    </article>

                    <article class="pr-metric-card pr-metric-card--highlight">
                        <div class="pr-metric-top">
                            <span class="pr-metric-label">Needs Action</span>
                            <span class="pr-metric-icon"><?= pr_icon('alert-circle') ?></span>
                        </div>
                        <div>
                            <p class="pr-metric-value"><?= number_format((int) $metrics['receipts_due'] + (int) $metrics['results_due']) ?></p>
                            <p class="pr-metric-sub"><?= (int) $metrics['receipts_due'] ?> receipts · <?= (int) $metrics['results_due'] ?> results due</p>
                        </div>
                    </article>
                </section>

                <section class="pr-card">
                    <div class="pr-card-head">
                        <h2 class="pr-card-title">Recent Reservations</h2>
                        <a class="pr-btn pr-btn--primary pr-btn--sm" href="?view=reservations&amp;facility=<?= $facilityId ?>">
                            <span>Manage Reservations</span>
                            <?= pr_icon('arrow-right', 'pr-icon pr-icon--sm') ?>
                        </a>
                    </div>
                    <?php $recentRows = array_slice($reservations['rows'] ?? [], 0, 5); ?>
                    <?php if (!$recentRows): ?>
                        <div class="pr-empty">
                            <div class="pr-empty-icon"><?= pr_icon('calendar', 'pr-icon pr-icon--lg') ?></div>
                            <p>No reservations have been recorded for this facility yet.</p>
                        </div>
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
                                            <td><?= ownerEscape($booking['court_name']) ?></td>
                                            <td class="pr-mono"><?= ownerEscape(ownerManilaTime($booking['start_time'])) ?></td>
                                            <td><span class="pr-badge <?= ownerBadgeClass((string) $booking['reservation_status']) ?>"><?= ownerEscape($booking['reservation_status']) ?></span></td>
                                            <td style="text-align:right;">
                                                <a class="pr-action-icon pr-action-icon--view" href="?view=reservations&amp;facility=<?= $facilityId ?>" title="Review in Reservations" aria-label="Review reservation <?= ownerEscape($booking['booking_reference']) ?>">
                                                    <?= pr_icon('eye') ?>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <footer class="pr-table-footer">
                            <span class="pr-mono">Showing 1 to <?= count($recentRows) ?> of <?= (int) $reservations['total'] ?> reservations</span>
                            <a href="?view=reservations&amp;facility=<?= $facilityId ?>" style="font-weight:600;">View all reservations →</a>
                        </footer>
                    <?php endif; ?>
                </section>

            <?php elseif ($view === 'courts'): ?>
                <section class="pr-card">
                    <div class="pr-card-head">
                        <div>
                            <h2 class="pr-card-title"><?= pr_icon('plus') ?><span>Add New Court</span></h2>
                            <p class="pr-small" style="margin-top:2px;">Create a pickleball court with hourly pricing and optional deposit rate.</p>
                        </div>
                    </div>
                    <div class="pr-card-body">
                        <?php ownerCourtForm($facilityId, $depositBounds); ?>
                    </div>
                </section>

                <section class="pr-card">
                    <div class="pr-card-head">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <h2 class="pr-card-title">All Courts</h2>
                            <span class="pr-count-pill"><?= count($courts) ?> Total</span>
                        </div>
                    </div>
                    <?php if (!$courts): ?>
                        <div class="pr-empty">
                            <div class="pr-empty-icon"><?= pr_icon('paddle', 'pr-icon pr-icon--lg') ?></div>
                            <p>No courts are recorded for this facility yet. Use the form above to create your first court.</p>
                        </div>
                    <?php else: ?>
                        <div class="pr-table-wrap">
                            <table class="pr-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Court</th>
                                        <th scope="col">Location</th>
                                        <th scope="col">Facility Type</th>
                                        <th scope="col">Rate &amp; Deposit</th>
                                        <th scope="col">Status</th>
                                        <th scope="col" style="text-align:right;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($courts as $court): ?>
                                        <tr>
                                            <td>
                                                <div class="pr-cell-entity">
                                                    <span class="pr-cell-icon"><?= pr_icon('paddle', 'pr-icon pr-icon--sm') ?></span>
                                                    <strong><?= ownerEscape($court['court_name']) ?></strong>
                                                </div>
                                            </td>
                                            <td><?= ownerEscape($facility['barangay_name']) ?></td>
                                            <td><span class="pr-tag"><?= ownerEscape($facility['facility_type']) ?></span></td>
                                            <td class="pr-mono">
                                                <strong>₱<?= ownerEscape(number_format((float) $court['hourly_rate'], 2)) ?></strong> / hr
                                                <span class="pr-cell-sub"><?= $court['deposit_percent'] !== null ? (int) $court['deposit_percent'] . '% deposit' : 'Platform default deposit' ?></span>
                                            </td>
                                            <td>
                                                <span class="pr-badge <?= ownerBadgeClass((string) $court['court_status']) ?> pr-badge--dot">
                                                    <?= ownerEscape($court['court_status'] === 'Active' ? 'Available' : $court['court_status']) ?>
                                                </span>
                                            </td>
                                            <td style="text-align:right;">
                                                <details class="pr-details" style="text-align:left;">
                                                    <summary class="pr-btn pr-btn--secondary pr-btn--sm">
                                                        <?= pr_icon('edit', 'pr-icon pr-icon--sm') ?>
                                                        <span>Edit</span>
                                                    </summary>
                                                    <div class="pr-details-panel" style="min-width:340px;">
                                                        <?php ownerCourtForm($facilityId, $depositBounds, $court); ?>
                                                    </div>
                                                </details>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <footer class="pr-table-footer">
                            <span class="pr-mono">Showing 1 to <?= count($courts) ?> of <?= count($courts) ?> courts</span>
                        </footer>
                    <?php endif; ?>
                </section>

            <?php elseif ($view === 'schedules'): ?>
                <form method="get" class="pr-filter-bar">
                    <input type="hidden" name="view" value="<?= ownerEscape($view) ?>">
                    <input type="hidden" name="facility" value="<?= $facilityId ?>">
                    <label class="pr-field pr-field--grow">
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
                        <input class="pr-input" type="date" name="date" value="<?= ownerEscape($date?->format('Y-m-d')) ?>">
                    </label>
                    <button class="pr-btn pr-btn--primary" type="submit">
                        <?= pr_icon('search', 'pr-icon pr-icon--sm') ?>
                        <span>Search</span>
                    </button>
                </form>

                <?php if (!$canManage): ?>
                    <div class="pr-notice pr-notice--warn">
                        <?= pr_icon('info') ?>
                        <span>Schedule changes require an active facility listing.</span>
                    </div>
                <?php endif; ?>

                <?php if ($calendarCourt !== null): ?>
                    <?php ownerCalendarForms($calendarCourt, $calendar, $courts[$calendarCourt]['court_name']); ?>
                <?php endif; ?>

                <section class="pr-card">
                    <div class="pr-card-head">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <h2 class="pr-card-title">Court Schedules</h2>
                            <span class="pr-count-pill"><?= (int) $schedules['total'] ?> Total</span>
                        </div>
                        <?php if ($selectedCourt !== null || $date !== null): ?>
                            <a class="pr-btn pr-btn--ghost pr-btn--sm" href="?view=schedules&amp;facility=<?= $facilityId ?>">
                                <?= pr_icon('rotate-ccw', 'pr-icon pr-icon--sm') ?>
                                <span>Reset Filters</span>
                            </a>
                        <?php endif; ?>
                    </div>

                    <?php if (!$schedules['rows']): ?>
                        <div class="pr-empty">
                            <div class="pr-empty-icon"><?= pr_icon('clock', 'pr-icon pr-icon--lg') ?></div>
                            <p>No schedules are recorded for the selected filters. Configure weekly hours above to generate rolling 30-day slots.</p>
                        </div>
                    <?php else: ?>
                        <div class="pr-table-wrap">
                            <table class="pr-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Court</th>
                                        <th scope="col">Start (Manila)</th>
                                        <th scope="col">End (Manila)</th>
                                        <th scope="col">Slot Duration</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Actions</th>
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
                                            <td class="pr-mono"><?= ownerEscape(ownerManilaTime($slot['start_time'])) ?></td>
                                            <td class="pr-mono"><?= ownerEscape(ownerManilaTime($slot['end_time'])) ?></td>
                                            <td>1 Hour</td>
                                            <td>
                                                <span class="pr-badge <?= ownerBadgeClass((string) $slotLabel) ?> pr-badge--dot"><?= ownerEscape($slotLabel) ?></span>
                                                <?php if ($slot['held']): ?>
                                                    <span class="pr-cell-sub">Active reservation on slot</span>
                                                <?php endif; ?>
                                                <?php if ($slot['schedule_status'] === 'Blocked'): ?>
                                                    <span class="pr-cell-sub"><?= ownerEscape($slot['block_reason'] ?? 'Blocked') ?></span>
                                                <?php endif; ?>
                                                <?php if ($slot['court_status'] !== 'Active'): ?>
                                                    <span class="pr-cell-sub">Court <?= ownerEscape($slot['court_status']) ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($canManage && !$slot['calendar_closed'] && !$slot['has_reservations'] && $slot['start_time'] > $nowUtc
                                                    && ($slot['schedule_status'] === 'Available' || $slot['court_status'] === 'Active')): ?>
                                                    <form method="post" action="actions.php" class="schedule-inline" data-schedule-action>
                                                        <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                                                        <input type="hidden" name="schedule_id" value="<?= (int) $slot['schedule_id'] ?>">
                                                        <?php if ($slot['schedule_status'] === 'Available'): ?>
                                                            <input type="hidden" name="action" value="block_schedule">
                                                            <input class="pr-input" name="reason" required maxlength="255" placeholder="Block reason" aria-label="Block reason">
                                                            <button class="pr-btn pr-btn--danger pr-btn--sm" type="submit">
                                                                <?= pr_icon('lock', 'pr-icon pr-icon--sm') ?>
                                                                <span>Block</span>
                                                            </button>
                                                        <?php else: ?>
                                                            <input type="hidden" name="action" value="reopen_schedule">
                                                            <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit">
                                                                <?= pr_icon('unlock', 'pr-icon pr-icon--sm') ?>
                                                                <span>Reopen</span>
                                                            </button>
                                                        <?php endif; ?>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="pr-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php ownerPagination($schedules, $params, 'schedule_page', 'Schedule pages'); ?>
                    <?php endif; ?>
                </section>

            <?php elseif ($view === 'reservations'): ?>
                <form method="get" class="pr-filter-bar">
                    <input type="hidden" name="view" value="reservations">
                    <input type="hidden" name="facility" value="<?= $facilityId ?>">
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
                        <span>Reservation Status</span>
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

                <section class="pr-card">
                    <div class="pr-card-head">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <h2 class="pr-card-title">All Reservations</h2>
                            <span class="pr-count-pill"><?= (int) $reservations['total'] ?> Total</span>
                        </div>
                        <?php if ($reservationStatus !== '' || $selectedCourt !== null || $date !== null): ?>
                            <a class="pr-btn pr-btn--ghost pr-btn--sm" href="?view=reservations&amp;facility=<?= $facilityId ?>">
                                <?= pr_icon('rotate-ccw', 'pr-icon pr-icon--sm') ?>
                                <span>Reset Filters</span>
                            </a>
                        <?php endif; ?>
                    </div>

                    <?php if (!$reservations['rows']): ?>
                        <div class="pr-empty">
                            <div class="pr-empty-icon"><?= pr_icon('calendar', 'pr-icon pr-icon--lg') ?></div>
                            <p>No reservations match the current filters for this facility.</p>
                        </div>
                    <?php else: ?>
                        <div class="pr-table-wrap">
                            <table class="pr-table pr-table--compact">
                                <thead>
                                    <tr>
                                        <th scope="col">Player</th>
                                        <th scope="col">Court &amp; Time</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Payment &amp; Deposit</th>
                                        <th scope="col">Attendance &amp; Refund</th>
                                        <th scope="col">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($reservations['rows'] as $booking): ?>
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
                                            <td>
                                                <strong><?= ownerEscape($booking['court_name']) ?></strong>
                                                <span class="pr-cell-sub pr-mono"><?= ownerEscape(ownerManilaTime($booking['start_time'])) ?></span>
                                            </td>
                                            <td>
                                                <span class="pr-badge <?= ownerBadgeClass((string) $booking['reservation_status']) ?>"><?= ownerEscape($booking['reservation_status']) ?></span>
                                                <?php if ($booking['rejection_reason'] !== null): ?>
                                                    <span class="pr-cell-sub" style="max-width:160px;"><?= ownerEscape($booking['rejection_reason']) ?></span>
                                                <?php endif; ?>
                                                <?php if ($booking['cancelled_at'] !== null): ?>
                                                    <span class="pr-cell-sub"><?= ownerEscape($booking['cancellation_reason']) ?></span>
                                                    <span class="pr-cell-sub pr-mono"><?= ownerEscape(ownerManilaTime($booking['cancelled_at'])) ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="pr-mono"><strong><?= ownerEscape(ownerAmount($booking['agreed_amount'])) ?></strong></div>
                                                <div class="pr-small"><?= ownerEscape($booking['payment_status'] ?? 'No payment') ?>
                                                    <?php if ($booking['payment_amount'] !== null): ?>
                                                        · <span class="pr-mono"><?= ownerEscape(ownerAmount($booking['payment_amount'])) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($booking['deposit_amount_snapshot'] !== null): ?>
                                                    <div class="pr-small">Deposit: <span class="pr-mono"><?= ownerEscape(ownerAmount($booking['deposit_amount_snapshot'])) ?></span></div>
                                                <?php endif; ?>
                                                <?php if ($booking['receipt_path'] !== null && $booking['payment_id'] !== null): ?>
                                                    <a class="receipt-link" href="payment_receipt.php?id=<?= (int) $booking['payment_id'] ?>">
                                                        <?= pr_icon('file-text', 'pr-icon pr-icon--sm') ?>
                                                        <span>View Receipt</span>
                                                    </a>
                                                <?php endif; ?>
                                            </td>
                                            <td class="pr-small">
                                                <div class="pr-mono">
                                                    <?php if ($booking['check_out'] !== null): ?>Checked out · <?= ownerEscape(ownerManilaTime($booking['check_out'])) ?>
                                                    <?php elseif ($booking['check_in'] !== null): ?>Checked in · <?= ownerEscape(ownerManilaTime($booking['check_in'])) ?>
                                                    <?php else: ?>No check-in<?php endif; ?>
                                                </div>
                                                <?php if ($booking['refund_required'] || !empty($booking['refund_status'])): ?>
                                                    <div style="margin-top:4px;">
                                                        Refund: <strong><?= ownerEscape($booking['refund_status'] ?? ($booking['refund_done_at'] === null ? 'Required' : 'Recorded')) ?></strong>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php
                                                $canCancel = ownerCanCancelReservation($booking['reservation_status'], $booking['hold_expires_at'], $booking['start_time'], $nowUtc);
                                                $resultActions = array_filter([
                                                    'check_in' => 'Check In', 'mark_completed' => 'Mark Completed', 'mark_no_show' => 'Mark No-Show',
                                                ], fn ($action) => ownerResultAllowed($action, $booking['reservation_status'], $booking['check_in'],
                                                    $booking['start_time'], (int) ($booking['no_show_grace_snapshot'] ?? $grace), $nowUtc), ARRAY_FILTER_USE_KEY);
                                                ?>
                                                <div class="res-actions">
                                                    <?php if (in_array($booking['reservation_status'], ['Pending', 'Held'], true)): ?>
                                                        <?php
                                                        $free = $booking['agreed_amount'] !== null && (float) $booking['agreed_amount'] === 0.0;
                                                        $newReceipt = $booking['reservation_status'] === 'Pending' && $booking['payment_status'] === 'Pending Verification'
                                                            && $booking['receipt_path'] !== null && $booking['submitted_at'] !== null
                                                            && $booking['agreed_amount'] !== null && $booking['deposit_amount_snapshot'] !== null
                                                            && (float) $booking['payment_amount'] === (float) $booking['deposit_amount_snapshot'];
                                                        $paid = $booking['agreed_amount'] !== null && (float) $booking['agreed_amount'] > 0.0
                                                            && $booking['payment_status'] === 'Paid' && $booking['verified_by'] !== null
                                                            && $booking['verified_at'] !== null && (float) $booking['payment_amount'] === (float) $booking['agreed_amount'];
                                                        ?>
                                                        <?php if ($free || $newReceipt || $paid): ?>
                                                            <form method="post" action="actions.php" data-owner-action data-confirm="Verify the payment evidence and confirm this reservation?">
                                                                <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                                                                <input type="hidden" name="action" value="confirm_reservation">
                                                                <input type="hidden" name="reservation_id" value="<?= (int) $booking['reservation_id'] ?>">
                                                                <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">
                                                                    <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                                                    <span><?= $newReceipt ? 'Verify & Confirm' : 'Confirm' ?><?= $free ? ' Free' : '' ?></span>
                                                                </button>
                                                            </form>
                                                        <?php elseif ($booking['agreed_amount'] === null): ?>
                                                            <span class="amount-unknown">Amount unavailable</span>
                                                        <?php else: ?>
                                                            <span class="pr-small">Payment review required</span>
                                                        <?php endif; ?>

                                                        <details class="pr-details">
                                                            <summary class="pr-btn pr-btn--danger pr-btn--sm">
                                                                <?= pr_icon('x', 'pr-icon pr-icon--sm') ?>
                                                                <span>Reject</span>
                                                            </summary>
                                                            <div class="pr-details-panel">
                                                                <form method="post" action="actions.php" class="res-reject-form" data-owner-action data-confirm="Reject this reservation? This releases the slot.">
                                                                    <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                                                                    <input type="hidden" name="action" value="reject_reservation">
                                                                    <input type="hidden" name="reservation_id" value="<?= (int) $booking['reservation_id'] ?>">
                                                                    <textarea class="pr-textarea" name="reason" required maxlength="1000" placeholder="Required rejection reason" aria-label="Rejection reason"></textarea>
                                                                    <button class="pr-btn pr-btn--danger-solid pr-btn--sm" type="submit">Confirm Rejection</button>
                                                                </form>
                                                            </div>
                                                        </details>
                                                    <?php elseif (!$canCancel && !$resultActions): ?>
                                                        <span class="pr-muted">—</span>
                                                    <?php endif; ?>

                                                    <?php foreach ($resultActions as $action => $label): ?>
                                                        <form method="post" action="actions.php" data-owner-action data-confirm="<?= ownerEscape($label . '?') ?>">
                                                            <?php ownerActionFields($action, 'reservation_id', (int) $booking['reservation_id']); ?>
                                                            <button class="pr-btn <?= $action === 'mark_no_show' ? 'pr-btn--danger' : 'pr-btn--secondary' ?> pr-btn--sm" type="submit"><?= ownerEscape($label) ?></button>
                                                        </form>
                                                    <?php endforeach; ?>

                                                    <?php if ($canCancel): ?>
                                                        <details class="pr-details">
                                                            <summary class="pr-btn pr-btn--danger pr-btn--sm">
                                                                <?= pr_icon('ban', 'pr-icon pr-icon--sm') ?>
                                                                <span>Cancel</span>
                                                            </summary>
                                                            <div class="pr-details-panel">
                                                                <form method="post" action="actions.php" class="res-reject-form" data-owner-action
                                                                      data-confirm="<?= $booking['reservation_status'] === 'Confirmed' ? 'Cancel this reservation and record a full refund requirement?' : 'Cancel this unpaid hold?' ?>">
                                                                    <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                                                                    <input type="hidden" name="action" value="cancel_reservation">
                                                                    <input type="hidden" name="reservation_id" value="<?= (int) $booking['reservation_id'] ?>">
                                                                    <label class="pr-field"><span>Cancellation Reason</span>
                                                                        <textarea class="pr-textarea" name="reason" required maxlength="1000" placeholder="Required reason"></textarea>
                                                                    </label>
                                                                    <button class="pr-btn pr-btn--danger-solid pr-btn--sm" type="submit">Confirm Cancellation</button>
                                                                </form>
                                                            </div>
                                                        </details>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php ownerPagination($reservations, $params, 'reservation_page', 'Reservation pages'); ?>
                    <?php endif; ?>
                </section>

            <?php elseif ($view === 'refunds_due'): ?>
                <?php ownerRefundTable($refunds, $params); ?>

            <?php elseif ($view === 'settings'): ?>
                <div class="pr-two-col">
                    <section class="pr-card pr-card-body">
                        <h2 style="font-size:17px;margin-bottom:4px;">Facility &amp; Attendance Settings</h2>
                        <p class="pr-small" style="margin-bottom:18px;">Control facility publishing and the grace window before a booking can be marked No-Show.</p>

                        <?php if (ownerCanPublishListing($facility['listing_status'])): ?>
                            <div class="pr-notice pr-notice--info" style="margin-bottom:18px;">
                                <?= pr_icon('building') ?>
                                <div>
                                    <p style="margin-bottom:10px;">This facility is ready to publish once at least one active court is configured.</p>
                                    <form method="post" action="actions.php" data-owner-action data-confirm="Publish this facility listing so Players can discover and book courts?">
                                        <?php ownerActionFields('publish_listing', 'facility_id', $facilityId); ?>
                                        <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">Publish Facility</button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                            <?php ownerActionFields('save_no_show_grace', 'facility_id', $facilityId); ?>
                            <label class="pr-field">
                                <span>No-Show Grace Period After Slot Start (minutes)</span>
                                <input class="pr-input pr-mono" type="number" name="grace_minutes" required min="0" max="1440" value="<?= $grace ?>">
                                <span class="pr-field-help">Default is 15 minutes. No-Show can only be marked after this window with no check-in.</span>
                            </label>
                            <div class="pr-form-actions">
                                <button class="pr-btn pr-btn--primary" type="submit">Save Grace Period</button>
                            </div>
                        </form>
                    </section>

                    <section class="pr-card pr-card-body">
                        <h2 style="font-size:17px;margin-bottom:4px;">Manual Payment Instructions</h2>
                        <p class="pr-small" style="margin-bottom:18px;">Displayed to Players on the Pay Deposit screen (e.g. GCash number, bank account name, and transfer note).</p>

                        <?php if ($paymentInstructions !== null): ?>
                            <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                                <?php ownerActionFields('save_payment_instructions', 'facility_id', $facilityId); ?>
                                <label class="pr-field">
                                    <span>Deposit Payment Instructions</span>
                                    <textarea class="pr-textarea" style="min-height:130px;" name="instructions" maxlength="1000" placeholder="Enter GCash / bank transfer instructions for Players…"><?= ownerEscape($paymentInstructions) ?></textarea>
                                </label>
                                <div class="pr-form-actions">
                                    <button class="pr-btn pr-btn--primary" type="submit">Save Payment Instructions</button>
                                </div>
                            </form>
                        <?php else: ?>
                            <div class="pr-notice pr-notice--info" style="margin-bottom:0;">
                                <?= pr_icon('info') ?>
                                <span>Payment instructions become editable once the v3 database migration is applied.</span>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

            <?php elseif ($view === 'reviews'): ?>
                <?php if (!$reviews): ?><p class="pr-card pr-card-body">No reservation reviews for this facility.</p><?php endif; ?>
                <?php foreach ($reviews as $review): ?>
                    <section class="pr-card pr-card-body">
                        <h2><?= ownerEscape($review['court_name']) ?></h2>
                        <?php if ($review['decision'] === 'hidden'): ?>
                            <p>An Admin hid this review after moderation.</p>
                        <?php else: ?>
                            <p><?= (int) $review['rating'] ?>/5 · <?= nl2br(ownerEscape($review['body'])) ?></p>
                            <?php if ($review['owner_reply'] !== null): ?>
                                <p>Your reply · <?= nl2br(ownerEscape($review['owner_reply'])) ?></p>
                            <?php endif; ?>
                            <?php foreach (['reply_to_review'=>['Reply',1000,$review['owner_reply'] === null],
                                'report_review'=>['Report',500,$review['report_id'] === null]] as $action => [$label,$limit,$available]): ?>
                                <?php if (!$available) continue; ?>
                                <details class="pr-details">
                                    <summary><?= $label ?></summary>
                                    <form method="post" action="actions.php" class="pr-form-stack" data-owner-action>
                                        <?php ownerActionFields($action, 'review_id', (int) $review['review_id']); ?>
                                        <label class="pr-field"><span><?= $label === 'Reply' ? 'Reply' : 'Reason for reporting' ?></span>
                                            <textarea class="pr-textarea" name="text" maxlength="<?= $limit ?>" required></textarea>
                                        </label>
                                        <button type="submit" class="pr-btn pr-btn--primary"><?= $label === 'Reply' ? 'Post reply' : 'Report review' ?></button>
                                    </form>
                                </details>
                            <?php endforeach; ?>
                            <?php if ($review['report_id'] !== null): ?>
                                <p><?= $review['decision'] === null ? 'Report awaiting Admin review.' : 'Admin dismissed the report.' ?></p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            <?php elseif ($view === 'earnings'): ?>
                <section class="pr-card pr-card-body" style="max-width:620px;">
                    <div class="pr-metric-top" style="margin-bottom:12px;">
                        <span class="pr-metric-label">Verified Payments Recorded This Month</span>
                        <span class="pr-metric-icon"><?= pr_icon('chart') ?></span>
                    </div>
                    <p class="pr-metric-value" style="margin-bottom:10px;"><?= ownerEscape(ownerAmount((string) $metrics['recorded'])) ?></p>
                    <p class="pr-small" style="margin-bottom:18px;">Gross manually verified payments recorded for <strong><?= ownerEscape($facility['facility_name']) ?></strong>. Refund completions are tracked separately under Refunds Due.</p>
                    <a class="pr-btn pr-btn--secondary" href="?view=refunds_due&amp;facility=<?= $facilityId ?>">
                        <?= pr_icon('credit-card', 'pr-icon pr-icon--sm') ?>
                        <span>View Refunds Due</span>
                    </a>
                </section>

            <?php else: ?>
                <section class="pr-card">
                    <div class="pr-empty"><p>This section is not available yet.</p></div>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php dashboardLayoutEnd('owner', $account !== null); ?>

<?php if (!$error && $facility): ?>
<script>
    const feedback = document.querySelector('#schedule-feedback');
    const feedbackText = feedback ? feedback.querySelector('[data-feedback-text]') : null;
    for (const form of document.querySelectorAll('[data-schedule-action], [data-owner-action]')) {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
            const button = form.querySelector('button[type="submit"]');
            if (button) button.disabled = true;
            if (feedback) feedback.hidden = true;
            try {
                const response = await fetch(form.getAttribute('action'), {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'application/json' }
                });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message);
                window.location.assign(result.redirect);
            } catch (error) {
                const msg = error instanceof SyntaxError ? 'The Owner request could not be completed.' : error.message;
                if (feedbackText) feedbackText.textContent = msg;
                if (feedback) {
                    feedback.hidden = false;
                    feedback.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
                if (button) button.disabled = false;
            }
        });
    }
</script>
<?php endif; ?>
</body>
</html>
