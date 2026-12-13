<?php

require_once __DIR__ . '/request_path.php';

const DASHBOARD_ROUTES = [
    'admin' => 'admin/dashboard.php',
    'player' => 'player/dashboard.php',
    'owner' => 'owner/dashboard.php',
];

const AUTH_PASSWORD_ALGORITHM = PASSWORD_BCRYPT;
const AUTH_BCRYPT_MAX_BYTES = 72;
const OWNER_APPLICATION_ROUTE = 'owner/application.php';

function hasOwnerOnboardingIntent(): bool
{
    return ($_SESSION['owner_onboarding_expires'] ?? 0) > time();
}

function ownerOnboardingRequested(mixed $value): bool
{
    return $value === '1' && hasOwnerOnboardingIntent();
}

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

function databaseSchemaError(Throwable $error): bool
{
    return $error instanceof mysqli_sql_exception && in_array($error->getCode(), [1054, 1146], true);
}

function dashboardLoadError(Throwable $error, string $area, string $view): string
{
    error_log(sprintf('PickleReserve %s page=%s error=%s code=%d', $area, $view, get_class($error), $error->getCode()));
    return databaseSchemaError($error)
        ? 'This page requires a database upgrade. Contact the site administrator.'
        : 'The page data could not be loaded. Try again.';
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
        if (databaseSchemaError($error)) {
            error_log(sprintf('PickleReserve action schema mismatch route=%s code=%d',
                basename($_SERVER['SCRIPT_FILENAME'] ?? ''), $error->getCode()));
            authResponse(503, false, 'This action requires a database upgrade. Contact the site administrator.');
        }
        error_log('PickleReserve authentication error (' . get_class($error) . ').');
        authResponse(500, false, 'Unable to complete the request. Please try again.');
    }
}
