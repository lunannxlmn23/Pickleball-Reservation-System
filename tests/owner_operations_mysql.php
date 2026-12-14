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
require_once __DIR__ . '/../app/shared/reservation_lifecycle.php';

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
        $_POST = ['court_name' => "Court $key", 'hourly_rate' => '150.00',
            'barangay_id' => (string) $barangay, 'address' => "Court $key address"];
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
    $db->savepoint('court_addresses');
    $north = insert($db, 'INSERT INTO barangays (barangay_name) VALUES (?)', ["North $nonce"]);
    $west = insert($db, 'INSERT INTO barangays (barangay_name) VALUES (?)', ["West $nonce"]);
    $_POST = ['court_name' => 'North Court', 'hourly_rate' => '150.00', 'barangay_id' => '2147483647', 'address' => '12 North Road'];
    denied(400, fn () => ownerSaveCourt($db, $owner, 'create_court', $facility));
    $_POST['barangay_id'] = (string) $north;
    $createdCourt = ownerSaveCourt($db, $owner, 'create_court', $facility);
    $northCourt = (int) array_column(ownerCourts($db, $owner, $facility), null, 'court_name')['North Court']['court_id'];
    expect($createdCourt['court'] === $northCourt && $createdCourt['facility'] === $facility
        && !ownerRows($db, 'SELECT schedule_id FROM court_schedules WHERE court_id = ?', [$northCourt]),
        'Court creation returns its schedule target and leaves its schedule empty.');
    $_POST['court_name'] = 'Adjacent North Court';
    $adjacent = ownerSaveCourt($db, $owner, 'create_court', $facility)['court'];
    $db->execute_query("UPDATE courts SET created_at = '2026-01-01 00:00:00' WHERE court_id IN (?, ?)", [$northCourt, $adjacent]);
    $db->execute_query("UPDATE courts SET created_at = '2026-02-01 00:00:00' WHERE court_id = ?", [$court]);
    foreach ([1 => $court, 2 => $adjacent, 3 => $northCourt] as $page => $expected) {
        $result = ownerCourtPage($db, $owner, $facility, 'Court', 'Active', 'Public', $page, 1);
        expect($result['total'] === 3 && (int) $result['rows'][0]['court_id'] === $expected,
            'Court pages sort by newest timestamp and highest court ID within the selected facility.');
    }
    expect(count(ownerCourts($db, $owner, $facility)) === 3, 'One listing supports courts in different barangays and courts sharing an address.');
    [, $originalBooking] = fixtureBooking($db, $court, $player, $tomorrow->setTime(11, 0), 'Cancelled');
    [, $earlierSlotBooking] = fixtureBooking($db, $northCourt, $player, $tomorrow->setTime(11, 0), 'Cancelled');
    [, $northBooking] = fixtureBooking($db, $northCourt, $player, $tomorrow->setTime(12, 0), 'Confirmed');
    $locationSchema = playerSchemaCapabilities($db);
    $db->execute_query('UPDATE reservations SET created_at = ? WHERE reservation_id IN (?, ?)',
        ['2025-01-02 00:00:00', $originalBooking, $earlierSlotBooking]);
    $db->execute_query('UPDATE reservations SET created_at = ? WHERE reservation_id = ?', ['2025-01-01 00:00:00', $northBooking]);
    foreach ([$earlierSlotBooking, $originalBooking, $northBooking] as $offset => $expectedBooking) {
        $page = playerReservations($db, $player, $locationSchema, offset: $offset, limit: 1);
        expect((int) $page[0]['reservation_id'] === $expectedBooking,
            'Player bookings sort by booking creation date and descending ID before pagination.');
    }
    $northSlots = playerAvailableSlots($db, 'North Road', $tomorrow, $locationSchema, barangay: $north);
    $originalSlots = playerAvailableSlots($db, '', $tomorrow, $locationSchema, barangay: $barangay);
    expect(count($northSlots) === 1 && (int) $northSlots[0]['court_id'] === $northCourt && $northSlots[0]['address'] === '12 North Road'
        && count($originalSlots) === 1 && (int) $originalSlots[0]['court_id'] === $court && $originalSlots[0]['address'] === 'Court a address',
        'Player search filters by the physical court barangay and searches its street address.');
    $_POST = ['court_name' => 'North Court', 'hourly_rate' => '150.00', 'court_status' => 'Active',
        'barangay_id' => (string) $west, 'address' => '23 West Road'];
    denied(404, fn () => ownerSaveCourt($db, $owners['b'], 'edit_court', $northCourt));
    ownerSaveCourt($db, $owner, 'edit_court', $northCourt);
    $booking = playerReservations($db, $player, $locationSchema, id: $northBooking)[0];
    $courtLocations = array_column(ownerCourts($db, $owner, $facility), null, 'court_name');
    expect((int) $booking['reservation_id'] === $northBooking && $booking['reservation_status'] === 'Confirmed'
        && $booking['address'] === '23 West Road' && $booking['barangay_name'] === "West $nonce",
        'Location edits keep the same booking and show the updated court address.');
    expect($courtLocations['Court a']['address'] === 'Court a address' && $courtLocations['Adjacent North Court']['address'] === '12 North Road',
        'A court location edit preserves other courts at the same listing.');
    expect(!playerAvailableSlots($db, '', $tomorrow, $locationSchema, barangay: $north)
        && count(playerAvailableSlots($db, '', $tomorrow, $locationSchema, barangay: $west)) === 1,
        'Changing the court barangay updates the discovery filter.');
    expect(count(ownerRows($db, 'SELECT message FROM notifications WHERE user_id = ? AND message LIKE ?',
        [$player, '%location for reservation ' . $booking['booking_reference'] . ' changed%'])) === 1,
        'The player with a confirmed future booking is notified of the location change.');
    $_POST = ['facility_name' => 'Updated Venue', 'address' => '20 Facility Road', 'barangay_id' => (string) $north];
    ownerSaveFacilityProfile($db, $owner, $facility);
    $updatedFacility = array_column(ownerFacilities($db, $owner), null, 'facility_id')[$facility];
    $bookingAfterFacilityEdit = playerReservations($db, $player, $locationSchema, id: $northBooking)[0];
    expect((int) $updatedFacility['barangay_id'] === $north && $updatedFacility['address'] === '20 Facility Road'
        && $bookingAfterFacilityEdit['address'] === '23 West Road' && $bookingAfterFacilityEdit['barangay_name'] === "West $nonce",
        'Saving the facility profile updates its barangay while reservations keep the court location.');

    denied(404, fn () => ownerDeleteCourt($db, $owner, $courts['b']));
    denied(409, fn () => ownerDeleteCourt($db, $owner, $court));
    expect(reservationStatus($db, $originalBooking) === 'Cancelled', 'Deleting a court must preserve even cancelled bookings.');
    $day = $tomorrow->format('Y-m-d');
    $db->execute_query('INSERT INTO court_weekly_hours (court_id, weekday, opens_minute, closes_minute) VALUES (?, 1, 600, 660)', [$adjacent]);
    $db->execute_query('INSERT INTO court_date_hours (court_id, local_date) VALUES (?, ?)', [$adjacent, $day]);
    $db->execute_query('INSERT INTO court_schedules (court_id, start_time, end_time) VALUES (?, ?, ?)',
        [$adjacent, ownerUtc($tomorrow->setTime(10, 0)), ownerUtc($tomorrow->setTime(11, 0))]);
    $photo = "assets/uploads/courts/court_{$adjacent}_1234.jpg";
    $db->execute_query('INSERT INTO court_photos (court_id, photo_path) VALUES (?, ?)', [$adjacent, $photo]);
    $deletion = ownerDeleteCourt($db, $owner, $adjacent);
    foreach (['courts', 'court_schedules', 'court_weekly_hours', 'court_date_hours', 'court_photos'] as $table) {
        expect(!ownerRows($db, "SELECT court_id FROM $table WHERE court_id = ?", [$adjacent]), "$table must no longer reference the deleted court.");
    }
    expect($deletion['facility'] === $facility && $deletion['deleted_photo_paths'] === [$photo]
        && (int) auditCount($db, $owner, 'delete_court', $adjacent) === 1,
        'A court deletion is audited and returns its uploaded files for cleanup after commit.');
    $db->query('ROLLBACK TO SAVEPOINT court_addresses');
    [, $foreign] = fixtureBooking($db, $courts['b'], $player, $tomorrow->setTime(10, 0), 'Confirmed');
    foreach (['check_in', 'mark_completed', 'record_refund'] as $action) {
        denied(404, fn () => ownerReservationChange($db, $owner, $action, $foreign, 'Fixture note'));
        expect(auditCount($db, $owner, $action, $foreign) === 0, "Foreign $action must leave no audit.");
    }
    $_POST = ['court_name' => 'Unauthorized', 'hourly_rate' => '1', 'court_status' => 'Inactive'];
    denied(404, fn () => ownerSaveCourt($db, $owner, 'create_court', $facilities['b']));
    denied(404, fn () => ownerSaveCourt($db, $owner, 'edit_court', $courts['b']));
    foreach (['save_weekly_hours', 'save_date_hours', 'remove_date_hours'] as $action) {
        denied(404, fn () => ownerSaveCalendar($db, $owner, $action, $courts['b']));
    }
    $_POST = ['grace_minutes' => '15'];
    denied(404, fn () => ownerSaveGrace($db, $owner, $facilities['b']));
    ownerSaveGrace($db, $owner, $facility);
    expect(auditCount($db, $owner, 'save_no_show_grace', $facility) === 1, 'Grace override must be audited.');

    $statuses = ['Held', 'Pending', 'Approved', 'Confirmed', 'Checked In', 'Completed', 'No-Show', 'Cancelled', 'Expired', 'Rejected'];
    $start = '2026-12-02 01:00:00';
    $end = '2026-12-02 01:45:00';
    $late = '2026-12-02 01:15:00';
    foreach ($statuses as $status) {
        expect(ownerResultAllowed('check_in', $status, null, $start, $end, $late) === ($status === 'Confirmed'), "Check-in state $status");
        expect(ownerResultAllowed('mark_completed', $status, $start, $start, $end, $end) === ($status === 'Checked In'), "Completion state $status");
    }
    expect(!ownerResultAllowed('mark_completed', 'Checked In', null, $start, $end, $late), 'Completion needs a recorded check-in.');
    expect(!ownerResultAllowed('mark_completed', 'Checked In', '2026-12-02 00:59:59', $start, $end, $late), 'Early historical check-in cannot authorize completion.');
    expect(!ownerResultAllowed('mark_completed', 'Checked In', $end, $start, $end, $end), 'Check-in at slot end cannot authorize completion.');
    expect(!ownerResultAllowed('mark_completed', 'Checked In', $late, $start, $end, '2026-12-02 01:14:59'),
        'Completion cannot precede the recorded check-in.');
    expect(ownerResultAllowed('mark_completed', 'Checked In', $late, $start, $end, $late),
        'A valid check-in permits completion before the slot ends.');
    expect(!ownerResultAllowed('check_in', 'Confirmed', null, $start, $end, '2026-12-02 00:59:59'),
        'Check-in is blocked before the slot begins.');
    expect(ownerResultAllowed('check_in', 'Confirmed', null, $start, $end, $start),
        'Check-in is allowed at the slot start.');
    expect(!ownerResultAllowed('check_in', 'Confirmed', null, $start, $end, $end),
        'Check-in is blocked at the slot end.');

    [, $earlyBooking] = fixtureBooking($db, $court, $player, $now->modify('+2 hours'), 'Confirmed');
    denied(409, fn () => ownerReservationChange($db, $owner, 'check_in', $earlyBooking, null));
    [, $missingAttendance] = fixtureBooking($db, $court, $player, $now->modify('-25 minutes'), 'Checked In');
    denied(409, fn () => ownerReservationChange($db, $owner, 'mark_completed', $missingAttendance, null));
    [, $normal] = fixtureBooking($db, $court, $player, $now->modify('-30 minutes'), 'Confirmed');
    denied(409, fn () => ownerReservationChange($db, $owner, 'mark_completed', $normal, null));
    ownerReservationChange($db, $owner, 'check_in', $normal, null);
    expect(reservationStatus($db, $normal) === 'Checked In' && auditCount($db, $owner, 'check_in', $normal) === 1, 'Check-in must be recorded and audited.');
    denied(409, fn () => ownerReservationChange($db, $owner, 'mark_no_show', $normal, null));
    ownerReservationChange($db, $owner, 'mark_completed', $normal, null);
    expect(reservationStatus($db, $normal) === 'Completed' && auditCount($db, $owner, 'mark_completed', $normal) === 1, 'Completion must be recorded and audited.');
    denied(409, fn () => ownerReservationChange($db, $owner, 'cancel_reservation', $normal, 'Already completed', 'other'));

    $db->savepoint('early_completion');
    $earlyCourt = $courts['b'];
    $earlyOwner = $owners['b'];
    [$earlySlot, $earlyComplete] = fixtureBooking($db, $earlyCourt, $player, $now->modify('-30 minutes'), 'Confirmed');
    $db->execute_query("INSERT INTO payments (reservation_id, payment_method, amount, payment_status, verified_by, verified_at)
        VALUES (?, 'GCash', 2, 'Paid', ?, UTC_TIMESTAMP())", [$earlyComplete, $earlyOwner]);
    $overlap = insert($db, 'INSERT INTO court_schedules (court_id, start_time, end_time) VALUES (?, ?, ?)',
        [$earlyCourt, ownerUtc($now->modify('+10 minutes')), ownerUtc($now->modify('+70 minutes'))]);
    $nextSlot = insert($db, 'INSERT INTO court_schedules (court_id, start_time, end_time) VALUES (?, ?, ?)',
        [$earlyCourt, ownerUtc($now->modify('+30 minutes')), ownerUtc($now->modify('+90 minutes'))]);
    $originalTimes = ownerRows($db, 'SELECT start_time, end_time FROM court_schedules WHERE schedule_id = ?', [$earlySlot])[0];
    ownerReservationChange($db, $earlyOwner, 'check_in', $earlyComplete, null);
    $originalCheckIn = ownerRows($db, 'SELECT check_in FROM attendance WHERE reservation_id = ?', [$earlyComplete])[0]['check_in'];
    ownerReservationChange($db, $earlyOwner, 'mark_completed', $earlyComplete, null);
    $completed = ownerRows($db, 'SELECT r.reservation_status, r.refund_required, r.cancelled_at, r.completed_at, t.check_in, t.check_out
        FROM reservations r JOIN attendance t USING (reservation_id) WHERE reservation_id = ?', [$earlyComplete])[0];
    expect($completed['reservation_status'] === 'Completed' && !$completed['refund_required'] && $completed['cancelled_at'] === null,
        'Voluntary early completion cannot be classified as cancellation or create a refund.');
    expect($completed['check_in'] === $originalCheckIn && $completed['completed_at'] === $completed['check_out']
        && $completed['completed_at'] < $originalTimes['end_time']
        && ownerRows($db, 'SELECT start_time, end_time FROM court_schedules WHERE schedule_id = ?', [$earlySlot])[0] === $originalTimes,
        'Early completion preserves the original times and records checkout and completion.');
    $earlySchema = playerSchemaCapabilities($db);
    $conflict = playerSlotHasConflict($earlySchema, true);
    expect((bool) ownerRows($db, "SELECT 1 FROM court_schedules s WHERE s.schedule_id = ? AND $conflict", [$overlap]),
        'The locking booking query blocks a slot that overlaps the remaining reserved time.');
    expect(!ownerRows($db, "SELECT 1 FROM court_schedules s WHERE s.schedule_id = ? AND $conflict", [$nextSlot]),
        'A slot starting exactly at the original end remains available.');
    $today = $now->setTimezone(new DateTimeZone('Asia/Manila'))->setTime(0, 0);
    $available = array_map('intval', array_column(playerAvailableSlots($db, '', $today, $earlySchema,
        court:$earlyCourt, through:$today->modify('+2 days')), 'schedule_id'));
    expect(!in_array($overlap, $available, true) && in_array($nextSlot, $available, true),
        'Player availability hides the overlapping slot and retains the adjacent slot.');
    $db->query('ROLLBACK TO SAVEPOINT early_completion');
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
    $db->savepoint('lifecycle_fixtures');
    $cutoff = ownerUtc($now);
    $beforeCutoff = ownerUtc($now->modify('-1 second'));
    [$noShowSlot, $lateBooking] = fixtureBooking($db, $court, $player, $now->modify('-1 hour'), 'Confirmed');
    [, $validAttendance] = fixtureBooking($db, $court, $player, $now->modify('-2 hours'), 'Confirmed');
    [, $invalidAttendance] = fixtureBooking($db, $court, $player, $now->modify('-3 hours'), 'Confirmed');
    $db->execute_query('INSERT INTO attendance (reservation_id, check_in, recorded_by) VALUES (?, ?, ?), (?, ?, ?)',
        [$validAttendance, ownerUtc($now->modify('-2 hours')), $owner, $invalidAttendance, ownerUtc($now->modify('-2 hours')), $owner]);
    [$expiredSlot, $expiring] = fixtureBooking($db, $court, $player, $now->modify('+20 hours'), 'Held');
    [, $validReceipt] = fixtureBooking($db, $court, $player, $now->modify('+21 hours'), 'Held');
    [, $invalidReceipt] = fixtureBooking($db, $court, $player, $now->modify('+22 hours'), 'Held');
    $db->execute_query('UPDATE reservations SET hold_expires_at = ? WHERE reservation_id IN (?, ?, ?)',
        [$cutoff, $expiring, $validReceipt, $invalidReceipt]);
    $db->execute_query("INSERT INTO payments (reservation_id, payment_method, amount, payment_status, receipt_path, submitted_at)
        VALUES (?, 'GCash', 2, 'Pending Verification', 'synthetic-valid-receipt', ?),
               (?, 'GCash', 2, 'Pending Verification', 'synthetic-late-receipt', ?)",
        [$validReceipt, $beforeCutoff, $invalidReceipt, $cutoff]);
    expireReservationHoldsBatch($db, $beforeCutoff);
    expect(reservationStatus($db, $expiring) === 'Held', 'The hold survives until its exact deadline.');
    expireReservationHoldsBatch($db, $cutoff);
    expireReservationHoldsBatch($db, $cutoff);
    expect(reservationStatus($db, $lateBooking) === 'Confirmed' && reservationStatus($db, $invalidAttendance) === 'Confirmed',
        'The worker leaves Confirmed reservations for Owner review.');
    expect((int) ownerDashboardMetrics($db, $owner, $facility)['results_due'] === 2,
        'The dashboard counts ended Confirmed bookings needing a decision.');
    denied(404, fn () => ownerReservationChange($db, $owners['b'], 'mark_no_show', $lateBooking, null));
    denied(409, fn () => ownerReservationChange($db, $owner, 'mark_no_show', $validAttendance, null));
    try {
        $db->query('SET SESSION timestamp = ' . ($now->getTimestamp() - 1));
        denied(409, fn () => ownerReservationChange($db, $owner, 'mark_no_show', $lateBooking, null));
        $db->query('SET SESSION timestamp = ' . $now->getTimestamp());
        ownerReservationChange($db, $owner, 'mark_no_show', $lateBooking, null);
        ownerReservationChange($db, $owner, 'mark_no_show', $invalidAttendance, null);
        denied(409, fn () => ownerReservationChange($db, $owner, 'mark_no_show', $lateBooking, null));
    } finally {
        $db->query('SET SESSION timestamp = DEFAULT');
    }
    $outcome = ownerRows($db, 'SELECT no_show_confirmed_by, no_show_confirmed_at FROM reservations WHERE reservation_id = ?', [$lateBooking])[0];
    expect((int) $outcome['no_show_confirmed_by'] === $owner && $outcome['no_show_confirmed_at'] === $cutoff,
        'The Owner and confirmation time are recorded at the slot boundary.');
    expect(reservationStatus($db, $validAttendance) === 'Confirmed', 'A valid historical check-in prevents No-Show.');
    expect(reservationStatus($db, $invalidAttendance) === 'No-Show', 'An out-of-window check-in does not prevent No-Show.');
    expect(reservationStatus($db, $validReceipt) === 'Held', 'A valid historical receipt protects its hold.');
    expect(reservationStatus($db, $invalidReceipt) === 'Expired', 'A receipt at the expired deadline cannot protect the hold.');
    expect(ownerRows($db, 'SELECT payment_status FROM payments WHERE reservation_id = ?', [$invalidReceipt])[0]['payment_status'] === 'Pending Verification',
        'Expiration preserves historical payment evidence.');
    expect(reservationStatus($db, $missingAttendance) === 'Checked In', 'The worker never completes a reservation.');
    $schema = playerSchemaCapabilities($db);
    foreach ([[$expiring, $expiredSlot, 'Expired', 'expire_hold'], [$lateBooking, $noShowSlot, 'No-Show', 'mark_no_show']] as [$id, $slot, $status, $action]) {
        $ownerBooking = ownerReservations($db, $owner, $facility, 1, reservationId: $id)['rows'][0];
        $playerBooking = playerReservations($db, $player, $schema, id: $id)[0];
        expect($ownerBooking['reservation_status'] === $status && $playerBooking['reservation_status'] === $status,
            'Both booking histories show the persisted transition at the exact deadline.');
        expect(!ownerRows($db, 'SELECT reservation_id FROM reservations WHERE active_schedule_id = ?', [$slot]), 'The transition releases the active slot.');
        $logs = ownerRows($db, 'SELECT actor_id FROM audit_logs WHERE action_name = ? AND target_id = ?', [$action, $id]);
        expect(count($logs) === 1 && $logs[0]['actor_id'] === ($action === 'expire_hold' ? null : $owner),
            'Retries leave one audit entry with the correct actor.');
        foreach ($action === 'expire_hold' ? [$player, $owner] : [$player] as $recipient) {
            $alerts = ownerRows($db, 'SELECT message FROM notifications WHERE user_id = ? AND message LIKE ?', [$recipient, '%' . $ownerBooking['booking_reference'] . '%']);
            expect(count($alerts) === 1 && str_contains($alerts[0]['message'], $status === 'Expired' ? 'expired' : $status), 'Retry leaves one matching notification per recipient.');
        }
        expect(!ownerRows($db, 'SELECT 1 FROM notifications WHERE user_id = ? AND message LIKE ?',
            [$owners['b'], '%' . $ownerBooking['booking_reference'] . '%']), 'Notifications respect Owner assignments.');
    }
    denied(409, fn () => ownerReservationChange($db, $owner, 'check_in', $lateBooking, null));
    [, $atStart] = fixtureBooking($db, $court, $player, $now, 'Confirmed');
    [, $atEnd] = fixtureBooking($db, $court, $player, $now->modify('-1 hour +1 second'), 'Confirmed');
    try {
        $db->query('SET SESSION timestamp = ' . $now->getTimestamp());
        ownerReservationChange($db, $owner, 'check_in', $atStart, null);
        ownerReservationChange($db, $owner, 'mark_completed', $atStart, null);
        expect(reservationStatus($db, $atStart) === 'Completed', 'Exact-start check-in permits immediate manual completion.');
        $db->query('SET SESSION timestamp = ' . $now->modify('+1 second')->getTimestamp());
        denied(409, fn () => ownerReservationChange($db, $owner, 'check_in', $atEnd, null));
        denied(409, fn () => ownerReservationChange($db, $owner, 'cancel_reservation', $atEnd, 'Exact-end cancellation', 'other'));
        $db->query('SET SESSION timestamp = ' . $now->getTimestamp());
        ownerReservationChange($db, $owner, 'check_in', $atEnd, null);
        foreach ([1, 2] as $secondsAfterNow) {
            $db->query('SET SESSION timestamp = ' . ($now->getTimestamp() + $secondsAfterNow));
            denied(409, fn () => ownerReservationChange($db, $owner, 'cancel_reservation', $atEnd, 'Checked In cutoff', 'other'));
        }
        expect(reservationStatus($db, $atEnd) === 'Checked In', 'At and after the exact end, cancellation preserves Checked In.');
        ownerReservationChange($db, $owner, 'mark_completed', $atEnd, null);
        expect(reservationStatus($db, $atEnd) === 'Completed', 'Normal completion after the original end is allowed.');
    } finally {
        $db->query('SET SESSION timestamp = DEFAULT');
    }
    $db->savepoint('in_slot_cancellation');
    [, $inProgress] = fixtureBooking($db, $court, $player, $now->modify('-10 minutes'), 'Confirmed');
    denied(400, fn () => ownerReservationChange($db, $owner, 'cancel_reservation', $inProgress, ' ', 'owner'));
    ownerReservationChange($db, $owner, 'cancel_reservation', $inProgress, 'Synthetic in-slot closure', 'owner');
    expect(reservationStatus($db, $inProgress) === 'Cancelled', 'The Owner can cancel an un-checked-in Confirmed booking during its slot.');
    expect((int) ownerRows($db, 'SELECT refund_required FROM reservations WHERE reservation_id = ?', [$inProgress])[0]['refund_required'] === 0,
        'In-slot cancellation of an unpaid booking creates no refund requirement.');
    $db->query('ROLLBACK TO SAVEPOINT in_slot_cancellation');
    $policyFilters = ['search'=>'','status'=>'Due','from'=>null,'to'=>null,'page'=>1];
    foreach ([0, 1] as $refundFlag) {
        $slotStart = $now->modify($refundFlag === 0 ? '-12 minutes' : '-11 minutes');
        [, $checkedIn] = fixtureBooking($db, $court, $player, $slotStart, 'Confirmed');
        $db->execute_query('UPDATE reservations SET cancellation_policy_snapshot = ? WHERE reservation_id = ?',
            ['Synthetic terms' . RESERVATION_RULES_SEPARATOR . 'Keep food off the court.', $checkedIn]);
        $db->execute_query("INSERT INTO payments (reservation_id, payment_method, amount, payment_status, verified_by, verified_at)
            VALUES (?, 'GCash', 2, 'Paid', ?, UTC_TIMESTAMP())", [$checkedIn, $owner]);
        if ($refundFlag) {
            $db->execute_query("INSERT INTO refunds (payment_id,refund_amount,refund_method,refund_reason,refund_status,processed_at)
                VALUES (?,0.75,'GCash','Synthetic partial refund','Completed',UTC_TIMESTAMP())", [(int) $db->insert_id]);
        }
        ownerReservationChange($db, $owner, 'check_in', $checkedIn, null);
        $attendance = ownerRows($db, 'SELECT * FROM attendance WHERE reservation_id = ?', [$checkedIn]);
        $payment = ownerRows($db, 'SELECT * FROM payments WHERE reservation_id = ?', [$checkedIn]);
        $reference = ownerRows($db, 'SELECT booking_reference FROM reservations WHERE reservation_id = ?', [$checkedIn])[0]['booking_reference'];
        denied(400, fn () => ownerReservationChange($db, $owner, 'cancel_reservation', $checkedIn, '  ', 'misconduct', '1'));
        denied(400, fn () => ownerReservationChange($db, $owner, 'cancel_reservation', $checkedIn, 'No category'));
        denied(404, fn () => ownerReservationChange($db, $owners['b'], 'cancel_reservation', $checkedIn, 'Another facility', 'misconduct', '1'));
        expect(reservationStatus($db, $checkedIn) === 'Checked In', 'Unauthorized and reasonless attempts preserve the booking.');
        $reason = 'Synthetic closure after check-in';
        ownerReservationChange($db, $owner, 'cancel_reservation', $checkedIn, $reason, $refundFlag ? 'facility' : 'misconduct', $refundFlag ? '' : '1');
        denied(409, fn () => ownerReservationChange($db, $owner, 'cancel_reservation', $checkedIn, 'Duplicate', 'other'));
        denied(409, fn () => ownerReservationChange($db, $owner, 'mark_no_show', $checkedIn, null));
        $cancelled = ownerRows($db, 'SELECT reservation_status, cancellation_reason, cancelled_at, cancelled_by, refund_required,
            no_show_confirmed_at FROM reservations WHERE reservation_id = ?', [$checkedIn])[0];
        expect($cancelled['reservation_status'] === 'Cancelled' && $cancelled['cancellation_reason'] === $reason
            && $cancelled['cancelled_at'] !== null && $cancelled['cancelled_by'] === 'owner' && $cancelled['no_show_confirmed_at'] === null,
            'Cancellation stores the reason and timestamp and prevents a later No-Show.');
        expect((int) $cancelled['refund_required'] === $refundFlag, 'Only the in-slot facility cancellation creates a refund obligation.');
        expect(ownerRows($db, 'SELECT * FROM attendance WHERE reservation_id = ?', [$checkedIn]) === $attendance,
            'Cancellation preserves the complete attendance record.');
        expect(ownerRows($db, 'SELECT * FROM payments WHERE reservation_id = ?', [$checkedIn]) === $payment,
            'Cancellation preserves the complete payment record.');
        $logs = ownerRows($db, 'SELECT actor_id, details FROM audit_logs WHERE action_name = ? AND target_id = ?', ['cancel_reservation', $checkedIn]);
        expect(count($logs) === 1 && (int) $logs[0]['actor_id'] === $owner
            && json_decode($logs[0]['details'], true)['previous_status'] === 'Checked In', 'The audit identifies the responsible Owner and prior status.');
        $details = json_decode($logs[0]['details'], true);
        expect($details['refund_withheld'] === !$refundFlag && $details['misconduct_rule'] === ($refundFlag ? null : 'Keep food off the court.'),
            'Audit stores the cited disclosed rule and the refund decision.');
        $alerts = ownerRows($db, 'SELECT message FROM notifications WHERE user_id = ? AND message LIKE ?', [$player, "%$reference%"]);
        expect(count($alerts) === 1 && str_contains($alerts[0]['message'], 'cancelled by the facility'), 'The Player receives one cancellation notification.');
        if ($refundFlag) {
            [$summary,$dueReport] = ownerFinancialReport($db, $owner, $facility, true, $policyFilters);
            $playerBooking = playerReservations($db, $player, $schema, id:$checkedIn)[0];
            $ownerBooking = ownerReservations($db, $owner, $facility, 1, reservationId:$checkedIn)['rows'][0];
            expect((float) $summary['outstanding'] === 1.25 && (float) $dueReport['rows'][0]['refund_amount'] === 1.25,
                'A completed partial refund is deducted from the actual verified payment in Refunds Due.');
            expect((float) $playerBooking['refund_due_amount'] === 1.25 && (float) $ownerBooking['refund_due_amount'] === 1.25
                && str_contains($alerts[0]['message'], 'PHP 1.25'), 'Both histories and the Player notification show the same balance.');
            expect(reservationPaymentLabel($playerBooking) === 'Partially Refunded' && reservationPaymentLabel($ownerBooking) === 'Partially Refunded',
                'Both histories show the completed partial refund while exposing the amount still due.');
            [$earnings] = ownerFinancialReport($db, $owner, $facility, false, array_replace($policyFilters,['status'=>'']));
            expect((float) $earnings['outstanding'] === 1.25 && (float) $earnings['net'] === 3.25,
                'Earnings distinguish the outstanding refund from the partial refund already recorded.');
            ownerReservationChange($db, $owner, 'record_refund', $checkedIn, 'Synthetic balance transfer');
            denied(409, fn () => ownerReservationChange($db, $owner, 'record_refund', $checkedIn, 'Duplicate balance transfer'));
            [$earnings] = ownerFinancialReport($db, $owner, $facility, false, array_replace($policyFilters,['status'=>'']));
            expect((float) $earnings['outstanding'] === 0.0 && (float) $earnings['net'] === 2.0,
                'Manual confirmation clears only the remaining balance.');
            expect((float) ownerRows($db, 'SELECT refund_amount FROM refunds WHERE payment_id = ?', [$payment[0]['payment_id']])[0]['refund_amount'] === 0.75,
                'Manual balance confirmation preserves the earlier partial refund record.');
        }
    }
    foreach ([
        ['owner', '-13 minutes', '', '', 0], ['other', '-14 minutes', '', '', 0],
        ['misconduct', '-15 minutes', '', '', 0], ['misconduct', '-16 minutes', 'Keep food off the court.', '1', 1],
        ['misconduct', '+7 hours', 'Keep food off the court.', '1', 0],
    ] as [$category, $offset, $rule, $ruleNumber, $priorRefund]) {
        [, $case] = fixtureBooking($db, $court, $player, $now->modify($offset), 'Confirmed');
        $db->execute_query('UPDATE reservations SET refund_required = ?, cancellation_policy_snapshot = ? WHERE reservation_id = ?',
            [$priorRefund, 'Synthetic terms' . ($rule === '' ? '' : RESERVATION_RULES_SEPARATOR . $rule), $case]);
        $db->execute_query("INSERT INTO payments (reservation_id, payment_method, amount, payment_status, verified_by, verified_at)
            VALUES (?, 'GCash', 2, 'Paid', ?, UTC_TIMESTAMP())", [$case, $owner]);
        if ($category === 'misconduct' && $rule === '') {
            denied(400, fn () => ownerReservationChange($db, $owner, 'cancel_reservation', $case, 'Fabricated disclosure', $category, '1'));
        }
        ownerReservationChange($db, $owner, 'cancel_reservation', $case, 'Synthetic cancellation details', $category, $ruleNumber);
        $result = ownerReservations($db, $owner, $facility, 1, reservationId:$case)['rows'][0];
        expect((float) $result['refund_due_amount'] === 2.0 && json_decode($result['cancellation_details'], true)['category'] === $category,
            'The category matrix protects pre-start refunds, undisclosed rules, and previous obligations.');
    }
    [, $fullyRefunded] = fixtureBooking($db, $court, $player, $now->modify('+6 hours'), 'Confirmed');
    $db->execute_query("INSERT INTO payments (reservation_id, payment_method, amount, payment_status, verified_by, verified_at)
        VALUES (?, 'GCash', 2, 'Paid', ?, UTC_TIMESTAMP())", [$fullyRefunded, $owner]);
    $db->execute_query("INSERT INTO refunds (payment_id,refund_amount,refund_method,refund_reason,refund_status,processed_at)
        VALUES (?,2,'GCash','Synthetic prior full refund','Completed',UTC_TIMESTAMP())", [(int) $db->insert_id]);
    $db->execute_query('INSERT INTO player_notification_preferences (user_id,cancellations) VALUES (?,0)
        ON DUPLICATE KEY UPDATE cancellations=0', [$player]);
    ownerReservationChange($db, $owner, 'cancel_reservation', $fullyRefunded, 'Synthetic already-refunded cancellation', 'other');
    $fullyRefundedBooking = ownerReservations($db, $owner, $facility, 1, reservationId:$fullyRefunded)['rows'][0];
    expect($fullyRefundedBooking['refund_status'] === 'Completed' && $fullyRefundedBooking['refund_due_amount'] === null,
        'An earlier full refund leaves no remaining amount to refund.');
    denied(409, fn () => ownerReservationChange($db, $owner, 'record_refund', $fullyRefunded, 'Duplicate full refund'));
    expect(!ownerRows($db, 'SELECT 1 FROM notifications WHERE user_id = ? AND message LIKE ?',
        [$player, '%' . $fullyRefundedBooking['booking_reference'] . '%']), 'Cancellation keeps the Player notification opt-out.');
    denied(400, fn () => ownerReservationChange($db, $owner, 'reject_reservation', $validReceipt, ' '));
    ownerReservationChange($db, $owner, 'reject_reservation', $validReceipt, 'Synthetic historical receipt rejection');
    [, $testDeposit] = fixtureBooking($db, $court, $player, $now->modify('+4 hours'), 'Pending');
    $db->execute_query("INSERT INTO paymongo_demo_checkouts (reservation_id, checkout_id, checkout_url, payment_id, paid_at)
        VALUES (?, ?, 'https://example.test/checkout', ?, UTC_TIMESTAMP())", [$testDeposit, "cs_$nonce", "pay_$nonce"]);
    ownerReservationChange($db, $owner, 'confirm_reservation', $testDeposit, null);
    expect(reservationStatus($db, $testDeposit) === 'Confirmed' && auditCount($db, $owner, 'confirm_reservation', $testDeposit) === 1,
        'Stored test deposit evidence can be confirmed by the assigned Owner.');
    expect(!ownerRows($db, 'SELECT payment_id FROM payments WHERE reservation_id = ?', [$testDeposit]), 'Test deposit stays out of real payment records.');
    denied(409, fn () => ownerReservationChange($db, $owner, 'verify_full_payment', $testDeposit, 'Test evidence'));
    $db->query('ROLLBACK TO SAVEPOINT lifecycle_fixtures');

    $db->savepoint('verified_balance');
    foreach (['-17 minutes', '+26 hours'] as $offset) {
        [, $settled] = fixtureBooking($db, $court, $player, $now->modify($offset), 'Pending');
        $db->execute_query("INSERT INTO payments (reservation_id, payment_method, amount, payment_status, receipt_path, submitted_at)
            VALUES (?, 'GCash', 2, 'Pending Verification', 'synthetic-original-receipt', UTC_TIMESTAMP())", [$settled]);
        $paymentId = (int) $db->insert_id;
        denied(409, fn () => ownerReservationChange($db, $owner, 'verify_full_payment', $settled, 'Premature payment'));
        ownerReservationChange($db, $owner, 'confirm_reservation', $settled, null);
        $scoped = fn () => ownerReservations($db, $owner, $facility, 1, reservationId: $settled)['rows'][0];
        $playerHistory = fn () => playerReservations($db, $player, $schema, id: $settled)[0];
        expect(reservationPaymentLabel($scoped()) === 'Deposit Verified' && reservationPaymentLabel($playerHistory()) === 'Deposit Verified',
            'Confirming the deposit does not settle the full amount.');
        expect((float) $playerHistory()['on_site_balance'] === 8.0, 'The Player sees the remaining amount payable at the facility.');
        denied(404, fn () => ownerReservationChange($db, $owners['b'], 'verify_full_payment', $settled, 'Other facility'));
        ownerReservationChange($db, $owner, 'verify_full_payment', $settled, 'Synthetic balance receipt');
        denied(409, fn () => ownerReservationChange($db, $owner, 'verify_full_payment', $settled, 'Duplicate submission'));
        $payment = ownerRows($db, 'SELECT amount, receipt_path, balance_paid_amount, balance_verified_by FROM payments WHERE payment_id=?', [$paymentId])[0];
        expect((float) $payment['amount'] === 2.0 && $payment['receipt_path'] === 'synthetic-original-receipt'
            && (float) $payment['balance_paid_amount'] === 8.0 && (int) $payment['balance_verified_by'] === $owner,
            'Settlement records the remaining balance without changing the original deposit evidence.');
        expect(reservationPaymentLabel($scoped()) === 'Paid in Full' && reservationPaymentLabel($playerHistory()) === 'Paid in Full'
            && $playerHistory()['on_site_balance'] === null && auditCount($db, $owner, 'verify_full_payment', $settled) === 1,
            'Both histories show one audited settlement and no outstanding on-site balance.');
        if ($offset === '-17 minutes') {
            ownerReservationChange($db, $owner, 'check_in', $settled, null);
            ownerReservationChange($db, $owner, 'mark_completed', $settled, null);
            denied(409, fn () => ownerReservationChange($db, $owner, 'mark_completed', $settled, null));
            $booking = $scoped();
            expect($booking['reservation_status'] === 'Completed' && $booking['check_out'] !== null && reservationPaymentLabel($booking) === 'Paid in Full',
                'One checkout records departure and completes the paid reservation.');
            continue;
        }
        ownerReservationChange($db, $owner, 'cancel_reservation', $settled, 'Synthetic paid booking closure', 'facility');
        expect((float) $scoped()['refund_due_amount'] === 10.0 && reservationPaymentLabel($playerHistory()) === 'Refund Pending',
            'An eligible fully paid cancellation owes both the deposit and the verified balance.');
        $db->execute_query("INSERT INTO refunds (payment_id,refund_amount,refund_method,refund_reason,refund_status)
            VALUES (?,2,'GCash','Synthetic failed transfer','Failed')", [$paymentId]);
        expect(reservationPaymentLabel($scoped()) === 'Refund Pending' && $playerHistory()['refund_paid_amount'] === null,
            'Failed refund evidence does not reduce the amount due.');
        $db->execute_query("UPDATE refunds SET refund_status='Processing' WHERE payment_id=?", [$paymentId]);
        denied(409, fn () => ownerReservationChange($db, $owner, 'record_refund', $settled, 'Overlapping refund transfer'));
        $db->execute_query("UPDATE refunds SET refund_status='Failed' WHERE payment_id=?", [$paymentId]);
        ownerReservationChange($db, $owner, 'record_refund', $settled, 'Synthetic full refund transfer');
        denied(409, fn () => ownerReservationChange($db, $owner, 'record_refund', $settled, 'Synthetic full refund transfer'));
        expect($scoped()['reservation_status'] === 'Cancelled' && reservationPaymentLabel($scoped()) === 'Refunded'
            && reservationPaymentLabel($playerHistory()) === 'Refunded' && (float) $playerHistory()['refund_paid_amount'] === 10.0,
            'Both histories show a full refund while the booking remains cancelled.');
    }
    $db->query('ROLLBACK TO SAVEPOINT verified_balance');
    [, $pending] = fixtureBooking($db, $court, $player, $now->modify('+3 hours'), 'Pending');
    $db->execute_query("INSERT INTO payments (reservation_id, payment_method, amount, payment_status, receipt_path, submitted_at)
        VALUES (?, 'GCash', 2, 'Pending Verification', 'synthetic-receipt', UTC_TIMESTAMP())", [$pending]);
    ownerReservationChange($db, $owner, 'confirm_reservation', $pending, null);
    expect(reservationStatus($db, $pending) === 'Confirmed' && auditCount($db, $owner, 'confirm_reservation', $pending) === 1, 'Receipt approval must be audited.');

    ownerReservationChange($db, $owners['b'], 'cancel_reservation', $foreign, 'Synthetic closure', 'other');
    expect((int) ownerRows($db, 'SELECT refund_required FROM reservations WHERE reservation_id = ?', [$foreign])[0]['refund_required'] === 0,
        'Pre-start cancellation creates no monetary obligation when no verified payment exists.');
    ownerReservationChange($db, $owner, 'cancel_reservation', $pending, 'Synthetic closure', 'other');
    expect(ownerRefundsDue($db, $owner, $facility, 1)['total'] === 1, 'Refund list must show the assigned facility only.');
    expect(ownerRefundsDue($db, $owner, $facilities['b'], 1)['total'] === 0, 'Refund list must not expose another Owner.');
    $outstanding = ownerReservations($db, $owner, $facility, 1, reservationId: $pending)['rows'][0];
    expect($outstanding['refund_status'] === 'Required' && (float) $outstanding['refund_due_amount'] === 2.0,
        'Pre-start cancellation owes the verified deposit rather than the 10.00 scheduled price.');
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
    ownerReservationChange($db, $owner, 'cancel_reservation', $protectedBooking, 'Synthetic closure', 'other');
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
    $metrics = ownerDashboardMetrics($db, $owner, $facility);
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
