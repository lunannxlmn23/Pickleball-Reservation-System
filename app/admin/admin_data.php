<?php
require_once __DIR__ . '/../shared/auth.php';
require_once __DIR__ . '/../shared/notifications.php';
denyDirectAccess(__FILE__);

final class AdminError extends RuntimeException {}

function adminDb(): mysqli
{
    ini_set('display_errors', '0');
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require __DIR__ . '/../../config/database.php';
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
    $user = adminRows($db, "SELECT id, fullname, role, username, email FROM users WHERE id = ? AND account_status = 'Active'" . ($lock ? ' FOR UPDATE' : ''), [$id])[0] ?? null;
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
    $values = adminRuleValues($_POST);
    foreach ($values as $key => $value) {
        $db->execute_query('UPDATE platform_settings SET setting_value = ?, updated_by = ? WHERE setting_key = ?',
            [(string) $value, $adminId, $key]);
    }
    return 'Platform settings saved.';
}

const ADMIN_RULE_LIMITS = [
    'slot_hold_minutes' => [1, 60], 'deposit_min_percent' => [20, 100], 'deposit_max_percent' => [20, 100],
    'default_deposit_percent' => [20, 100], 'cancellation_window_hours' => [0, 720],
    'default_no_show_grace_minutes' => [0, 1440], 'dispute_window_hours' => [1, 720], 'overdue_refund_days' => [1, 365],
];

function adminRuleValues(array $input): array
{
    $values = [];
    foreach (ADMIN_RULE_LIMITS as $key => [$min, $max]) {
        $value = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($value === false) {
            throw new AdminError('Check the value for ' . str_replace('_', ' ', $key) . '.', 400);
        }
        $values[$key] = $value;
    }
    if ($values['default_deposit_percent'] < $values['deposit_min_percent']
        || $values['default_deposit_percent'] > $values['deposit_max_percent']) {
        throw new AdminError('Keep the default deposit within the minimum and maximum.', 400);
    }
    return $values;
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
    $from = "FROM users WHERE (fullname LIKE ? ESCAPE '!' OR username LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";
    $args = [$pattern, $pattern, $pattern];
    foreach (['role' => ['admin', 'owner', 'player'], 'account_status' => ['Active', 'Suspended']] as $column => $allowed) {
        $value = adminFilter($column);
        if (in_array($value, $allowed, true)) {
            $from .= " AND $column = ?";
            $args[] = $value;
        }
    }
    return adminPage($db, $from, 'id, fullname, username, email, role, account_status', 'id DESC', $args, 'page');
}

function adminChangeUserStatus(mysqli $db, int $admin, int $user, bool $suspend): string
{
    if ($admin === $user) {
        throw new AdminError('You cannot change your own account status.', 409);
    }
    $status = $suspend ? 'Suspended' : 'Active';
    $db->execute_query('UPDATE users SET account_status = ? WHERE id = ? AND account_status <> ?', [$status, $user, $status]);
    if ($db->affected_rows !== 1) {
        throw new AdminError('Account not found or already in that state.', 409);
    }
    return 'Account status updated.';
}

function adminChangePassword(mysqli $db, int $id): string
{
    $current = postString('current_password');
    $new = postString('new_password');
    $row = adminRows($db, 'SELECT password FROM users WHERE id = ? FOR UPDATE', [$id])[0];
    if (!password_verify($current, $row['password']) || strlen($new) < 8 || strlen($new) > AUTH_BCRYPT_MAX_BYTES
        || str_contains($new, "\0") || $new !== postString('confirm_password')) {
        throw new AdminError('Check your current password and enter matching new passwords of 8 to 72 bytes.', 400);
    }
    $db->execute_query('UPDATE users SET password = ? WHERE id = ?', [password_hash($new, PASSWORD_BCRYPT), $id]);
    return 'Your password was changed.';
}

function adminCompleteApplication(): string
{
    return "CHAR_LENGTH(TRIM(a.business_name)) > 0 AND a.business_type IS NOT NULL
        AND CHAR_LENGTH(TRIM(a.business_address)) > 0 AND CHAR_LENGTH(TRIM(a.contact_number)) > 0
        AND (SELECT COUNT(DISTINCT d.document_type) FROM owner_application_documents d
            WHERE d.application_id = a.application_id AND CHAR_LENGTH(TRIM(d.storage_key)) > 0
              AND d.document_type IN ('business','facility')) = 2";
}

function adminApplications(mysqli $db, ?int $id = null, int $size = 20): array
{
    $from = 'FROM owner_applications a JOIN users u ON u.id = a.user_id LEFT JOIN users reviewer ON reviewer.id = a.reviewed_by WHERE '
        . adminCompleteApplication();
    $args = [];
    if ($id !== null) {
        $from .= ' AND a.application_id = ?';
        $args[] = $id;
    } else {
        $search = adminFilter('search');
        if ($search !== '') {
            $from .= ' AND (LOCATE(?, u.fullname) OR LOCATE(?, u.username) OR LOCATE(?, a.business_name))';
            $args = [$search, $search, $search];
        }
        $status = adminFilter('status');
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $from .= ' AND a.application_status = ?';
            $args[] = $status;
        }
        adminDateFilter($from, $args, 'a.application_date');
    }
    return adminPage($db, $from,
        'a.application_id, a.application_status, a.application_date, a.reviewed_at, a.rejection_reason,
         a.business_name, a.business_type, a.business_address, a.contact_number,
         (SELECT GROUP_CONCAT(d.document_id ORDER BY d.document_type SEPARATOR \',\')
            FROM owner_application_documents d WHERE d.application_id = a.application_id) AS document_ids,
         u.fullname, u.username, u.email, reviewer.fullname AS reviewer,
         (u.role = \'owner\' AND u.account_status = \'Active\' AND NOT EXISTS
            (SELECT 1 FROM facility_owners fo WHERE fo.owner_id = u.id)) AS can_provision',
        'a.application_date DESC, a.application_id DESC', $args, 'applications', $size);
}

function adminFilter(string $key): string
{
    return is_string($_GET[$key] ?? null) ? mb_substr(trim($_GET[$key]), 0, 200) : '';
}

function adminDateFilter(string &$sql, array &$args, string $column): void
{
    foreach (['from' => '>=', 'to' => '<'] as $key => $operator) {
        $value = adminFilter($key);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Manila'));
        if ($value === '') {
            continue;
        }
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new AdminError('Use a valid date filter.', 400);
        }
        $sql .= " AND $column $operator ?";
        $args[] = ($key === 'to' ? $date->modify('+1 day') : $date)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}

function adminFacilities(mysqli $db): array
{
    $condition = adminPermissionEligibilitySql();
    return adminPage($db, 'FROM facilities f JOIN barangays b ON b.barangay_id = f.barangay_id',
        "f.facility_id, f.facility_name, f.facility_type, f.listing_status, f.address, b.barangay_name,
         (SELECT COUNT(*) FROM courts c WHERE c.facility_id = f.facility_id) AS court_count,
         (SELECT GROUP_CONCAT(u.fullname ORDER BY u.fullname SEPARATOR ', ') FROM facility_owners a JOIN users u ON u.id = a.owner_id
          WHERE a.facility_id = f.facility_id AND a.assignment_status = 'Active') AS owners,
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
    $row = adminRows($db, 'SELECT f.facility_id, f.facility_name, f.facility_type, f.listing_status, f.address, b.barangay_name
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

function adminProvisionApplicationFacility(mysqli $db, int $adminId, int $applicationId, array $application): int
{
    $userId = (int) $application['user_id'];
    $barangay = adminId($_POST['barangay_id'] ?? null);
    $type = postString('facility_type');
    if (!in_array($type, ['Public', 'Private'], true)
        || !adminRows($db, 'SELECT barangay_id FROM barangays WHERE barangay_id = ? FOR UPDATE', [$barangay])) {
        throw new AdminError('Confirm the verified facility barangay and classification.', 400);
    }
    if (adminRows($db, 'SELECT facility_owner_id FROM facility_owners WHERE owner_id = ? FOR UPDATE', [$userId])
        || adminRows($db, "SELECT log_id FROM audit_logs WHERE target_type = 'owner_application'
            AND target_id = ? AND action_name = 'provision_application_facility'", [$applicationId])
        || adminRows($db, 'SELECT facility_id FROM facilities WHERE barangay_id = ?
            AND facility_name = ? AND address = ? LIMIT 1 FOR UPDATE', [$barangay, $application['business_name'], $application['business_address']])) {
        throw new AdminError('An existing listing or assignment needs review. Use the audited Listings correction after verifying the facility.', 409);
    }
    $contact = $application['contact_number'];
    $db->execute_query("INSERT INTO facilities (barangay_id, facility_name, facility_type, address, contact_number, listing_status)
        VALUES (?, ?, ?, ?, ?, 'Pending Approval')",
        [$barangay, $application['business_name'], $type, $application['business_address'], strlen($contact ?? '') <= 20 ? $contact : null]);
    $facility = (int) $db->insert_id;
    $db->execute_query("INSERT INTO facility_owners (facility_id, owner_id, assignment_status) VALUES (?, ?, 'Active')", [$facility, $userId]);
    adminAudit($db, $adminId, 'provision_application_facility', 'owner_application', $applicationId,
        ['reason' => 'Provisioned from verified application documents', 'facility_id' => $facility, 'owner_id' => $userId]);
    return $facility;
}

function adminReviewApplication(mysqli $db, int $adminId, int $id, bool $approve, bool $repair = false): string
{
    $candidate = adminRows($db, 'SELECT user_id FROM owner_applications WHERE application_id = ?', [$id])[0] ?? null;
    if (!$candidate) {
        throw new AdminError('Application not found.', 404);
    }
    // Submission also locks the applicant before the application.
    $account = adminRows($db, 'SELECT role, account_status FROM users WHERE id = ? FOR UPDATE', [$candidate['user_id']])[0] ?? null;
    $application = adminRows($db, 'SELECT a.user_id, a.application_status, a.business_name, a.business_address, a.contact_number
        FROM owner_applications a WHERE a.application_id = ?
        AND ' . adminCompleteApplication() . ' FOR UPDATE OF a', [$id])[0] ?? null;
    if (!$application) {
        throw new AdminError('Application not found.', 404);
    }
    if ($repair) {
        if ($application['application_status'] !== 'approved' || ($account['role'] ?? null) !== 'owner'
            || $account['account_status'] !== 'Active') {
            throw new AdminError('Repair requires an active Owner and an approved, documented application.', 409);
        }
        adminProvisionApplicationFacility($db, $adminId, $id, $application);
        notifyUser($db, (int) $application['user_id'], 'Your assigned facility is ready to configure from the Owner dashboard.');
        return 'Facility provisioned and assigned.';
    }
    if ($application['application_status'] !== 'pending') {
        throw new AdminError('This application has already been decided.', 409);
    }
    $userId = (int) $application['user_id'];
    if ($approve) {
        if ($userId === $adminId || ($account['role'] ?? null) !== 'player' || $account['account_status'] !== 'Active') {
            throw new AdminError('Only an eligible Player can be promoted through an application.', 409);
        }
        adminProvisionApplicationFacility($db, $adminId, $id, $application);
        $db->execute_query("UPDATE users SET role = 'owner' WHERE id = ?", [$userId]);
    }
    $reason = $approve ? null : adminText('reason', 500);
    $db->execute_query('UPDATE owner_applications SET application_status = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP,
        rejection_reason = ? WHERE application_id = ?', [$approve ? 'approved' : 'rejected', $adminId, $reason, $id]);
    notifyUser($db, $userId, $approve ? 'Your Owner application was approved. Sign in again to access the Owner area.'
        : 'Your Owner application was rejected. Reason: ' . $reason);
    return $approve ? 'Application approved. The Owner can now configure the assigned facility.' : 'Application rejected.';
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
