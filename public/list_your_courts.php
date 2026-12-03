<?php

require_once __DIR__ . '/../app/shared/auth.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

startAuthSession();
header('Cache-Control: no-store');
$role = $_SESSION['role'] ?? null;
if (empty($_SESSION['user_id']) || !is_string($role) || !isset(DASHBOARD_ROUTES[$role])) {
    $_SESSION['owner_onboarding_expires'] = time() + 3600;
    $destination = 'login.php?onboarding=1';
} else {
    $destination = $role === 'admin' ? DASHBOARD_ROUTES[$role] : OWNER_APPLICATION_ROUTE;
}
header('Location: ' . $destination, true, 303);
