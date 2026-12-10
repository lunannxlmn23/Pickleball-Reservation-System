<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/shared/job_runtime.php';
reportJobFailures('Reservation hold expiry');
require_once __DIR__ . '/../app/player/paymongo_demo.php';

$db = playerDb();
$expired = 0;
do {
    $db->begin_transaction();
    try {
        $holds = $db->query("SELECT r.reservation_id FROM reservations r
            WHERE r.reservation_status = 'Held' AND r.hold_expires_at <= UTC_TIMESTAMP()
                AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.reservation_id = r.reservation_id
                    AND p.payment_status IN ('Paid', 'Pending Verification'))
            ORDER BY r.hold_expires_at, r.reservation_id LIMIT 100 FOR UPDATE SKIP LOCKED")
            ->fetch_all(MYSQLI_ASSOC);
        foreach ($holds as $hold) {
            $db->execute_query("UPDATE reservations SET reservation_status = 'Expired'
                WHERE reservation_id = ? AND reservation_status = 'Held'
                    AND hold_expires_at <= UTC_TIMESTAMP()", [(int) $hold['reservation_id']]);
            if ($db->affected_rows === 1) {
                playerReservationAudit($db, null, 'expire_hold', (int) $hold['reservation_id'], 'Held', 'Expired');
                ++$expired;
            }
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
} while (count($holds) === 100);

paymongoDemoCloseExpired($db);
echo 'Expired ' . $expired . " unpaid reservation hold(s).\n";
