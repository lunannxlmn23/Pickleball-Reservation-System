<?php

require_once __DIR__ . '/owner_data.php';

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

function ownerPagination(array $result, array $params, string $key, string $label): void
{
    $page = $result['page'];
    ?>
    <nav class="pagination" aria-label="<?= ownerEscape($label) ?>">
        <?php if ($page > 1): ?>
            <a href="?<?= ownerEscape(http_build_query(array_replace($params, [$key => $page - 1]))) ?>">Previous</a>
        <?php endif; ?>
        <span>Page <?= $page ?> of <?= $result['pages'] ?> · <?= $result['total'] ?> records</span>
        <?php if ($page < $result['pages']): ?>
            <a href="?<?= ownerEscape(http_build_query(array_replace($params, [$key => $page + 1]))) ?>">Next</a>
        <?php endif; ?>
    </nav>
    <?php
}

$error = null;
$facility = null;
$notice = null;

try {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        throw new OwnerError('This dashboard accepts read-only requests.', 405);
    }
    $ownerId = ownerSessionId();
    $db = ownerDb();
    $account = ownerAccount($db, $ownerId);

    if (array_diff(array_keys($_GET), ['facility', 'court', 'date', 'schedule_page', 'reservation_page'])) {
        throw new OwnerError('This dashboard does not recognize that request.', 400);
    }
    $selected = ownerInteger($_GET['facility'] ?? null);
    $schedulePage = ownerInteger($_GET['schedule_page'] ?? 1);
    $reservationPage = ownerInteger($_GET['reservation_page'] ?? 1);
    $courtInput = $_GET['court'] ?? '';
    $selectedCourt = ownerInteger($courtInput);
    $dateInput = $_GET['date'] ?? '';
    $date = $dateInput === '' ? null : ownerManilaDate($dateInput, 'Y-m-d');
    if ((isset($_GET['facility']) && $selected === null) || ($courtInput !== '' && $selectedCourt === null)
        || $schedulePage === null || $reservationPage === null) {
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
        $activeCourts = array_filter($courts, static fn (array $court): bool => $court['court_status'] === 'Active');
        $canManage = $facility['listing_status'] === 'Active';
        $schedules = ownerSchedules($db, $ownerId, $facilityId, $schedulePage, $selectedCourt, $date);
        $reservations = ownerReservations($db, $ownerId, $facilityId, $reservationPage);
        $params = ['facility' => $facilityId, 'court' => $selectedCourt, 'date' => $date?->format('Y-m-d'), 'schedule_page' => $schedules['page'],
            'reservation_page' => $reservations['page']];
        $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
        $notice = $_SESSION['owner_schedule_notice'] ?? null;
        unset($_SESSION['owner_schedule_notice']);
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
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f6f3; color: #20322a; font: 1rem/1.5 system-ui, sans-serif; }
        header { background: #133a2b; color: #fff; }
        .wrap { width: min(100% - 2rem, 76rem); margin-inline: auto; }
        header .wrap, main { padding-block: 1.5rem; }
        h1, h2, p { margin: 0 0 .6rem; }
        h1 { font-size: clamp(1.6rem, 4vw, 2.4rem); }
        h2 { font-size: 1.25rem; }
        a { color: #155b3b; }
        a:focus-visible { outline: 2px solid #155b3b; outline-offset: 3px; }
        section, .message { background: #fff; border: 1px solid #dce6df; border-radius: .65rem; margin-bottom: 1rem; padding: 1rem; }
        .facilities, .pagination { display: flex; gap: .75rem; flex-wrap: wrap; align-items: center; }
        .facilities { margin-bottom: 1rem; }
        .facilities a { border: 1px solid #cdded2; border-radius: .4rem; padding: .35rem .7rem; background: #fff; }
        .facilities [aria-current] { background: #155b3b; color: #fff; }
        .table-wrap { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; text-align: left; }
        th, td { padding: .6rem; border-bottom: 1px solid #e4ede6; vertical-align: top; }
        th { background: #eef5ef; white-space: nowrap; }
        .status { display: inline-block; padding: .1rem .45rem; border-radius: .3rem; background: #eaf3ec; }
        .pagination { margin-top: .8rem; }
        .controls { display: flex; flex-wrap: wrap; align-items: end; gap: .6rem; margin-block: .7rem; }
        .controls label { display: grid; gap: .2rem; }
        input, select, button { font: inherit; padding: .3rem .5rem; border: 1px solid #a8c1b1; border-radius: .35rem; }
        button { background: #155b3b; color: #fff; cursor: pointer; }
        .schedule-action { display: flex; flex-wrap: wrap; gap: .4rem; }
        #schedule-feedback { color: #8b2424; }
    </style>
</head>
<body>
    <header><div class="wrap">
        <h1>Owner Dashboard</h1>
        <?php if (!$error): ?><p><?= ownerEscape($account['fullname']) ?></p><?php endif; ?>
    </div></header>
    <main class="wrap">
    <?php if ($error): ?>
        <p class="message" role="alert"><?= ownerEscape($error) ?></p>
        <?php if (http_response_code() === 401): ?><a href="../login.php">Sign in</a><?php endif; ?>
    <?php elseif (!$facility): ?>
        <p class="message">You have no active facility assignments.</p>
    <?php else: ?>
        <nav class="facilities" aria-label="Assigned facilities">
            <?php foreach ($facilities as $item): ?>
                <a href="?facility=<?= (int) $item['facility_id'] ?>"<?= (int) $item['facility_id'] === $facilityId ? ' aria-current="page"' : '' ?>><?= ownerEscape($item['facility_name']) ?></a>
            <?php endforeach; ?>
        </nav>
        <section>
            <h2><?= ownerEscape($facility['facility_name']) ?></h2>
            <p><?= ownerEscape($facility['address']) ?> · <?= ownerEscape($facility['barangay_name']) ?></p>
            <p><?= ownerEscape($facility['facility_type']) ?> · <span class="status"><?= ownerEscape($facility['listing_status']) ?></span></p>
        </section>
        <section>
            <h2>Courts</h2>
            <?php if (!$courts): ?><p>No courts are recorded for this facility.</p><?php else: ?>
            <div class="table-wrap"><table>
                <thead><tr><th scope="col">Court</th><th scope="col">Hourly rate</th><th scope="col">Status</th></tr></thead>
                <tbody><?php foreach ($courts as $court): ?><tr>
                    <td><?= ownerEscape($court['court_name']) ?></td>
                    <td>₱<?= ownerEscape(number_format((float) $court['hourly_rate'], 2)) ?></td>
                    <td><span class="status"><?= ownerEscape($court['court_status']) ?></span></td>
                </tr><?php endforeach; ?></tbody>
            </table></div>
            <?php endif; ?>
        </section>
        <section>
            <h2>Court schedules</h2>
            <?php if ($notice !== null): ?><p role="status"><?= ownerEscape($notice) ?></p><?php endif; ?>
            <p id="schedule-feedback" role="alert" hidden></p>
            <form method="get" class="controls">
                <input type="hidden" name="facility" value="<?= $facilityId ?>">
                <label>Court <select name="court"><option value="">All courts</option>
                    <?php foreach ($courts as $courtId => $court): ?>
                        <option value="<?= (int) $courtId ?>"<?= $selectedCourt === (int) $courtId ? ' selected' : '' ?>><?= ownerEscape($court['court_name']) ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>Date (Manila) <input type="date" name="date" value="<?= ownerEscape($date?->format('Y-m-d')) ?>"></label>
                <button type="submit">Filter schedules</button>
            </form>
            <?php if ($canManage && $activeCourts): ?>
                <form method="post" action="actions.php" class="controls" data-schedule-action>
                    <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="create_schedule">
                    <label>Court for new schedule <select name="court_id" required>
                        <?php foreach ($activeCourts as $courtId => $court): ?>
                            <option value="<?= (int) $courtId ?>"<?= $selectedCourt === (int) $courtId ? ' selected' : '' ?>><?= ownerEscape($court['court_name']) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label>Start (Manila) <input type="datetime-local" name="start" required></label>
                    <button type="submit">Create one-hour schedule</button>
                </form>
            <?php elseif (!$canManage): ?>
                <p>Schedule changes require an active facility listing.</p>
            <?php endif; ?>
            <?php if (!$schedules['rows']): ?><p>No schedules are recorded for this facility.</p><?php else: ?>
            <div class="table-wrap"><table>
                <thead><tr><th scope="col">Court</th><th scope="col">Start (Manila)</th><th scope="col">End (Manila)</th><th scope="col">Slot status</th><th scope="col">Schedule action</th></tr></thead>
                <tbody><?php foreach ($schedules['rows'] as $slot): ?><tr>
                    <td><?= ownerEscape($slot['court_name']) ?></td>
                    <td><?= ownerEscape(ownerManilaTime($slot['start_time'])) ?></td>
                    <td><?= ownerEscape(ownerManilaTime($slot['end_time'])) ?></td>
                    <td><span class="status"><?= ownerEscape($slot['held'] ? 'Reserved' : $slot['schedule_status']) ?></span>
                        <?php if ($slot['held']): ?> · Reservation on slot<?php endif; ?>
                        <?php if ($slot['schedule_status'] === 'Blocked'): ?> · <?= ownerEscape($slot['block_reason'] ?? 'Blocked') ?><?php endif; ?>
                        <?php if ($slot['court_status'] !== 'Active'): ?> · Court <?= ownerEscape($slot['court_status']) ?><?php endif; ?>
                    </td>
                    <td>
                        <?php if ($canManage && !$slot['has_reservations'] && $slot['start_time'] > $nowUtc
                            && ($slot['schedule_status'] === 'Available' || $slot['court_status'] === 'Active')): ?>
                        <form method="post" action="actions.php" class="schedule-action" data-schedule-action>
                            <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="schedule_id" value="<?= (int) $slot['schedule_id'] ?>">
                            <?php if ($slot['schedule_status'] === 'Available'): ?>
                                <input type="hidden" name="action" value="block_schedule">
                                <input name="reason" required maxlength="255" placeholder="Block reason" aria-label="Block reason">
                                <button type="submit">Block schedule</button>
                            <?php else: ?>
                                <input type="hidden" name="action" value="reopen_schedule">
                                <button type="submit">Reopen schedule</button>
                            <?php endif; ?>
                        </form>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                </tr><?php endforeach; ?></tbody>
            </table></div>
            <?php ownerPagination($schedules, $params, 'schedule_page', 'Schedule pages'); ?>
            <?php endif; ?>
        </section>
        <section>
            <h2>Reservations and history</h2>
            <?php if (!$reservations['rows']): ?><p>No reservations are recorded for this facility.</p><?php else: ?>
            <div class="table-wrap"><table>
                <thead><tr><th scope="col">Reference</th><th scope="col">Player</th><th scope="col">Court</th><th scope="col">Start (Manila)</th><th scope="col">End (Manila)</th><th scope="col">Reservation</th><th scope="col">Payment</th><th scope="col">Attendance</th><th scope="col">Refund</th></tr></thead>
                <tbody><?php foreach ($reservations['rows'] as $booking): ?><tr>
                    <td><?= ownerEscape($booking['booking_reference']) ?></td>
                    <td><?= ownerEscape($booking['player_name']) ?></td>
                    <td><?= ownerEscape($booking['court_name']) ?></td>
                    <td><?= ownerEscape(ownerManilaTime($booking['start_time'])) ?></td>
                    <td><?= ownerEscape(ownerManilaTime($booking['end_time'])) ?></td>
                    <td><span class="status"><?= ownerEscape($booking['reservation_status']) ?></span></td>
                    <td><?= ownerEscape($booking['payment_status'] ?? '—') ?></td>
                    <td><?php if ($booking['check_out'] !== null): ?>Checked out · <?= ownerEscape(ownerManilaTime($booking['check_out'])) ?>
                        <?php elseif ($booking['check_in'] !== null): ?>Checked in · <?= ownerEscape(ownerManilaTime($booking['check_in'])) ?>
                        <?php else: ?>—<?php endif; ?></td>
                    <td><?= ownerEscape($booking['refund_status'] ?? '—') ?></td>
                </tr><?php endforeach; ?></tbody>
            </table></div>
            <?php ownerPagination($reservations, $params, 'reservation_page', 'Reservation pages'); ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    </main>
    <?php if (!$error && $facility): ?>
    <script>
        const feedback = document.querySelector('#schedule-feedback');
        for (const form of document.querySelectorAll('[data-schedule-action]')) {
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const button = form.querySelector('button');
                button.disabled = true;
                feedback.hidden = true;
                try {
                    const response = await fetch(form.action, {
                        method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }
                    });
                    const result = await response.json();
                    if (!response.ok || !result.success) throw new Error(result.message);
                    window.location.assign(result.redirect);
                } catch (error) {
                    feedback.textContent = error instanceof SyntaxError ? 'The schedule request could not be completed.' : error.message;
                    feedback.hidden = false;
                    feedback.scrollIntoView({ block: 'nearest' });
                    button.disabled = false;
                }
            });
        }
    </script>
    <?php endif; ?>
</body>
</html>
