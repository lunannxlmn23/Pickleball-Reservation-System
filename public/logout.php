<?php

require_once __DIR__ . '/../app/shared/auth.php';

runAuthPost(static function (): void {
    startAuthSession();

    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], postString('csrf_token'))) {
        authResponse(403, false, 'Invalid logout request.');
    }

    $params = session_get_cookie_params();
    if (!session_destroy()) {
        throw new RuntimeException('Unable to destroy the session.');
    }
    $_SESSION = [];
    if (!setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'],
    ])) {
        throw new RuntimeException('Unable to clear the session cookie.');
    }

    header_remove('Content-Type');
    header('Location: landing_page.php', true, 303);
    exit;
});
