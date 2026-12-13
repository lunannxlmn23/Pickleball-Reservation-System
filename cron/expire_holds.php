<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/shared/job_runtime.php';
reportJobFailures('Reservation lifecycle');
require_once __DIR__ . '/../app/player/paymongo_demo.php';
require_once __DIR__ . '/../app/shared/reservation_lifecycle.php';

$inspect = ($argv[1] ?? null) === '--inspect' && count($argv) === 2;
if (!$inspect && count($argv) !== 1) {
    fwrite(STDERR, "Usage: php cron/expire_holds.php [--inspect]\n");
    exit(2);
}
$db = playerDb();
$now = $db->query('SELECT UTC_TIMESTAMP() AS now_utc')->fetch_assoc()['now_utc'];
if ($inspect) {
    $db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
    try {
        echo json_encode(['as_of_utc' => $now] + inspectReservationLifecycle($db, $now), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
    } finally {
        $db->rollback();
    }
    exit;
}

$db->query('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
$expired = 0;
$retries = 0;
while (true) {
    $db->begin_transaction();
    try {
        $batch = expireReservationHoldsBatch($db, $now);
        $db->commit();
        $expired += $batch['changed'];
        $retries = 0;
    } catch (Throwable $error) {
        $db->rollback();
        if ($error instanceof mysqli_sql_exception && in_array($error->getCode(), [1205, 1213], true) && ++$retries <= 3) {
            usleep(50000 * $retries);
            continue;
        }
        throw $error;
    }
    if ($batch['selected'] < 100) {
        break;
    }
}

paymongoDemoCloseExpired($db);
echo "Expired {$expired} unpaid reservation hold(s).\n";
