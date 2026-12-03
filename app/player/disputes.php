<?php

require_once __DIR__ . '/player_data.php';
require_once __DIR__ . '/../shared/private_storage.php';
denyDirectAccess(__FILE__);

function playerDisputeEligible(string $status, bool $refundDue, string $end, int $hours, string $now): bool
{
    $slotEnd = strtotime($end . ' UTC');
    $time = strtotime($now . ' UTC');
    return ($status === 'No-Show' || ($status === 'Cancelled' && $refundDue))
        && $time >= $slotEnd && $time <= $slotEnd + $hours * 3600;
}

function playerDisputesAvailable(array $schema): bool
{
    return playerHasColumn($schema, 'reservations', 'dispute_window_snapshot') && playerHasColumn($schema, 'disputes', 'dispute_id');
}

function playerDisputeRows(mysqli $db, int $player): array
{
    return array_column($db->execute_query("SELECT r.reservation_id, r.reservation_status, r.refund_required, r.refund_done_at,
        r.dispute_window_snapshot, s.end_time, d.dispute_id, d.decision, d.decision_reason
        FROM reservations r JOIN court_schedules s ON s.schedule_id = r.schedule_id
        LEFT JOIN disputes d ON d.reservation_id = r.reservation_id
        WHERE r.player_id = ? AND (d.dispute_id IS NOT NULL OR r.reservation_status IN ('No-Show','Cancelled'))",
        [$player])->fetch_all(MYSQLI_ASSOC), null, 'reservation_id');
}

function playerOpenDispute(mysqli $db, int $player, int $id, string $reason, ?string &$evidence): void
{
    if ($reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > 500
        || preg_match('/[\x00-\x1F\x7F]/', $reason)) {
        throw new PlayerError('Enter a reason of up to 500 characters.', 400);
    }
    if (!$db->execute_query("SELECT id FROM users WHERE id = ? AND role = 'player' AND account_status = 'Active' FOR UPDATE", [$player])->fetch_assoc()) {
        throw new PlayerError('Player access is required.', 403);
    }
    $row = $db->execute_query('SELECT r.reservation_status, r.refund_required, r.refund_done_at, r.dispute_window_snapshot,
        s.end_time, UTC_TIMESTAMP() AS now_utc FROM reservations r JOIN court_schedules s ON s.schedule_id = r.schedule_id
        WHERE r.reservation_id = ? AND r.player_id = ? FOR UPDATE OF r', [$id, $player])->fetch_assoc();
    if (!$row) {
        throw new PlayerError('Reservation not found.', 404);
    }
    if (!playerDisputeEligible($row['reservation_status'], (bool) $row['refund_required'] && $row['refund_done_at'] === null,
        $row['end_time'], (int) ($row['dispute_window_snapshot'] ?? 48), $row['now_utc'])) {
        throw new PlayerError('This booking is outside the dispute rules or reporting window.', 409);
    }
    if ($db->execute_query('SELECT dispute_id FROM disputes WHERE reservation_id = ? FOR UPDATE', [$id])->fetch_assoc()) {
        throw new PlayerError('A dispute already exists for this reservation.', 409);
    }
    if (isset($_FILES['evidence']) && ($_FILES['evidence']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $evidence = storePrivateUpload($_FILES['evidence'], 'dispute-evidence');
    }
    $db->execute_query('INSERT INTO disputes (reservation_id, reason, evidence_key) VALUES (?, ?, ?)', [$id, $reason, $evidence]);
}
