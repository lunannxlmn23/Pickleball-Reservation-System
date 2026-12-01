<?php

require_once __DIR__ . '/auth.php';

runAuthPost(static function (): void {
    $fullname = trim(postString('fullname'));
    // Do not reuse config.php's $username variable for the database account.
    $appUsername = trim(postString('username'));
    $email = trim(postString('email'));
    // Do not reuse config.php's $password variable for the account password.
    $plainPassword = postString('password');
    $confirmPassword = postString('confirm_password');

    if ($fullname === '' || $appUsername === '' || $email === '' || $plainPassword === '' || $confirmPassword === '') {
        authResponse(400, false, 'Please complete all fields.');
    }
    if (!preg_match('/\A.{1,200}\z/u', $fullname) || str_contains($fullname, "\0")) {
        authResponse(400, false, 'Please enter a valid full name of up to 200 characters.');
    }
    if (!preg_match('/\A[A-Za-z0-9_]{3,50}\z/', $appUsername)) {
        authResponse(400, false, 'Username must be 3–50 characters and contain only letters, numbers, or underscores.');
    }
    if (strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        authResponse(400, false, 'Please enter a valid email address.');
    }
    if (strlen($plainPassword) < 8 || strlen($plainPassword) > AUTH_BCRYPT_MAX_BYTES || str_contains($plainPassword, "\0")) {
        authResponse(400, false, 'Use a password between 8 and ' . AUTH_BCRYPT_MAX_BYTES . ' bytes with no null characters.');
    }
    if ($plainPassword !== $confirmPassword) {
        authResponse(400, false, 'Passwords do not match.');
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require __DIR__ . '/config.php';
    $conn->set_charset('utf8mb4');

    $check = $conn->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
    $check->bind_param('ss', $appUsername, $email);
    $check->execute();
    $result = $check->get_result();

    if ($result->num_rows > 0) {
        authResponse(409, false, 'That username or email is already in use.');
    }
    $check->close();

    $hashedPassword = password_hash($plainPassword, AUTH_PASSWORD_ALGORITHM);
    $insert = $conn->prepare("INSERT INTO users (fullname, username, email, password, role) VALUES (?, ?, ?, ?, 'player')");
    $insert->bind_param('ssss', $fullname, $appUsername, $email, $hashedPassword);

    try {
        $insert->execute();
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() === 1062) {
            authResponse(409, false, 'That username or email is already in use.');
        }
        throw $error;
    }

    authResponse(200, true, 'Your account has been created successfully! Please log in.', [
        'redirect' => 'login.php',
    ]);
});
