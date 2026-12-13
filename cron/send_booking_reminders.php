<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/shared/job_runtime.php';
reportJobFailures('Booking reminders');
require_once __DIR__ . '/../app/player/player_data.php';
require_once __DIR__ . '/../app/shared/notifications.php';

$db = playerDb();
$sent = 0;
do {
    $db->begin_transaction();
    try {
        $rows = $db->query("SELECT r.reservation_id, r.player_id, r.booking_reference
            FROM reservations r
            JOIN court_schedules s ON s.schedule_id = r.schedule_id
            JOIN player_notification_preferences p ON p.user_id = r.player_id AND p.reminders = 1
            JOIN users u ON u.id = r.player_id AND u.account_status = 'Active'
            WHERE r.reservation_status = 'Confirmed'
              AND s.start_time > UTC_TIMESTAMP()
              AND s.start_time <= TIMESTAMPADD(MINUTE, p.reminder_minutes, UTC_TIMESTAMP())
              AND NOT EXISTS (SELECT 1 FROM booking_reminder_delivery d WHERE d.reservation_id = r.reservation_id)
            ORDER BY s.start_time, r.reservation_id LIMIT 100 FOR UPDATE OF r SKIP LOCKED")->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as $row) {
            $db->execute_query('INSERT INTO booking_reminder_delivery (reservation_id) VALUES (?)', [(int) $row['reservation_id']]);
            notifyUser($db, (int) $row['player_id'], 'Reminder: reservation ' . $row['booking_reference'] . ' starts soon.');
        }
        $db->commit();
        $sent += count($rows);
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
} while (count($rows) === 100);

$db->execute_query("DELETE FROM request_rate_limits WHERE (scope IN ('login', 'owner_register') AND window_number < ?)
    OR (scope = 'hold' AND window_number < ?)", [intdiv(time() - 86400, 300), intdiv(time() - 86400, 60)]);
echo "Delivered $sent booking reminder(s).\n";
