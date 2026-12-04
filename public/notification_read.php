<?php

require_once __DIR__ . '/../app/shared/auth.php';
require_once __DIR__ . '/../app/shared/notifications.php';

runAuthPost(static function (): void {
    startAuthSession();
    $user = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $role = $_SESSION['role'] ?? '';
    if ($user === false || !is_string($role) || !isset(DASHBOARD_ROUTES[$role])) {
        authResponse(403, false, 'Sign in to manage notifications.');
    }
    if (!is_string($_SESSION['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], postString('csrf_token'))) {
        authResponse(403, false, 'Your session expired. Reload and try again.');
    }
    $action = postString('action');
    $id = postString('notification_id');
    $single = $action === 'mark_one';
    if (!in_array($action, ['mark_one', 'mark_all'], true)
        || array_diff(array_keys($_POST), $single ? ['action', 'csrf_token', 'notification_id'] : ['action', 'csrf_token'])
        || ($single && (!preg_match('/\A[1-9][0-9]{0,19}\z/', $id)
            || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)))) {
        authResponse(400, false, 'Invalid notification request.');
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require __DIR__ . '/../config/database.php';
    $conn->begin_transaction();
    try {
        $account = $conn->execute_query("SELECT id FROM users WHERE id = ? AND role = ? AND account_status = 'Active' FOR UPDATE",
            [$user, $role])->fetch_assoc();
        if (!$account) {
            $conn->rollback();
            authResponse(403, false, 'This account cannot manage notifications.');
        }
        $count = markUserNotificationsRead($conn, $user, $single ? $id : null);
        if ($role === 'admin' && $count > 0) {
            $conn->execute_query("INSERT INTO audit_logs (actor_id, action_name, target_type, target_id, details, created_at)
                VALUES (?, ?, 'notification', ?, ?, UTC_TIMESTAMP())",
                [$user, $single ? 'notification_read' : 'notifications_read_all', $single ? $id : null,
                    json_encode(['reason' => 'Admin marked own notifications as read', 'count' => $count], JSON_THROW_ON_ERROR)]);
        }
        $conn->commit();
    } catch (Throwable $error) {
        $conn->rollback();
        throw $error;
    }
    if (in_array('application/json', array_map('trim', explode(',', $_SERVER['HTTP_ACCEPT'] ?? '')), true)) {
        authResponse(200, true, 'Notifications updated.');
    }
    header_remove('Content-Type');
    header('Location: ' . DASHBOARD_ROUTES[$role], true, 303);
});
