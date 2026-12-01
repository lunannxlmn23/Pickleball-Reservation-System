<?php
require_once __DIR__ . '/../auth.php';

final class AdminError extends RuntimeException {}

function adminDb(): mysqli
{
    ini_set('display_errors', '0');
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require __DIR__ . '/../config.php';
    $conn->set_charset('utf8mb4');
    $conn->query("SET SESSION time_zone = '+00:00'");
    return $conn;
}

function adminId(mixed $value): int
{
    $id = is_scalar($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]) : false;
    if ($id === false) {
        throw new AdminError('Enter a valid ID.', 400);
    }
    return $id;
}

function adminRows(mysqli $db, string $sql, array $values = []): array
{
    return $db->execute_query($sql, $values)->fetch_all(MYSQLI_ASSOC);
}

function adminSessionId(): int
{
    startAuthSession();
    if (empty($_SESSION['user_id'])) {
        throw new AdminError('Sign in to access the Admin dashboard.', 401);
    }
    if (($_SESSION['role'] ?? null) !== 'admin') {
        throw new AdminError('Admin access is required.', 403);
    }
    return adminId($_SESSION['user_id']);
}

function adminAccount(mysqli $db, int $id, bool $lock = false): array
{
    $user = adminRows($db, 'SELECT id, fullname, role FROM users WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id])[0] ?? null;
    if (($user['role'] ?? null) !== 'admin') {
        throw new AdminError('Admin access is required.', 403);
    }
    return $user;
}

function adminToday(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
}

function adminPage(mysqli $db, string $from, string $select, string $order, array $values, string $key, int $size = 20, array $selectValues = []): array
{
    $total = (int) adminRows($db, "SELECT COUNT(*) AS total $from", $values)[0]['total'];
    $pages = max(1, (int) ceil($total / $size));
    $requested = filter_var($_GET[$key] ?? 1, FILTER_VALIDATE_INT);
    $page = min($pages, max(1, $requested ?: 1));
    $offset = ($page - 1) * $size;
    $rows = adminRows($db, "SELECT $select $from ORDER BY $order LIMIT ? OFFSET ?", [...$selectValues, ...$values, $size, $offset]);
    return compact('rows', 'total', 'pages', 'page', 'offset', 'key');
}

function adminReservations(mysqli $db, int $size): array
{
    return adminPage(
        $db,
        'FROM reservations r JOIN users u ON u.id = r.player_id JOIN court_schedules s ON s.schedule_id = r.schedule_id
         JOIN courts c ON c.court_id = s.court_id JOIN facilities f ON f.facility_id = c.facility_id',
        'r.booking_reference, r.reservation_status, u.fullname, f.facility_name, c.court_name, s.start_time, s.end_time',
        'r.created_at DESC, r.reservation_id DESC', [], 'page', $size
    );
}

function adminMetrics(mysqli $db): array
{
    return adminRows($db, "SELECT
        (SELECT COUNT(*) FROM reservations) AS reservations,
        (SELECT COUNT(*) FROM reservations WHERE active_schedule_id IS NOT NULL) AS active_reservations,
        (SELECT COUNT(*) FROM users) AS users,
        (SELECT COUNT(*) FROM courts WHERE court_status = 'Active') AS active_courts,
        (SELECT COUNT(*) FROM courts) AS courts")[0];
}

function adminSettings(mysqli $db): array
{
    return array_column(adminRows($db, 'SELECT setting_key, setting_value FROM platform_settings'), 'setting_value', 'setting_key');
}

function adminSaveSettings(mysqli $db, int $adminId): string
{
    $values = [
        'slot_hold_minutes' => filter_var(postString('slot_hold_minutes'), FILTER_VALIDATE_INT),
        'deposit_min_percent' => filter_var(postString('deposit_min_percent'), FILTER_VALIDATE_INT),
        'deposit_max_percent' => filter_var(postString('deposit_max_percent'), FILTER_VALIDATE_INT),
        'default_deposit_percent' => filter_var(postString('default_deposit_percent'), FILTER_VALIDATE_INT),
        'cancellation_window_hours' => filter_var(postString('cancellation_window_hours'), FILTER_VALIDATE_INT),
    ];
    if ($values['slot_hold_minutes'] === false || $values['slot_hold_minutes'] < 1 || $values['slot_hold_minutes'] > 60
        || $values['deposit_min_percent'] === false || $values['deposit_min_percent'] < 20 || $values['deposit_min_percent'] > 100
        || $values['deposit_max_percent'] === false || $values['deposit_max_percent'] < 20 || $values['deposit_max_percent'] > 100
        || $values['deposit_min_percent'] > $values['deposit_max_percent']
        || $values['default_deposit_percent'] === false
        || $values['default_deposit_percent'] < $values['deposit_min_percent']
        || $values['default_deposit_percent'] > $values['deposit_max_percent']
        || $values['cancellation_window_hours'] === false
        || $values['cancellation_window_hours'] < 0 || $values['cancellation_window_hours'] > 720) {
        throw new AdminError('Check the deposit range, default deposit, hold time, and cancellation window.', 400);
    }
    foreach ($values as $key => $value) {
        $db->execute_query('UPDATE platform_settings SET setting_value = ?, updated_by = ? WHERE setting_key = ?',
            [(string) $value, $adminId, $key]);
    }
    return 'Platform settings saved.';
}

function adminAudit(mysqli $db, int $adminId, string $action, string $targetType, ?int $targetId, array $details = []): void
{
    $json = $details ? json_encode($details, JSON_THROW_ON_ERROR) : null;
    $db->execute_query('INSERT INTO audit_logs (actor_id, action_name, target_type, target_id, details)
        VALUES (?, ?, ?, ?, ?)', [$adminId, $action, $targetType, $targetId, $json]);
}

function adminUsers(mysqli $db, string $search): array
{
    $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    $from = "FROM users WHERE fullname LIKE ? ESCAPE '!' OR username LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!'";
    return adminPage($db, $from, 'id, fullname, username, email, role', 'id DESC', [$pattern, $pattern, $pattern], 'page');
}

function adminApplications(mysqli $db): array
{
    return adminPage($db, 'FROM owner_applications a JOIN users u ON u.id = a.user_id LEFT JOIN users reviewer ON reviewer.id = a.reviewed_by',
        'a.application_id, a.application_status, a.application_date, a.reviewed_at, a.rejection_reason,
         a.business_name, a.business_type, a.business_address, a.contact_number,
         (SELECT GROUP_CONCAT(d.document_id ORDER BY d.document_type SEPARATOR ',')
            FROM owner_application_documents d WHERE d.application_id = a.application_id) AS document_ids,
         u.fullname, u.username, reviewer.fullname AS reviewer', "a.application_status <> 'pending', a.application_id DESC", [], 'applications');
}

function adminCourts(mysqli $db): array
{
    return adminPage($db, 'FROM courts c JOIN facilities f ON f.facility_id = c.facility_id',
        'c.court_name, c.court_status, c.hourly_rate, f.facility_name', 'c.court_id DESC', [], 'courts');
}

function adminSchedules(mysqli $db): array
{
    return adminPage($db, 'FROM court_schedules s JOIN courts c ON c.court_id = s.court_id JOIN facilities f ON f.facility_id = c.facility_id',
        'f.facility_name, c.court_name, s.start_time, s.end_time, s.schedule_status', 's.start_time DESC, s.schedule_id DESC', [], 'page');
}

function adminFacilities(mysqli $db): array
{
    $condition = adminPermissionEligibilitySql();
    return adminPage($db, 'FROM facilities f JOIN barangays b ON b.barangay_id = f.barangay_id',
        "f.facility_id, f.facility_name, f.facility_type, f.listing_status, b.barangay_name,
         (f.listing_status = 'Active' AND NOT EXISTS (SELECT 1 FROM court_permissions p WHERE $condition)) AS needs_review",
        'f.facility_id DESC', [], 'facilities', 20, [adminToday()]);
}

function adminPermissionEligibilitySql(): string
{
    return "p.facility_id = f.facility_id
        AND p.permission_type = CASE f.facility_type
            WHEN 'Public' THEN 'Government Authorization' WHEN 'Private' THEN 'Private Owner Consent' END
        AND p.permission_status = 'Approved'
        AND CHAR_LENGTH(TRIM(p.document_path)) > 0
        AND p.verified_by IS NOT NULL AND p.verified_at IS NOT NULL
        AND p.valid_until >= ?";
}

function adminListingReady(mysqli $db, int $id): bool
{
    $condition = adminPermissionEligibilitySql();
    return (bool) adminRows($db, "SELECT EXISTS (
        SELECT 1 FROM facilities f JOIN court_permissions p ON $condition WHERE f.facility_id = ?
    ) AS ready", [adminToday(), $id])[0]['ready'];
}

function adminPermissions(mysqli $db, int $facilityId): array
{
    return adminPage($db, 'FROM court_permissions WHERE facility_id = ?',
        "permission_id, permission_type, permission_status, valid_until, verified_by, verified_at,
         COALESCE(CHAR_LENGTH(TRIM(document_path)) > 0, 0) AS has_evidence",
        'permission_id DESC', [$facilityId], 'permissions');
}

function adminAssignments(mysqli $db, int $facilityId): array
{
    return adminPage($db, 'FROM facility_owners a JOIN users u ON u.id = a.owner_id WHERE a.facility_id = ?',
        'a.facility_owner_id, a.assignment_status, u.id AS owner_id, u.fullname, u.username',
        'a.facility_owner_id DESC', [$facilityId], 'assignments');
}

function adminFacility(mysqli $db, int $id, bool $lock = false): array
{
    $row = adminRows($db, 'SELECT f.facility_id, f.facility_name, f.facility_type, f.listing_status, b.barangay_name
        FROM facilities f JOIN barangays b ON b.barangay_id = f.barangay_id WHERE f.facility_id = ?' . ($lock ? ' FOR UPDATE OF f' : ''), [$id])[0] ?? null;
    if (!$row) {
        throw new AdminError('Facility not found.', 404);
    }
    return $row;
}

function adminText(string $field, int $limit): string
{
    $value = trim(postString($field));
    if ($value === '' || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $limit
        || preg_match('/[\x00-\x1F\x7F]/', $value)) {
        throw new AdminError('Check the required fields and their length limits.', 400);
    }
    return $value;
}

function adminEditProfile(mysqli $db, int $id): string
{
    if (array_key_exists('role', $_POST) || array_key_exists('password', $_POST)) {
        throw new AdminError('Only name, username, and email can be edited.', 400);
    }
    $name = adminText('fullname', 200);
    $username = adminText('username', 50);
    $email = adminText('email', 200);
    if (!preg_match('/\A[A-Za-z0-9_]{3,50}\z/', $username) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new AdminError('Use a valid email and a username of 3–50 letters, numbers, or underscores.', 400);
    }
    if (!adminRows($db, 'SELECT id FROM users WHERE id = ? FOR UPDATE', [$id])) {
        throw new AdminError('User not found.', 404);
    }
    $db->execute_query('UPDATE users SET fullname = ?, username = ?, email = ? WHERE id = ?', [$name, $username, $email, $id]);
    return 'Profile saved.';
}

function adminReviewApplication(mysqli $db, int $adminId, int $id, bool $approve): string
{
    $application = adminRows($db, 'SELECT user_id, application_status, business_name, business_type,
        business_address, contact_number FROM owner_applications WHERE application_id = ? FOR UPDATE', [$id])[0] ?? null;
    if (!$application) {
        throw new AdminError('Application not found.', 404);
    }
    if ($application['application_status'] !== 'pending') {
        throw new AdminError('This application has already been decided.', 409);
    }
    $userId = (int) $application['user_id'];
    if ($approve) {
        $documentTypes = array_column(adminRows($db, 'SELECT DISTINCT document_type
            FROM owner_application_documents WHERE application_id = ? FOR UPDATE', [$id]), 'document_type');
        if (!$application['business_name'] || !$application['business_type'] || !$application['business_address']
            || !$application['contact_number'] || !in_array('business', $documentTypes, true)
            || !in_array('facility', $documentTypes, true)) {
            throw new AdminError('Complete business details and both protected documents are required before approval.', 409);
        }
        $role = adminRows($db, 'SELECT role FROM users WHERE id = ? FOR UPDATE', [$userId])[0]['role'] ?? null;
        if ($userId === $adminId || $role !== 'player') {
            throw new AdminError('Only an eligible Player can be promoted through an application.', 409);
        }
        $db->execute_query("UPDATE users SET role = 'owner' WHERE id = ?", [$userId]);
    }
    $reason = $approve ? null : adminText('reason', 500);
    $db->execute_query('UPDATE owner_applications SET application_status = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP,
        rejection_reason = ? WHERE application_id = ?', [$approve ? 'approved' : 'rejected', $adminId, $reason, $id]);
    return $approve ? 'Application approved. The account is now an Owner.' : 'Application rejected.';
}

function adminReviewListing(mysqli $db, int $id, bool $approve): string
{
    $facility = adminFacility($db, $id, true);
    if ($facility['listing_status'] !== 'Pending Approval') {
        throw new AdminError('Only pending listings can be decided.', 409);
    }
    if ($approve) {
        $condition = adminPermissionEligibilitySql();
        $permissions = adminRows($db, "SELECT p.permission_id FROM facilities f
            JOIN court_permissions p ON $condition WHERE f.facility_id = ? FOR UPDATE OF p", [adminToday(), $id]);
        if (!$permissions) {
            throw new AdminError('A matching, verified authorization with evidence and a current validity date is required.', 409);
        }
    }
    $db->execute_query('UPDATE facilities SET listing_status = ? WHERE facility_id = ?', [$approve ? 'Active' : 'Rejected', $id]);
    return $approve ? 'Facility listing approved.' : 'Facility listing rejected.';
}

function adminRejectPermission(mysqli $db, int $adminId, int $id): string
{
    $permission = adminRows($db, 'SELECT facility_id FROM court_permissions WHERE permission_id = ?', [$id])[0] ?? null;
    if (!$permission) {
        throw new AdminError('Authorization record not found.', 404);
    }
    adminFacility($db, (int) $permission['facility_id'], true);
    $current = adminRows($db, 'SELECT permission_status FROM court_permissions WHERE permission_id = ? AND facility_id = ? FOR UPDATE',
        [$id, $permission['facility_id']])[0] ?? null;
    if (($current['permission_status'] ?? null) !== 'Pending') {
        throw new AdminError('Only pending authorization records can be rejected.', 409);
    }
    $db->execute_query("UPDATE court_permissions SET permission_status = 'Rejected', verified_by = ?, verified_at = UTC_TIMESTAMP()
        WHERE permission_id = ?", [$adminId, $id]);
    return 'Authorization rejected.';
}

function adminAssignOwner(mysqli $db, int $facilityId, int $ownerId): string
{
    adminFacility($db, $facilityId, true);
    $role = adminRows($db, 'SELECT role FROM users WHERE id = ? FOR UPDATE', [$ownerId])[0]['role'] ?? null;
    if ($role !== 'owner') {
        throw new AdminError('Select an existing Owner account.', 409);
    }
    $assignment = adminRows($db, 'SELECT facility_owner_id, assignment_status FROM facility_owners
        WHERE facility_id = ? AND owner_id = ? FOR UPDATE', [$facilityId, $ownerId])[0] ?? null;
    if (($assignment['assignment_status'] ?? null) === 'Active') {
        throw new AdminError('This Owner is already assigned to the facility.', 409);
    }
    if ($assignment) {
        $db->execute_query("UPDATE facility_owners SET assignment_status = 'Active' WHERE facility_owner_id = ?", [$assignment['facility_owner_id']]);
    } else {
        $db->execute_query("INSERT INTO facility_owners (facility_id, owner_id, assignment_status) VALUES (?, ?, 'Active')", [$facilityId, $ownerId]);
    }
    return $assignment ? 'Owner assignment reactivated.' : 'Owner assigned.';
}

function adminDeactivateAssignment(mysqli $db, int $facilityId, int $id): string
{
    adminFacility($db, $facilityId, true);
    $existing = adminRows($db, 'SELECT assignment_status FROM facility_owners WHERE facility_owner_id = ? AND facility_id = ? FOR UPDATE', [$id, $facilityId])[0] ?? null;
    if (($existing['assignment_status'] ?? null) !== 'Active') {
        throw new AdminError('An active assignment for this facility was not found.', 409);
    }
    $db->execute_query("UPDATE facility_owners SET assignment_status = 'Inactive' WHERE facility_owner_id = ?", [$id]);
    return 'Owner assignment deactivated.';
}
