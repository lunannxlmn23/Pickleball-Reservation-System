<?php
require_once __DIR__ . '/admin_data.php';
requireRouteRole('admin', __FILE__, true);

runAuthPost(static function (): void {
    try {
        $adminId = adminSessionId();
        $db = adminDb();
        $db->begin_transaction();
        try {
            adminAccount($db, $adminId, true);
            if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], postString('csrf_token'))) {
                throw new AdminError('Invalid request token. Reload the dashboard and try again.', 403);
            }
            $action = postString('action');
            $fields = match ($action) {
                'edit_profile' => ['id', 'fullname', 'username', 'email'],
                'approve_application', 'approve_listing', 'reject_listing', 'reject_permission' => ['id'],
                'reject_application' => ['id', 'reason'],
                'assign_owner' => ['id', 'owner_id'],
                'deactivate_assignment' => ['id', 'facility_id'],
                'save_platform_settings' => ['slot_hold_minutes', 'deposit_min_percent', 'deposit_max_percent', 'default_deposit_percent', 'cancellation_window_hours'],
                default => throw new AdminError('This Admin action is unavailable.', 400),
            };
            if (array_diff(array_keys($_POST), ['action', 'csrf_token', ...$fields])) {
                throw new AdminError('Unexpected Admin request fields.', 400);
            }
            $id = $action === 'save_platform_settings' ? null : adminId($_POST['id'] ?? null);
            $message = match ($action) {
                'edit_profile' => adminEditProfile($db, $id),
                'approve_application' => adminReviewApplication($db, $adminId, $id, true),
                'reject_application' => adminReviewApplication($db, $adminId, $id, false),
                'approve_listing' => adminReviewListing($db, $id, true),
                'reject_listing' => adminReviewListing($db, $id, false),
                'reject_permission' => adminRejectPermission($db, $adminId, $id),
                'assign_owner' => adminAssignOwner($db, $id, adminId($_POST['owner_id'] ?? null)),
                'deactivate_assignment' => adminDeactivateAssignment($db, adminId($_POST['facility_id'] ?? null), $id),
                'save_platform_settings' => adminSaveSettings($db, $adminId),
            };
            $targetType = match ($action) {
                'approve_application', 'reject_application' => 'owner_application',
                'approve_listing', 'reject_listing' => 'facility_listing',
                'reject_permission' => 'court_permission',
                'assign_owner', 'deactivate_assignment' => 'facility_owner_assignment',
                'edit_profile' => 'user',
                default => 'platform_settings',
            };
            $auditDetails = $action === 'save_platform_settings' ? adminSettings($db) : [];
            adminAudit($db, $adminId, $action, $targetType, $id, $auditDetails);
            $db->commit();
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }
        authResponse(200, true, $message);
    } catch (AdminError $error) {
        authResponse($error->getCode(), false, $error->getMessage());
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() === 1062) {
            authResponse(409, false, 'That username, email, or Owner assignment is already in use.');
        }
        if (in_array($error->getCode(), [1205, 1213], true)) {
            authResponse(409, false, 'Another request changed or locked these records. Reload and try again.');
        }
        throw $error;
    }
});
