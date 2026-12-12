<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/owner/schedule_calendar.php';
require_once __DIR__ . '/../app/player/player_data.php';
require_once __DIR__ . '/../app/owner/reporting.php';
require_once __DIR__ . '/../app/owner/settings.php';
require_once __DIR__ . '/../app/shared/reviews.php';

// The launcher verifies the process and listener before giving this test its data directory.
$expected = realpath($argv[1] ?? '');
if (!$expected || !preg_match('/^PickleReserve-Cancellation-[a-f0-9]{32}$/', basename(dirname($expected)))
    || basename($expected) !== 'Data' || realpath(dirname(dirname($expected))) !== realpath(sys_get_temp_dir())) {
    throw new RuntimeException('Pass the newly initialized validation data directory.');
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli('127.0.0.1', 'root', '', 'pickle_cancel_validation', 19363);
$db->set_charset('utf8mb4');
$db->query("SET SESSION time_zone = '+00:00'");
$server = $db->query('SELECT @@datadir AS dir, VERSION() AS version, @@port AS port, @@bind_address AS bind_address')->fetch_assoc();
if (realpath($server['dir']) !== $expected || $server['version'] !== '8.0.45'
    || (int) $server['port'] !== 19363 || $server['bind_address'] !== '127.0.0.1') {
    throw new RuntimeException('Unexpected instance identity.');
}

$checks = 0;
function expect(bool $pass, string $message): void
{
    global $checks;
    if (!$pass) {
        throw new RuntimeException($message);
    }
    ++$checks;
}

function denied(int $status, callable $action): void
{
    try {
        $action();
    } catch (OwnerError|ReviewError $error) {
        expect($error->getCode() === $status, "Expected $status, got {$error->getCode()}.");
        return;
    }
    throw new RuntimeException("Expected action to fail with $status.");
}

function insert(mysqli $db, string $sql, array $values): int
{
    $db->execute_query($sql, $values);
    return (int) $db->insert_id;
}

function fixtureBooking(mysqli $db, int $court, int $player, DateTimeImmutable $start, string $status): array
{
    $slot = insert($db, 'INSERT INTO court_schedules (court_id, start_time, end_time) VALUES (?, ?, ?)',
        [$court, ownerUtc($start), ownerUtc($start->modify('+1 hour'))]);
    $reservation = insert($db, 'INSERT INTO reservations (booking_reference, schedule_id, player_id, reservation_status, agreed_amount,
        hold_expires_at, hourly_rate_snapshot, deposit_percent_snapshot, deposit_amount_snapshot, cancellation_policy_snapshot)
        VALUES (?, ?, ?, ?, 10, ?, 10, 20, 2, ?)',
        ['P2-' . bin2hex(random_bytes(6)), $slot, $player, $status,
            $status === 'Held' ? gmdate('Y-m-d H:i:s', time() + 600) : null, 'Synthetic terms']);
    return [$slot, $reservation];
}

function reservationStatus(mysqli $db, int $id): string
{
    return ownerRows($db, 'SELECT reservation_status FROM reservations WHERE reservation_id = ?', [$id])[0]['reservation_status'];
}

function auditCount(mysqli $db, int $owner, string $action, int $id): int
{
    return ownerRows($db, 'SELECT COUNT(*) AS total FROM audit_logs WHERE actor_id = ? AND action_name = ? AND target_id = ?',
        [$owner, $action, $id])[0]['total'];
}

$db->begin_transaction();
try {
    $nonce = bin2hex(random_bytes(4));
    $barangay = insert($db, 'INSERT INTO barangays (barangay_name) VALUES (?)', ["Synthetic $nonce"]);
    $player = insert($db, "INSERT INTO users (username, fullname, password, role) VALUES (?, 'Synthetic Player', 'fixture', 'player')", ["p$nonce"]);
    $owners = $facilities = $courts = [];
    foreach (['a', 'b'] as $key) {
        $owners[$key] = insert($db, "INSERT INTO users (username, fullname, password, role) VALUES (?, 'Synthetic Owner', 'fixture', 'owner')", ["$key$nonce"]);
        $facilities[$key] = insert($db, "INSERT INTO facilities (barangay_id, facility_name, facility_type, address, listing_status)
            VALUES (?, ?, 'Public', 'Synthetic address', 'Active')", [$barangay, "Synthetic $key"]);
        $db->execute_query('INSERT INTO facility_owners (facility_id, owner_id) VALUES (?, ?)', [$facilities[$key], $owners[$key]]);
        $_POST = ['court_name' => "Court $key", 'hourly_rate' => '150.00'];
        ownerSaveCourt($db, $owners[$key], 'create_court', $facilities[$key]);
        $courts[$key] = (int) ownerCourts($db, $owners[$key], $facilities[$key])[0]['court_id'];
        expect(auditCount($db, $owners[$key], 'create_court', $courts[$key]) === 1, 'Court creation must be audited.');
    }
    $owner = $owners['a'];
    $court = $courts['a'];
    $facility = $facilities['a'];
    $_POST = ['court_name' => 'Court a', 'hourly_rate' => '150.00', 'court_status' => 'Active', 'deposit_percent' => '35'];
    ownerSaveCourt($db, $owner, 'edit_court', $court);
    expect((int) ownerCourts($db, $owner, $facility)[0]['deposit_percent'] === 35, 'Court-specific deposit setting must persist.');
    foreach (['19', '101', '20.5'] as $invalid) {
        $_POST['deposit_percent'] = $invalid;
        denied(400, fn () => ownerSaveCourt($db, $owner, 'edit_court', $court));
    }
    $_POST['deposit_percent'] = '';
    ownerSaveCourt($db, $owner, 'edit_court', $court);
    expect(ownerCourts($db, $owner, $facility)[0]['deposit_percent'] === null, 'Clearing the deposit restores platform fallback.');
    $tomorrow = new DateTimeImmutable('tomorrow', new DateTimeZone('Asia/Manila'));
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    [, $foreign] = fixtureBooking($db, $courts['b'], $player, $tomorrow->setTime(10, 0), 'Confirmed');
    foreach (['check_in', 'mark_completed', 'mark_no_show', 'record_refund'] as $action) {
        denied(404, fn () => ownerReservationChange($db, $owner, $action, $foreign, 'Fixture note'));
        expect(auditCount($db, $owner, $action, $foreign) === 0, "Foreign $action must leave no audit.");
    }
    denied(404, fn () => ownerSaveCourt($db, $owner, 'create_court', $facilities['b']));
    $_POST = ['court_name' => 'Unauthorized', 'hourly_rate' => '1', 'court_status' => 'Inactive'];
    denied(404, fn () => ownerSaveCourt($db, $owner, 'edit_court', $courts['b']));
    foreach (['save_weekly_hours', 'save_date_hours', 'remove_date_hours'] as $action) {
        denied(404, fn () => ownerSaveCalendar($db, $owner, $action, $courts['b']));
    }
    $_POST = ['grace_minutes' => '15'];
    denied(404, fn () => ownerSaveGrace($db, $owner, $facilities['b']));
    ownerSaveGrace($db, $owner, $facility);
    expect(auditCount($db, $owner, 'save_no_show_grace', $facility) === 1, 'Grace override must be audited.');

    $statuses = ['Held', 'Pending', 'Approved', 'Confirmed', 'Checked In', 'Completed', 'No-Show', 'Cancelled', 'Expired', 'Rejected'];
    foreach ($statuses as $status) {
        $start = '2026-12-02 01:00:00';
        $late = '2026-12-02 01:15:00';
        expect(ownerResultAllowed('check_in', $status, null, $start, 15, $late) === ($status === 'Confirmed'), "Check-in state $status");
        expect(ownerResultAllowed('mark_completed', $status, $start, $start, 15, '2026-12-02 02:00:00') === ($status === 'Checked In'), "Completion state $status");
        expect(ownerResultAllowed('mark_no_show', $status, null, $start, 15, $late) === ($status === 'Confirmed'), "No-show state $status");
    }
    expect(!ownerResultAllowed('mark_no_show', 'Confirmed', null, $start, 15, '2026-12-02 01:14:59'), 'No-show before cutoff.');
    expect(ownerResultAllowed('mark_no_show', 'Confirmed', null, $start, 15, $late), 'No-show at exact cutoff.');
    expect(ownerResultAllowed('mark_no_show', 'Confirmed', null, $start, 15, '2026-12-02 01:15:01'), 'No-show after cutoff.');
    expect(!ownerResultAllowed('mark_no_show', 'Confirmed', $start, $start, 15, $late), 'Recorded check-in blocks no-show.');
    expect(!ownerResultAllowed('mark_completed', 'Checked In', null, $start, 15, $late), 'Completion needs a recorded check-in.');
    expect(!ownerResultAllowed('mark_completed', 'Checked In', $late, $start, 15, '2026-12-02 01:14:59'),
        'Completion cannot precede the recorded check-in.');
    expect(ownerResultAllowed('mark_completed', 'Checked In', $late, $start, 15, $late),
        'A valid check-in permits completion before the slot ends.');
    expect(!ownerResultAllowed('check_in', 'Confirmed', null, $start, 15, '2026-12-02 00:59:59'),
        'Check-in is blocked before the slot begins.');
    expect(ownerResultAllowed('check_in', 'Confirmed', null, $start, 15, $start),
        'Check-in is allowed at the slot start.');
    expect(!ownerResultAllowed('check_in', 'Confirmed', null, $start, 15, '2026-12-02 02:00:00'),
        'Check-in is blocked at the slot end.');

    [, $normal] = fixtureBooking($db, $court, $player, $now->modify('-30 minutes'), 'Confirmed');
    denied(409, fn () => ownerReservationChange($db, $owner, 'mark_completed', $normal, null));
    ownerReservationChange($db, $owner, 'check_in', $normal, null);
    expect(reservationStatus($db, $normal) === 'Checked In' && auditCount($db, $owner, 'check_in', $normal) === 1, 'Check-in must be recorded and audited.');
    denied(409, fn () => ownerReservationChange($db, $owner, 'mark_no_show', $normal, null));
    ownerReservationChange($db, $owner, 'mark_completed', $normal, null);
    expect(reservationStatus($db, $normal) === 'Completed' && auditCount($db, $owner, 'mark_completed', $normal) === 1, 'Completion must be recorded and audited.');
    expect(ownerReservations($db,$owner,$facility,1,reservationId:$foreign)['total'] === 0,
        'A direct reservation details ID never crosses Owner scope.');
    expect(ownerReservations($db,$owner,$facility,1,reservationId:$normal)['total'] === 1,
        'A direct details ID loads the scoped reservation only.');
    submitReservationReview($db,$player,$normal,5,'Synthetic completed-booking review');
    $reviewPage = ownerReviewRows($db,$owner,$facility,1,'completed-booking',5);
    expect($reviewPage['total'] === 1 && ownerReviewRows($db,$owners['b'],$facility)['total'] === 0,
        'Review search and rating filters preserve Owner scope.');
    $reviewId = (int) $reviewPage['rows'][0]['review_id'];
    denied(404,fn()=>ownerReviewAction($db,$owners['b'],$reviewId,'report_review','Out of scope'));
    ownerReviewAction($db,$owner,$reviewId,'reply_to_review','Synthetic reply');
    denied(409,fn()=>ownerReviewAction($db,$owner,$reviewId,'reply_to_review','Duplicate reply'));
    ownerReviewAction($db,$owner,$reviewId,'report_review','Synthetic report');
    denied(409,fn()=>ownerReviewAction($db,$owner,$reviewId,'report_review','Duplicate report'));
    $review = ownerReviewRows($db,$owner,$facility)['rows'][0];
    expect($review['report_id'] !== null && $review['owner_reply'] === 'Synthetic reply',
        'Review list exposes the retained reply and moderation state.');
    [, $lateBooking] = fixtureBooking($db, $court, $player, $now->modify('-2 hours'), 'Confirmed');
    ownerReservationChange($db, $owner, 'mark_no_show', $lateBooking, null);
    expect(reservationStatus($db, $lateBooking) === 'No-Show' && auditCount($db, $owner, 'mark_no_show', $lateBooking) === 1, 'No-show must be recorded and audited.');
    [, $pending] = fixtureBooking($db, $court, $player, $now->modify('+3 hours'), 'Pending');
    $db->execute_query("INSERT INTO payments (reservation_id, payment_method, amount, payment_status, receipt_path, submitted_at)
        VALUES (?, 'GCash', 2, 'Pending Verification', 'synthetic-receipt', UTC_TIMESTAMP())", [$pending]);
    ownerReservationChange($db, $owner, 'confirm_reservation', $pending, null);
    expect(reservationStatus($db, $pending) === 'Confirmed' && auditCount($db, $owner, 'confirm_reservation', $pending) === 1, 'Receipt approval must be audited.');

    ownerReservationChange($db, $owners['b'], 'cancel_reservation', $foreign, 'Synthetic closure');
    ownerReservationChange($db, $owner, 'cancel_reservation', $pending, 'Synthetic closure');
    expect(ownerRefundsDue($db, $owner, $facility, 1)['total'] === 1, 'Refund list must show the assigned facility only.');
    expect(ownerRefundsDue($db, $owner, $facilities['b'], 1)['total'] === 0, 'Refund list must not expose another Owner.');
    expect(ownerReservations($db, $owner, $facility, 1, reservationId: $pending)['rows'][0]['refund_status'] === 'Required',
        'Reservation details show the outstanding refund.');
    ownerReservationChange($db, $owner, 'record_refund', $pending, 'Fixture reference');
    expect(ownerRefundsDue($db, $owner, $facility, 1)['total'] === 0 && auditCount($db, $owner, 'record_refund', $pending) === 1,
        'Recorded refund leaves the due list and is audited.');
    expect(ownerRows($db, 'SELECT payment_status FROM payments WHERE reservation_id = ?', [$pending])[0]['payment_status'] === 'Paid', 'External refund record must preserve payment history.');
    $db->execute_query("INSERT INTO refunds (payment_id,refund_amount,refund_method,refund_reason,refund_status)
        SELECT payment_id,amount,'GCash','Synthetic historical record','Pending' FROM payments WHERE reservation_id=?", [$pending]);
    expect(ownerReservations($db, $owner, $facility, 1, reservationId: $pending)['rows'][0]['refund_status'] === 'Completed',
        'An older pending refund record cannot override a recorded completion in reservation details.');
    denied(409, fn () => ownerReservationChange($db, $owner, 'record_refund', $pending, 'Duplicate'));
    $reportFilters = ['search'=>'','status'=>'Completed','from'=>null,'to'=>null,'page'=>1];
    [$refundSummary,$refundReport] = ownerFinancialReport($db,$owner,$facility,true,$reportFilters);
    expect((int)$refundSummary['completed'] === 1 && $refundReport['total'] === 1, 'Refund report counts manual completions.');
    [$earnings, $payments] = ownerFinancialReport($db,$owner,$facility,false,array_replace($reportFilters,['status'=>'']));
    expect((int)$earnings['verified'] === 1 && (float)$earnings['net'] === 0.0 && $payments['total'] === 1,
        'Recorded net subtracts the full manual refund without altering verified payment history.');
    [, $foreignPayments] = ownerFinancialReport($db,$owner,$facilities['b'],false,array_replace($reportFilters,['status'=>'']));
    expect($foreignPayments['total'] === 0, 'Financial reporting is facility-scoped.');
    expect((int)ownerPortfolioMetrics($db,$owner)['players'] === 1, 'Portfolio counts distinct Players.');

    [$protectedSlot, $protectedBooking] = fixtureBooking($db, $court, $player, $tomorrow->setTime(10, 0), 'Confirmed');
    $original = ownerRows($db, 'SELECT * FROM court_schedules WHERE schedule_id = ?', [$protectedSlot])[0];
    $oldSlot = insert($db, 'INSERT INTO court_schedules (court_id, start_time, end_time) VALUES (?, ?, ?)',
        [$court, ownerUtc($tomorrow->setTime(10, 30)), ownerUtc($tomorrow->setTime(11, 30))]);
    $weekly = array_fill(1, 7, ['open' => '10:00', 'close' => '12:00']);
    $_POST = ['weekly' => $weekly];
    ownerSaveCalendar($db, $owner, 'save_weekly_hours', $court);
    expect(auditCount($db, $owner, 'save_weekly_hours', $court) === 1, 'Template override must be audited.');
    $visible = playerAvailableSlots($db, '', $tomorrow, playerSchemaCapabilities($db));
    expect(count(array_filter($visible, static fn ($row) => (int) $row['court_id'] === $court)) === 1,
        'Two hourly slots should exist tomorrow, with the booked one filtered out.');
    expect(ownerRows($db, 'SELECT calendar_closed FROM court_schedules WHERE schedule_id = ?', [$oldSlot])[0]['calendar_closed'] === 1,
        'An unbooked off-hour legacy slot is retained but cannot prevent the new hourly grid.');
    $_POST = ['local_date' => $tomorrow->format('Y-m-d'), 'opens' => '', 'closes' => ''];
    ownerSaveCalendar($db, $owner, 'save_date_hours', $court);
    expect(ownerRows($db, 'SELECT * FROM court_schedules WHERE schedule_id = ?', [$protectedSlot])[0] === $original,
        'Closure regeneration must preserve the entire booked row.');
    expect(auditCount($db, $owner, 'save_date_hours', $court) === 1, 'Date override must be audited.');
    ownerReservationChange($db, $owner, 'cancel_reservation', $protectedBooking, 'Synthetic closure');
    $visible = playerAvailableSlots($db, '', $tomorrow, playerSchemaCapabilities($db));
    expect(!array_filter($visible, static fn ($row) => (int) $row['court_id'] === $court),
        'A booked slot released after a closure must remain unavailable immediately.');
    ownerSaveCalendar($db, $owner, 'remove_date_hours', $court);
    $visible = playerAvailableSlots($db, '', $tomorrow, playerSchemaCapabilities($db));
    expect(count(array_filter($visible, static fn ($row) => (int) $row['court_id'] === $court)) === 2, 'Removing closure restores weekly hours without duplicates.');
    expect(auditCount($db, $owner, 'remove_date_hours', $court) === 1, 'Restoring weekly hours must be audited.');
    $_POST = ['local_date' => $tomorrow->format('Y-m-d'), 'opens' => '14:00', 'closes' => '15:00'];
    ownerSaveCalendar($db, $owner, 'save_date_hours', $court);
    $overrideRows = array_values(array_filter(playerAvailableSlots($db, '', $tomorrow, playerSchemaCapabilities($db)),
        static fn ($row) => (int) $row['court_id'] === $court));
    expect(count($overrideRows) === 1 && $overrideRows[0]['start_time'] === ownerUtc($tomorrow->setTime(14, 0)),
        'A date override replaces weekly hours for that date.');

    [, $disableBooking] = fixtureBooking($db, $court, $player, $tomorrow->setTime(18, 0), 'Confirmed');
    $_POST = ['court_name' => 'Updated court', 'hourly_rate' => '220.50', 'court_status' => 'Inactive'];
    denied(409, fn () => ownerSaveCourt($db, $owner, 'edit_court', $court));
    $_POST['disable_mode'] = 'block';
    ownerSaveCourt($db, $owner, 'edit_court', $court);
    expect(reservationStatus($db, $disableBooking) === 'Confirmed', 'Blocking new bookings preserves the existing reservation.');
    $_POST['court_status'] = 'Active';
    ownerSaveCourt($db, $owner, 'edit_court', $court);
    $_POST['court_status'] = 'Inactive';
    $_POST['disable_mode'] = 'cancel';
    $_POST['disable_reason'] = 'Synthetic closure';
    [, $receiptUnderReview] = fixtureBooking($db, $court, $player, $tomorrow->setTime(19, 0), 'Pending');
    denied(409, fn () => ownerSaveCourt($db, $owner, 'edit_court', $court));
    expect(reservationStatus($db, $receiptUnderReview) === 'Pending' && reservationStatus($db, $disableBooking) === 'Confirmed',
        'Court-wide cancellation leaves Pending receipts and other bookings untouched until review.');
    ownerReservationChange($db, $owner, 'reject_reservation', $receiptUnderReview, 'Synthetic receipt rejection');
    [, $unpaidHold] = fixtureBooking($db, $court, $player, $tomorrow->setTime(20, 0), 'Held');
    ownerSaveCourt($db, $owner, 'edit_court', $court);
    expect(reservationStatus($db, $disableBooking) === 'Cancelled' && auditCount($db, $owner, 'court_disable_cancel', $disableBooking) === 1,
        'Bulk cancellation must flag and audit the affected reservations.');
    $hold = ownerRows($db, 'SELECT reservation_status,refund_required FROM reservations WHERE reservation_id=?', [$unpaidHold])[0];
    expect($hold['reservation_status'] === 'Cancelled' && (int) $hold['refund_required'] === 0,
        'Court-wide cancellation does not create a refund for an unpaid hold.');
    $metrics = ownerDashboardMetrics($db, $owner, $facility, 15);
    expect((float) $metrics['recorded'] === 2.0 && $metrics['receipts_due'] === 0, 'Metrics count verified payments and actionable receipts.');
    playerReservationAudit($db, $player, 'create_hold', $disableBooking, null, 'Held');
    playerReservationAudit($db, null, 'expire_hold', $disableBooking, 'Held', 'Expired');
    expect(auditCount($db, $player, 'create_hold', $disableBooking) === 1, 'Player status changes keep the acting Player.');
    $automated = ownerRows($db, 'SELECT actor_id, details FROM audit_logs WHERE action_name = ? AND target_id = ?',
        ['expire_hold', $disableBooking])[0];
    expect($automated['actor_id'] === null && json_decode($automated['details'], true)['source'] === 'system',
        'Automated expiry must be distinguishable from a human actor.');
    echo "$checks MySQL assertions passed. Fixture data was isolated in a transaction.\n";
} finally {
    $db->rollback();
}
