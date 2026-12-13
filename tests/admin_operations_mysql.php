<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../app/admin/operations.php';
require_once __DIR__ . '/../app/player/disputes.php';
require_once __DIR__ . '/../app/owner/schedule_calendar.php';
require_once __DIR__ . '/../app/owner/settings.php';

$data = realpath($argv[1] ?? '');
if (!$data || basename($data) !== 'Data' || !preg_match('/^PickleReserve-Cancellation-[a-f0-9]{32}$/', basename(dirname($data)))
    || realpath(dirname(dirname($data))) !== realpath(sys_get_temp_dir())) {
    throw new RuntimeException('Expected the dedicated validation directory.');
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli('127.0.0.1', 'root', '', 'pickle_cancel_validation', 19363);
$db->set_charset('utf8mb4');
$db->query("SET SESSION time_zone = '+00:00'");
$server = $db->query('SELECT @@datadir AS dir, VERSION() AS version, @@bind_address AS bind_address')->fetch_assoc();
if (realpath($server['dir']) !== $data || $server['version'] !== '8.0.45' || $server['bind_address'] !== '127.0.0.1') {
    throw new RuntimeException('Unexpected instance identity.');
}

$checks = 0;
function verify(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    ++$checks;
}

function blocked(int $status, callable $run): void
{
    try {
        $run();
    } catch (AdminError|PlayerError|OwnerError $error) {
        verify($error->getCode() === $status, $error->getMessage());
        return;
    }
    throw new RuntimeException("Expected $status.");
}

function action(mysqli $db, int $admin, string $action, array $payload): void
{
    $count = (int) adminRows($db, 'SELECT COUNT(*) AS total FROM audit_logs WHERE actor_id = ? AND action_name = ?', [$admin, $action])[0]['total'];
    $_POST = ['action' => $action] + $payload;
    adminExecuteAction($db, $admin);
    $rows = adminRows($db, 'SELECT details FROM audit_logs WHERE actor_id = ? AND action_name = ? ORDER BY log_id DESC', [$admin, $action]);
    verify(count($rows) === $count + 1 && trim(json_decode($rows[0]['details'], true)['reason']) !== '', "$action must audit a reason.");
}

$accounts = array_column(adminRows($db, "SELECT id, username FROM users WHERE username LIKE 'pr_demo_%'"), 'id', 'username');
$admin = (int) $accounts['pr_demo_admin'];
$owner = (int) $accounts['pr_demo_owner'];
$player1 = (int) $accounts['pr_demo_player1'];
$player2 = (int) $accounts['pr_demo_player2'];
$facility = (int) adminRows($db, "SELECT facility_id FROM facilities WHERE facility_name = 'PickleReserve Synthetic Facility'")[0]['facility_id'];
$bookings = array_column(adminRows($db, "SELECT reservation_id, booking_reference FROM reservations WHERE booking_reference LIKE 'PR-DEMO-%'"), 'reservation_id', 'booking_reference');

$db->begin_transaction();
try {
    $db->savepoint('misconduct_dispute');
    $misconduct = (int) $bookings['PR-DEMO-3'];
    $db->execute_query('UPDATE court_schedules s JOIN reservations r ON r.schedule_id=s.schedule_id
        SET s.start_time=UTC_TIMESTAMP()-INTERVAL 2 HOUR,s.end_time=UTC_TIMESTAMP()-INTERVAL 1 HOUR WHERE r.reservation_id=?', [$misconduct]);
    $db->execute_query("UPDATE reservations SET reservation_status='Cancelled',cancelled_by='owner',
        cancelled_at=UTC_TIMESTAMP()-INTERVAL 90 MINUTE,cancellation_reason='Synthetic rule violation',refund_required=0 WHERE reservation_id=?", [$misconduct]);
    $db->execute_query("INSERT INTO audit_logs (actor_id,action_name,target_type,target_id,details)
        VALUES (?,'cancel_reservation','reservation',?,JSON_OBJECT('category','misconduct','misconduct_rule','Keep food off the court','refund_withheld',true))", [$owner,$misconduct]);
    $db->execute_query("INSERT INTO refunds (payment_id,refund_amount,refund_method,refund_reason,refund_status,processed_at)
        SELECT payment_id,7.50,'GCash','Synthetic completed partial refund','Completed',UTC_TIMESTAMP()
        FROM payments WHERE reservation_id=?", [$misconduct]);
    $evidence = null;
    blocked(404, fn () => playerOpenDispute($db, $player2, $misconduct, 'Another Player’s reservation', $evidence));
    playerOpenDispute($db, $player1, $misconduct, 'The disclosed rule did not apply.', $evidence);
    $misconductDispute = (int) adminRows($db, 'SELECT dispute_id FROM disputes WHERE reservation_id=?', [$misconduct])[0]['dispute_id'];
    $context = adminDisputes($db, $misconductDispute);
    verify(json_decode($context['cancellation_details'], true)['category'] === 'misconduct' && !$context['refund_required'],
        'Admin can review the recorded misconduct denial and cited rule.');
    action($db, $admin, 'decide_dispute', ['id' => $misconductDispute, 'decision' => 'require_refund', 'reason' => 'The evidence did not establish the cited violation.']);
    $updated = playerReservations($db, $player1, playerSchemaCapabilities($db), id: $misconduct)[0];
    verify($updated['reservation_status'] === 'Cancelled' && (float) $updated['refund_due_amount'] === 12.50,
        'Admin correction opens only the remaining verified refund and preserves the cancellation.');
    blocked(409, fn () => action($db, $admin, 'decide_dispute', ['id' => $misconductDispute, 'decision' => 'require_refund', 'reason' => 'Duplicate decision']));
    $db->query('ROLLBACK TO SAVEPOINT misconduct_dispute');
    foreach (['PR-DEMO-1'=>3,'PR-DEMO-2'=>4,'PR-DEMO-3'=>5] as $reference=>$days) {
        $db->execute_query('UPDATE court_schedules s JOIN reservations r ON r.schedule_id=s.schedule_id
            SET s.start_time=TIMESTAMPADD(DAY,?,UTC_TIMESTAMP()),
                s.end_time=TIMESTAMPADD(HOUR,1,TIMESTAMPADD(DAY,?,UTC_TIMESTAMP()))
            WHERE r.reservation_id=?', [$days,$days,(int)$bookings[$reference]]);
    }
    // The browser smoke suite can add paid reservations to the same synthetic facility.
    // Count the independent fixtures before exercising the Admin mutations.
    [$startingPayments, $startingRefunds] = adminPaymentsOverview($db, $facility);
    $additionalRefunds = (int) adminRows($db, "SELECT COUNT(*) AS total FROM reservations r
        JOIN court_schedules s ON s.schedule_id = r.schedule_id JOIN courts c ON c.court_id = s.court_id
        WHERE c.facility_id = ? AND r.reservation_status = 'Confirmed' AND s.start_time > UTC_TIMESTAMP()
        AND r.refund_required = 0", [$facility])[0]['total'];
    $db->execute_query("UPDATE reservations SET reservation_status = 'Held', hold_expires_at = UTC_TIMESTAMP() + INTERVAL 15 MINUTE
        WHERE reservation_id = ? AND reservation_status = 'Expired'", [(int) $bookings['PR-DEMO-1']]);
    $end = '2026-01-01 10:00:00';
    verify(playerSchemaCapabilities($db)['booking_ready'] && playerRules($db)['settings_available'],
        'Player holds are enabled on the migrated schema.');
    verify(!playerDisputeEligible('No-Show', false, $end, 48, '2026-01-01 09:59:59'), 'Window begins at slot end.');
    verify(playerDisputeEligible('No-Show', false, $end, 48, $end), 'Opening instant is included.');
    verify(playerDisputeEligible('Cancelled', true, $end, 48, '2026-01-03 10:00:00'), 'Closing instant is included.');
    verify(!playerDisputeEligible('No-Show', false, $end, 48, '2026-01-03 10:00:01'), 'Outside window.');
    verify(!playerDisputeEligible('Cancelled', false, $end, 48, $end), 'Cancellation must require a refund.');
    verify(!playerDisputeEligible('Completed', true, $end, 48, $end), 'Completed cannot be disputed.');

    $noShow = (int) $bookings['PR-DEMO-5'];
    $db->execute_query("UPDATE court_schedules s JOIN reservations r ON r.schedule_id=s.schedule_id
        SET s.start_time=UTC_TIMESTAMP()-INTERVAL 2 HOUR,s.end_time=UTC_TIMESTAMP()-INTERVAL 1 HOUR
        WHERE r.reservation_id=?", [$noShow]);
    $evidence = null;
    blocked(404, fn () => playerOpenDispute($db, $player2, $noShow, 'Wrong Player', $evidence));
    playerOpenDispute($db, $player1, $noShow, 'Synthetic review request', $evidence);
    blocked(409, fn () => playerOpenDispute($db, $player1, $noShow, 'Duplicate', $evidence));
    $id = (int) adminRows($db, 'SELECT dispute_id FROM disputes WHERE reservation_id = ?', [$noShow])[0]['dispute_id'];
    verify(adminDisputes($db, $id)['reservation_status'] === 'No-Show', 'Dispute details include the reservation.');
    $db->execute_query("INSERT INTO payments (reservation_id, payment_method, amount, payment_status) VALUES (?, 'GCash', 20, 'Paid')", [$noShow]);
    action($db, $admin, 'decide_dispute', ['id' => $id, 'decision' => 'overturn_no_show', 'reason' => 'Synthetic override']);
    $overturned = adminDisputes($db, $id);
    verify($overturned['reservation_status'] === 'Cancelled' && (int) $overturned['refund_required'] === 1, 'Overturn must flag a recorded payment.');
    verify(userNotifications($db, $player1)['unread'] > 0 && userNotifications($db, $owner)['unread'] > 0, 'Both parties notified.');
    $notes = userNotifications($db, $player1);
    $note = (string) $notes['rows'][0]['notification_id'];
    verify(markUserNotificationsRead($db, $player2, $note) === 0, 'A Player cannot mark a foreign notification as read.');
    verify(markUserNotificationsRead($db, $player1, $note) === 1 && userNotifications($db, $player1)['unread'] === $notes['unread'] - 1,
        'Mark one decreases the unread count.');
    verify(markUserNotificationsRead($db, $player1, $note) === 0, 'Mark one is idempotent.');
    markUserNotificationsRead($db, $owner, null);
    verify(userNotifications($db, $owner)['unread'] === 0, 'Mark all clears only the account’s unread count.');
    blocked(409, fn () => action($db, $admin, 'decide_dispute', ['id' => $id, 'decision' => 'uphold', 'reason' => 'Repeated decision']));

    blocked(400, fn () => action($db, $admin, 'suspend_listing', ['id' => $facility, 'reason' => '']));
    action($db, $admin, 'suspend_listing', ['id' => $facility, 'reason' => 'Synthetic suspension']);
    $status = array_column(adminRows($db, "SELECT booking_reference,reservation_status,refund_required FROM reservations
        WHERE booking_reference IN ('PR-DEMO-1','PR-DEMO-2','PR-DEMO-3')"), null, 'booking_reference');
    verify($status['PR-DEMO-1']['reservation_status'] === 'Cancelled' && !$status['PR-DEMO-1']['refund_required'], 'Held cancelled without refund.');
    verify($status['PR-DEMO-3']['reservation_status'] === 'Cancelled' && $status['PR-DEMO-3']['refund_required'], 'Confirmed cancelled with refund.');
    verify($status['PR-DEMO-2']['reservation_status'] === 'Pending', 'Pending remains under review.');
    verify(adminFacility($db, $facility)['listing_status'] === 'Suspended', 'Facility ceases to be Active.');
    action($db, $admin, 'reinstate_listing', ['id' => $facility, 'reason' => 'Synthetic reinstatement']);
    verify(adminFacility($db, $facility)['listing_status'] === 'Active', 'Reinstatement restores publication.');
    $db->execute_query("UPDATE facilities SET listing_status = 'Pending Approval' WHERE facility_id = ?", [$facility]);
    try {
        ownerPublishListing($db, $player1, $facility);
        throw new RuntimeException('An unassigned Player cannot publish.');
    } catch (OwnerError $error) {
        verify($error->getCode() === 404, 'Unassigned user is denied publication.');
    }
    ownerPublishListing($db, $owner, $facility);
    verify(adminFacility($db, $facility)['listing_status'] === 'Active', 'Verified Owner can publish a complete assigned facility.');
    $db->execute_query("UPDATE facilities SET listing_status = 'Rejected' WHERE facility_id = ?", [$facility]);
    try {
        ownerPublishListing($db, $owner, $facility);
        throw new RuntimeException('Owner cannot self-publish a rejected listing.');
    } catch (OwnerError $error) {
        verify($error->getCode() === 409 && str_contains($error->getMessage(), 'Admin must reinstate')
            && adminFacility($db, $facility)['listing_status'] === 'Rejected', 'Rejected listing stays unpublished.');
    }
    action($db, $admin, 'reinstate_listing', ['id' => $facility, 'reason' => 'Synthetic rejected listing review']);
    verify(adminFacility($db, $facility)['listing_status'] === 'Active', 'Admin can reinstate a rejected listing.');
    [$summary, $refunds] = adminPaymentsOverview($db, $facility);
    verify($refunds['total'] === $startingRefunds['total'] + $additionalRefunds + 1
        && (int) $summary['verified'] === (int) $startingPayments['verified'] + 1, 'Payments and refunds aggregate by facility.');

    action($db, $admin, 'suspend_user', ['id' => $player2, 'reason' => 'Synthetic restriction']);
    $_SESSION['user_id'] = $player2;
    startAuthSession();
    $_SESSION['user_id'] = $player2;
    blocked(403, fn () => playerId($db));
    action($db, $admin, 'reactivate_user', ['id' => $player2, 'reason' => 'Synthetic reactivation']);
    verify(playerId($db) === $player2, 'Reactivated Player regains access.');
    blocked(409, fn () => action($db, $admin, 'suspend_user', ['id' => $admin, 'reason' => 'Self']));

    $db->execute_query("INSERT INTO owner_applications (user_id) VALUES (?)", [$player2]);
    $draft = (int) $db->insert_id;
    verify(!adminApplications($db, $draft)['rows'], 'Incomplete submissions are hidden.');
    blocked(404, fn () => action($db, $admin, 'approve_application', ['id' => $draft]));
    $db->execute_query("UPDATE owner_applications SET business_name = ?, business_type = 'individual',
        business_address = 'Synthetic Address', contact_number = '5550100' WHERE application_id = ?",
        ['Synthetic '.bin2hex(random_bytes(8)), $draft]);
    foreach (['business','facility'] as $type) {
        $db->execute_query('INSERT INTO owner_application_documents (application_id,document_type,storage_key) VALUES (?,?,?)',
            [$draft, $type, 'owner-applications/' . str_repeat($type === 'business' ? 'a' : 'b', 64) . '.pdf']);
    }
    verify(count(adminApplications($db, $draft)['rows']) === 1, 'Complete submission is visible.');
    blocked(400, fn () => action($db, $admin, 'reject_application', ['id' => $draft, 'reason' => ' ']));
    action($db, $admin, 'reject_application', ['id' => $draft, 'reason' => 'Synthetic rejection']);
    verify(adminApplications($db, $draft)['rows'][0]['rejection_reason'] === 'Synthetic rejection', 'Applicant reason is retained.');
    $db->execute_query("UPDATE owner_applications SET application_status = 'pending' WHERE application_id = ?", [$draft]);
    $barangay = (int) $db->query('SELECT barangay_id FROM barangays ORDER BY barangay_id LIMIT 1')->fetch_row()[0];
    $approval = ['id' => $draft];
    blocked(400, fn () => action($db, $admin, 'approve_application', $approval + ['barangay_id' => 2147483647]));
    verify(adminApplications($db, $draft)['rows'][0]['application_status'] === 'pending' && ownerFacilities($db, $player2) === [],
        'An invalid barangay leaves the application pending and creates no assignment.');
    action($db, $admin, 'approve_application', $approval);
    verify(adminApplications($db, $draft)['rows'][0]['application_status'] === 'approved', 'Resubmission may be approved.');
    verify(ownerFacilities($db, $player2) === [], 'Normal approval requires no facility or location assignment.');
    $_POST = ['barangay_id'=>(string)$barangay, 'address'=>'Actual Synthetic Address', 'facility_type'=>'Private',
        'court_name'=>'Synthetic Approval Court','hourly_rate'=>'120','deposit_percent'=>'25','court_status'=>'Active'];
    $firstCourtFields = $_POST;
    unset($_POST['barangay_id']);
    blocked(400, fn () => ownerCreateFirstCourt($db, $player2));
    foreach (['invalid', '2147483647'] as $invalidBarangay) {
        $_POST['barangay_id'] = $invalidBarangay;
        blocked(400, fn () => ownerCreateFirstCourt($db, $player2));
    }
    verify(ownerFacilities($db, $player2) === [], 'An omitted or invalid selection must not create a facility assignment.');
    $_POST = $firstCourtFields;
    ownerCreateFirstCourt($db, $player2);
    $assigned = ownerFacilities($db, $player2);
    verify(count($assigned) === 1 && $assigned[0]['listing_status'] === 'Pending Approval', 'Owner setup creates one unpublished assigned facility.');
    verify((int) $db->execute_query('SELECT barangay_id FROM facilities WHERE facility_id=?',
        [(int) $assigned[0]['facility_id']])->fetch_row()[0] === $barangay, 'Setup retains the Owner-selected barangay ID.');
    blocked(409, fn () => action($db, $admin, 'approve_application', $approval));
    $repairFields = ['barangay_id' => $barangay, 'facility_type' => 'Private', 'facility_address' => 'Verified Repair Venue'];
    blocked(409, fn () => action($db, $admin, 'repair_application_assignment', $approval + $repairFields + ['reason'=>'Already assigned']));
    verify(count(ownerCourts($db, $player2, (int) $assigned[0]['facility_id'])) === 1, 'New Owner can add a court before publishing.');
    $newFacility = (int) $assigned[0]['facility_id'];
    $newCourt = (int) ownerCourts($db,$player2,$newFacility)[0]['court_id'];
    $_POST = ['weekly'=>array_reverse(array_fill(1,7,['open'=>'08:00','close'=>'10:00']), true)];
    ownerSaveCalendar($db,$player2,'save_weekly_hours',$newCourt);
    verify((int)$db->execute_query('SELECT COUNT(*) FROM court_schedules WHERE court_id=?',[$newCourt])->fetch_row()[0] >= 58,
        'Unpublished facility can generate the rolling schedule.');
    $day = new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Manila'));
    verify(!playerAvailableSlots($db,'',$day,playerSchemaCapabilities($db),'',$newCourt),'Unpublished slots remain private.');
    ownerPublishListing($db,$player2,$newFacility);
    verify(count(playerAvailableSlots($db,'',$day,playerSchemaCapabilities($db),'',$newCourt)) === 2,'Publishing exposes eligible slots.');
    $db->execute_query('INSERT INTO barangays (barangay_name) VALUES (?)', ['Synthetic Filter '.bin2hex(random_bytes(5))]);
    $otherBarangay = (int) $db->insert_id;
    $capabilities = playerSchemaCapabilities($db);
    verify(count(playerAvailableSlots($db, '', $day, $capabilities, court: $newCourt, barangay: $barangay)) === 2
        && !playerAvailableSlots($db, '', $day, $capabilities, court: $newCourt, barangay: $otherBarangay),
        'Exact barangay filtering returns only the matching public discovery results.');
    $db->execute_query("UPDATE facilities SET listing_status='Suspended' WHERE facility_id=?", [$newFacility]);
    verify(!playerAvailableSlots($db, '', $day, $capabilities, court: $newCourt, barangay: $barangay),
        'A barangay filter never exposes a suspended listing.');

    $db->execute_query("INSERT INTO users (fullname,username,email,password,role) VALUES (?,?,?,?,'owner')",
        ['Synthetic Missing Owner','pr_repair_'.bin2hex(random_bytes(5)),bin2hex(random_bytes(6)).'@example.test',password_hash('Synthetic-pass',PASSWORD_BCRYPT)]);
    $legacyOwner=(int)$db->insert_id;
    verify(ownerFacilities($db,$legacyOwner) === [], 'An unassigned Owner has no facility data.');
    $_POST = ['fullname'=>'Synthetic Owner Profile','username'=>'pr_profile_'.bin2hex(random_bytes(5)),
        'email'=>bin2hex(random_bytes(6)).'@example.test'];
    ownerSaveAccount($db,$legacyOwner,'save_profile');
    verify(adminRows($db,'SELECT fullname FROM users WHERE id=?',[$legacyOwner])[0]['fullname'] === $_POST['fullname'],
        'An unassigned Owner can update their own profile.');
    $_POST = ['current_password'=>'Synthetic-pass','new_password'=>'New-Synthetic-pass','confirm_password'=>'New-Synthetic-pass'];
    ownerSaveAccount($db,$legacyOwner,'change_password');
    verify(password_verify('New-Synthetic-pass',adminRows($db,'SELECT password FROM users WHERE id=?',[$legacyOwner])[0]['password']),
        'An unassigned Owner can update their own password.');
    $db->execute_query("INSERT INTO owner_applications (user_id,business_name,business_type,business_address,contact_number,application_status)
        VALUES (?,'Synthetic Repair','individual','Repair Address','5550100','approved')",[$legacyOwner]);
    $legacyApplication=(int)$db->insert_id;
    foreach (['business','facility'] as $type) {
        $db->execute_query('INSERT INTO owner_application_documents (application_id,document_type,storage_key) VALUES (?,?,?)',
            [$legacyApplication,$type,'owner-applications/'.bin2hex(random_bytes(32)).'.pdf']);
    }
    $repair = ['id'=>$legacyApplication,'reason'=>'Verified orphaned approval'] + $repairFields;
    blocked(400, fn () => action($db, $admin, 'repair_application_assignment', array_replace($repair, ['reason' => ''])));
    action($db,$admin,'repair_application_assignment',$repair);
    $repaired = ownerFacilities($db,$legacyOwner);
    verify(count($repaired) === 1 && $repaired[0]['address'] === 'Verified Repair Venue',
        'Repair uses the verified venue address supplied by Admin.');
    blocked(409,fn()=>action($db,$admin,'repair_application_assignment',$repair));

    $db->execute_query("INSERT INTO users (fullname,username,email,password,role) VALUES (?,?,?,?,'owner')",
        ['Synthetic First Court Owner','pr_setup_'.bin2hex(random_bytes(5)),bin2hex(random_bytes(6)).'@example.test',password_hash('Synthetic-pass',PASSWORD_BCRYPT)]);
    $selfOwner = (int) $db->insert_id;
    $db->execute_query("INSERT INTO owner_applications (user_id,business_name,business_type,business_address,contact_number,application_status)
        VALUES (?,?,'individual','Submitted Address','5550100','approved')",[$selfOwner,'Self Setup '.bin2hex(random_bytes(6))]);
    $selfApplication = (int) $db->insert_id;
    foreach (['business','facility'] as $type) {
        $db->execute_query('INSERT INTO owner_application_documents (application_id,document_type,storage_key) VALUES (?,?,?)',
            [$selfApplication,$type,'owner-applications/'.bin2hex(random_bytes(32)).'.pdf']);
    }
    $_POST = ['barangay_id'=>(string)$barangay,'facility_type'=>'Private','address'=>'Actual Test Address',
        'court_name'=>'First Test Court','hourly_rate'=>'240.00','deposit_percent'=>'25','court_status'=>'Active'];
    $firstCourtInput = $_POST;
    unset($_POST['address']);
    blocked(400, fn()=>ownerCreateFirstCourt($db,$selfOwner));
    $_POST = $firstCourtInput;
    $db->query('SAVEPOINT first_court_attempt');
    $_POST['deposit_percent'] = '99.5';
    blocked(400, fn()=>ownerCreateFirstCourt($db,$selfOwner));
    $db->query('ROLLBACK TO SAVEPOINT first_court_attempt');
    verify(ownerFacilities($db,$selfOwner) === [] && ownerFirstFacilityApplication($db,$selfOwner) !== null,
        'Failed court validation can roll back facilities, assignments and audit provenance.');
    $_POST['deposit_percent'] = '25';
    $first = ownerCreateFirstCourt($db,$selfOwner);
    $firstFacility = ownerFacilities($db,$selfOwner)[0];
    $firstCourt = ownerCourts($db,$selfOwner,$first['facility'])[0];
    verify($firstFacility['listing_status'] === 'Pending Approval' && $firstFacility['address'] === 'Actual Test Address'
        && $firstCourt['court_name'] === 'First Test Court' && (int)$firstCourt['deposit_percent'] === 25
        && (int)$firstCourt['barangay_id'] === $barangay && $firstCourt['address'] === 'Actual Test Address',
        'Self-service creates an active assignment, unpublished facility and first court together.');
    blocked(409, fn()=>ownerCreateFirstCourt($db,$selfOwner));
    blocked(409, fn()=>action($db,$admin,'repair_application_assignment',array_replace($repair,['id'=>$selfApplication])));
    $_POST = ['court_status'=>'Inactive'];
    ownerSaveCourt($db,$selfOwner,'set_court_status',(int)$firstCourt['court_id']);
    $inactive = ownerCourts($db,$selfOwner,$first['facility'])[0];
    verify($inactive['court_status'] === 'Inactive' && $inactive['hourly_rate'] === '240.00'
        && (int)$inactive['deposit_percent'] === 25, 'Availability toggle preserves price and deposit.');

    $assignment = (int) adminRows($db, 'SELECT facility_owner_id FROM facility_owners WHERE facility_id = ? AND owner_id = ?', [$facility, $owner])[0]['facility_owner_id'];
    action($db, $admin, 'deactivate_assignment', ['id' => $assignment, 'facility_id' => $facility, 'reason' => 'Correct assignment']);
    action($db, $admin, 'assign_owner', ['id' => $facility, 'owner_id' => $owner, 'reason' => 'Restore assignment']);
    action($db, $admin, 'edit_profile', ['id' => $admin, 'fullname' => 'Synthetic Administrator', 'username' => 'pr_demo_admin', 'email' => 'pr_demo_admin@example.test']);
    action($db, $admin, 'change_password', ['id' => $player1, 'current_password' => 'PickleDemo-Admin-04!',
        'new_password' => 'Synthetic-Temp-Password', 'confirm_password' => 'Synthetic-Temp-Password']);
    verify(password_verify('Synthetic-Temp-Password', adminRows($db, 'SELECT password FROM users WHERE id = ?', [$admin])[0]['password']),
        'Only the signed-in Admin can change their password.');

    $rules = adminSettings($db);
    foreach (ADMIN_RULE_LIMITS as $key => [$min, $max]) {
        blocked(400, fn () => adminRuleValues(array_replace($rules, [$key => $min - 1])));
        blocked(400, fn () => adminRuleValues(array_replace($rules, [$key => $max + 1])));
    }
    blocked(400, fn () => adminRuleValues(array_replace($rules, ['deposit_min_percent' => '40', 'default_deposit_percent' => '30'])));
    action($db, $admin, 'save_platform_settings', array_replace($rules, ['dispute_window_hours' => '36']));
    verify(adminSettings($db)['dispute_window_hours'] === '36', 'A valid rule update persists.');
    verify((int) adminRows($db, 'SELECT dispute_window_snapshot FROM reservations WHERE reservation_id = ?', [$noShow])[0]['dispute_window_snapshot'] === 48,
        'Existing booking snapshots stay unchanged.');
    $_GET = ['actor' => (string) $admin, 'operation' => 'decide_dispute'];
    verify(adminAuditPage($db)['total'] === 1, 'Audit filters match actor and action.');

    [, $beforeLegacyRefund] = adminPaymentsOverview($db, $facility);
    $db->execute_query("INSERT INTO refunds (payment_id, refund_amount, refund_method, refund_reason, refund_status, processed_at)
        SELECT payment_id, amount, 'GCash', 'Synthetic historical refund', 'Completed', UTC_TIMESTAMP()
        FROM payments WHERE reservation_id=?", [$noShow]);
    [, $afterLegacyRefund] = adminPaymentsOverview($db, $facility);
    verify($afterLegacyRefund['total'] === $beforeLegacyRefund['total'] - 1,
        'A completed historical refund must disappear from the Admin due list, as it does for the Owner.');
    verify(adminDisputes($db, $id)['completed_refund_id'] !== null, 'Dispute context recognizes a completed historical refund.');
    echo "$checks MySQL Phase 3 assertions passed.\n";
} finally {
    $db->rollback();
}
