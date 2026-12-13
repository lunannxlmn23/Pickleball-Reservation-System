<?php

require_once __DIR__ . '/owner_data.php';
require_once __DIR__ . '/../shared/refund_policy.php';
denyDirectAccess(__FILE__);

function ownerAudit(mysqli $db, int $ownerId, string $action, string $target, int $id, array $details): void
{
    $db->execute_query('INSERT INTO audit_logs (actor_id, action_name, target_type, target_id, details, created_at)
        VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())',
        [$ownerId, $action, $target, $id, json_encode($details, JSON_THROW_ON_ERROR)]);
}

function ownerResultAllowed(string $action, string $status, ?string $checkIn, string $start, string $end, string $now): bool
{
    $validCheckIn = $checkIn !== null && $checkIn >= $start && $checkIn < $end;
    return match ($action) {
        'check_in' => $status === 'Confirmed' && $checkIn === null
            && $now >= $start && $now < $end,
        'mark_completed' => $status === 'Checked In' && $validCheckIn && $checkIn <= $now,
        'mark_no_show' => $status === 'Confirmed' && !$validCheckIn && $now >= $end,
        default => false,
    };
}

function ownerMarkResult(mysqli $db, int $ownerId, string $action, array $reservation, string $start, string $end): string
{
    $id = (int) $reservation['reservation_id'];
    $status = $reservation['reservation_status'];
    $attendance = ownerRows($db, 'SELECT check_in, check_out FROM attendance WHERE reservation_id = ? FOR UPDATE', [$id])[0] ?? null;
    $now = ownerRows($db, 'SELECT UTC_TIMESTAMP() AS now_utc', [])[0]['now_utc'];
    if (!ownerResultAllowed($action, $status, $attendance['check_in'] ?? null, $start, $end, $now)) {
        if ($action === 'check_in' && $status === 'Confirmed' && ($attendance['check_in'] ?? null) === null
            && ($now < $start || $now >= $end)) {
            throw new OwnerError('Check-in is only allowed during the allotted reservation time.', 409);
        }
        throw new OwnerError('This reservation is not eligible for that attendance action.', 409);
    }

    switch ($action) {
        case 'check_in':
            if ($attendance === null) {
                $db->execute_query('INSERT INTO attendance (reservation_id, check_in, recorded_by) VALUES (?, ?, ?)',
                    [$id, $now, $ownerId]);
            } else {
                $db->execute_query('UPDATE attendance SET check_in = ?, recorded_by = ? WHERE reservation_id = ?',
                    [$now, $ownerId, $id]);
            }
            $newStatus = 'Checked In';
            $db->execute_query("UPDATE reservations SET reservation_status = 'Checked In' WHERE reservation_id = ?", [$id]);
            break;
        case 'mark_completed':
            $db->execute_query("UPDATE reservations SET reservation_status = 'Completed', completed_by = ?, completed_at = ?
                WHERE reservation_id = ?", [$ownerId, $now, $id]);
            $db->execute_query('UPDATE attendance SET check_out = ? WHERE reservation_id = ? AND check_out IS NULL', [$now, $id]);
            $newStatus = 'Completed';
            break;
        case 'mark_no_show':
            $db->execute_query("UPDATE reservations SET reservation_status = 'No-Show',
                no_show_flagged_at = COALESCE(no_show_flagged_at, ?), no_show_confirmed_by = ?, no_show_confirmed_at = ?
                WHERE reservation_id = ?", [$now, $ownerId, $now, $id]);
            $newStatus = 'No-Show';
            notifyUser($db, (int) $reservation['player_id'],
                'The facility marked reservation ' . $reservation['booking_reference'] . ' as No-Show.');
            break;
    }
    ownerAudit($db, $ownerId, $action, 'reservation', $id, ['previous_status' => $status, 'status' => $newStatus]
        + ($action === 'mark_completed' ? ['completed_early' => $now < $end, 'check_out' => $attendance['check_out'] ?? $now] : []));
    return 'Reservation marked ' . $newStatus . '.';
}

// The caller already holds the reservation lock. Lock payment and refund evidence before computing the balance.
function ownerLockedRefund(mysqli $db, int $reservationId): array
{
    return ownerRows($db, 'SELECT r.player_id, r.booking_reference, r.refund_required, r.refund_done_at,
        UTC_TIMESTAMP() AS now_utc, (' . RESERVATION_OWNER_REFUND_BALANCE . ') AS owner_balance,
        (' . RESERVATION_VERIFIED_PAYMENT . ') AS verified_payment,
        (' . RESERVATION_REFUND_DUE . ') AS is_due, (' . RESERVATION_REFUND_DUE_AMOUNT . ') AS due_amount,
        p.payment_id, f.refund_status, (' . RESERVATION_BALANCE_TO_VERIFY . ') AS balance_to_verify
        FROM reservations r LEFT JOIN payments p ON p.reservation_id = r.reservation_id
        LEFT JOIN refunds f ON f.payment_id = p.payment_id WHERE r.reservation_id = ? FOR UPDATE', [$reservationId])[0];
}

function ownerVerifyFullPayment(mysqli $db, int $ownerId, int $reservationId, string $reference): string
{
    $payment = ownerLockedRefund($db, $reservationId);
    if ($payment['balance_to_verify'] === null) {
        throw new OwnerError('This reservation has no eligible balance to verify.', 409);
    }
    $amount = $payment['balance_to_verify'];
    $db->execute_query('UPDATE payments SET balance_paid_amount = ?, balance_verified_at = ?,
        balance_verified_by = ?, balance_payment_reference = ? WHERE payment_id = ? AND balance_verified_at IS NULL',
        [$amount, $payment['now_utc'], $ownerId, $reference, (int) $payment['payment_id']]);
    if ($db->affected_rows !== 1) {
        throw new OwnerError('This balance has already been verified.', 409);
    }
    ownerAudit($db, $ownerId, 'verify_full_payment', 'reservation', $reservationId,
        ['amount' => $amount, 'reference' => $reference, 'collected_on_site' => true]);
    notifyUser($db, (int) $payment['player_id'],
        'The facility recorded your on-site balance payment for reservation ' . $payment['booking_reference'] . '.');
    return 'On-site payment recorded. The reservation is paid in full.';
}

function ownerRecordRefund(mysqli $db, int $ownerId, int $reservationId, string $reference): string
{
    $refund = ownerLockedRefund($db, $reservationId);
    if ($refund['refund_status'] === 'Processing') {
        throw new OwnerError('A refund transfer is already processing for this reservation.', 409);
    }
    if (!$refund['is_due']) {
        throw new OwnerError('This reservation has no outstanding refund to record.', 409);
    }
    $db->execute_query("UPDATE reservations r SET refund_done_at = UTC_TIMESTAMP(), refund_done_by = ?, refund_reference = ?
        WHERE reservation_id = ? AND refund_required = 1 AND refund_done_at IS NULL",
        [$ownerId, $reference, $reservationId]);
    if ($db->affected_rows !== 1) {
        throw new OwnerError('This reservation has no outstanding refund to record.', 409);
    }
    $amount = $refund['due_amount'];
    ownerAudit($db, $ownerId, 'record_refund', 'reservation', $reservationId, ['reference' => $reference, 'amount' => $amount]);
    $description = $amount === null ? 'a completed refund' : 'a refund of PHP ' . $amount;
    notifyUser($db, (int) $refund['player_id'], 'The facility recorded ' . $description . ' for ' . $refund['booking_reference'] . '.');
    return 'Refund completion recorded.';
}

function ownerRefundsDue(mysqli $db, int $ownerId, int $facilityId, int $page): array
{
    $from = "FROM facility_owners a
        JOIN courts c ON c.facility_id = a.facility_id
        JOIN court_schedules s ON s.court_id = c.court_id
        JOIN reservations r ON r.schedule_id = s.schedule_id
        JOIN users u ON u.id = r.player_id
        LEFT JOIN payments p ON p.reservation_id = r.reservation_id
        LEFT JOIN refunds f ON f.payment_id = p.payment_id
        WHERE a.owner_id = ? AND a.facility_id = ? AND a.assignment_status = 'Active'
          AND " . RESERVATION_REFUND_DUE;
    return ownerPage($db, $from, 'r.reservation_id, r.booking_reference, u.fullname, c.court_name,
        r.cancelled_at, (' . RESERVATION_REFUND_DUE_AMOUNT . ') AS amount, p.payment_status', 'r.cancelled_at DESC, r.reservation_id DESC',
        [$ownerId, $facilityId], $page);
}
