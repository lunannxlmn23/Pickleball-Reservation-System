<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/shared/job_runtime.php';
reportJobFailures('Owner slot generation');
require_once __DIR__ . '/../app/owner/schedule_calendar.php';

$db = ownerDb();
$targets = ownerRows($db, "SELECT c.court_id, MIN(a.owner_id) AS owner_id
    FROM courts c JOIN facilities f ON f.facility_id = c.facility_id
    JOIN facility_owners a ON a.facility_id = f.facility_id AND a.assignment_status = 'Active'
    JOIN users u ON u.id = a.owner_id AND u.role = 'owner' AND u.account_status = 'Active'
    WHERE c.court_status = 'Active' AND f.listing_status = 'Active'
      AND (c.weekly_hours_configured = 1 OR EXISTS (SELECT 1 FROM court_date_hours h WHERE h.court_id = c.court_id))
    GROUP BY c.court_id ORDER BY c.court_id", []);
$failed = 0;
foreach ($targets as $target) {
    $courtId = (int) $target['court_id'];
    $db->begin_transaction();
    try {
        $court = ownerLockCourt($db, (int) $target['owner_id'], $courtId);
        $result = ownerGenerateCalendar($db, $court);
        $db->commit();
        echo "Court $courtId added {$result['added']}, changed {$result['changed']}, kept {$result['held']} booked slots.\n";
    } catch (Throwable $error) {
        $db->rollback();
        ++$failed;
        fwrite(STDERR, "Court $courtId regeneration failed (" . get_class($error) . ").\n");
    }
}
exit($failed > 0 ? 1 : 0);
