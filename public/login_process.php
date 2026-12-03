<?php

require_once __DIR__ . '/../app/shared/auth.php';
require_once __DIR__ . '/../app/shared/request_limits.php';

function loginDatabaseFailure(mysqli_sql_exception $error, string $stage): never
{
    $missingAccountStatus = $stage === 'account_lookup' && $error->getCode() === 1054
        && str_contains($error->getMessage(), "Unknown column 'account_status'");
    if ($missingAccountStatus) {
        error_log('PickleReserve login schema_upgrade_required missing=users.account_status migration=reconcile_20261204.sql');
        authResponse(503, false, 'Sign-in requires a database upgrade. Contact the site administrator.');
    }

    [$reason, $message] = match ($error->getCode()) {
        1054, 1146 => ['schema_mismatch', 'Sign-in is unavailable because the database setup is incomplete. Contact the site administrator.'],
        1044, 1045, 1049, 1142, 1143 => ['database_configuration', 'Sign-in is unavailable because the server cannot access its account database. Contact the site administrator.'],
        2002, 2003, 2006, 2013 => ['database_unavailable', 'The sign-in database is temporarily unavailable. Try again in a moment.'],
        default => ['database_error', 'The server could not complete sign-in. Try again later.'],
    };
    error_log(sprintf('PickleReserve login %s stage=%s mysql_code=%d sqlstate=%s',
        $reason, $stage, $error->getCode(), $error->getSqlState()));
    authResponse(503, false, $message);
}

runAuthPost(static function (): void {
    // Keep sign-in fields distinct from the database connection variables.
    $loginUsername = trim(postString('username'));
    $loginPassword = postString('password');

    if (
        !preg_match('/\A.{1,100}\z/u', $loginUsername) || str_contains($loginUsername, "\0") ||
        $loginPassword === '' || strlen($loginPassword) > 4096 || str_contains($loginPassword, "\0")
    ) {
        authResponse(400, false, 'Enter a valid username and password.');
    }

    $stage = 'connect';
    try {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        require __DIR__ . '/../config/database.php';
        $conn->set_charset('utf8mb4');
        $stage = 'rate_limit';
        if (!takeRequestAllowance($conn, 'login', $_SERVER['REMOTE_ADDR'] ?? 'unknown', 300, 30)) {
            header('Retry-After: 300');
            authResponse(429, false, 'Too many sign-in attempts. Try again in five minutes.');
        }
        $stage = 'account_lookup';
        $stmt = $conn->prepare('SELECT id, fullname, password, role, account_status FROM users WHERE username = ? LIMIT 1');
        $stmt->bind_param('s', $loginUsername);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
    } catch (mysqli_sql_exception $error) {
        loginDatabaseFailure($error, $stage);
    }

    if (!$user) {
        authResponse(401, false, 'Invalid username or password');
    }

    $storedPassword = $user['password'];
    $isLegacy = password_get_info($storedPassword)['algoName'] === 'unknown';
    if (!$isLegacy) {
        $validPassword = password_verify($loginPassword, $storedPassword);
    } else {
        // Preserve the observed legacy format while rejecting hash-like values.
        $looksHashed = preg_match('/^(?:\$|\{)|^[a-f0-9]{32,128}$/i', $storedPassword);
        $validPassword = $looksHashed === 0 && hash_equals($storedPassword, $loginPassword);
    }

    if (!$validPassword) {
        authResponse(401, false, 'Invalid username or password');
    }
    if ($user['account_status'] !== 'Active') {
        authResponse(403, false, 'This account is suspended.');
    }

    $role = $user['role'];
    if (!isset(DASHBOARD_ROUTES[$role])) {
        authResponse(403, false, 'This account role is not supported.');
    }

    if ($isLegacy) {
        // Argon2id can hash longer legacy passwords without bcrypt's byte limit.
        $algorithm = strlen($loginPassword) > AUTH_BCRYPT_MAX_BYTES ? PASSWORD_ARGON2ID : AUTH_PASSWORD_ALGORITHM;
        $replacement = password_hash($loginPassword, $algorithm);
        try {
            $upgrade = $conn->prepare(
                "UPDATE users SET password = ? WHERE id = ? AND account_status = 'Active' AND role = ?
                 AND CAST(password AS BINARY) = CAST(? AS BINARY)"
            );
            $upgrade->bind_param('siss', $replacement, $user['id'], $role, $storedPassword);
            $upgrade->execute();
        } catch (mysqli_sql_exception $error) {
            loginDatabaseFailure($error, 'password_upgrade');
        }

        if ($upgrade->affected_rows !== 1) {
            authResponse(409, false, 'Account credentials changed. Please try signing in again.');
        }
    }

    startAuthSession();
    $destination = $role !== 'admin' && ownerOnboardingRequested($_POST['owner_onboarding'] ?? null)
        ? OWNER_APPLICATION_ROUTE
        : DASHBOARD_ROUTES[$role];
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Unable to regenerate the session ID.');
    }

    $_SESSION = [
        'user_id' => $user['id'],
        'fullname' => $user['fullname'],
        'role' => $role,
    ];

    authResponse(200, true, 'Login Successful', [
        'role' => $role,
        'redirect' => $destination,
    ]);
});
