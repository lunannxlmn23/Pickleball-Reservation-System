<?php

require_once __DIR__ . '/schedule_calendar.php';
require_once __DIR__ . '/owner_controls.php';
require_once __DIR__ . '/../notifications.php';
requireRouteRole('owner', __FILE__);
require_once __DIR__ . '/../assets/dashboard_layout.php';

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
        'Confirmed', 'Approved', 'Active', 'Available', 'Paid' => 'pr-badge--success',
        'Pending', 'Held', 'Pending Approval', 'Pending Verification', 'Reserved' => 'pr-badge--warn',
        'Rejected', 'Cancelled', 'Expired', 'Blocked', 'Inactive', 'No-Show' => 'pr-badge--danger',
        default => '',
    };
}

function ownerPagination(array $result, array $params, string $key, string $label): void
{
    $page = $result['page'];
    ?>
    <footer class="pr-table-footer">
        <span class="pr-mono">Page <?= $page ?> of <?= max(1, (int) $result['pages']) ?> · <?= (int) $result['total'] ?> records</span>
        <?php if ($result['pages'] > 1): ?>
            <nav class="pr-pagination" aria-label="<?= ownerEscape($label) ?>">
                <?php if ($page > 1): ?>
                    <a class="pr-page-btn" href="?<?= ownerEscape(http_build_query(array_replace($params, [$key => $page - 1]))) ?>">
                        <?= pr_icon('chevron-left', 'pr-icon pr-icon--sm') ?>
                        <span>Previous</span>
                    </a>
                <?php endif; ?>
                <?php if ($page < $result['pages']): ?>
                    <a class="pr-page-btn" href="?<?= ownerEscape(http_build_query(array_replace($params, [$key => $page + 1]))) ?>">
                        <span>Next</span>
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
    $notifications = userNotifications($db, $ownerId);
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
        $grace = (int) $facility['no_show_grace_minutes'];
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
        if ($view === 'reservations') {
            $reservations = ownerReservations($db, $ownerId, $facilityId, $reservationPage,
                $reservationStatus === '' ? null : $reservationStatus);
        }
        if (in_array($view, ['dashboard', 'earnings'], true)) {
            $metrics = ownerDashboardMetrics($db, $ownerId, $facilityId, $grace);
        }
        if ($view === 'refunds_due') {
            $refunds = ownerRefundsDue($db, $ownerId, $facilityId, $reservationPage);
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
    error_log('PickleReserve Owner dashboard error (' . get_class($exception) . ').');
    $error = 'The Owner dashboard could not be loaded. Try again.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PickleReserve | Owner Dashboard</title>
    <link rel="stylesheet" href="../assets/ui.css">
    <style>
        .facility-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 18px;
        }
        .facility-tab {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            min-height: 38px;
            padding: 0 14px;
            border: 1px solid var(--pr-border-strong);
            border-radius: var(--pr-radius-md);
            background: var(--pr-surface);
            color: var(--pr-ink-secondary);
            font-size: 13.5px;
            font-weight: 600;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .facility-tab:hover {
            border-color: var(--pr-green);
            color: var(--pr-forest);
        }
        .facility-tab[aria-current="page"] {
            background: var(--pr-forest);
            border-color: var(--pr-forest);
            color: #FFFFFF;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.8fr) repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }
        .summary-card {
            background: var(--pr-surface);
            border: 1px solid var(--pr-border);
            border-radius: var(--pr-radius-lg);
            padding: 18px 20px;
            box-shadow: var(--pr-shadow-xs);
        }
        .summary-label {
            display: flex;
            align-items: center;
            justify-content: space-between;
            color: var(--pr-muted);
            font-size: 12.5px;
            font-weight: 600;
            margin-bottom: 10px;
        }
        .summary-label .pr-icon {
            color: var(--pr-green);
        }
        .summary-value {
            font-family: var(--pr-font-display);
            font-size: 24px;
            font-weight: 700;
            line-height: 1.1;
            color: var(--pr-ink);
        }
        .summary-sub {
            margin-top: 5px;
            font-size: 12.5px;
            color: var(--pr-muted);
        }

        .toolbar-stack {
            display: grid;
            gap: 12px;
            padding: 16px 22px;
            border-bottom: 1px solid var(--pr-border);
            background: var(--pr-surface-subtle);
        }
        .toolbar-row {
            display: flex;
            flex-wrap: wrap;
            align-items: end;
            gap: 12px;
        }
        .toolbar-row--create {
            padding: 14px;
            border: 1px solid #CFE3D6;
            border-radius: var(--pr-radius-md);
            background: #F3F9F5;
        }
        .toolbar-row .pr-field {
            min-width: 170px;
            flex: 0 1 210px;
        }

        .schedule-inline {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }
        .schedule-inline .pr-input {
            min-height: 32px;
            padding: 4px 9px;
            width: 170px;
            font-size: 12.5px;
        }

        .res-actions {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 6px;
        }
        .res-reject-form {
            display: grid;
            gap: 8px;
        }
        .res-reject-form .pr-textarea {
            min-height: 68px;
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

        @media (max-width: 960px) {
            .summary-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 600px) {
            .summary-grid {
                grid-template-columns: 1fr;
            }
            .toolbar-stack {
                padding: 14px 16px;
            }
            .toolbar-row .pr-field {
                flex: 1 1 100%;
            }
        }
    </style>
</head>
<body class="pr-app">
<?php dashboardLayoutStart('owner', $view, $account !== null, $facility ? ['facility' => $facilityId] : [], $account['fullname'] ?? null); ?>
    <div class="pr-wrap">
        <div class="pr-page-head">
            <div>
                <h1 class="pr-page-title"><?= ownerEscape(DASHBOARD_MENUS['owner'][$view][0] ?? 'Refunds due') ?></h1>
                <p class="pr-page-subtitle">Manage assigned facilities, one-hour court schedules, and booking verifications.</p>
            </div>
        </div>
        <?php if (isset($notifications)) notificationBell($notifications); ?>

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
                <nav class="facility-tabs" aria-label="Assigned facilities">
                    <?php foreach ($facilities as $item): ?>
                        <a class="facility-tab" href="?<?= ownerEscape(http_build_query(['view' => $view, 'facility' => (int) $item['facility_id']])) ?>"<?= (int) $item['facility_id'] === $facilityId ? ' aria-current="page"' : '' ?>>
                            <?= pr_icon('building', 'pr-icon pr-icon--sm') ?>
                            <span><?= ownerEscape($item['facility_name']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <?php if ($view === 'dashboard'): ?>
            <section class="summary-grid" aria-label="Facility overview">
                <article class="summary-card">
                    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:8px;">
                        <h2 style="font-size:17px;font-weight:700;"><?= ownerEscape($facility['facility_name']) ?></h2>
                        <span class="pr-badge <?= ownerBadgeClass((string) $facility['listing_status']) ?>"><?= ownerEscape($facility['listing_status']) ?></span>
                    </div>
                    <p class="pr-small" style="display:flex;align-items:center;gap:6px;margin-bottom:4px;">
                        <?= pr_icon('map-pin', 'pr-icon pr-icon--sm') ?>
                        <span><?= ownerEscape($facility['address']) ?> · <?= ownerEscape($facility['barangay_name']) ?></span>
                    </p>
                    <p class="pr-small">Facility type: <strong><?= ownerEscape($facility['facility_type']) ?></strong></p>
                </article>

                <article class="summary-card">
                    <div class="summary-label">Today's bookings <?= pr_icon('calendar') ?></div>
                    <p class="summary-value pr-mono"><?= (int) $metrics['today_count'] ?></p>
                </article>

                <article class="summary-card">
                    <div class="summary-label">Upcoming <?= pr_icon('clock') ?></div>
                    <p class="summary-value pr-mono"><?= (int) $metrics['upcoming'] ?></p>
                </article>

                <article class="summary-card">
                    <div class="summary-label">Needs action <?= pr_icon('alert-circle') ?></div>
                    <p class="summary-value pr-mono"><?= (int) $metrics['receipts_due'] + (int) $metrics['results_due'] ?></p>
                    <p class="summary-sub"><?= (int) $metrics['receipts_due'] ?> receipts to verify · <?= (int) $metrics['results_due'] ?> results to mark</p>
                </article>
                <article class="summary-card">
                    <div class="summary-label">Earnings recorded this month <?= pr_icon('chart') ?></div>
                    <p class="summary-value pr-mono"><?= ownerEscape(ownerAmount((string) $metrics['recorded'])) ?></p>
                    <p class="summary-sub">Verified payments recorded</p>
                </article>
                <article class="summary-card">
                    <div class="summary-label">Average rating</div>
                    <p class="summary-value pr-mono">—</p>
                </article>
            </section>

            <?php endif; ?>
            <?php if ($notice !== null): ?>
                <div class="pr-notice" role="status"><?= pr_icon('check-circle') ?><span><?= ownerEscape($notice) ?></span></div>
            <?php endif; ?>
            <div id="schedule-feedback" class="pr-notice pr-notice--error" role="alert" hidden>
                <?= pr_icon('alert-circle') ?><span data-feedback-text></span>
            </div>

            <?php if ($view === 'courts'): ?>
            <section class="pr-card">
                <div class="pr-card-head">
                    <h2 class="pr-card-title">
                        <?= pr_icon('court') ?>
                        <span>Courts</span>
                    </h2>
                    <span class="pr-small pr-mono"><?= count($courts) ?> <?= count($courts) === 1 ? 'court' : 'courts' ?></span>
                </div>
                <div class="pr-card-body"><?php ownerCourtForm($facilityId, $depositBounds); ?></div>
                <?php if (!$courts): ?>
                    <div class="pr-empty">
                        <p>No courts are recorded for this facility.</p>
                    </div>
                <?php else: ?>
                    <div class="pr-table-wrap">
                        <table class="pr-table">
                            <thead>
                                <tr>
                                    <th scope="col">Court</th>
                                    <th scope="col">Hourly rate</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($courts as $court): ?>
                                    <tr>
                                        <td><strong><?= ownerEscape($court['court_name']) ?></strong></td>
                                        <td class="pr-mono">₱<?= ownerEscape(number_format((float) $court['hourly_rate'], 2)) ?></td>
                                        <td><span class="pr-badge <?= ownerBadgeClass((string) $court['court_status']) ?>"><?= ownerEscape($court['court_status']) ?></span></td>
                                        <td><details class="pr-details">
                                            <summary class="pr-btn pr-btn--secondary pr-btn--sm">Edit court</summary>
                                            <div class="pr-details-panel"><?php ownerCourtForm($facilityId, $depositBounds, $court); ?></div>
                                        </details></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <?php elseif ($view === 'schedules'): ?>
            <?php if ($calendarCourt !== null): ?>
                <p>Editing hours for <strong><?= ownerEscape($courts[$calendarCourt]['court_name']) ?></strong>. Use the court filter to switch courts.</p>
                <?php ownerCalendarForms($calendarCourt, $calendar); ?>
            <?php endif; ?>
            <section class="pr-card">
                <div class="pr-card-head">
                    <h2 class="pr-card-title">
                        <?= pr_icon('clock') ?>
                        <span>Court schedules</span>
                    </h2>
                    <span class="pr-small">One-hour slots · Asia/Manila</span>
                </div>

                <div class="toolbar-stack">
                    <form method="get" class="toolbar-row">
                        <input type="hidden" name="view" value="<?= ownerEscape($view) ?>">
                        <input type="hidden" name="facility" value="<?= $facilityId ?>">
                        <label class="pr-field">
                            <span>Filter by court</span>
                            <select class="pr-select" name="court">
                                <option value="">All courts</option>
                                <?php foreach ($courts as $courtId => $court): ?>
                                    <option value="<?= (int) $courtId ?>"<?= $selectedCourt === (int) $courtId ? ' selected' : '' ?>><?= ownerEscape($court['court_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="pr-field">
                            <span>Date (Manila)</span>
                            <input class="pr-input" type="date" name="date" value="<?= ownerEscape($date?->format('Y-m-d')) ?>">
                        </label>
                        <button class="pr-btn pr-btn--secondary" type="submit">
                            <?= pr_icon('filter', 'pr-icon pr-icon--sm') ?>
                            <span>Filter schedules</span>
                        </button>
                    </form>

                    <?php if (!$canManage): ?>
                        <div class="pr-notice pr-notice--warn" style="margin-bottom:0;">
                            <?= pr_icon('info') ?>
                            <span>Schedule changes require an active facility listing.</span>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!$schedules['rows']): ?>
                    <div class="pr-empty">
                        <div class="pr-empty-icon"><?= pr_icon('clock', 'pr-icon pr-icon--lg') ?></div>
                        <p>No schedules are recorded for the selected filters.</p>
                    </div>
                <?php else: ?>
                    <div class="pr-table-wrap">
                        <table class="pr-table">
                            <thead>
                                <tr>
                                    <th scope="col">Court</th>
                                    <th scope="col">Start (Manila)</th>
                                    <th scope="col">End (Manila)</th>
                                    <th scope="col">Slot status</th>
                                    <th scope="col">Schedule action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($schedules['rows'] as $slot): ?>
                                    <?php $slotLabel = $slot['held'] ? 'Reserved' : ($slot['calendar_closed'] ? 'Closed by calendar' : $slot['schedule_status']); ?>
                                    <tr>
                                        <td><strong><?= ownerEscape($slot['court_name']) ?></strong></td>
                                        <td class="pr-mono"><?= ownerEscape(ownerManilaTime($slot['start_time'])) ?></td>
                                        <td class="pr-mono"><?= ownerEscape(ownerManilaTime($slot['end_time'])) ?></td>
                                        <td>
                                            <span class="pr-badge <?= ownerBadgeClass((string) $slotLabel) ?>"><?= ownerEscape($slotLabel) ?></span>
                                            <?php if ($slot['held']): ?>
                                                <div class="pr-small" style="margin-top:3px;">Active reservation on slot</div>
                                            <?php endif; ?>
                                            <?php if ($slot['schedule_status'] === 'Blocked'): ?>
                                                <div class="pr-small" style="margin-top:3px;"><?= ownerEscape($slot['block_reason'] ?? 'Blocked') ?></div>
                                            <?php endif; ?>
                                            <?php if ($slot['court_status'] !== 'Active'): ?>
                                                <div class="pr-small" style="margin-top:3px;">Court <?= ownerEscape($slot['court_status']) ?></div>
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
            <section class="pr-card">
                <div class="pr-card-head">
                    <h2 class="pr-card-title">
                        <?= pr_icon('calendar') ?>
                        <span>Reservations &amp; history</span>
                    </h2>
                    <a class="pr-btn pr-btn--secondary pr-btn--sm" href="?view=refunds_due&amp;facility=<?= $facilityId ?>">Refunds due</a>
                    <form method="get" class="toolbar-row" style="gap:8px;">
                        <input type="hidden" name="view" value="<?= ownerEscape($view) ?>">
                        <input type="hidden" name="facility" value="<?= $facilityId ?>">
                        <input type="hidden" name="court" value="<?= ownerEscape((string) ($selectedCourt ?? '')) ?>">
                        <input type="hidden" name="date" value="<?= ownerEscape($date?->format('Y-m-d') ?? '') ?>">
                        <select class="pr-select" name="reservation_status" aria-label="Filter reservation status" style="min-height:34px;width:auto;min-width:160px;">
                            <option value="">All statuses</option>
                            <?php foreach ($reservationStatuses as $status): ?>
                                <option value="<?= ownerEscape($status) ?>"<?= $reservationStatus === $status ? ' selected' : '' ?>><?= ownerEscape($status) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit">
                            <?= pr_icon('filter', 'pr-icon pr-icon--sm') ?>
                            <span>Filter</span>
                        </button>
                    </form>
                </div>

                <?php if (!$reservations['rows']): ?>
                    <div class="pr-empty">
                        <div class="pr-empty-icon"><?= pr_icon('calendar', 'pr-icon pr-icon--lg') ?></div>
                        <p>No reservations are recorded for this facility.</p>
                    </div>
                <?php else: ?>
                    <div class="pr-table-wrap">
                        <table class="pr-table">
                            <thead>
                                <tr>
                                    <th scope="col">Reference</th>
                                    <th scope="col">Player</th>
                                    <th scope="col">Court</th>
                                    <th scope="col">Start (Manila)</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Agreed</th>
                                    <th scope="col">Payment</th>
                                    <th scope="col">Attendance</th>
                                    <th scope="col">Refund</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reservations['rows'] as $booking): ?>
                                    <tr>
                                        <td class="pr-mono"><strong><?= ownerEscape($booking['booking_reference']) ?></strong></td>
                                        <td><?= ownerEscape($booking['player_name']) ?></td>
                                        <td><?= ownerEscape($booking['court_name']) ?></td>
                                        <td class="pr-mono"><?= ownerEscape(ownerManilaTime($booking['start_time'])) ?></td>
                                        <td>
                                            <span class="pr-badge <?= ownerBadgeClass((string) $booking['reservation_status']) ?>"><?= ownerEscape($booking['reservation_status']) ?></span>
                                            <?php if ($booking['rejection_reason'] !== null): ?>
                                                <div class="pr-small" style="margin-top:4px;max-width:180px;"><?= ownerEscape($booking['rejection_reason']) ?></div>
                                            <?php endif; ?>
                                            <?php if ($booking['cancelled_at'] !== null): ?>
                                                <div class="pr-small"><?= ownerEscape($booking['cancellation_reason']) ?></div>
                                                <div class="pr-small"><?= ownerEscape(ownerManilaTime($booking['cancelled_at'])) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="pr-mono <?= $booking['agreed_amount'] === null ? 'amount-unknown' : '' ?>"><?= ownerEscape(ownerAmount($booking['agreed_amount'])) ?></td>
                                        <td>
                                            <div><?= ownerEscape($booking['payment_status'] ?? '—') ?></div>
                                            <?php if ($booking['payment_amount'] !== null): ?>
                                                <div class="pr-small pr-mono"><?= ownerEscape(ownerAmount($booking['payment_amount'])) ?>
                                                    · <?= $booking['payment_status'] === 'Paid' ? 'Verified payment' : 'Payment record' ?></div>
                                            <?php endif; ?>
                                            <?php if ($booking['deposit_amount_snapshot'] !== null): ?>
                                                <div class="pr-small">Expected deposit <?= ownerEscape(ownerAmount($booking['deposit_amount_snapshot'])) ?></div>
                                            <?php endif; ?>
                                            <?php if ($booking['receipt_path'] !== null && $booking['payment_id'] !== null): ?>
                                                <a class="receipt-link" href="payment_receipt.php?id=<?= (int) $booking['payment_id'] ?>">
                                                    <?= pr_icon('file-text', 'pr-icon pr-icon--sm') ?>
                                                    <span>View receipt</span>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                        <td class="pr-small pr-mono">
                                            <?php if ($booking['check_out'] !== null): ?>Checked out · <?= ownerEscape(ownerManilaTime($booking['check_out'])) ?>
                                            <?php elseif ($booking['check_in'] !== null): ?>Checked in · <?= ownerEscape(ownerManilaTime($booking['check_in'])) ?>
                                            <?php else: ?>—<?php endif; ?>
                                        </td>
                                        <td>
                                            <?= ownerEscape($booking['refund_status'] ?? '—') ?>
                                            <?php if ($booking['refund_required']): ?>
                                                <div class="pr-small"><?= $booking['refund_done_at'] === null ? 'Full refund required' : 'Refund completion recorded' ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php $canCancel = ownerCanCancelReservation($booking['reservation_status'], $booking['hold_expires_at'], $booking['start_time'], $nowUtc); ?>
                                            <?php $resultActions = array_filter([
                                                'check_in' => 'Check in', 'mark_completed' => 'Mark Completed', 'mark_no_show' => 'Mark No-show',
                                            ], fn ($action) => ownerResultAllowed($action, $booking['reservation_status'], $booking['check_in'],
                                                $booking['start_time'], (int) ($booking['no_show_grace_snapshot'] ?? $grace), $nowUtc), ARRAY_FILTER_USE_KEY); ?>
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
                                                <div class="res-actions">
                                                    <?php if ($free || $newReceipt || $paid): ?>
                                                        <form method="post" action="actions.php" data-owner-action data-confirm="Verify the payment evidence and confirm this reservation?">
                                                            <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                                                            <input type="hidden" name="action" value="confirm_reservation">
                                                            <input type="hidden" name="reservation_id" value="<?= (int) $booking['reservation_id'] ?>">
                                                            <button class="pr-btn pr-btn--primary pr-btn--sm" type="submit">
                                                                <?= pr_icon('check', 'pr-icon pr-icon--sm') ?>
                                                                <span><?= $newReceipt ? 'Verify & confirm' : 'Confirm' ?><?= $free ? ' free' : '' ?></span>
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
                                                                <button class="pr-btn pr-btn--danger-solid pr-btn--sm" type="submit">Confirm rejection</button>
                                                            </form>
                                                        </div>
                                                    </details>
                                                </div>
                                            <?php elseif (!$canCancel && !$resultActions): ?>
                                                <span class="pr-muted">—</span>
                                            <?php endif; ?>
                                            <?php foreach ($resultActions as $action => $label): ?>
                                                <form method="post" action="actions.php" data-owner-action data-confirm="<?= ownerEscape($label . '?') ?>">
                                                    <?php ownerActionFields($action, 'reservation_id', (int) $booking['reservation_id']); ?>
                                                    <button class="pr-btn pr-btn--secondary pr-btn--sm" type="submit"><?= ownerEscape($label) ?></button>
                                                </form>
                                            <?php endforeach; ?>
                                            <?php if ($canCancel): ?>
                                                <details class="pr-details">
                                                    <summary class="pr-btn pr-btn--secondary pr-btn--sm">Cancel reservation</summary>
                                                    <div class="pr-details-panel">
                                                        <form method="post" action="actions.php" class="res-reject-form" data-owner-action
                                                              data-confirm="<?= $booking['reservation_status'] === 'Confirmed' ? 'Cancel this reservation and record a full refund requirement?' : 'Cancel this unpaid hold?' ?>">
                                                            <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                                                            <input type="hidden" name="action" value="cancel_reservation">
                                                            <input type="hidden" name="reservation_id" value="<?= (int) $booking['reservation_id'] ?>">
                                                            <label class="pr-field"><span>Cancellation reason</span>
                                                                <textarea class="pr-textarea" name="reason" required maxlength="1000"></textarea>
                                                            </label>
                                                            <button class="pr-btn pr-btn--danger-solid pr-btn--sm" type="submit">Confirm cancellation</button>
                                                        </form>
                                                    </div>
                                                </details>
                                            <?php endif; ?>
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
                <section class="pr-card">
                    <div class="pr-card-head"><h2 class="pr-card-title">Facilities and attendance settings</h2></div>
                    <div class="pr-card-body">
                        <?php if (ownerCanPublishListing($facility['listing_status'])): ?>
                            <form method="post" action="actions.php" data-owner-action>
                                <?php ownerActionFields('publish_listing', 'facility_id', $facilityId); ?>
                                <button class="pr-btn pr-btn--primary" type="submit">Publish facility</button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="actions.php" class="toolbar-row" data-owner-action>
                            <?php ownerActionFields('save_no_show_grace', 'facility_id', $facilityId); ?>
                            <label class="pr-field"><span>No-show grace period after slot start (minutes)</span>
                                <input class="pr-input" type="number" name="grace_minutes" required min="0" max="1440" value="<?= $grace ?>">
                            </label>
                            <button class="pr-btn pr-btn--primary" type="submit">Save grace period</button>
                        </form>
                    </div>
                </section>
            <?php elseif ($view === 'earnings'): ?>
                <section class="pr-card pr-card-body">
                    <h2 class="pr-card-title">Earnings recorded this month</h2>
                    <p class="pr-mono"><?= ownerEscape(ownerAmount((string) $metrics['recorded'])) ?></p>
                    <p>Gross verified payments. Refund completion is recorded separately.</p>
                    <a href="?view=refunds_due&amp;facility=<?= $facilityId ?>">Refunds due</a>
                </section>
            <?php elseif ($view !== 'dashboard'): ?>
                <section class="pr-card"><div class="pr-empty"><p>This section is not available yet.</p></div></section>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php dashboardLayoutEnd('owner'); ?>

<?php if (!$error && $facility): ?>
<script>
    const feedback = document.querySelector('#schedule-feedback');
    const feedbackText = feedback ? feedback.querySelector('[data-feedback-text]') : null;
    for (const form of document.querySelectorAll('[data-schedule-action], [data-owner-action]')) {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
            const button = form.querySelector('button[type="submit"]');
            button.disabled = true;
            if (feedback) feedback.hidden = true;
            try {
                const response = await fetch(form.action, {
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
                button.disabled = false;
            }
        });
    }
</script>
<?php endif; ?>
</body>
</html>
