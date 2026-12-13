<?php

require_once __DIR__ . '/../player/player_data.php';
require_once __DIR__ . '/notifications.php';
denyDirectAccess(__FILE__);

const RESERVATION_HOLD_DUE = "r.reservation_status = 'Held' AND r.hold_expires_at <= COALESCE(?, UTC_TIMESTAMP()) AND NOT " . RESERVATION_HOLD_PROTECTED;
const RESERVATION_VALID_ATTENDANCE = 'EXISTS (SELECT 1 FROM attendance t WHERE t.reservation_id = r.reservation_id
    AND t.check_in >= s.start_time AND t.check_in < s.end_time)';

function notifyReservationLifecycle(mysqli $db, int $id, int $player, string $message): void
{
    notifyUser($db, $player, $message);
    $owners = $db->execute_query("SELECT DISTINCT a.owner_id FROM reservations r
        JOIN court_schedules s ON s.schedule_id = r.schedule_id JOIN courts c ON c.court_id = s.court_id
        JOIN facility_owners a ON a.facility_id = c.facility_id JOIN users u ON u.id = a.owner_id
        WHERE r.reservation_id = ? AND a.assignment_status = 'Active' AND u.role = 'owner' AND u.account_status = 'Active'",
        [$id])->fetch_all(MYSQLI_ASSOC);
    foreach ($owners as $owner) {
        notifyUser($db, (int) $owner['owner_id'], $message);
    }
}

// The caller holds the reservation lock and owns the transaction.
function expireReservationHold(mysqli $db, int $id, ?string $now = null): bool
{
    $db->execute_query("UPDATE reservations r SET reservation_status = 'Expired'
        WHERE r.reservation_id = ? AND " . RESERVATION_HOLD_DUE, [$id, $now]);
    if ($db->affected_rows !== 1) {
        return false;
    }
    $booking = $db->execute_query('SELECT player_id, booking_reference FROM reservations WHERE reservation_id = ?', [$id])->fetch_assoc();
    playerReservationAudit($db, null, 'expire_hold', $id, 'Held', 'Expired');
    notifyReservationLifecycle($db, $id, (int) $booking['player_id'],
        'Reservation ' . $booking['booking_reference'] . ' expired and the court slot was released.');
    return true;
}

// The CLI job owns the transaction. A fixed UTC cutoff keeps each run consistent.
function expireReservationHoldsBatch(mysqli $db, string $now): array
{
    $rows = $db->execute_query('SELECT r.reservation_id FROM reservations r WHERE ' . RESERVATION_HOLD_DUE . '
        ORDER BY r.hold_expires_at, r.reservation_id LIMIT 100 FOR UPDATE OF r SKIP LOCKED', [$now])->fetch_all(MYSQLI_ASSOC);
    $changed = 0;
    foreach ($rows as $row) {
        $changed += (int) expireReservationHold($db, (int) $row['reservation_id'], $now);
    }
    return ['selected' => count($rows), 'changed' => $changed];
}

function inspectReservationLifecycle(mysqli $db, string $now): array
{
    return $db->execute_query("SELECT
        COUNT(CASE WHEN " . RESERVATION_HOLD_DUE . " THEN 1 END) AS holds_due,
        COUNT(CASE WHEN r.reservation_status = 'Held' AND r.hold_expires_at <= ? AND " . RESERVATION_HOLD_PROTECTED . " THEN 1 END) AS protected_holds,
        COUNT(CASE WHEN r.reservation_status = 'Confirmed' AND s.end_time <= ? AND NOT " . RESERVATION_VALID_ATTENDANCE . " THEN 1 END) AS no_shows_due,
        COUNT(CASE WHEN r.reservation_status = 'Confirmed' AND s.end_time <= ? AND " . RESERVATION_VALID_ATTENDANCE . " THEN 1 END) AS confirmed_with_valid_check_in,
        COUNT(CASE WHEN r.reservation_status = 'Checked In' AND s.end_time <= ? THEN 1 END) AS checked_in_past_end,
        COUNT(CASE WHEN r.reservation_status IN ('Pending', 'Approved') AND s.end_time <= ? THEN 1 END) AS pending_or_approved_past_end
        FROM reservations r JOIN court_schedules s ON s.schedule_id = r.schedule_id", array_fill(0, 6, $now))->fetch_assoc();
}
