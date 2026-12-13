<?php

require_once __DIR__ . '/../shared/auth.php';
require_once __DIR__ . '/../shared/notifications.php';
require_once __DIR__ . '/../player/player_data.php';
denyDirectAccess(__FILE__);

final class OwnerError extends RuntimeException {}

function ownerInteger(mixed $value): ?int
{
    if (!is_int($value) && !is_string($value)) {
        return null;
    }
    $number = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 2147483647],
    ]);
    return $number === false ? null : $number;
}

function ownerSessionId(): int
{
    startAuthSession();
    $id = ownerInteger($_SESSION['user_id'] ?? null);
    if ($id === null) {
        throw new OwnerError('Sign in to view assigned facilities.', 401);
    }
    $script = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
    if (isset(OWNER_ROUTE_EXCEPTIONS[$script]) && !ownerRows(ownerDb(),
        "SELECT id FROM users WHERE id = ? AND account_status = 'Active'", [$id])) {
        throw new OwnerError('This account is suspended.', 403);
    }
    return $id;
}

function ownerApplicationCanSubmit(?string $role, ?string $status): bool
{
    return in_array($role, OWNER_ROUTE_EXCEPTIONS['application_action.php'], true)
        && ($status === null || $status === 'rejected');
}

function ownerDb(): mysqli
{
    static $db = null;
    if ($db !== null) {
        return $db;
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require __DIR__ . '/../../config/database.php';
    $conn->set_charset('utf8mb4');
    $conn->query("SET SESSION time_zone = '+00:00'");
    return $db = $conn;
}

function ownerRows(mysqli $db, string $sql, array $params): array
{
    return $db->execute_query($sql, $params)->fetch_all(MYSQLI_ASSOC);
}

function ownerMoneyCompare(string $left, string $right): ?int
{
    if (!preg_match('/\A(\d+)\.(\d{2})\z/', $left, $leftParts)
        || !preg_match('/\A(\d+)\.(\d{2})\z/', $right, $rightParts)) {
        return null;
    }
    $leftWhole = ltrim($leftParts[1], '0') ?: '0';
    $rightWhole = ltrim($rightParts[1], '0') ?: '0';
    if (strlen($leftWhole) !== strlen($rightWhole)) {
        return strlen($leftWhole) <=> strlen($rightWhole);
    }
    $whole = strcmp($leftWhole, $rightWhole);
    return $whole !== 0 ? ($whole <=> 0) : (strcmp($leftParts[2], $rightParts[2]) <=> 0);
}

function ownerAccount(mysqli $db, int $ownerId, bool $lock = false): array
{
    $account = ownerRows($db, "SELECT fullname FROM users WHERE id = ? AND role = 'owner' AND account_status = 'Active'"
        . ($lock ? ' FOR UPDATE' : ''), [$ownerId])[0] ?? null;
    if ($account === null) {
        throw new OwnerError('Owner access is required.', 403);
    }
    return $account;
}

function ownerFacilities(mysqli $db, int $ownerId): array
{
    return ownerRows($db, "SELECT f.facility_id, f.facility_name, f.facility_type, f.address, f.listing_status, f.no_show_grace_minutes,
        f.barangay_id, b.barangay_name, f.contact_number, f.description
        FROM facility_owners a JOIN facilities f ON f.facility_id = a.facility_id
        JOIN barangays b ON b.barangay_id = f.barangay_id
        WHERE a.owner_id = ? AND a.assignment_status = 'Active'
        ORDER BY f.facility_name, f.facility_id", [$ownerId]);
}

function ownerHasCourtPhotoColumn(mysqli $db): bool
{
    static $cache = [];
    $key = spl_object_id($db);
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        $rows = ownerRows($db, "SELECT COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'courts' AND COLUMN_NAME = 'photo_path'", []);
        return $cache[$key] = !empty($rows);
    } catch (Throwable) {
        return $cache[$key] = false;
    }
}

function ownerHasCourtPhotosTable(mysqli $db): bool
{
    static $cache = [];
    $key = spl_object_id($db);
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        $rows = ownerRows($db, "SELECT COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'court_photos' AND COLUMN_NAME = 'photo_path'", []);
        return $cache[$key] = !empty($rows);
    } catch (Throwable) {
        return $cache[$key] = false;
    }
}

function ownerCourtPhotosByCourt(mysqli $db, array $courtIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $courtIds), static fn (int $id): bool => $id > 0)));
    if (!$ids || !ownerHasCourtPhotosTable($db)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $rows = ownerRows(
        $db,
        "SELECT photo_id, court_id, photo_path, caption, sort_order
         FROM court_photos
         WHERE court_id IN ($placeholders)
         ORDER BY court_id, sort_order, photo_id",
        $ids
    );
    $grouped = [];
    foreach ($rows as $row) {
        $grouped[(int) $row['court_id']][] = $row;
    }
    return $grouped;
}

function ownerCourts(mysqli $db, int $ownerId, int $facilityId): array
{
    $photoCol = ownerHasCourtPhotoColumn($db) ? 'c.photo_path' : 'NULL AS photo_path';
    return ownerRows($db, "SELECT c.court_id, c.court_name, c.hourly_rate, c.court_status, c.deposit_percent, c.barangay_id,
        c.address, b.barangay_name, $photoCol
        FROM facility_owners a JOIN courts c ON c.facility_id = a.facility_id
        LEFT JOIN barangays b ON b.barangay_id = c.barangay_id
        WHERE a.owner_id = ? AND a.facility_id = ? AND a.assignment_status = 'Active'
        ORDER BY c.court_name, c.court_id", [$ownerId, $facilityId]);
}

function ownerCourtPage(mysqli $db, int $owner, int $facility, string $search, string $status, string $type, int $page, int $size = 20): array
{
    $from = "FROM facility_owners a JOIN courts c ON c.facility_id=a.facility_id
        JOIN facilities f ON f.facility_id=a.facility_id LEFT JOIN barangays b ON b.barangay_id=c.barangay_id
        WHERE a.owner_id=? AND a.facility_id=? AND a.assignment_status='Active'";
    $values = [$owner,$facility];
    if ($search !== '') {
        $from .= ' AND (LOCATE(?,c.court_name)>0 OR LOCATE(?,c.address)>0 OR LOCATE(?,b.barangay_name)>0)';
        array_push($values,$search,$search,$search);
    }
    if ($status !== '') {
        $from .= ' AND c.court_status=?';
        $values[] = $status;
    }
    if ($type !== '') {
        $from .= ' AND f.facility_type=?';
        $values[] = $type;
    }
    $photoCol = ownerHasCourtPhotoColumn($db) ? 'c.photo_path' : 'NULL AS photo_path';
    return ownerPage($db,$from,"c.court_id,c.court_name,c.court_status,c.hourly_rate,c.deposit_percent,c.barangay_id,c.address,b.barangay_name,$photoCol",
        'c.created_at DESC, c.court_id DESC',$values,$page,$size);
}

function ownerPage(mysqli $db, string $from, string $select, string $order, array $params, int $requested, int $size = 20): array
{
    $total = (int) ownerRows($db, "SELECT COUNT(*) AS total $from", $params)[0]['total'];
    $pages = max(1, (int) ceil($total / $size));
    $page = min($requested, $pages);
    $rows = ownerRows($db, "SELECT $select $from ORDER BY $order LIMIT ? OFFSET ?",
        [...$params, $size, ($page - 1) * $size]);
    return compact('rows', 'total', 'page', 'pages');
}

function ownerSchedules(mysqli $db, int $ownerId, int $facilityId, int $page,
    ?int $courtId = null, ?DateTimeImmutable $date = null, string $search = '', int $size = 20): array
{
    $from = "FROM facility_owners a JOIN courts c ON c.facility_id = a.facility_id
        JOIN court_schedules s ON s.court_id = c.court_id
        WHERE a.owner_id = ? AND a.facility_id = ? AND a.assignment_status = 'Active'";
    $params = [$ownerId, $facilityId];
    if ($search !== '') {
        $from .= ' AND LOCATE(?,c.court_name) > 0';
        $params[] = $search;
    }
    if ($courtId !== null) {
        $from .= ' AND c.court_id = ?';
        $params[] = $courtId;
    }
    if ($date !== null) {
        $from .= ' AND s.start_time >= ? AND s.start_time < ?';
        array_push($params, ownerUtc($date), ownerUtc($date->modify('+1 day')));
    }
    return ownerPage($db, $from,
        'c.court_id, c.court_name, c.court_status, s.schedule_id, s.start_time, s.end_time, s.schedule_status, s.block_reason, s.calendar_closed,
        EXISTS (SELECT 1 FROM reservations r WHERE r.schedule_id = s.schedule_id
            AND ((r.active_schedule_id IS NOT NULL AND (r.reservation_status <> \'Held\'
                OR r.hold_expires_at > UTC_TIMESTAMP() OR ' . RESERVATION_HOLD_PROTECTED . '))
                OR (r.reservation_status = \'Completed\' AND s.end_time > UTC_TIMESTAMP()))) AS held,
        EXISTS (SELECT 1 FROM reservations r WHERE r.schedule_id = s.schedule_id) AS has_reservations',
        's.start_time DESC, s.schedule_id DESC', $params, $page, $size);
}

function ownerDemoPaymentsAvailable(mysqli $db): bool
{
    return (bool) ownerRows($db, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='paymongo_demo_checkouts' AND COLUMN_NAME='paid_at'", []);
}

function ownerReservations(mysqli $db, int $ownerId, int $facilityId, int $page, ?string $status = null,
    ?int $courtId = null, ?DateTimeImmutable $date = null, string $search = '', int $size = 20, ?int $reservationId = null): array
{
    $hasDemo = ownerDemoPaymentsAvailable($db);
    $demoJoin = $hasDemo ? 'LEFT JOIN paymongo_demo_checkouts d ON d.reservation_id=r.reservation_id' : '';
    $demoPaid = $hasDemo ? 'd.paid_at' : 'NULL';
    $cancellationAudit = RESERVATION_CANCELLATION_AUDIT;
    $from = "FROM facility_owners a JOIN courts c ON c.facility_id = a.facility_id
        JOIN court_schedules s ON s.court_id = c.court_id
        JOIN reservations r ON r.schedule_id = s.schedule_id
        JOIN users player ON player.id = r.player_id
        LEFT JOIN payments p ON p.reservation_id = r.reservation_id
        LEFT JOIN attendance t ON t.reservation_id = r.reservation_id
        LEFT JOIN refunds f ON f.payment_id = p.payment_id
        $cancellationAudit
        $demoJoin
        WHERE a.owner_id = ? AND a.facility_id = ? AND a.assignment_status = 'Active'";
    $params = [$ownerId, $facilityId];
    if ($reservationId !== null) {
        $from .= ' AND r.reservation_id = ?';
        $params[] = $reservationId;
    }
    if ($status !== null) {
        $from .= ' AND r.reservation_status = ?';
        $params[] = $status;
    }
    if ($courtId !== null) {
        $from .= ' AND c.court_id=?';
        $params[] = $courtId;
    }
    if ($date !== null) {
        $from .= ' AND s.start_time>=? AND s.start_time<?';
        array_push($params, ownerUtc($date), ownerUtc($date->modify('+1 day')));
    }
    if ($search !== '') {
        $from .= ' AND (LOCATE(?,player.fullname)>0 OR LOCATE(?,c.court_name)>0)';
        array_push($params, $search, $search);
    }
    return ownerPage($db, $from,
        'r.reservation_id, r.booking_reference, r.reservation_status, r.agreed_amount,
        r.deposit_amount_snapshot, r.hold_expires_at, r.rejection_reason,
        r.cancellation_reason, r.cancelled_at, r.cancelled_by, r.cancellation_policy_snapshot,
        cancellation.details AS cancellation_details, r.refund_required AS existing_refund_obligation,
        (' . RESERVATION_REFUND_DUE . ') AS refund_required, r.refund_done_at,
        (' . RESERVATION_VERIFIED_PAYMENT . ') AS verified_payment,
        (' . RESERVATION_REFUND_PAID_AMOUNT . ') AS refund_paid_amount,
        (' . RESERVATION_REFUND_PENDING . ') AS refund_pending,
        (' . RESERVATION_BALANCE_TO_VERIFY . ') AS balance_to_verify,
        CASE WHEN r.refund_done_at IS NULL THEN (' . RESERVATION_OWNER_REFUND_BALANCE . ') ELSE 0 END AS refundable_balance,
        (r.reservation_status = \'Held\' AND ' . RESERVATION_HOLD_PROTECTED . ') AS protected_hold,
        r.rejected_at, player.fullname AS player_name, c.court_name, s.start_time, s.end_time,
        p.payment_id, p.amount AS payment_amount, p.payment_status, p.verified_by, p.verified_at,
        p.receipt_path, p.submitted_at, ' . $demoPaid . ' AS demo_paid_at,
        t.check_in, t.check_out,
        CASE WHEN ' . RESERVATION_REFUND_DUE . ' THEN \'Required\'
             WHEN r.refund_done_at IS NOT NULL OR f.refund_status = \'Completed\' THEN \'Completed\'
             ELSE f.refund_status END AS refund_status, (' . RESERVATION_REFUND_DUE_AMOUNT . ') AS refund_due_amount',
        's.start_time DESC, r.reservation_id DESC', $params, $page, $size);
}

function ownerCanCancelReservation(string $status, ?string $expiresAt, string $startTime, string $endTime, string $now): bool
{
    if ($endTime <= $now) {
        return false;
    }
    return match ($status) {
        'Held' => $expiresAt !== null && $expiresAt > $now,
        'Confirmed' => true,
        'Checked In' => $startTime <= $now,
        default => false,
    };
}

function ownerCancelReservation(mysqli $db, int $ownerId, array $reservation, string $startTime, string $cancelBefore,
    ?string $reason, string $category, ?int $disabledCourtId = null, string $misconductRule = ''): string
{
    if ($reason === null || trim($reason) === '') {
        throw new OwnerError('A cancellation reason is required.', 400);
    }
    if (!isset(RESERVATION_CANCELLATION_CATEGORIES[$category])) {
        throw new OwnerError('Choose a valid cancellation category.', 400);
    }
    $rule = null;
    if ($category === 'misconduct' && $misconductRule !== '') {
        $number = ownerInteger($misconductRule);
        $rules = reservationDisclosedRules($reservation['cancellation_policy_snapshot'] ?? null);
        if ($number === null || !isset($rules[$number - 1])) {
            throw new OwnerError('Choose a rule disclosed when the Player booked, or continue with the applicable refund.', 400);
        }
        $rule = $rules[$number - 1];
    }
    $status = $reservation['reservation_status'];
    $reservationId = (int) $reservation['reservation_id'];
    $refund = ownerLockedRefund($db, $reservationId);
    $now = $refund['now_utc'];
    $open = $refund['refund_done_at'] === null && playerAmountCents($refund['owner_balance']) > 0;
    $withheld = $open && !$refund['refund_required'] && $category === 'misconduct' && $now >= $startTime && $rule !== null;
    $refundRequired = (bool) $refund['refund_required'] || ($open && !$withheld);
    $dueAmount = $refundRequired && $open ? $refund['owner_balance'] : null;
    $db->execute_query("UPDATE reservations r SET reservation_status = 'Cancelled', cancellation_reason = ?,
        cancelled_by = 'owner', cancelled_at = ?, refund_required = ?,
        refund_required_at = IF(?, COALESCE(refund_required_at, ?), refund_required_at), hold_expires_at = NULL
        WHERE reservation_id = ? AND reservation_status = ?
        AND ((reservation_status = 'Held' AND hold_expires_at > UTC_TIMESTAMP() AND NOT " . RESERVATION_HOLD_PROTECTED . ")
            OR reservation_status = 'Confirmed' OR (reservation_status = 'Checked In' AND ? <= UTC_TIMESTAMP()))
        AND ? > UTC_TIMESTAMP()",
        [$reason, $now, (int) $refundRequired, (int) ($dueAmount !== null), $now, $reservationId, $status, $startTime, $cancelBefore]);
    if ($db->affected_rows !== 1) {
        throw new OwnerError('This reservation is no longer eligible for cancellation.', 409);
    }
    ownerAudit($db, $ownerId, $disabledCourtId === null ? 'cancel_reservation' : 'court_disable_cancel',
        'reservation', $reservationId, [
            'previous_status' => $status, 'status' => 'Cancelled', 'reason' => $reason,
            'category' => $category, 'misconduct_rule' => $rule, 'refund_withheld' => $withheld,
            'verified_payment' => $refund['verified_payment'], 'refund_required' => $refundRequired, 'refund_due_amount' => $dueAmount,
        ] + ($disabledCourtId === null ? [] : ['court_id' => $disabledCourtId]));
    return match (true) {
        $dueAmount !== null => ' A refund of PHP ' . $dueAmount . ' is due.',
        $withheld => ' The facility recorded no new refund obligation for a documented rule violation.',
        default => ' No monetary refund balance is due.',
    };
}

function ownerReservationChange(mysqli $db, int $ownerId, string $action, int $reservationId,
    ?string $reason, string $category = '', string $misconductRule = ''): array
{
    if (!in_array($action, ['cancel_reservation', 'check_in', 'mark_completed', 'mark_no_show', 'record_refund',
        'verify_full_payment', 'confirm_reservation', 'reject_reservation'], true)) {
        throw new OwnerError('This Owner action is unavailable.', 400);
    }
    $target = ownerRows($db, "SELECT f.facility_id, c.court_id, s.schedule_id
        FROM reservations r JOIN court_schedules s ON s.schedule_id = r.schedule_id
        JOIN courts c ON c.court_id = s.court_id JOIN facilities f ON f.facility_id = c.facility_id
        JOIN facility_owners a ON a.facility_id = f.facility_id
        WHERE r.reservation_id = ? AND a.owner_id = ? AND a.assignment_status = 'Active'", [$reservationId, $ownerId])[0] ?? null;
    if ($target === null) {
        throw new OwnerError('Reservation not available.', 404);
    }

    // Keep the established lock order aligned with Admin assignment deactivation.
    $facilityId = (int) $target['facility_id'];
    $courtId = (int) $target['court_id'];
    $scheduleId = (int) $target['schedule_id'];
    $facility = ownerRows($db, 'SELECT facility_id FROM facilities WHERE facility_id = ? FOR UPDATE', [$facilityId])[0] ?? null;
    $court = ownerRows($db, 'SELECT court_id FROM courts WHERE court_id = ? AND facility_id = ? FOR UPDATE',
        [$courtId, $facilityId])[0] ?? null;
    ownerAccount($db, $ownerId, true);
    $assignment = ownerRows($db, 'SELECT assignment_status FROM facility_owners WHERE facility_id = ? AND owner_id = ? FOR UPDATE',
        [$facilityId, $ownerId])[0] ?? null;
    $schedule = ownerRows($db, 'SELECT schedule_id, start_time, end_time FROM court_schedules WHERE schedule_id = ? AND court_id = ? FOR UPDATE',
        [$scheduleId, $courtId])[0] ?? null;
    $reservation = ownerRows($db, 'SELECT reservation_id, reservation_status, agreed_amount,
        hold_expires_at, deposit_amount_snapshot, player_id, booking_reference, cancellation_policy_snapshot FROM reservations
        WHERE reservation_id = ? AND schedule_id = ? FOR UPDATE', [$reservationId, $scheduleId])[0] ?? null;
    if ($facility === null || $court === null || $schedule === null || $reservation === null
        || ($assignment['assignment_status'] ?? null) !== 'Active') {
        throw new OwnerError('Reservation not available.', 404);
    }
    if ($action === 'cancel_reservation') {
        $refundNotice = ownerCancelReservation($db, $ownerId, $reservation, $schedule['start_time'], $schedule['end_time'], $reason, $category,
            misconductRule: $misconductRule);
        if (isset($reservation['player_id'])) {
            $disputeNotice = $category === 'misconduct' ? ' You can open a dispute from the reservation details after the scheduled slot ends.' : '';
            notifyPlayerBooking($db, (int) $reservation['player_id'], 'cancellation',
                'Reservation ' . $reservation['booking_reference'] . ' was cancelled by the facility. '
                . RESERVATION_CANCELLATION_CATEGORIES[$category] . ': ' . trim($reason) . '.' . $refundNotice . $disputeNotice);
        }
        return ['facility' => $facilityId, 'message' => 'Reservation cancelled.' . $refundNotice];
    }
    if (in_array($action, ['check_in', 'mark_completed', 'mark_no_show'], true)) {
        $message = ownerMarkResult($db, $ownerId, $action, $reservation, $schedule['start_time'], $schedule['end_time']);
        return ['facility' => $facilityId, 'message' => $message];
    }
    if ($action === 'record_refund') {
        return ['facility' => $facilityId, 'message' => ownerRecordRefund($db, $ownerId, $reservationId, (string) $reason)];
    }
    if ($action === 'verify_full_payment') {
        return ['facility' => $facilityId, 'message' => ownerVerifyFullPayment($db, $ownerId, $reservationId, (string) $reason)];
    }
    if (!in_array($reservation['reservation_status'], ['Pending', 'Held'], true)) {
        throw new OwnerError('This reservation has already been reviewed. Reload and try again.', 409);
    }
    $payments = ownerRows($db, 'SELECT payment_id, amount, payment_status, verified_by, verified_at,
        receipt_path, submitted_at
        FROM payments WHERE reservation_id = ? FOR UPDATE', [$reservationId]);
    if ($payments) {
        ownerRows($db, 'SELECT refund_id FROM refunds WHERE payment_id = ? FOR UPDATE', [(int) $payments[0]['payment_id']]);
    }
    if ($reservation['reservation_status'] === 'Held') {
        $reviewable = ownerRows($db, 'SELECT 1 FROM reservations r WHERE r.reservation_id = ?
            AND (r.hold_expires_at > UTC_TIMESTAMP() OR ' . RESERVATION_HOLD_PROTECTED . ')', [$reservationId]);
        if (!$reviewable) {
            throw new OwnerError('This unpaid hold has expired.', 409);
        }
    }

    if ($action === 'confirm_reservation') {
        if ($reservation['agreed_amount'] === null) {
            throw new OwnerError('The booking amount is unavailable for this historical reservation.', 409);
        }
        $agreed = (string) $reservation['agreed_amount'];
        $amountComparison = ownerMoneyCompare($agreed, '0.00');
        if ($amountComparison === null || $amountComparison < 0) {
            throw new OwnerError('The booking amount is invalid.', 409);
        }
        if ($amountComparison > 0) {
            $payment = $payments[0] ?? null;
            $manualReceipt = $payment !== null && $payment['payment_status'] === 'Pending Verification'
                && !empty($payment['receipt_path']) && $payment['submitted_at'] !== null
                && ($reservation['reservation_status'] === 'Pending' || $payment['submitted_at'] < $reservation['hold_expires_at'])
                && $reservation['deposit_amount_snapshot'] !== null
                && ownerMoneyCompare((string) $payment['amount'], (string) $reservation['deposit_amount_snapshot']) === 0;
            $previouslyVerified = $payment !== null && $payment['payment_status'] === 'Paid'
                && $payment['verified_by'] !== null && $payment['verified_at'] !== null
                && ownerMoneyCompare((string) $payment['amount'], $agreed) === 0;
            $demoPaid = $reservation['reservation_status'] === 'Pending' && !$manualReceipt && !$previouslyVerified
                && ownerDemoPaymentsAvailable($db)
                && ownerRows($db, 'SELECT 1 FROM paymongo_demo_checkouts WHERE reservation_id = ? AND paid_at IS NOT NULL', [$reservationId]);
            if (!$manualReceipt && !$previouslyVerified && !$demoPaid) {
                throw new OwnerError('A matching payment receipt must be reviewed before confirmation.', 409);
            }
            if ($manualReceipt) {
                $db->execute_query("UPDATE payments SET payment_status = 'Paid', verified_by = ?,
                    verified_at = UTC_TIMESTAMP(), verification_notes = 'Manually verified by the assigned Owner'
                    WHERE payment_id = ? AND payment_status = 'Pending Verification'",
                    [$ownerId, (int) $payment['payment_id']]);
            }
        }
        $db->execute_query("UPDATE reservations SET reservation_status = 'Confirmed', hold_expires_at = NULL
            WHERE reservation_id = ? AND reservation_status IN ('Pending', 'Held')", [$reservationId]);
        $message = 'Payment reviewed and reservation confirmed.';
        if (isset($reservation['player_id'])) {
            notifyPlayerBooking($db, (int) $reservation['player_id'], 'confirmation',
                'Reservation ' . $reservation['booking_reference'] . ' was confirmed.');
        }
    } else {
        if ($reason === null || trim($reason) === '') {
            throw new OwnerError('A rejection reason is required.', 400);
        }
        $db->execute_query("UPDATE reservations SET reservation_status = 'Rejected', rejection_reason = ?,
            rejected_by = ?, rejected_at = UTC_TIMESTAMP(), hold_expires_at = NULL
            WHERE reservation_id = ? AND reservation_status IN ('Pending', 'Held')",
            [$reason, $ownerId, $reservationId]);
        $message = 'Reservation rejected. Payment and refund records were preserved.';
    }
    ownerAudit($db, $ownerId, $action, 'reservation', $reservationId, [
        'previous_status' => $reservation['reservation_status'],
        'status' => $action === 'confirm_reservation' ? 'Confirmed' : 'Rejected',
        'reason' => $reason,
    ]);
    return ['facility' => $facilityId, 'message' => $message];
}

function ownerManilaDate(mixed $value, string $format): DateTimeImmutable
{
    $date = is_string($value) && !str_contains($value, "\0")
        ? DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone('Asia/Manila')) : false;
    if ($date === false || $date->format($format) !== $value || $date->format('Y-m-d') < '1000-01-02'
        || $date->format('Y-m-d') > '9999-12-30') {
        throw new OwnerError('Enter a valid Manila date and time.', 400);
    }
    return $date;
}

function ownerUtc(DateTimeImmutable $date): string
{
    return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function ownerChangeSchedule(mysqli $db, int $ownerId, string $action, int $id,
    ?DateTimeImmutable $start, ?string $reason): array
{
    $creating = $action === 'create_schedule';
    $target = ownerRows($db, 'SELECT c.court_id, c.facility_id FROM courts c '
        . ($creating ? '' : 'JOIN court_schedules s ON s.court_id = c.court_id ')
        . "JOIN facility_owners a ON a.facility_id = c.facility_id
        WHERE a.owner_id = ? AND a.assignment_status = 'Active' AND "
        . ($creating ? 'c.court_id' : 's.schedule_id') . ' = ?', [$ownerId, $id])[0] ?? null;
    if ($target === null) {
        throw new OwnerError('Court or schedule not available.', 404);
    }

    // Admin assignment changes also take the facility lock before the assignment row.
    $facilityId = (int) $target['facility_id'];
    $courtId = (int) $target['court_id'];
    $facility = ownerRows($db, 'SELECT listing_status FROM facilities WHERE facility_id = ? FOR UPDATE', [$facilityId])[0] ?? null;
    $court = ownerRows($db, 'SELECT court_status, weekly_hours_configured FROM courts WHERE court_id = ? AND facility_id = ? FOR UPDATE',
        [$courtId, $facilityId])[0] ?? null;
    ownerAccount($db, $ownerId, true);
    $assignment = ownerRows($db, 'SELECT assignment_status FROM facility_owners
        WHERE facility_id = ? AND owner_id = ? FOR UPDATE', [$facilityId, $ownerId])[0] ?? null;
    if (!$facility || !$court || ($assignment['assignment_status'] ?? null) !== 'Active') {
        throw new OwnerError('Court or schedule not available.', 404);
    }
    if (!in_array($facility['listing_status'], ['Active', 'Pending Approval'], true) || ($action !== 'block_schedule' && $court['court_status'] !== 'Active')) {
        throw new OwnerError('This facility or court is not eligible for that schedule change.', 409);
    }

    if ($creating) {
        if ($court['weekly_hours_configured'] || ownerRows($db, 'SELECT local_date FROM court_date_hours
            WHERE court_id = ? AND local_date = ?', [$courtId, $start->format('Y-m-d')])) {
            throw new OwnerError('Use the weekly template or a date override for this court.', 409);
        }
        $startUtc = ownerUtc($start);
        $end = $start->add(new DateInterval('PT1H'));
        $endUtc = ownerUtc($end);
        if ($end->getTimestamp() - $start->getTimestamp() !== 3600 || strlen($endUtc) !== 19) {
            throw new OwnerError('The slot must span exactly 60 minutes within the supported date range.', 400);
        }
    } else {
        $slot = ownerRows($db, 'SELECT start_time, end_time, schedule_status FROM court_schedules
            WHERE schedule_id = ? AND court_id = ? FOR UPDATE', [$id, $courtId])[0] ?? null;
        if ($slot === null) {
            throw new OwnerError('Court or schedule not available.', 404);
        }
        $required = $action === 'block_schedule' ? 'Available' : 'Blocked';
        if ($slot['schedule_status'] !== $required) {
            throw new OwnerError('The schedule status has changed. Reload and try again.', 409);
        }
        $references = ownerRows($db, 'SELECT reservation_id FROM reservations WHERE schedule_id = ? LIMIT 1 FOR UPDATE', [$id]);
        if ($references) {
            throw new OwnerError('Schedules with reservations cannot be changed.', 409);
        }
        $startUtc = $slot['start_time'];
        $endUtc = $slot['end_time'];
    }
    $overlap = ownerRows($db, 'SELECT schedule_id FROM court_schedules
        WHERE court_id = ? AND start_time < ? AND end_time > ? AND schedule_id <> ? LIMIT 1 FOR UPDATE',
        [$courtId, $endUtc, $startUtc, $creating ? 0 : $id]);
    if ($startUtc <= gmdate('Y-m-d H:i:s')) {
        throw new OwnerError('Choose a future schedule.', 400);
    }
    if ($overlap) {
        throw new OwnerError('This schedule overlaps an existing slot for the same court.', 409);
    }

    if ($creating) {
        $db->execute_query("INSERT INTO court_schedules (court_id, start_time, end_time, schedule_status)
            VALUES (?, ?, ?, 'Available')", [$courtId, $startUtc, $endUtc]);
    } else {
        $db->execute_query('UPDATE court_schedules SET schedule_status = ?, block_reason = ? WHERE schedule_id = ?',
            [$action === 'block_schedule' ? 'Blocked' : 'Available', $reason, $id]);
    }
    $day = (new DateTimeImmutable($startUtc, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d');
    ownerAudit($db, $ownerId, $action, 'court_schedule', $creating ? (int) $db->insert_id : $id,
        ['court_id' => $courtId, 'start_time' => $startUtc, 'reason' => $reason]);
    return ['facility' => $facilityId, 'court' => $courtId, 'date' => $day];
}

function ownerDashboardMetrics(mysqli $db, int $ownerId, int $facilityId): array
{
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
    $month = $today->modify('first day of this month');
    $hasDemo = ownerDemoPaymentsAvailable($db);
    $demoJoin = $hasDemo ? 'LEFT JOIN paymongo_demo_checkouts d ON d.reservation_id=r.reservation_id' : '';
    $demoReview = $hasDemo ? 'OR d.paid_at IS NOT NULL' : '';
    $activeHold = "(r.reservation_status <> 'Held' OR r.hold_expires_at > UTC_TIMESTAMP() OR " . RESERVATION_HOLD_PROTECTED . ')';
    return ownerRows($db, "SELECT
        COUNT(CASE WHEN s.start_time >= ? AND s.start_time < ?
            AND r.reservation_status NOT IN ('Cancelled', 'Rejected', 'Expired')
            AND $activeHold THEN 1 END) AS today_count,
        COUNT(CASE WHEN s.start_time > UTC_TIMESTAMP() AND r.active_schedule_id IS NOT NULL
            AND $activeHold THEN 1 END) AS upcoming,
        COUNT(CASE WHEN (r.reservation_status = 'Pending' AND ((p.payment_status = 'Pending Verification'
            AND p.receipt_path IS NOT NULL) $demoReview))
            OR (r.reservation_status = 'Held' AND " . RESERVATION_HOLD_PROTECTED . ") THEN 1 END) AS receipts_due,
        COUNT(CASE WHEN s.end_time <= UTC_TIMESTAMP() AND (
            (r.reservation_status = 'Checked In' AND t.check_in >= s.start_time AND t.check_in < s.end_time)
            OR (r.reservation_status = 'Confirmed' AND (t.check_in IS NULL OR t.check_in < s.start_time OR t.check_in >= s.end_time)))
            THEN 1 END) AS results_due,
        COALESCE(SUM(CASE WHEN " . RESERVATION_PAYMENT_RECEIVED . " AND p.verified_at >= ? AND p.verified_at < ?
            THEN p.amount ELSE 0 END + CASE WHEN p.balance_verified_at >= ? AND p.balance_verified_at < ?
            THEN p.balance_paid_amount ELSE 0 END), 0) AS recorded
        FROM facility_owners a JOIN courts c ON c.facility_id = a.facility_id
        JOIN court_schedules s ON s.court_id = c.court_id
        JOIN reservations r ON r.schedule_id = s.schedule_id
        LEFT JOIN payments p ON p.reservation_id = r.reservation_id
        LEFT JOIN attendance t ON t.reservation_id = r.reservation_id
        $demoJoin
        WHERE a.owner_id = ? AND a.facility_id = ? AND a.assignment_status = 'Active'",
        [ownerUtc($today), ownerUtc($today->modify('+1 day')),
            ownerUtc($month), ownerUtc($month->modify('+1 month')), ownerUtc($month), ownerUtc($month->modify('+1 month')),
            $ownerId, $facilityId])[0];
}

function ownerPortfolioMetrics(mysqli $db, int $ownerId): array
{
    $assigned = "FROM facility_owners a JOIN courts c ON c.facility_id=a.facility_id
        JOIN facilities f ON f.facility_id=c.facility_id";
    $scope = "a.owner_id=? AND a.assignment_status='Active'";
    $activeHold = "(r.reservation_status <> 'Held' OR r.hold_expires_at > UTC_TIMESTAMP() OR " . RESERVATION_HOLD_PROTECTED . ')';
    $booking = ownerRows($db, "SELECT COUNT(*) AS total,COUNT(DISTINCT r.player_id) AS players,
        COUNT(CASE WHEN r.active_schedule_id IS NOT NULL AND s.end_time>UTC_TIMESTAMP()
            AND $activeHold THEN 1 END) AS active
        $assigned JOIN court_schedules s ON s.court_id=c.court_id
        JOIN reservations r ON r.schedule_id=s.schedule_id WHERE $scope", [$ownerId])[0];
    $schema = playerSchemaCapabilities($db);
    $calendar = playerCalendarCondition($schema);
    $conflict = playerSlotHasConflict($schema);
    return $booking + ownerRows($db, "SELECT COUNT(*) AS courts,
        COUNT(CASE WHEN c.court_status='Active' THEN 1 END) AS active_courts,
        COUNT(CASE WHEN c.court_status='Active' AND f.listing_status='Active'
            AND EXISTS(SELECT 1 FROM court_schedules s WHERE s.court_id=c.court_id
                AND s.start_time>UTC_TIMESTAMP() AND s.start_time<UTC_TIMESTAMP()+INTERVAL 30 DAY
                AND s.end_time=TIMESTAMPADD(HOUR,1,s.start_time) AND s.schedule_status='Available' AND ($calendar)
                AND NOT $conflict)
            THEN 1 END) AS available $assigned WHERE $scope", [$ownerId])[0];
}
