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

function ownerResultAllowed(string $action, string $status, ?string $checkIn, string $start, int $grace, string $now): bool
{
    $nowTs = strtotime($now . ' UTC');
    $startTs = strtotime($start . ' UTC');
    return match ($action) {
        'check_in' => $status === 'Confirmed' && $checkIn === null
            && $nowTs >= $startTs && $nowTs < $startTs + 3600,
        'mark_completed' => $status === 'Checked In' && $checkIn !== null && $checkIn <= $now,
        'mark_no_show' => $status === 'Confirmed' && $checkIn === null
            && $nowTs >= $startTs + max($grace, RESERVATION_REFUND_GRACE_MINUTES) * 60,
        default => false,
    };
}

function ownerMarkResult(mysqli $db, int $ownerId, string $action, array $reservation, string $start, int $grace): string
{
    $id = (int) $reservation['reservation_id'];
    $status = $reservation['reservation_status'];
    $attendance = ownerRows($db, 'SELECT check_in, check_out FROM attendance WHERE reservation_id = ? FOR UPDATE', [$id])[0] ?? null;
    $now = ownerRows($db, 'SELECT UTC_TIMESTAMP() AS now_utc', [])[0]['now_utc'];
    if (!ownerResultAllowed($action, $status, $attendance['check_in'] ?? null, $start, $grace, $now)) {
        if ($action === 'check_in' && $status === 'Confirmed' && ($attendance['check_in'] ?? null) === null
            && strtotime($now . ' UTC') < strtotime($start . ' UTC')) {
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
            $db->execute_query("UPDATE reservations SET reservation_status = 'No-Show', no_show_flagged_at = COALESCE(no_show_flagged_at, ?),
                no_show_confirmed_by = ?, no_show_confirmed_at = ? WHERE reservation_id = ?", [$now, $ownerId, $now, $id]);
            $newStatus = 'No-Show';
            break;
    }
    ownerAudit($db, $ownerId, $action, 'reservation', $id, ['previous_status' => $status, 'status' => $newStatus]);
    return 'Reservation marked ' . $newStatus . '.';
}

function ownerRecordRefund(mysqli $db, int $ownerId, int $reservationId, string $reference): string
{
    $db->execute_query("UPDATE reservations r SET refund_done_at = UTC_TIMESTAMP(), refund_done_by = ?, refund_reference = ?
        WHERE reservation_id = ? AND refund_required = 1 AND refund_done_at IS NULL
        AND NOT EXISTS (SELECT 1 FROM payments p JOIN refunds f ON f.payment_id=p.payment_id
            WHERE p.reservation_id=r.reservation_id AND f.refund_status='Completed')",
        [$ownerId, $reference, $reservationId]);
    if ($db->affected_rows !== 1) {
        throw new OwnerError('This reservation has no outstanding refund to record.', 409);
    }
    ownerAudit($db, $ownerId, 'record_refund', 'reservation', $reservationId, ['reference' => $reference]);
    $recipient = ownerRows($db, 'SELECT player_id,booking_reference FROM reservations WHERE reservation_id=?', [$reservationId])[0];
    notifyUser($db, (int) $recipient['player_id'], 'The facility recorded a completed refund for ' . $recipient['booking_reference'] . '.');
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
        WHERE a.owner_id = ? AND a.facility_id = ? AND a.assignment_status = 'Active'
          AND r.refund_required = 1 AND r.refund_done_at IS NULL";
    return ownerPage($db, $from, 'r.reservation_id, r.booking_reference, u.fullname, c.court_name,
        r.cancelled_at, p.amount, p.payment_status', 'r.cancelled_at DESC, r.reservation_id DESC',
        [$ownerId, $facilityId], $page);
}
