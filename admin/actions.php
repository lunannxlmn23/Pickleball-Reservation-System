<?php
require_once __DIR__ . '/admin_data.php';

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
            $id = adminId($_POST['id'] ?? null);
            $message = match (postString('action')) {
                'edit_profile' => adminEditProfile($db, $id),
                'approve_application' => adminReviewApplication($db, $adminId, $id, true),
                'reject_application' => adminReviewApplication($db, $adminId, $id, false),
                'approve_listing' => adminReviewListing($db, $id, true),
                'reject_listing' => adminReviewListing($db, $id, false),
                'reject_permission' => adminRejectPermission($db, $adminId, $id),
                'assign_owner' => adminAssignOwner($db, $id, adminId($_POST['owner_id'] ?? null)),
                'deactivate_assignment' => adminDeactivateAssignment($db, adminId($_POST['facility_id'] ?? null), $id),
                default => throw new AdminError('This Admin action is unavailable.', 400),
            };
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
