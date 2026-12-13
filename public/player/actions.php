<?php

require_once __DIR__ . '/../../app/player/disputes.php';
requireRouteRole('player', __FILE__, true);
require_once __DIR__ . '/../../app/shared/private_storage.php';
require_once __DIR__ . '/../../app/shared/request_limits.php';
require_once __DIR__ . '/../../app/shared/notifications.php';
require_once __DIR__ . '/../../app/shared/reviews.php';
require_once __DIR__ . '/../../app/player/paymongo_demo.php';
require_once __DIR__ . '/../../app/shared/reservation_lifecycle.php';

function playerInteger(mixed $value): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    return $number === false ? null : $number;
}

function playerCreateHold(mysqli $db, int $player, int $scheduleId, string $disclosedRulesToken): array
{
    $target = $db->execute_query("SELECT s.court_id, c.facility_id FROM court_schedules s
        JOIN courts c ON c.court_id = s.court_id WHERE s.schedule_id = ?", [$scheduleId])->fetch_assoc();
    if (!$target) {
        throw new PlayerError('That time slot is not available.', 404);
    }
    $facilityId = (int) $target['facility_id'];
    $courtId = (int) $target['court_id'];

    $schema = playerSchemaCapabilities($db);
    $rulesColumn = playerHasColumn($schema, 'facilities', 'booking_rules') ? 'booking_rules' : 'NULL';
    $facility = $db->execute_query("SELECT listing_status, $rulesColumn AS booking_rules FROM facilities WHERE facility_id = ? FOR UPDATE",
        [$facilityId])->fetch_assoc();
    if (!$db->execute_query("SELECT id FROM users WHERE id = ? AND role = 'player' AND account_status = 'Active' FOR UPDATE", [$player])->fetch_assoc()) {
        throw new PlayerError('Player access is required.', 403);
    }
    $disclosedRules = $facility['booking_rules'] ?? '';
    if ($disclosedRules !== '' && (!isset($_SESSION['booking_rules_key'])
        || !hash_equals(playerBookingRulesToken($scheduleId, $disclosedRules), $disclosedRulesToken))) {
        throw new PlayerError('Review the current facility rules before reserving this slot.', 409);
    }
    $depositColumn = playerHasColumn($schema, 'courts', 'deposit_percent') ? 'deposit_percent' : 'NULL';
    $court = $db->execute_query("SELECT hourly_rate, $depositColumn AS deposit_percent, court_status FROM courts
        WHERE court_id = ? AND facility_id = ? AND barangay_id IS NOT NULL AND CHAR_LENGTH(TRIM(address)) > 0 FOR UPDATE",
        [$courtId, $facilityId])->fetch_assoc();
    $calendar = playerCalendarCondition($schema);
    $schedule = $db->execute_query("SELECT s.start_time, s.end_time, s.schedule_status FROM court_schedules s
        JOIN courts c ON c.court_id = s.court_id
        WHERE s.schedule_id = ? AND s.court_id = ? AND ($calendar) FOR UPDATE OF s", [$scheduleId, $courtId])->fetch_assoc();
    $assignment = $db->execute_query("SELECT facility_owner_id FROM facility_owners
        WHERE facility_id = ? AND assignment_status = 'Active' LIMIT 1 FOR UPDATE", [$facilityId])->fetch_assoc();
    if (($facility['listing_status'] ?? null) !== 'Active' || ($court['court_status'] ?? null) !== 'Active'
        || ($schedule['schedule_status'] ?? null) !== 'Available' || !$assignment) {
        throw new PlayerError('That time slot is not available.', 409);
    }
    if ($schedule['start_time'] <= gmdate('Y-m-d H:i:s')
        || (new DateTimeImmutable($schedule['end_time'], new DateTimeZone('UTC')))->getTimestamp()
            - (new DateTimeImmutable($schedule['start_time'], new DateTimeZone('UTC')))->getTimestamp() !== 3600) {
        throw new PlayerError('That time slot is no longer eligible.', 409);
    }

    $active = $db->execute_query('SELECT reservation_id
        FROM reservations WHERE active_schedule_id = ? FOR UPDATE', [$scheduleId])->fetch_assoc();
    if ($active && !expireReservationHold($db, (int) $active['reservation_id'])) {
        throw new PlayerError('Another player already holds this time slot.', 409);
    }
    // The court lock above serializes overlapping slot claims with other bookings and Owner actions.
    if ($db->execute_query('SELECT 1 FROM court_schedules s WHERE s.schedule_id = ? AND ' . playerSlotHasConflict($schema, true),
        [$scheduleId])->fetch_assoc()) {
        throw new PlayerError('This court already has a booking that overlaps the selected time.', 409);
    }

    $rules = playerRules($db, $schema);
    $depositPercent = $court['deposit_percent'] === null
        ? $rules['default_deposit_percent'] : (int) $court['deposit_percent'];
    if ($depositPercent < $rules['deposit_min_percent'] || $depositPercent > $rules['deposit_max_percent']) {
        throw new PlayerError('The court deposit setting is outside the current Admin limits.', 409);
    }
    $rateCents = playerAmountCents((string) $court['hourly_rate']);
    $depositCents = playerDepositCents($rateCents, $depositPercent);
    $deposit = playerFormatMoneyCents($depositCents);
    $rate = playerFormatMoneyCents($rateCents);
    $expires = gmdate('Y-m-d H:i:s', time() + $rules['slot_hold_minutes'] * 60);
    $reference = 'PR-' . strtoupper(bin2hex(random_bytes(8)));
    $terms = 'Deposit ' . $depositPercent . '%. Request a refund before '
        . (new DateTimeImmutable(reservationRefundCutoff($schedule['start_time']), new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Asia/Manila'))->format('M j, Y g:i A') . ' (Manila) if you have not checked in.';
    if ($disclosedRules !== '') {
        $terms .= RESERVATION_RULES_SEPARATOR . $disclosedRules;
    }
    $snapshot = playerHasColumn($schema, 'reservations', 'dispute_window_snapshot');
    $columns = $snapshot ? ', no_show_grace_snapshot, dispute_window_snapshot, overdue_refund_days_snapshot' : '';
    $values = [$reference, $scheduleId, $player, $rate, $expires, $rate, $depositPercent, $deposit, $terms];
    if ($snapshot) {
        $grace = $db->execute_query('SELECT no_show_grace_minutes, no_show_grace_override FROM facilities WHERE facility_id = ?',
            [$facilityId])->fetch_assoc();
        array_push($values, $grace['no_show_grace_override'] ? (int) $grace['no_show_grace_minutes'] : $rules['default_no_show_grace_minutes'],
            $rules['dispute_window_hours'], $rules['overdue_refund_days']);
    }
    $parameters = $snapshot ? ', ?, ?, ?' : '';
    $db->execute_query("INSERT INTO reservations
        (booking_reference, schedule_id, player_id, reservation_status, agreed_amount, hold_expires_at,
         hourly_rate_snapshot, deposit_percent_snapshot, deposit_amount_snapshot, cancellation_policy_snapshot$columns)
        VALUES (?, ?, ?, 'Held', ?, ?, ?, ?, ?, ?$parameters)", $values);
    $reservationId = (int) $db->insert_id;
    playerReservationAudit($db, $player, 'create_hold', $reservationId, null, 'Held');
    return ['reservation_id' => $reservationId, 'booking_reference' => $reference];
}

function playerRequestRefund(mysqli $db, array $schema, int $player, int $id): bool
{
    if (!playerRefundRequestsAvailable($schema)) {
        throw new PlayerError('Refund requests are temporarily unavailable.', 503);
    }
    $hasTestPayments = playerHasColumn($schema, 'paymongo_demo_checkouts', 'paid_at');
    $testPaid = $hasTestPayments ? 'd.paid_at' : 'NULL';
    $testJoin = $hasTestPayments ? 'LEFT JOIN paymongo_demo_checkouts d ON d.reservation_id=r.reservation_id' : '';
    $booking = $db->execute_query("SELECT r.reservation_status, r.booking_reference, r.cancelled_by,
            c.facility_id, s.start_time, a.check_in, $testPaid AS test_paid_at,
            p.payment_status, p.amount AS payment_amount
        FROM reservations r JOIN court_schedules s ON s.schedule_id=r.schedule_id
        JOIN courts c ON c.court_id=s.court_id
        LEFT JOIN attendance a ON a.reservation_id=r.reservation_id
        LEFT JOIN payments p ON p.reservation_id=r.reservation_id
        $testJoin
        WHERE r.player_id=? AND r.reservation_id=? FOR UPDATE OF r", [$player, $id])->fetch_assoc();
    if (!$booking) {
        throw new PlayerError('Reservation not available.', 404);
    }
    $test = $booking['test_paid_at'] !== null;
    if ($booking['reservation_status'] === 'Cancelled' && $booking['cancelled_by'] === 'player') {
        return $test;
    }
    $paid = $test || ($booking['payment_status'] === 'Paid' && (float) $booking['payment_amount'] > 0);
    $now = $db->query('SELECT UTC_TIMESTAMP() AS now_utc')->fetch_assoc()['now_utc'];
    if (!reservationRefundEligible($booking['reservation_status'], $booking['check_in'], $paid, $booking['start_time'], $now)) {
        throw new PlayerError('This reservation is no longer eligible for a refund request.', 409);
    }
    $db->execute_query("UPDATE reservations SET reservation_status='Cancelled', cancelled_by='player',
        cancellation_reason='Player requested a deposit refund.', cancelled_at=UTC_TIMESTAMP(),
        refund_required=?, refund_required_at=UTC_TIMESTAMP(), hold_expires_at=NULL
        WHERE reservation_id=? AND reservation_status='Confirmed' AND UTC_TIMESTAMP() < ?",
        [(int) !$test, $id, reservationRefundCutoff($booking['start_time'])]);
    if ($db->affected_rows !== 1) {
        throw new PlayerError('The refund request deadline has passed.', 409);
    }
    playerReservationAudit($db, $player, $test ? 'request_test_refund' : 'request_refund', $id, 'Confirmed', 'Cancelled');
    $db->execute_query("INSERT INTO notifications(user_id,message)
        SELECT u.id,? FROM facility_owners a JOIN users u ON u.id=a.owner_id
        WHERE a.facility_id=? AND a.assignment_status='Active' AND u.role='owner' AND u.account_status='Active'",
        [($test ? 'Test refund requested for ' : 'Refund requested for ') . $booking['booking_reference'] . '.', $booking['facility_id']]);
    return $test;
}

function playerSubmitReceipt(mysqli $db, int $player, int $reservationId, string $method, ?string &$newReceipt): array
{
    if (!in_array($method, ['GCash', 'Bank Transfer'], true)) {
        throw new PlayerError('Choose GCash or bank transfer.', 400);
    }
    if (!$db->execute_query("SELECT id FROM users WHERE id = ? AND role = 'player' AND account_status = 'Active' FOR UPDATE", [$player])->fetch_assoc()) {
        throw new PlayerError('Player access is required.', 403);
    }
    $reservation = $db->execute_query("SELECT r.reservation_id, r.reservation_status, r.hold_expires_at,
            r.deposit_amount_snapshot, r.booking_reference, p.payment_id, p.payment_status, p.receipt_path, c.facility_id,
            c.barangay_id, c.address
        FROM reservations r JOIN court_schedules s ON s.schedule_id=r.schedule_id JOIN courts c ON c.court_id=s.court_id
        LEFT JOIN payments p ON p.reservation_id = r.reservation_id
        WHERE r.reservation_id = ? AND r.player_id = ? FOR UPDATE OF r", [$reservationId, $player])->fetch_assoc();
    if (!$reservation) {
        throw new PlayerError('Reservation not available.', 404);
    }
    if ($reservation['reservation_status'] !== 'Held'
        || $reservation['hold_expires_at'] === null || $reservation['hold_expires_at'] <= gmdate('Y-m-d H:i:s')) {
        throw new PlayerError('This unpaid hold has expired. Choose an available time again.', 409);
    }
    if ($reservation['barangay_id'] === null || trim((string) $reservation['address']) === '') {
        throw new PlayerError('The court address is unavailable. Contact the facility before paying.', 409);
    }
    if (playerHasColumn(playerSchemaCapabilities($db), 'paymongo_demo_checkouts', 'checkout_id')
        && $db->execute_query('SELECT 1 FROM paymongo_demo_checkouts WHERE reservation_id=?', [$reservationId])->fetch_assoc()) {
        throw new PlayerError('Use the existing PayMongo checkout for this reservation.', 409);
    }
    $amount = (string) $reservation['deposit_amount_snapshot'];
    if (playerAmountCents($amount) < 1) {
        throw new PlayerError('This reservation does not require a payment receipt.', 409);
    }
    if ($reservation['payment_status'] !== null && !in_array($reservation['payment_status'], ['Unpaid', 'Pending Verification'], true)) {
        throw new PlayerError('This reservation already has a recorded payment decision.', 409);
    }

    $storageKey = $newReceipt = storePaymentReceipt($_FILES['receipt'] ?? []);
    $oldStorageKey = $reservation['receipt_path'];
    if ($reservation['payment_id'] === null) {
        $db->execute_query("INSERT INTO payments
            (reservation_id, payment_method, amount, receipt_path, payment_status, submitted_at)
            VALUES (?, ?, ?, ?, 'Pending Verification', UTC_TIMESTAMP())",
            [$reservationId, $method, $amount, $storageKey]);
    } else {
        $db->execute_query("UPDATE payments SET payment_method = ?, amount = ?, receipt_path = ?,
            payment_status = 'Pending Verification', submitted_at = UTC_TIMESTAMP(),
            verified_by = NULL, verified_at = NULL, verification_notes = NULL
            WHERE payment_id = ? AND payment_status IN ('Unpaid', 'Pending Verification')",
            [$method, $amount, $storageKey, (int) $reservation['payment_id']]);
    }
    $db->execute_query("UPDATE reservations SET reservation_status = 'Pending', hold_expires_at = NULL
        WHERE reservation_id = ? AND reservation_status = 'Held' AND hold_expires_at > UTC_TIMESTAMP()", [$reservationId]);
    if ($db->affected_rows !== 1) {
        throw new PlayerError('This unpaid hold has expired. Choose an available time again.', 409);
    }
    playerReservationAudit($db, $player, 'submit_receipt', $reservationId, 'Held', 'Pending');
    $db->execute_query("INSERT INTO notifications(user_id,message)
        SELECT u.id,? FROM facility_owners a JOIN users u ON u.id=a.owner_id
        WHERE a.facility_id=? AND a.assignment_status='Active' AND u.role='owner' AND u.account_status='Active'",
        ['Receipt ready for verification for ' . $reservation['booking_reference'] . '.', $reservation['facility_id']]);
    return ['storage_key' => $storageKey, 'old_storage_key' => $oldStorageKey];
}

runAuthPost(static function (): void {
    $storedReceipt = null;
    try {
        $db = playerDb();
        $player = playerId($db);
        if (postString('action') === 'submit_review') {
            if (!is_string($_SESSION['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], postString('csrf_token'))) {
                throw new ReviewError('Invalid request token.', 403);
            }
            $id = playerInteger($_POST['reservation_id'] ?? null);
            $rating = playerInteger($_POST['rating'] ?? null);
            if ($id === null || $rating === null || $rating > 5 || $_FILES
                || array_diff(array_keys($_POST), ['action', 'csrf_token', 'reservation_id', 'rating', 'body'])) {
                throw new ReviewError('Select a reservation and a rating from 1 to 5.', 400);
            }
            $body = reviewText('body', 1000, 'a review', true);
            $db->begin_transaction();
            try {
                submitReservationReview($db, $player, $id, $rating, $body);
                $db->commit();
            } catch (Throwable $error) {
                $db->rollback();
                throw $error;
            }
            $_SESSION['player_feedback'] = 'Review submitted.';
            authResponse(200, true, 'Review submitted.', ['redirect' => 'dashboard.php?view=reservations&id=' . $id]);
        }
        $schema = playerSchemaCapabilities($db);
        if (postString('action') === 'open_dispute') {
            if (!is_string($_SESSION['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], postString('csrf_token'))) {
                throw new PlayerError('Invalid request token.', 403);
            }
            if (!playerDisputesAvailable($schema)) {
                throw new PlayerError('Disputes are temporarily unavailable.', 503);
            }
            $id = playerInteger($_POST['reservation_id'] ?? null);
            if ($id === null || array_diff(array_keys($_POST), ['action', 'reservation_id', 'csrf_token', 'reason'])
                || array_diff(array_keys($_FILES), ['evidence'])) {
                throw new PlayerError('Invalid dispute request.', 400);
            }
            $db->begin_transaction();
            try {
                playerOpenDispute($db, $player, $id, trim(postString('reason')), $storedReceipt);
                $db->commit();
                $storedReceipt = null;
            } catch (Throwable $error) {
                $db->rollback();
                if ($storedReceipt !== null) {
                    removePrivateStoredFile($storedReceipt);
                    $storedReceipt = null;
                }
                throw $error;
            }
            authResponse(200, true, 'Dispute submitted.', ['redirect' => 'dashboard.php?view=reservations&id=' . $id]);
        }
        $rules = playerRules($db, $schema);
        if (!$schema['booking_ready'] || !$rules['settings_available']) {
            throw new PlayerError('New bookings are temporarily unavailable while the booking database setup is completed.', 503);
        }
        if (!is_string($_SESSION['csrf_token'] ?? null)
            || !hash_equals($_SESSION['csrf_token'], postString('csrf_token'))) {
            throw new PlayerError('Invalid request token. Reload and try again.', 403);
        }
        $action = postString('action');
        $allowed = match ($action) {
            'create_hold' => ['schedule_id', 'disclosed_rules_token'],
            'submit_receipt' => ['reservation_id', 'payment_method', 'receipt'],
            'start_demo_checkout' => ['reservation_id', 'checkout_method'],
            'request_refund' => ['reservation_id'],
            default => throw new PlayerError('This Player action is unavailable.', 400),
        };
        $postedKeys = array_keys($_POST);
        $fileKeys = array_keys($_FILES);
        if (array_diff($postedKeys, ['action', 'csrf_token', ...array_diff($allowed, ['receipt'])])
            || array_diff($fileKeys, in_array('receipt', $allowed, true) ? ['receipt'] : [])
            || (in_array('receipt', $allowed, true) !== isset($_FILES['receipt']))) {
            throw new PlayerError('Unexpected booking request fields.', 400);
        }

        if ($action === 'create_hold') {
            $scheduleId = playerInteger($_POST['schedule_id'] ?? null);
            if ($scheduleId === null) {
                throw new PlayerError('Choose a valid available time slot.', 400);
            }
            if (!takeRequestAllowance($db, 'hold', (string) $player, 60, 10)) {
                header('Retry-After: 60');
                throw new PlayerError('Too many booking attempts. Try again in one minute.', 429);
            }
            $db->begin_transaction();
            try {
                $result = playerCreateHold($db, $player, $scheduleId, postString('disclosed_rules_token'));
                $db->commit();
            } catch (Throwable $error) {
                $db->rollback();
                throw $error;
            }
            authResponse(200, true, 'Continue to checkout to confirm your reservation.', [
                'redirect' => 'dashboard.php?view=book&step=pay&id=' . $result['reservation_id'],
            ]);
        }

        $reservationId = playerInteger($_POST['reservation_id'] ?? null);
        if ($reservationId === null) {
            throw new PlayerError('Choose a valid reservation.', 400);
        }
        if ($action === 'request_refund') {
            $db->begin_transaction();
            try {
                $test = playerRequestRefund($db, $schema, $player, $reservationId);
                $db->commit();
            } catch (Throwable $error) {
                $db->rollback();
                throw $error;
            }
            $message = $test ? 'Reservation cancelled. Your test refund request was recorded.' : 'Reservation cancelled. Your refund request was sent to the facility.';
            $_SESSION['player_feedback'] = $message;
            authResponse(200, true, $message, ['redirect' => 'dashboard.php?view=reservations&id=' . $reservationId]);
        }
        if ($action === 'start_demo_checkout') {
            if (!playerHasColumn($schema, 'paymongo_demo_checkouts', 'checkout_id')) {
                throw new PlayerError('Payment checkout is currently unavailable.', 503);
            }
            if (!takeRequestAllowance($db, 'demo_checkout', (string) $player, 60, 10)) {
                throw new PlayerError('Too many checkout attempts. Try again in one minute.', 429);
            }
            $checkout = paymongoDemoStart($db, $player, $reservationId,
                isset($_POST['checkout_method']) ? postString('checkout_method') : 'card');
            authResponse(200, true, 'Payment ready.', $checkout);
        }
        $method = postString('payment_method');
        $db->begin_transaction();
        $newReceipt = null;
        try {
            $storedReceipt = playerSubmitReceipt($db, $player, $reservationId, $method, $newReceipt);
            $db->commit();
        } catch (Throwable $error) {
            $db->rollback();
            if ($newReceipt !== null) removePrivateStoredFile($newReceipt);
            throw $error;
        }
        if (!empty($storedReceipt['old_storage_key'])) {
            removePrivateStoredFile($storedReceipt['old_storage_key']);
        }
        authResponse(200, true, 'Receipt submitted for manual Owner verification.',
            ['redirect' => 'dashboard.php?view=book&step=result&id=' . $reservationId]);
    } catch (PlayerError|PrivateStorageError|ReviewError $error) {
        authResponse($error->getCode(), false, $error->getMessage());
    } catch (mysqli_sql_exception $error) {
        if (in_array($error->getCode(), [1062, 1205, 1213], true)) {
            authResponse(409, false, 'Another request reserved or changed this time slot. Reload and choose again.');
        }
        throw $error;
    }
});
