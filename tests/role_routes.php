<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function verify(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function request(string $route, array $fixture, int $expected): array
{
    global $copy, $checks;
    $mbstring = PHP_OS_FAMILY === 'Windows'
        ? ['-d', 'extension=' . dirname(PHP_BINARY) . '/ext/php_mbstring.dll']
        : (is_file(ini_get('extension_dir') . '/mbstring.so') ? ['-d', 'extension=mbstring'] : []);
    $process = proc_open([PHP_BINARY, '-n', ...$mbstring, '-d', 'display_errors=stderr', '-d', 'session.save_path=' . $copy,
        __DIR__ . '/role_routes_fixture.php', $copy . '/' . $route, json_encode($fixture, JSON_THROW_ON_ERROR)],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    verify(is_resource($process), 'Could not start fixture PHP.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    $label = $route . ' ' . json_encode($fixture);
    verify($exitCode === 0, "$label failed to run: $errors");
    $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    verify($result['status'] === $expected, "$label expected $expected, got {$result['status']}: $errors " . substr(strip_tags($result['body']), -550));
    verify(!preg_match('/(?:Warning|Fatal error|Deprecated):/', $result['body'] . $errors), "$label emitted a PHP diagnostic: $errors");
    ++$checks;
    return $result;
}

$root = dirname(__DIR__);
$copy = sys_get_temp_dir() . '/picklereserve-routes-' . bin2hex(random_bytes(8));
$checks = 0;
$routes = [
    'admin/dashboard.php' => ['GET', ['admin'], 200],
    'admin/actions.php' => ['POST', ['admin'], 403], // Missing CSRF after the role check.
    'admin/application_document.php' => ['GET', ['admin'], 400],
    'admin/dispute_file.php' => ['GET', ['admin'], 400],
    'owner/dashboard.php' => ['GET', ['owner'], 200],
    'owner/actions.php' => ['POST', ['owner'], 403], // Missing CSRF after the role check.
    'owner/payment_receipt.php' => ['GET', ['owner'], 404],
    'owner/application.php' => ['GET', ['player', 'owner'], 200],
    'owner/application_action.php' => ['POST', ['player'], 403],
    'player/dashboard.php' => ['GET', ['player'], 200],
    'player/actions.php' => ['POST', ['player'], 503], // Fixture advertises no booking migrations.
];
$helpers = ['admin/admin_data.php', 'owner/owner_data.php', 'player/player_data.php',
    'owner/schedule_calendar.php', 'owner/court_operations.php', 'owner/reservation_operations.php', 'owner/owner_controls.php',
    'player/disputes.php', 'admin/operations.php', 'admin/operation_views.php'];
$files = [...array_keys($routes), ...$helpers, 'auth.php', 'notifications.php', 'notification_read.php',
    'assets/dashboard_layout.php', 'assets/icons.php'];
verify(mkdir($copy, 0700), 'Could not create fixture directory.');
try {
    foreach (['admin', 'owner', 'player', 'assets'] as $dir) {
        verify(mkdir($copy . '/' . $dir), "Could not create $dir.");
    }
    foreach ($files as $file) {
        verify(copy($root . '/' . $file, $copy . '/' . $file), "Could not copy $file.");
    }
    file_put_contents($copy . '/config.php', '<?php $conn = new mysqli();');
    file_put_contents($copy . '/private_storage.php', <<<'PHP'
<?php
class PrivateStorageError extends RuntimeException
{
    public function __construct(string $message, int $status, public readonly string $reason)
    {
        parent::__construct($message, $status);
    }
}
function storeOwnerApplicationDocument(array $file): string
{
    if (isset($file['failure'])) throw new PrivateStorageError(...$file['failure']);
    return 'synthetic-' . bin2hex(random_bytes(8));
}
function removePrivateStoredFile(string $key): void {}
PHP);
    foreach ($routes as $route => [$method, $allowed, $allowedStatus]) {
        foreach ([null, 'admin', 'owner', 'player'] as $role) {
            if ($route === 'owner/application_action.php') {
                $result = request($route, ['role' => $role, 'method' => $method], $role === null ? 401 : 403);
                verify(str_contains($result['body'], $role === null || $role === 'player' ? 'session expired' : 'account cannot apply'),
                    'Application route must give a specific access or session error.');
                continue;
            }
            $result = request($route, ['role' => $role, 'method' => $method],
                in_array($role, $allowed, true) ? $allowedStatus : 403);
            verify(str_contains($result['body'], 'You do not have access to this page.') === !in_array($role, $allowed, true),
                "$route must enforce the role before handling the request.");
        }
    }
    foreach ($helpers as $route) {
        request($route, ['role' => 'player'], 404);
    }
    $markOne = ['action' => 'mark_one', 'notification_id' => '14', 'csrf_token' => 'fixture-token'];
    foreach (['admin', 'owner', 'player'] as $role) {
        $marked = request('notification_read.php', ['role' => $role, 'method' => 'POST', 'post' => $markOne], 303);
        verify(count($marked['writes']) === ($role === 'admin' ? 2 : 1), 'Single mark succeeds and Admin marks are audited.');
    }
    $markAll = ['action' => 'mark_all', 'csrf_token' => 'fixture-token'];
    $marked = request('notification_read.php', ['role' => 'player', 'method' => 'POST', 'post' => $markAll], 303);
    verify(count($marked['writes']) === 1 && $marked['writes'][0][1] === [1], 'Mark all is scoped to the account.');
    $foreignNote = request('notification_read.php', ['role' => 'player', 'method' => 'POST',
        'post' => array_replace($markOne, ['notification_id' => '25'])], 303);
    verify(!$foreignNote['writes'], 'Changing another user’s notification ID must have no effect.');
    request('notification_read.php', ['method' => 'POST', 'post' => $markAll], 403);
    request('notification_read.php', ['role' => 'owner', 'method' => 'GET'], 405);
    request('notification_read.php', ['role' => 'player', 'method' => 'POST', 'post' => ['action' => 'mark_all']], 403);
    request('notification_read.php', ['role' => 'owner', 'method' => 'POST', 'post' => $markAll, 'suspended' => true], 403);
    request('notification_read.php', ['role' => 'owner', 'method' => 'POST',
        'post' => array_replace($markOne, ['notification_id' => '18446744073709551616'])], 400);
    foreach (['reservations', 'courts', 'schedule', 'schedules'] as $view) {
        request('admin/dashboard.php', ['role' => 'admin', 'query' => ['view' => $view]], 404);
    }
    foreach (['applications', 'listings', 'users', 'disputes', 'payments', 'platform_rules', 'audit_log', 'settings', 'reports'] as $view) {
        foreach ([null, 'owner', 'player'] as $role) {
            request('admin/dashboard.php', ['role' => $role, 'query' => ['view' => $view]], 403);
        }
    }
    request('admin/dashboard.php', ['role' => 'admin', 'query' => ['view' => 'reports']], 404);
    foreach (['admin', 'owner', 'player'] as $role) {
        request("$role/dashboard.php", ['role' => $role, 'suspended' => true], 403);
    }
    request('player/actions.php', ['role' => 'player', 'method' => 'POST', 'suspended' => true,
        'post' => ['action' => 'create_hold', 'csrf_token' => 'fixture-token', 'schedule_id' => '13']], 403);
    foreach (['courts', 'schedules', 'reservations', 'refunds_due', 'settings', 'earnings'] as $view) {
        request('owner/dashboard.php', ['role' => 'owner', 'query' => ['view' => $view, 'facility' => 11]], 200);
        request('owner/dashboard.php', ['role' => 'owner', 'query' => ['view' => $view, 'facility' => 21]], 404);
    }
    request('owner/dashboard.php', ['role' => 'owner', 'query' => ['view' => 'schedules', 'facility' => 11, 'court' => 22]], 404);
    request('owner/payment_receipt.php', ['role' => 'owner', 'query' => ['id' => 25]], 404);
    request('owner/dashboard.php', ['role' => 'owner', 'db_role' => 'player'], 403);

    $application = ['role' => 'player', 'method' => 'POST', 'post' => [
        'csrf_token' => 'fixture-token', 'business_name' => 'Synthetic Club', 'business_type' => 'individual',
        'business_address' => 'Synthetic Place', 'contact_number' => '555 0100',
    ], 'files' => [
        'business_document' => ['name' => 'sample.jpg'], 'facility_document' => ['name' => 'sample.jpg'],
    ]];
    foreach ([null => 200, 'rejected' => 200, 'pending' => 409, 'approved' => 409] as $status => $expected) {
        $result = request('owner/application_action.php', $application + ['application' => $status ?: null], $expected);
        verify(count($result['writes']) === ($expected === 200 ? 3 : 0), 'Only eligible applications may write.');
        if ($expected === 200) {
            verify($result['writes'][1][1][2] !== $result['writes'][2][1][2], 'Two copies of the same file must get separate storage keys.');
        } else {
            verify(str_contains($result['body'], $status === 'pending' ? 'pending Owner application' : 'already approved'),
                'Application status rejection must be specific.');
        }
    }
    $approved = request('owner/application.php', ['role' => 'owner', 'application' => 'approved'], 200);
    verify(!str_contains($approved['body'], 'action="application_action.php"'), 'Approved Owner cannot see a submission form.');
    request('owner/application_action.php', ['role' => 'owner', 'application' => 'approved'] + $application, 409);
    $oversize = request('owner/application_action.php', ['role' => 'player', 'method' => 'POST', 'content_length' => 12 * 1024 * 1024], 413);
    verify(str_contains($oversize['body'], 'per submission'), 'Oversized POST must take precedence over missing CSRF fields.');
    foreach ([
        ['File too large. The limit is 2 MB per file.', 413, 'upload_size_1'],
        ['Unsupported file type. Use JPG, PNG, or PDF.', 415, 'unsupported_mime'],
        ['Upload failed on the server. Try uploading the files again.', 503, 'upload_failed_6'],
    ] as $failure) {
        $payload = $application;
        $payload['files']['business_document']['failure'] = $failure;
        $failed = request('owner/application_action.php', $payload, $failure[1]);
        verify(str_contains($failed['body'], $failure[0]) && !$failed['writes'], 'Specific upload failure must reach the applicant.');
    }
    foreach ([1054 => 'database is updated', 1146 => 'database is updated', 1045 => 'could not save your application'] as $code => $message) {
        $failed = request('owner/application_action.php', $application + ['application_sql_error' => $code], 503);
        verify(str_contains($failed['body'], $message), 'Database errors must be safe and specific.');
    }

    $cancel = ['role' => 'owner', 'method' => 'POST', 'post' => [
        'action' => 'cancel_reservation', 'reservation_id' => '14', 'reason' => 'Synthetic cancellation',
        'csrf_token' => 'fixture-token',
    ]];
    $future = '2099-01-01 00:00:00';
    $past = '2000-01-01 00:00:00';
    foreach ([
        ['Held', $future, $future, 200], ['Held', $past, $future, 409], ['Held', null, $future, 409],
        ['Confirmed', null, $future, 200], ['Confirmed', null, $past, 409],
        ...array_map(static fn ($status) => [$status, null, $future, 409],
            ['Pending', 'Approved', 'Checked In', 'Completed', 'No-Show', 'Expired', 'Cancelled', 'Rejected', 'Disputed', 'Unknown']),
    ] as [$status, $expires, $start, $expected]) {
        $result = request('owner/actions.php', $cancel + compact('status', 'expires', 'start'), $expected);
        if ($expected === 200) {
            verify(count($result['writes']) === 2 && $result['transaction'] === 'committed', 'Cancellation and audit must commit together.');
            [[$update, $values], [$audit, $auditValues]] = $result['writes'];
            verify(str_contains($update, "cancelled_by = 'owner'") && str_contains($update, 'cancelled_at = UTC_TIMESTAMP()')
                && str_contains($update, 'hold_expires_at > UTC_TIMESTAMP()') && str_contains($update, '? > UTC_TIMESTAMP()')
                && $values === ['Synthetic cancellation', (int) ($status === 'Confirmed'), 14, $status, $start],
                'Cancellation must retain reason, actor, time, strict cutoff, and refund requirement.');
            verify(str_contains($audit, 'INSERT INTO audit_logs') && $auditValues[0] === 1 && $auditValues[1] === 14
                && json_decode($auditValues[2], true)['refund_required'] === ($status === 'Confirmed'), 'Cancellation must audit the actor and refund requirement.');
        } else {
            verify($result['writes'] === [], 'An ineligible cancellation must never persist a write.');
        }
    }
    $reasonless = $cancel;
    unset($reasonless['post']['reason']);
    request('owner/actions.php', $reasonless + ['status' => 'Confirmed'], 400);
    $foreign = $cancel;
    $foreign['post']['reservation_id'] = '24';
    $result = request('owner/actions.php', $foreign + ['status' => 'Confirmed'], 404);
    verify($result['writes'] === [], 'Owner A cannot change Owner B’s reservation.');
    request('owner/actions.php', $cancel + ['status' => 'Confirmed', 'assignment' => 'Inactive'], 404);
    foreach (['create_schedule', 'block_schedule', 'reopen_schedule'] as $action) {
        $fields = $action === 'create_schedule' ? ['court_id' => '22', 'start' => '2099-01-01T10:00']
            : ['schedule_id' => '23'] + ($action === 'block_schedule' ? ['reason' => 'Synthetic'] : []);
        request('owner/actions.php', ['role' => 'owner', 'method' => 'POST',
            'post' => ['action' => $action, 'csrf_token' => 'fixture-token'] + $fields], 404);
    }
    foreach ([
        'check_in' => ['reservation_id' => '24'],
        'mark_completed' => ['reservation_id' => '24'],
        'mark_no_show' => ['reservation_id' => '24'],
        'record_refund' => ['reservation_id' => '24', 'refund_reference' => 'Synthetic reference'],
        'create_court' => ['facility_id' => '21', 'court_name' => 'Synthetic', 'hourly_rate' => '1.00'],
        'edit_court' => ['court_id' => '22', 'court_name' => 'Synthetic', 'hourly_rate' => '1.00'],
        'save_weekly_hours' => ['court_id' => '22'],
        'save_date_hours' => ['court_id' => '22'],
        'remove_date_hours' => ['court_id' => '22'],
        'save_no_show_grace' => ['facility_id' => '21', 'grace_minutes' => '15'],
    ] as $action => $fields) {
        $result = request('owner/actions.php', ['role' => 'owner', 'method' => 'POST',
            'post' => ['action' => $action, 'csrf_token' => 'fixture-token'] + $fields], 404);
        verify($result['writes'] === [], "Cross-Owner $action must leave no writes.");
    }
    $rollback = request('owner/actions.php', $cancel + ['status' => 'Confirmed', 'audit_fails' => true], 500);
    verify($rollback['writes'] === [] && $rollback['transaction'] === 'rolled back', 'Failed audit must roll back cancellation.');
    $cutoff = request('owner/actions.php', $cancel + ['status' => 'Confirmed', 'cutoff_reached' => true], 409);
    verify($cutoff['writes'] === [] && $cutoff['transaction'] === 'rolled back', 'A cutoff reached at write time must roll back.');
    foreach (['admin', 'owner', 'player'] as $role) {
        $result = request("$role/actions.php", ['role' => $role, 'method' => 'POST', 'booking_ready' => true,
            'post' => ['action' => 'delete_reservation', 'id' => '14', 'csrf_token' => 'fixture-token']], 400);
        verify($result['writes'] === [], 'Delete request may never write.');
    }
    foreach (['admin', 'owner', 'player', 'cron'] as $dir) {
        foreach (glob("$root/$dir/*.php") as $file) {
            verify(!preg_match('/\b(?:DELETE|TRUNCATE|DROP)\s+(?:\w+\s+){0,4}[`"]?reservations\b/i', file_get_contents($file)),
                "Found a reservation deletion path in $file.");
        }
    }
    require_once $root . '/owner/owner_data.php';
    verify(!ownerCanCancelReservation('Held', $future, $future, $future), 'Held expires at the exact expiry time.');
    verify(!ownerCanCancelReservation('Confirmed', null, $future, $future), 'Confirmed is locked at the exact start time.');
    $ddl = file_get_contents($root . '/database/migrations/20261202_owner_reservation_cancellation.sql');
    verify(str_contains($ddl, 'BEFORE DELETE ON reservations') && str_contains($ddl, "SIGNAL SQLSTATE '45000'"), 'Schema must reject row deletion.');
    echo "$checks request cases passed, plus exact time-boundary, audit, and deletion checks.\n";
} finally {
    foreach ([...$files, 'config.php', 'private_storage.php'] as $file) {
        if (is_file("$copy/$file")) {
            unlink("$copy/$file");
        }
    }
    foreach (glob("$copy/sess_*") as $session) {
        unlink($session);
    }
    foreach (['admin', 'owner', 'player', 'assets'] as $dir) {
        if (is_dir("$copy/$dir")) {
            rmdir("$copy/$dir");
        }
    }
    rmdir($copy);
}
