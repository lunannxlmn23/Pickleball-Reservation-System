<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Dedicated disposable database only. This script never loads application config.
if (!in_array(getenv('PICKLERESERVE_ENV'), ['development', 'test'], true)) {
    fwrite(STDERR, "Set PICKLERESERVE_ENV to development or test before running the disposable seed.\n");
    exit(2);
}
$data = realpath($argv[2] ?? '');
$database = $argv[3] ?? '';
$port = filter_var($argv[4] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 19363, 'max_range' => 19369]]);
$testRoot = realpath((getenv('LOCALAPPDATA') ?: sys_get_temp_dir()) . '/PickleReserve-TestEnvironment/MySQL-Data');
$scratch = $data && preg_match('/^PickleReserve-Cancellation-[a-f0-9]{32}$/', basename(dirname($data)))
    && basename($data) === 'Data' && realpath(dirname(dirname($data))) === realpath(sys_get_temp_dir());
if (($argv[1] ?? '') !== '--confirm-disposable' || !$data || (!$scratch && $data !== $testRoot)
    || !in_array($database, ['pickle_admin_test', 'pickle_cancel_validation'], true) || $port === false) {
    fwrite(STDERR, "Usage: php tests/seed_admin_demo.php --confirm-disposable <verified-data-dir> <test-db> <test-port>\n");
    exit(2);
}
$password = getenv('PICKLERESERVE_SEED_DB_PASSWORD');
if ($password === false) {
    fwrite(STDERR, "Set PICKLERESERVE_SEED_DB_PASSWORD locally for the disposable test administrator (empty is allowed).\n");
    exit(2);
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli('127.0.0.1', 'root', $password, $database, $port);
$identity = $db->query('SELECT @@datadir AS dir, @@bind_address AS bind_address, @@port AS port, DATABASE() AS db_name')->fetch_assoc();
if (realpath($identity['dir']) !== $data || $identity['bind_address'] !== '127.0.0.1'
    || (int) $identity['port'] !== $port || $identity['db_name'] !== $database) {
    throw new RuntimeException('The server identity does not match the disposable target.');
}
$db->set_charset('utf8mb4');
$db->query("SET SESSION time_zone = '+00:00'");
if ((int) $db->query("SELECT GET_LOCK('pickle_admin_demo_seed', 5) AS acquired")->fetch_assoc()['acquired'] !== 1) {
    throw new RuntimeException('Another fixture run is in progress.');
}

$users = [
    'pr_demo_admin' => ['admin', 'PickleDemo-Admin-04!'],
    'pr_demo_owner' => ['owner', 'PickleDemo-Owner-04!'],
    'pr_demo_player1' => ['player', 'PickleDemo-Player1-04!'],
    'pr_demo_player2' => ['player', 'PickleDemo-Player2-04!'],
];
$db->begin_transaction();
try {
    $existing = $db->query("SELECT username, email, role, password FROM users WHERE username IN
        ('pr_demo_admin','pr_demo_owner','pr_demo_player1','pr_demo_player2')")->fetch_all(MYSQLI_ASSOC);
    if ($existing && count($existing) !== count($users)) {
        throw new RuntimeException('Partial seed or username collision. Use a fresh disposable database.');
    }
    foreach ($existing as $row) {
        [$role, $known] = $users[$row['username']];
        if ($row['email'] !== $row['username'] . '@example.test' || $row['role'] !== $role || !password_verify($known, $row['password'])) {
            throw new RuntimeException('Existing account differs from the synthetic fixture.');
        }
    }
    if (!$existing) {
        $ids = [];
        foreach ($users as $name => [$role, $known]) {
            $db->execute_query('INSERT INTO users (username, fullname, email, password, role) VALUES (?, ?, ?, ?, ?)',
                [$name, 'Synthetic ' . $name, $name . '@example.test', password_hash($known, PASSWORD_BCRYPT), $role]);
            $ids[$name] = (int) $db->insert_id;
        }
        $admin = $ids['pr_demo_admin'];
        $owner = $ids['pr_demo_owner'];
        $db->execute_query("INSERT INTO owner_applications (user_id, application_status, reviewed_by, reviewed_at)
            VALUES (?, 'approved', ?, UTC_TIMESTAMP())", [$owner, $admin]);
        $db->query("INSERT INTO barangays (barangay_name) VALUES ('PickleReserve Synthetic District')");
        $barangay = (int) $db->insert_id;
        $db->execute_query("INSERT INTO facilities (barangay_id, facility_name, facility_type, address, listing_status)
            VALUES (?, 'PickleReserve Synthetic Facility', 'Private', 'Synthetic address', 'Active')", [$barangay]);
        $facility = (int) $db->insert_id;
        $db->execute_query('INSERT INTO facility_owners (facility_id, owner_id) VALUES (?, ?)', [$facility, $owner]);
        $courts = [];
        foreach (['Synthetic Court A', 'Synthetic Court B'] as $name) {
            $db->execute_query("INSERT INTO courts (facility_id, court_name, hourly_rate, barangay_id, address)
                VALUES (?, ?, 100, ?, 'Synthetic address')", [$facility, $name, $barangay]);
            $courts[] = (int) $db->insert_id;
        }
        foreach (['Held', 'Pending', 'Confirmed', 'Completed', 'No-Show'] as $i => $status) {
            $dayOffset = $i < 3 ? $i + 1 : -1;
            $start = gmdate('Y-m-d', time() + $dayOffset * 86400) . sprintf(' %02d:00:00', 8 + $i);
            $end = gmdate('Y-m-d H:i:s', strtotime($start . ' UTC') + 3600);
            $db->execute_query('INSERT INTO court_schedules (court_id, start_time, end_time) VALUES (?, ?, ?)', [$courts[$i % 2], $start, $end]);
            $player = $ids[$i % 2 ? 'pr_demo_player2' : 'pr_demo_player1'];
            $db->execute_query('INSERT INTO reservations (booking_reference, schedule_id, player_id, reservation_status,
                agreed_amount, hold_expires_at, hourly_rate_snapshot, deposit_percent_snapshot, deposit_amount_snapshot,
                cancellation_policy_snapshot, no_show_grace_snapshot, dispute_window_snapshot, overdue_refund_days_snapshot)
                VALUES (?, ?, ?, ?, 100, ?, 100, 20, 20, ?, 15, 48, 7)',
                ['PR-DEMO-' . ($i + 1), (int) $db->insert_id, $player, $status,
                    $status === 'Held' ? gmdate('Y-m-d H:i:s', time() + 900) : null, 'Synthetic terms']);
            $booking = (int) $db->insert_id;
            if ($status === 'Pending' || $status === 'Confirmed') {
                $db->execute_query("INSERT INTO payments (reservation_id, payment_method, amount, payment_status, submitted_at, verified_by, verified_at)
                    VALUES (?, 'GCash', 20, ?, UTC_TIMESTAMP(), ?, IF(? IS NULL,NULL,UTC_TIMESTAMP()))",
                    [$booking, $status === 'Pending' ? 'Pending Verification' : 'Paid',
                        $status === 'Confirmed' ? $owner : null, $status === 'Confirmed' ? $owner : null]);
            } elseif ($status === 'Completed') {
                $db->execute_query('INSERT INTO attendance (reservation_id, check_in, check_out, recorded_by) VALUES (?, ?, ?, ?)',
                    [$booking, $start, $end, $owner]);
                $db->execute_query('UPDATE reservations SET completed_by = ?, completed_at = ? WHERE reservation_id = ?', [$owner, $end, $booking]);
            } elseif ($status === 'No-Show') {
                $db->execute_query('UPDATE reservations SET no_show_confirmed_by = ?, no_show_confirmed_at = ? WHERE reservation_id = ?', [$owner, $end, $booking]);
            }
        }
        $db->execute_query("INSERT INTO audit_logs (actor_id, action_name, target_type, target_id, details)
            VALUES (?, 'seed_admin_demo', 'facility', ?, JSON_OBJECT('reason','Synthetic development fixture'))", [$admin, $facility]);
    }
    $db->commit();
} catch (Throwable $error) {
    $db->rollback();
    throw $error;
} finally {
    $db->query("SELECT RELEASE_LOCK('pickle_admin_demo_seed')");
}
echo "Disposable development accounts only\n";
foreach ($users as $name => [$role, $known]) {
    echo "$role: $name / $known\n";
}
