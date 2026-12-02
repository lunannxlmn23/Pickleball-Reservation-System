<?php

const DASHBOARD_ROUTES = [
    'admin' => 'admin/dashboard.php',
    'player' => 'player/dashboard.php',
    'owner' => 'owner/dashboard.php',
];

const AUTH_PASSWORD_ALGORITHM = PASSWORD_BCRYPT;
const AUTH_BCRYPT_MAX_BYTES = 72;

function startAuthSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = strtolower($_SERVER['HTTPS'] ?? '');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'secure' => $https !== '' && $https !== 'off' && $https !== '0',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (!session_start()) {
        throw new RuntimeException('Unable to start the session.');
    }
}

// Onboarding lives under /owner/ but has its own access rules.
const OWNER_ROUTE_EXCEPTIONS = [
    'application.php' => ['player', 'owner'],
    'application_action.php' => ['player'],
];

function routeRoles(string $group, string $file): array
{
    return $group === 'owner' && isset(OWNER_ROUTE_EXCEPTIONS[$file])
        ? OWNER_ROUTE_EXCEPTIONS[$file]
        : [$group];
}

function requireRouteRole(string $group, string $entryPoint, bool $json = false): void
{
    startAuthSession();
    if (empty($_SESSION['user_id'])
        || !in_array($_SESSION['role'] ?? null, routeRoles($group, basename($entryPoint)), true)) {
        header('Cache-Control: no-store');
        if ($json) {
            header('Content-Type: application/json; charset=UTF-8');
            authResponse(403, false, 'You do not have access to this page.');
        }
        http_response_code(403);
        echo 'You do not have access to this page.';
        exit;
    }
}

function denyDirectAccess(string $file): void
{
    if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath($file)) {
        http_response_code(404);
        exit;
    }
}

function postString(string $field): string
{
    $value = $_POST[$field] ?? '';
    return is_string($value) ? $value : '';
}
/*function authResponse(int $status, bool $success, string $message, array $extra = []): never
{
    http_response_code($status);
    echo json_encode(['success' => $success, 'message' => $message] + $extra);
    exit;
}*/

function authResponse(int $status, bool $success, string $message, array $extra = []): never
{
    http_response_code($status);

    error_log(
        'AUTH RESPONSE: requested=' . $status .
        ', actual=' . http_response_code()
    );

    echo json_encode(['success' => $success, 'message' => $message] + $extra);
    exit;
}

function runAuthPost(callable $handler): void
{
    ini_set('display_errors', '0');
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        authResponse(405, false, 'Method not allowed.');
    }

    try {
        $handler();
    } catch (Throwable $error) {
        error_log('PickleReserve authentication error (' . get_class($error) . ').');
        authResponse(500, false, 'Unable to complete the request. Please try again.');
    }
}
