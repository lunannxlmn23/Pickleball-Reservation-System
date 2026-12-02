<?php

require_once __DIR__ . '/auth.php';

runAuthPost(static function (): void {
    // Keep application fields distinct from config.php's DB $username/$password.
    $loginUsername = trim(postString('username'));
    $loginPassword = postString('password');

    if (
        !preg_match('/\A.{1,100}\z/u', $loginUsername) || str_contains($loginUsername, "\0") ||
        $loginPassword === '' || strlen($loginPassword) > 4096 || str_contains($loginPassword, "\0")
    ) {
        authResponse(400, false, 'Enter a valid username and password.');
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require __DIR__ . '/config.php';
    $conn->set_charset('utf8mb4');





    $stmt = $conn->prepare('SELECT id, username, fullname, password, role, account_status
                            FROM users
                            WHERE username = ?
                            LIMIT 1');
    $stmt->bind_param('s', $loginUsername);

    //SELECT id, fullname, password, role FROM users WHERE username = ? LIMIT 1

    // $stmt->execute();
    // $user = $stmt->get_result()->fetch_assoc();

    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();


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
        $upgrade = $conn->prepare(
            'UPDATE users SET password = ? WHERE id = ? AND CAST(password AS BINARY) = CAST(? AS BINARY)'
        );
        $upgrade->bind_param('sis', $replacement, $user['id'], $storedPassword);
        $upgrade->execute();

        if ($upgrade->affected_rows !== 1) {
            authResponse(409, false, 'Account credentials changed. Please try signing in again.');
        }
    }

    startAuthSession();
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
        'redirect' => DASHBOARD_ROUTES[$role],
    ]);
});
