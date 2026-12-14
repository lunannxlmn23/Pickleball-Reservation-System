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

function request(string $route, array $fixture, int $expected, bool $public = true): array
{
    global $copy, $checks;
    $mbstring = PHP_OS_FAMILY === 'Windows'
        ? ['-d', 'extension=' . dirname(PHP_BINARY) . '/ext/php_mbstring.dll']
        : (is_file(ini_get('extension_dir') . '/mbstring.so') ? ['-d', 'extension=mbstring'] : []);
    $process = proc_open([PHP_BINARY, '-n', ...$mbstring, '-d', 'display_errors=stderr', '-d', 'session.save_path=' . $copy,
        __DIR__ . '/role_routes_fixture.php', $copy . ($public ? '/public/' : '/') . $route,
        json_encode($fixture, JSON_THROW_ON_ERROR), $copy],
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
    if ($public && $expected === 200) {
        if (($fixture['method'] ?? 'GET') === 'GET') {
            preg_match_all('/\s(?:href|src|action)="([^"]+)"/i', $result['body'], $references);
            foreach ($references[1] as $reference) {
                verifyPublicPath($route, $reference);
            }
        } else {
            $body = json_decode($result['body'], true, 512, JSON_THROW_ON_ERROR);
            if (isset($body['redirect'])) {
                verifyPublicPath($route, $body['redirect']);
            }
        }
    }
    ++$checks;
    return $result;
}

function verifyPublicPath(string $route, string $reference): void
{
    global $root;
    $parts = parse_url(html_entity_decode($reference, ENT_QUOTES, 'UTF-8'));
    verify($parts !== false, "Invalid URL on $route: $reference");
    if (isset($parts['scheme']) || isset($parts['host'])) {
        return;
    }
    $path = rawurldecode($parts['path'] ?? '');
    if ($path === '') {
        return;
    }
    $publicRoot = realpath($root . '/public');
    $base = str_starts_with($path, '/') ? $publicRoot : dirname($publicRoot . '/' . $route);
    $target = realpath($base . '/' . ltrim($path, '/'));
    verify($target !== false && is_file($target) && str_starts_with($target, $publicRoot . DIRECTORY_SEPARATOR),
        "URL on $route does not resolve to a public file: $reference");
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
    'owner/barangays.php' => ['GET', ['owner'], 200],
    'owner/payment_receipt.php' => ['GET', ['owner'], 404],
    'owner/application.php' => ['GET', ['player', 'owner'], 200],
    'owner/application_action.php' => ['POST', ['player'], 403],
    'player/dashboard.php' => ['GET', ['player'], 200],
    'player/actions.php' => ['POST', ['player'], 503], // Fixture advertises no booking migrations.
    'player/account_action.php' => ['POST', ['player'], 403],
    'player/payment_receipt.php' => ['GET', ['player'], 404],
];
$helpers = ['app/admin/admin_data.php', 'app/admin/reviews.php', 'app/owner/owner_data.php', 'app/player/player_data.php',
    'app/owner/settings.php', 'app/owner/reporting.php', 'app/views/owner/financial_report.php',
    'app/owner/schedule_calendar.php', 'app/owner/court_operations.php', 'app/owner/reservation_operations.php', 'app/views/owner/controls.php',
    'app/player/disputes.php', 'app/player/account.php', 'app/player/paymongo_demo.php', 'app/views/player/dashboard.php', 'app/admin/operations.php', 'app/views/admin/operations.php'];
$files = ['index.php', ...array_map(static fn (string $route): string => 'public/' . $route, array_keys($routes)),
    ...$helpers, 'app/shared/auth.php', 'app/shared/notifications.php', 'app/shared/payment_receipt.php',
    'app/shared/refund_policy.php', 'app/shared/reservation_lifecycle.php', 'public/notification_read.php',
    'app/views/shared/dashboard_layout.php', 'app/views/shared/icons.php', 'app/shared/request_limits.php',
    'app/shared/request_path.php', 'app/shared/reviews.php', 'app/shared/barangays.php', 'public/index.php', 'public/landing_page.php', 'public/login.php',
    'public/register.php', 'public/list_your_courts.php', 'app/owner/application_fields.php',
    'app/views/owner/application_fields.php'];
$directories = [];
verify(mkdir($copy, 0700), 'Could not create fixture directory.');
try {
    foreach ($files as $file) {
        $dir = dirname($file);
        if (!is_dir("$copy/$dir")) {
            verify(mkdir("$copy/$dir", 0700, true), "Could not create $dir.");
        }
        while ($dir !== '.') {
            $directories[$dir] = true;
            $dir = dirname($dir);
        }
        verify(copy($root . '/' . $file, $copy . '/' . $file), "Could not copy $file.");
    }
    verify(mkdir($copy . '/config', 0700), 'Could not create fixture config directory.');
    $directories['config'] = true;
    file_put_contents($copy . '/config/database.php', '<?php $conn = new mysqli();');
    file_put_contents($copy . '/app/shared/private_storage.php', <<<'PHP'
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
    foreach (['index.php', 'landing_page.php', 'login.php', 'register.php'] as $route) {
        request($route, [], 200);
    }
    foreach (['login.php', 'register.php'] as $route) {
        $page = request($route, ['query' => ['onboarding' => '1']], 200);
        verify(!str_contains($page['body'], 'name="owner_onboarding"'),
            'The query parameter alone must not establish an onboarding intent.');
    }
    $choice = request('register.php', [], 200);
    verify(str_contains($choice['body'], 'Register as a Player') && str_contains($choice['body'], 'Register as an Owner'),
        'Registration must offer both paths.');
    $ownerSignup = request('register.php', ['query' => ['as' => 'owner']], 200);
    verify(str_contains($ownerSignup['body'], 'action="owner_register_process.php"')
        && str_contains($ownerSignup['body'], 'name="facility_document"'), 'Direct Owner registration includes verification documents.');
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
        request($route, ['role' => 'player'], 404, false);
    }
    foreach (['owner' => 'reservation_id', 'player' => 'id'] as $role => $parameter) {
        $route = $role . '/payment_receipt.php';
        foreach ([[], ['download' => '1']] as $mode) {
            $receipt = request($route, ['role' => $role, 'query' => [$parameter => '14'] + $mode], 200);
            verify(str_starts_with($receipt['body'], '%PDF-1.4') && !$receipt['writes'],
                'Receipt preview and download must return a PDF without changing payment records.');
        }
        request($route, ['role' => $role, 'query' => [$parameter => '25']], 404);
    }
    $refundRequest = ['role' => 'player', 'method' => 'POST', 'booking_ready' => true, 'refund_ready' => true,
        'post' => ['action' => 'request_refund', 'reservation_id' => '14', 'csrf_token' => 'fixture-token']];
    foreach ([false, true] as $testPayment) {
        $result = request('player/actions.php', $refundRequest + ['test_refund_payment' => $testPayment], 200);
        verify($result['transaction'] === 'committed' && $result['writes'][0][1] === [(int) !$testPayment, 14, '2026-12-09 08:15:00'],
            'Requests before the cutoff cancel the booking, and only real deposits create refund obligations.');
    }
    foreach ([['refund_now' => '2026-12-09 08:15:00'], ['refund_checked_in' => true], ['cutoff_reached' => true]] as $state) {
        $denied = request('player/actions.php', $refundRequest + $state, 409);
        verify(!$denied['writes'], 'Requests at the cutoff and after check-in must leave records unchanged.');
    }
    $foreignRefund = $refundRequest;
    $foreignRefund['post']['reservation_id'] = '25';
    request('player/actions.php', $foreignRefund, 404);
    $markOne = ['action' => 'mark_one', 'notification_id' => '14', 'csrf_token' => 'fixture-token'];
    foreach (['admin', 'owner', 'player'] as $role) {
        $marked = request('notification_read.php', ['role' => $role, 'method' => 'POST', 'post' => $markOne, 'accept' => 'text/html'], 303);
        verify(count($marked['writes']) === ($role === 'admin' ? 2 : 1), 'Single mark succeeds and Admin marks are audited.');
    }
    $markAll = ['action' => 'mark_all', 'csrf_token' => 'fixture-token'];
    $marked = request('notification_read.php', ['role' => 'player', 'method' => 'POST', 'post' => $markAll], 200);
    verify(count($marked['writes']) === 1 && $marked['writes'][0][1] === [1], 'Mark all is scoped to the account.');
    $foreignNote = request('notification_read.php', ['role' => 'player', 'method' => 'POST',
        'post' => array_replace($markOne, ['notification_id' => '25'])], 200);
    verify(!$foreignNote['writes'], 'Changing another user’s notification ID must have no effect.');
    request('notification_read.php', ['method' => 'POST', 'post' => $markAll], 403);
    request('notification_read.php', ['role' => 'owner', 'method' => 'GET'], 405);
    request('notification_read.php', ['role' => 'player', 'method' => 'POST', 'post' => ['action' => 'mark_all']], 403);
    request('notification_read.php', ['role' => 'owner', 'method' => 'POST', 'post' => $markAll, 'suspended' => true], 403);
    request('notification_read.php', ['role' => 'owner', 'method' => 'POST',
        'post' => array_replace($markOne, ['notification_id' => '18446744073709551616'])], 400);
    foreach (['reservations', 'courts', 'schedule', 'schedules', 'payments', 'disputes'] as $view) {
        request('admin/dashboard.php', ['role' => 'admin', 'query' => ['view' => $view]], 404);
    }
    request('admin/dashboard.php', ['role' => 'admin', 'query' => ['view' => 'disputes', 'dispute' => '1']], 404);
    $adminPanel = request('admin/dashboard.php', ['role' => 'admin'], 200);
    verify(!str_contains($adminPanel['body'], 'view=disputes'), 'Admin navigation omits the Disputes section.');
    verify(preg_match('/aria-label="Platform governance overview".*<div class="admin-dashboard-grid">/s', $adminPanel['body']) === 1
        && substr_count($adminPanel['body'], 'aria-label="Platform governance overview"') === 1,
        'The Admin dashboard shows the four summary cards once, above its review queues.');
    foreach (['applications', 'listings', 'users', 'disputes', 'payments', 'platform_rules', 'audit_log', 'settings', 'reports'] as $view) {
        foreach ([null, 'owner', 'player'] as $role) {
            request('admin/dashboard.php', ['role' => $role, 'query' => ['view' => $view]], 403);
        }
    }
    foreach (['pending', 'approved'] as $state) {
        $page = request('admin/dashboard.php', [
            'role' => 'admin', 'query' => ['view' => 'applications', 'application' => '10'],
            'admin_application' => $state,
        ], 200);
        verify(str_contains($page['body'], 'Synthetic Applicant')
            && substr_count($page['body'], 'href="application_document.php?id=') === 2
            && str_contains($page['body'], 'View Business Document') && str_contains($page['body'], 'View Facility Document')
            && str_contains($page['body'], 'id="application-document-viewer"')
            && !str_contains($page['body'], 'name="barangay_id"')
            && !str_contains($page['body'], 'value="repair_application_assignment"'),
            'Admin can inspect the application and both documents while first-court location remains Owner-selected.');
        foreach (['approve_application', 'reject_application'] as $action) {
            verify(str_contains($page['body'], 'name="action" value="' . $action . '"') === ($state === 'pending'),
                "Only a pending application can show the $action form.");
        }
    }
    $twoApplications = request('admin/dashboard.php', ['role' => 'admin', 'admin_application' => 'approved',
        'second_application' => true, 'query' => ['view' => 'applications']], 200)['body'];
    verify(preg_match('/href="application_document\.php\?id=1"\s+data-view-application-document data-applicant="Synthetic Applicant" data-document-label="Business Document"/', $twoApplications)
        && preg_match('/href="application_document\.php\?id=8"\s+data-view-application-document data-applicant="Second Applicant" data-document-label="Facility Document"/', $twoApplications),
        'Document links retain the correct applicant, type, and ID across multiple applications.');
    $emptyLocations = request('admin/dashboard.php', [
        'role' => 'admin', 'query' => ['view' => 'applications'], 'admin_application' => 'pending', 'missing_barangays' => true,
    ], 200);
    verify(!str_contains($emptyLocations['body'], 'name="barangay_id"')
        && str_contains($emptyLocations['body'], 'value="approve_application"')
        && str_contains($emptyLocations['body'], 'value="reject_application"'), 'Normal review works with an empty location table.');
    request('player/dashboard.php', ['role' => 'player', 'query' => ['view' => 'book', 'barangay' => '99']], 400);
    $discovery = request('player/dashboard.php', [
        'role' => 'player', 'query' => ['view' => 'book', 'barangay' => '9'],
    ], 200);
    verify(str_contains($discovery['body'], '<option value="9" selected>Synthetic Barangay</option>')
        && str_contains($discovery['body'], 'href="dashboard.php?view=book" aria-current="page"'),
        'Booking discovery renders its selected location and active tab.');
    $playerHome = request('player/dashboard.php', ['role' => 'player'], 200)['body'];
    verify(str_contains($playerHome, 'class="pr-player-tabs"') && !str_contains($playerHome, 'id="pr-sidebar"')
        && str_contains($playerHome, 'href="dashboard.php?view=book" aria-current="page"')
        && str_contains($playerHome, 'aria-label="Account menu"')
        && str_contains($playerHome, 'action="../logout.php" method="post"'), 'The Player starts in discovery with tab navigation and POST sign out.');
    $settings = request('player/dashboard.php', ['role' => 'player', 'query' => ['view' => 'settings']], 200);
    $preview = request('player/dashboard.php', ['role' => 'player', 'query' => ['view' => 'dashboard'], 'preview_courts' => true], 200)['body'];
    verify(preg_match('/<h1 class="pr-page-title">Player Dashboard<\/h1>.*aria-label="Booking activity".*id="player-today-courts"/s', $preview) === 1
        && substr_count($preview, 'aria-label="Booking activity"') === 1,
        'The Player overview shows the booking summary once, above available courts.');
    verify(substr_count($preview, 'data-court-preview') === 5 && !str_contains($preview, 'Preview Court 6')
        && str_contains($preview, 'step=review&amp;court=1&amp;id=101')
        && preg_match('/href="dashboard\.php\?view=book"[^>]*>\s*View All Courts/', $preview),
        'Overview shows five distinct courts, preserves multiple slots, and links to full discovery.');
    $emptyPreview = request('player/dashboard.php', ['role' => 'player', 'query' => ['view' => 'dashboard']], 200)['body'];
    verify(str_contains($emptyPreview, 'No courts have open slots left today.') && !str_contains($emptyPreview, 'data-court-preview'),
        'Overview shows a message when there are no open courts.');
    $upcoming = request('player/dashboard.php', ['role' => 'player', 'preview_courts' => true, 'all_upcoming' => true,
        'court_ratings' => true], 200)['body'];
    verify(str_contains($upcoming, 'All upcoming dates') && substr_count($upcoming, 'pr-discovery-reserve') === 6
        && str_contains($upcoming, 'step=time&amp;court=1&amp;date=2099-01-01') && !str_contains($upcoming, 'step=review'),
        'Discovery lists each available court once and Reserve opens its calendar without preselecting a slot.');
    verify(str_contains($upcoming, '<strong>4.5</strong> / 5') && str_contains($upcoming, '2 reviews')
        && substr_count($upcoming, 'No ratings yet') === 5, 'Discovery shows eligible ratings and identifies unreviewed courts.');
    $filtered = request('player/dashboard.php', ['role' => 'player', 'preview_courts' => true, 'all_upcoming' => false,
        'query' => ['view' => 'book', 'date' => '2099-01-01', 'barangay' => '9']], 200)['body'];
    verify(str_contains($filtered, 'Show All Dates') && str_contains($filtered, 'step=time&amp;court=1&amp;date=2099-01-01'),
        'Date-filtered links keep the selected date for Reserve and offer a return to all dates.');
    verify(str_contains($filtered, '12 North Court Road'), 'Discovery shows the court street address.');
    foreach (['time', 'review'] as $step) {
        $page = request('player/dashboard.php', ['role' => 'player', 'preview_courts' => true,
            'query' => ['view' => 'book', 'step' => $step, 'court' => '1', 'date' => '2099-01-01']
                + ($step === 'review' ? ['id' => '100'] : [])], 200)['body'];
        verify(str_contains($page, '12 North Court Road') && str_contains($page, 'Rizal'),
            "The $step page displays the physical court location before payment.");
    }
    verify(str_contains($settings['body'], 'Notification preferences are unavailable'), 'Settings renders its schema upgrade state.');
    $reports = request('admin/dashboard.php', ['role' => 'admin', 'query' => ['view' => 'reports']], 200);
    verify(str_contains($reports['body'], 'No review reports match this filter.'), 'Admin report queue renders its empty state.');
    request('admin/dashboard.php', ['role' => 'admin', 'query' => ['view' => 'reports', 'status' => 'invalid']], 400);
    $adminAudit = request('admin/dashboard.php', ['role' => 'admin', 'query' => ['view' => 'audit_log']], 200)['body'];
    verify(str_contains($adminAudit, 'Synthetic Admin') && str_contains($adminAudit, '15 min')
        && str_contains($adminAudit, '<details class="pr-admin-audit-disclosure">')
        && str_contains($adminAudit, '48 hrs'),
        'The Admin audit view shows a useful preview and makes additional details available.');
    $adminSettings = request('admin/dashboard.php', ['role' => 'admin', 'query' => ['view' => 'settings']], 200)['body'];
    verify(str_contains($adminSettings, 'name="id" value="1"') && str_contains($adminSettings, 'value="Synthetic User"'),
        'The Admin settings view uses the signed-in account for profile forms.');
    $listingIndex = request('admin/dashboard.php', ['role' => 'admin', 'query' => ['view' => 'listings']], 200)['body'];
    verify(str_contains($listingIndex, 'Synthetic Admin Facility') && str_contains($listingIndex, 'view=listings&amp;facility=11'),
        'The Admin listing index links to the facility detail.');
    $listingDetail = request('admin/dashboard.php', ['role' => 'admin', 'query' => ['view' => 'listings', 'facility' => '11']], 200)['body'];
    verify(str_contains($listingDetail, '<title>Synthetic Admin Facility | PickleReserve</title>')
        && str_contains($listingDetail, 'name="facility_id" value="11"')
        && str_contains($listingDetail, 'id="deact-assign-27"')
        && str_contains($listingDetail, 'Government Authorization') && str_contains($listingDetail, 'Not set'),
        'The Admin facility detail renders the selected facility, assignment, and undated permit.');
    $missingListing = request('admin/dashboard.php', ['role' => 'admin', 'query' => ['view' => 'listings', 'facility' => '999']], 404)['body'];
    verify(str_contains($missingListing, 'Facility not found.') && !str_contains($missingListing, 'id="moderate-facility-modal"'),
        'A missing facility shows its error without rendering facility forms.');
    request('owner/dashboard.php', ['role' => 'owner', 'query' => ['view' => 'reviews', 'facility' => 11]], 200);
    request('owner/dashboard.php', ['role' => 'owner', 'query' => ['view' => 'reviews', 'facility' => 21]], 404);
    $newOwner = ['role' => 'owner', 'unassigned' => true, 'setup_application' => true];
    $page = request('owner/dashboard.php', $newOwner, 200);
    verify(str_contains($page['body'], 'Unique Players') && str_contains($page['body'], 'Recent Reservations'), 'An unassigned Owner dashboard keeps its metrics.');
    foreach (['dashboard', 'reservations', 'courts', 'schedules', 'refunds_due', 'earnings', 'reviews'] as $view) {
        $empty = request('owner/dashboard.php', $newOwner + ['query' => ['view' => $view]], 200)['body'];
        verify(substr_count($empty, '<span>Add Court</span>') === ($view === 'courts' ? 1 : 0)
            && !str_contains($empty, 'Use Add Court to set up'), "Only Courts renders its Add Court action ($view).");
        if ($view === 'schedules') {
            verify(str_contains($empty, 'type="button" disabled') && str_contains($empty, 'Add a court in the Courts section'),
                'Without an eligible court, the schedule action is disabled and explained.');
        }
    }
    $page = request('owner/dashboard.php', $newOwner + ['query' => ['view' => 'courts', 'mode' => 'add']], 200);
    verify(str_contains($page['body'], 'value="create_first_court"')
        && str_contains($page['body'], 'name="barangay_id" required')
        && str_contains($page['body'], '<option value="9">Synthetic Barangay</option>')
        && str_contains($page['body'], 'Save Court &amp; Set Schedule'),
        'The approved Owner sees the location and first court form.');
    $courtFields = ['csrf_token' => 'fixture-token', 'court_name' => 'Owner A Court', 'hourly_rate' => '100.00',
        'barangay_id' => '9', 'address' => '12 Synthetic Court Road'];
    foreach (['create_first_court' => ['facility_type' => 'Public'], 'create_court' => ['facility_id' => '11']] as $action => $fields) {
        $fixture = ['role' => 'owner', 'method' => 'POST', 'created_court_id' => 27,
            'post' => ['action' => $action] + $fields + $courtFields];
        if ($action === 'create_first_court') $fixture += $newOwner;
        $created = request('owner/actions.php', $fixture, 200);
        $response = json_decode($created['body'], true, 512, JSON_THROW_ON_ERROR);
        parse_str(parse_url($response['redirect'], PHP_URL_QUERY), $destination);
        verify($created['transaction'] === 'committed' && $destination === ['facility' => '11', 'court' => '27', 'view' => 'schedules', 'mode' => 'add'],
            'Court creation opens schedule setup for the newly inserted court.');
        $fixture['post']['hourly_rate'] = 'invalid';
        $rejected = request('owner/actions.php', $fixture, 400);
        verify($rejected['writes'] === [] && !str_contains($rejected['body'], 'redirect'), 'A failed save rolls back and sends no redirect.');
    }
    $scheduleSetup = request('owner/dashboard.php', ['role' => 'owner', 'created_court_id' => 27,
        'owner_notice' => 'Owner A Court saved. Set its weekly hours when you’re ready.', 'query' => $destination], 200)['body'];
    verify(str_contains($scheduleSetup, 'Schedule for Owner A Court') && str_contains($scheduleSetup, 'Owner A Court saved.')
        && str_contains($scheduleSetup, 'Back to Courts') && str_contains($scheduleSetup, 'name="court_id" value="27"')
        && str_contains($scheduleSetup, 'id="panel-weekly" class="pr-tab-panel" role="tabpanel" aria-labelledby="tab-weekly">'),
        'The redirected page opens the selected court’s weekly hours with a saved confirmation.');
    request('owner/actions.php', ['role' => 'player', 'method' => 'POST', 'post' => ['action' => 'create_first_court']], 403);
    request('owner/actions.php', ['role' => 'owner', 'method' => 'POST',
        'post' => ['action' => 'create_first_court', 'csrf_token' => 'fixture-token', 'facility_id' => '21']], 400);
    foreach (['admin', 'owner', 'player'] as $role) {
        request("$role/dashboard.php", ['role' => $role, 'suspended' => true], 403);
        $page = request("$role/dashboard.php", [
            'role' => $role,
            'missing_notifications' => true,
            'query' => $role === 'admin' ? ['view' => 'users'] : [],
        ], 200);
        verify(str_contains($page['body'], 'Notifications unavailable until the database is upgraded.'),
            "$role must load independent data and report missing notifications.");
    }
    $partial = request('admin/dashboard.php', ['role' => 'admin', 'missing_reports' => true], 200);
    verify(str_contains($partial['body'], 'Review report data requires a database upgrade.'),
        'The Admin overview must preserve independent metrics when review reports are unavailable.');
    $partial = request('admin/dashboard.php', [
        'role' => 'admin', 'missing_reports' => true, 'query' => ['view' => 'reports'],
    ], 503);
    verify(str_contains($partial['body'], 'This page requires a database upgrade.'),
        'The Admin dashboard must report its missing required schema.');
    $platformRules = request('admin/dashboard.php', ['role' => 'admin', 'query' => ['view' => 'platform_rules']], 200)['body'];
    verify(!str_contains($platformRules, 'Hold &amp; Cancellation Timing')
        && !str_contains($platformRules, 'name="slot_hold_minutes"')
        && !str_contains($platformRules, 'name="cancellation_window_hours"')
        && str_contains($platformRules, 'name="default_deposit_percent"'),
        'Platform Rules displays the remaining settings without the timing controls.');
    $editableRules = [
        'deposit_min_percent' => '20', 'deposit_max_percent' => '100', 'default_deposit_percent' => '25',
        'default_no_show_grace_minutes' => '15', 'dispute_window_hours' => '48', 'overdue_refund_days' => '7',
    ];
    $savedRules = request('admin/actions.php', ['role' => 'admin', 'method' => 'POST',
        'post' => ['action' => 'save_platform_settings', 'csrf_token' => 'fixture-token'] + $editableRules], 200);
    $updatedRuleKeys = [];
    foreach ($savedRules['writes'] as [$sql, $args]) {
        if (str_starts_with($sql, 'UPDATE platform_settings')) {
            $updatedRuleKeys[] = $args[2];
        }
    }
    verify($savedRules['transaction'] === 'committed' && $updatedRuleKeys === array_keys($editableRules),
        'Saving the remaining editable rules must leave the timing settings untouched.');
    foreach (['platform_rules' => 'missing_settings', 'audit_log' => 'missing_audit'] as $view => $condition) {
        $partial = request('admin/dashboard.php', ['role' => 'admin', $condition => true, 'query' => ['view' => $view]], 503);
        verify(str_contains($partial['body'], 'This page requires a database upgrade.'),
            "$view must report missing required schema.");
    }
    request('player/actions.php', ['role' => 'player', 'method' => 'POST', 'suspended' => true,
        'post' => ['action' => 'create_hold', 'csrf_token' => 'fixture-token', 'schedule_id' => '13']], 403);
    foreach (['courts', 'schedules', 'reservations', 'refunds_due', 'settings', 'earnings'] as $view) {
        request('owner/dashboard.php', ['role' => 'owner', 'query' => ['view' => $view, 'facility' => 11]], 200);
        request('owner/dashboard.php', ['role' => 'owner', 'query' => ['view' => $view, 'facility' => 21]], 404);
    }
    $courtEdit = request('owner/dashboard.php', ['role' => 'owner', 'query' => [
        'view' => 'courts', 'facility' => '11', 'mode' => 'edit', 'court' => '12',
    ]], 200)['body'];
    verify(str_contains($courtEdit, 'value="12 Synthetic Court Road"') && str_contains($courtEdit, 'value="9" selected'),
        'Edit Court preselects its own address and barangay.');
    $courtList = request('owner/dashboard.php', ['role' => 'owner', 'court_delete_fixture' => true,
        'query' => ['view' => 'courts', 'facility' => 11]], 200)['body'];
    verify(str_contains($courtList, 'data-dialog-open="delete-court-modal-12"')
        && str_contains($courtList, 'name="action" value="delete_court"')
        && str_contains($courtList, 'name="court_id" value="12"'),
        'The court list renders the confirmation dialog and submits the selected court.');
    $deleteCourt = ['role' => 'owner', 'method' => 'POST', 'court_delete_fixture' => true, 'post' => [
        'action' => 'delete_court', 'court_id' => '12', 'csrf_token' => 'fixture-token',
    ]];
    $deletedCourt = request('owner/actions.php', $deleteCourt, 200);
    verify($deletedCourt['transaction'] === 'committed'
        && array_column(array_slice($deletedCourt['writes'], 0, 4), 0) === [
            'DELETE FROM court_date_hours WHERE court_id = ?', 'DELETE FROM court_weekly_hours WHERE court_id = ?',
            'DELETE FROM court_schedules WHERE court_id = ?', 'DELETE FROM courts WHERE court_id = ?',
        ] && array_column(array_slice($deletedCourt['writes'], 0, 4), 1) === [[12], [12], [12], [12]]
        && array_slice($deletedCourt['writes'][4][1], 0, 4) === [1, 'delete_court', 'court', 12]
        && json_decode($deletedCourt['body'], true)['redirect'] === 'dashboard.php?facility=11&view=courts',
        'Deleting a court clears its schedules and calendar, audits the change, and returns to the same facility.');
    foreach (['court_reservation_history' => 409, 'court_delete_fk_conflict' => 409, 'audit_fails' => 500] as $condition => $status) {
        $failure = request('owner/actions.php', $deleteCourt + [$condition => true], $status);
        verify($failure['writes'] === [] && $failure['transaction'] === 'rolled back',
            "A failed court deletion ($condition) must roll back all writes.");
    }
    foreach (['court_id' => ['22', 404], 'csrf_token' => ['wrong', 403]] as $field => [$value, $status]) {
        $invalidDelete = $deleteCourt;
        $invalidDelete['post'][$field] = $value;
        $failure = request('owner/actions.php', $invalidDelete, $status);
        verify($failure['writes'] === [], "Court deletion must reject invalid $field without writing.");
    }
    $facilitySettings = request('owner/dashboard.php', ['role' => 'owner', 'query' => [
        'view' => 'settings', 'facility' => '11', 'tab' => 'facility',
    ]], 200)['body'];
    verify(str_contains($facilitySettings, 'id="stab-facility" aria-selected="true"')
        && str_contains($facilitySettings, 'data-facility-barangays="barangays.php"')
        && str_contains($facilitySettings, '<option value="9" selected>Synthetic</option>'),
        'Facility & Listing opens with the current barangay selected and uses the Sogod catalog.');
    $catalog = json_decode(request('owner/barangays.php', ['role' => 'owner'], 200)['body'], true, 512, JSON_THROW_ON_ERROR);
    verify($catalog['barangays'] === [['barangay_id' => 9, 'barangay_name' => 'Synthetic Barangay']], 'The API returns configured Sogod barangays.');
    request('owner/barangays.php', ['role' => 'owner', 'missing_barangays' => true], 503);
    request('owner/barangays.php', ['role' => 'owner', 'suspended' => true], 403);
    $editFacility = ['role' => 'owner', 'method' => 'POST', 'facility_profile' => true, 'post' => [
        'action' => 'save_facility_profile', 'csrf_token' => 'fixture-token', 'facility_id' => '11',
        'facility_name' => 'Owner A Facility', 'barangay_id' => '9', 'address' => '10 North Road',
    ]];
    $saved = request('owner/actions.php', $editFacility, 200);
    verify($saved['writes'][0][1] === ['Owner A Facility', 9, '10 North Road', null, null, 11]
        && str_contains($saved['body'], 'tab=facility'), 'Saving the facility updates its location and returns to Facility & Listing.');
    $editFacility['post']['barangay_id'] = '99';
    verify(request('owner/actions.php', $editFacility, 400)['writes'] === [], 'An unknown barangay cannot change a facility.');
    $editFacility['post']['facility_id'] = '21';
    verify(request('owner/actions.php', $editFacility, 404)['writes'] === [], 'Owners cannot edit another facility location.');
    $ownerOverview = request('owner/dashboard.php', ['role' => 'owner', 'owner_checkout_view' => true,
        'query' => ['view' => 'dashboard', 'facility' => 11]], 200)['body'];
    verify(preg_match('/pr-workspace-facility.*aria-label="Facility overview metrics".*<h2 class="pr-card-title">Recent Reservations<\/h2>/s', $ownerOverview) === 1
        && substr_count($ownerOverview, 'aria-label="Facility overview metrics"') === 1,
        'The Owner overview shows the metrics once, between the facility banner and recent reservations.');
    $checkoutView = request('owner/dashboard.php', ['role' => 'owner', 'owner_checkout_view' => true,
        'query' => ['view' => 'reservations', 'facility' => 11]], 200)['body'];
    verify(str_contains($checkoutView, 'Deposit Verified') && str_contains($checkoutView, '>Record On-Site Payment</button>')
        && str_contains($checkoutView, 'name="collected_on_site" value="1" required')
        && str_contains($checkoutView, '>Check Out</span>') && !str_contains($checkoutView, 'Mark as Completed'),
        'The Owner can verify the balance and sees one checkout action without a separate completion button.');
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
        'action' => 'cancel_reservation', 'reservation_id' => '14', 'reason' => 'Synthetic cancellation', 'cancellation_category' => 'other',
        'csrf_token' => 'fixture-token',
    ]];
    $future = '2099-01-01 00:00:00';
    $past = '2000-01-01 00:00:00';
    foreach ([
        ['Held', $future, $future, $future, 200], ['Held', $past, $future, $future, 409], ['Held', null, $future, $future, 409],
        ['Confirmed', null, $future, $future, 200], ['Confirmed', null, $past, $future, 200], ['Confirmed', null, $past, $past, 409],
        ['Checked In', null, $past, $future, 200], ['Checked In', null, $future, $future, 409], ['Checked In', null, $past, $past, 409],
        ...array_map(static fn ($status) => [$status, null, $future, $future, 409],
            ['Pending', 'Approved', 'Completed', 'No-Show', 'Expired', 'Cancelled', 'Rejected', 'Disputed', 'Unknown']),
    ] as [$status, $expires, $start, $end, $expected]) {
        $result = request('owner/actions.php', $cancel + compact('status', 'expires', 'start', 'end'), $expected);
        if ($expected === 200) {
            verify(count($result['writes']) === 2 && $result['transaction'] === 'committed', 'Cancellation and audit must commit together.');
            [[$update, $values], [$audit, $auditValues]] = $result['writes'];
            $refund = $status !== 'Held';
            $recordedAt = '2026-12-13 00:00:00';
            verify(str_contains($update, "cancelled_by = 'owner'") && str_contains($update, 'cancelled_at = ?')
                && str_contains($update, 'hold_expires_at > UTC_TIMESTAMP()') && str_contains($update, '? > UTC_TIMESTAMP()')
                && $values === ['Synthetic cancellation', $recordedAt, (int) $refund, (int) $refund, $recordedAt, 14, $status, $start, $end],
                'Cancellation must retain reason, actor, time, strict cutoff, and refund requirement.');
            verify(str_contains($audit, 'INSERT INTO audit_logs')
                && array_slice($auditValues, 0, 4) === [1, 'cancel_reservation', 'reservation', 14]
                && json_decode($auditValues[4], true)['refund_required'] === $refund, 'Cancellation must audit the actor and refund requirement.');
        } else {
            verify($result['writes'] === [], 'An ineligible cancellation must never persist a write.');
        }
    }
    $invalidCategory = $cancel;
    $invalidCategory['post']['cancellation_category'] = 'full-refund';
    $invalid = request('owner/actions.php', $invalidCategory + ['status' => 'Confirmed'], 400);
    verify($invalid['writes'] === [], 'Invalid cancellation categories cannot create refund obligations.');
    $reasonless = $cancel;
    unset($reasonless['post']['reason']);
    request('owner/actions.php', $reasonless + ['status' => 'Confirmed'], 400);
    $missingCategory = $cancel;
    unset($missingCategory['post']['cancellation_category']);
    request('owner/actions.php', $missingCategory + ['status' => 'Confirmed'], 400);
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
        'verify_full_payment' => ['reservation_id' => '24', 'payment_reference' => 'Synthetic settlement', 'collected_on_site' => '1'],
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
    $noShow = ['role' => 'owner', 'method' => 'POST', 'status' => 'Confirmed', 'no_show_player' => 2, 'post' => [
        'action' => 'mark_no_show', 'reservation_id' => '14', 'csrf_token' => 'fixture-token',
    ]];
    $ended = ['start' => '2026-12-09 07:14:59', 'end' => '2026-12-09 08:14:59'];
    $manualNoShow = request('owner/actions.php', $noShow + $ended, 200);
    verify(count($manualNoShow['writes']) === 3 && str_contains($manualNoShow['writes'][0][0], "reservation_status = 'No-Show'")
        && $manualNoShow['writes'][0][1][1] === 1, 'The assigned Owner records No-Show with their account as actor.');
    foreach ([$noShow, $noShow + $ended + ['check_in' => $ended['start']]] as $ineligible) {
        $result = request('owner/actions.php', $ineligible, 409);
        verify($result['writes'] === [], 'Mark No-Show requires an ended booking without a valid check-in.');
    }
    $settlement = ['role' => 'owner', 'method' => 'POST', 'status' => 'Confirmed', 'post' => [
        'action' => 'verify_full_payment', 'reservation_id' => '14', 'csrf_token' => 'fixture-token',
        'payment_reference' => 'Synthetic settlement',
    ]];
    $result = request('owner/actions.php', $settlement + ['balance_to_verify' => '8.00'], 400);
    verify($result['writes'] === [], 'The balance cannot be recorded without confirming on-site collection.');
    $settlement['post']['collected_on_site'] = '1';
    $result = request('owner/actions.php', $settlement + ['balance_to_verify' => '8.00'], 200);
    verify(count($result['writes']) === 3 && str_starts_with($result['writes'][0][0], 'UPDATE payments SET balance_paid_amount')
        && $result['writes'][0][1][0] === '8.00' && json_decode($result['writes'][1][1][4], true)['collected_on_site'] === true,
        'The Owner records the server-calculated payment balance with an on-site audit entry and notification.');
    $settlement['post']['payment_reference'] = '';
    $result = request('owner/actions.php', $settlement + ['balance_to_verify' => '8.00'], 400);
    verify($result['writes'] === [], 'A blank settlement reference cannot update a payment.');
    $rollback = request('owner/actions.php', $cancel + ['status' => 'Confirmed', 'audit_fails' => true], 500);
    verify($rollback['writes'] === [] && $rollback['transaction'] === 'rolled back', 'Failed audit must roll back cancellation.');
    $cutoff = request('owner/actions.php', $cancel + ['status' => 'Confirmed', 'cutoff_reached' => true], 409);
    verify($cutoff['writes'] === [] && $cutoff['transaction'] === 'rolled back', 'A cutoff reached at write time must roll back.');
    foreach (['admin', 'owner', 'player'] as $role) {
        $result = request("$role/actions.php", ['role' => $role, 'method' => 'POST', 'booking_ready' => true,
            'post' => ['action' => 'delete_reservation', 'id' => '14', 'csrf_token' => 'fixture-token']], 400);
        verify($result['writes'] === [], 'Delete request may never write.');
    }
    foreach (['app/admin', 'app/owner', 'app/player', 'public/admin', 'public/owner', 'public/player', 'cron'] as $dir) {
        foreach (glob("$root/$dir/*.php") as $file) {
            verify(!preg_match('/\b(?:DELETE|TRUNCATE|DROP)\s+(?:\w+\s+){0,4}[`"]?reservations\b/i', file_get_contents($file)),
                "Found a reservation deletion path in $file.");
        }
    }
    require_once $root . '/app/owner/owner_data.php';
    verify(!ownerCanCancelReservation('Held', $future, $past, $future, $future), 'Held expires at the exact expiry time.');
    verify(!ownerCanCancelReservation('Confirmed', null, $past, $future, $future), 'Confirmed is locked at the exact end time.');
    verify(ownerCanCancelReservation('Checked In', null, $past, $future, $past), 'Checked In cancellation is available at the exact start.');
    verify(!ownerCanCancelReservation('Checked In', null, $past, $future, $future), 'Checked In cancellation is unavailable at the exact end.');
    $ddl = file_get_contents($root . '/database/migrations/20261202_owner_reservation_cancellation.sql');
    verify(str_contains($ddl, 'BEFORE DELETE ON reservations') && str_contains($ddl, "SIGNAL SQLSTATE '45000'"), 'Schema must reject row deletion.');
    echo "$checks request cases passed, plus exact time-boundary, audit, and deletion checks.\n";
} finally {
    foreach ([...$files, 'config/database.php', 'app/shared/private_storage.php'] as $file) {
        if (is_file("$copy/$file")) {
            unlink("$copy/$file");
        }
    }
    foreach (glob("$copy/sess_*") as $session) {
        unlink($session);
    }
    $directoryNames = array_keys($directories);
    rsort($directoryNames, SORT_STRING);
    foreach ($directoryNames as $dir) {
        if (is_dir("$copy/$dir")) {
            rmdir("$copy/$dir");
        }
    }
    rmdir($copy);
}
