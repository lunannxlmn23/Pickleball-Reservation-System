<?php

require_once __DIR__ . '/auth.php';

runAuthPost(static function (): void {
    $fullname = trim(postString('fullname'));
    $username = trim(postString('username'));
    $email = trim(postString('email'));
    $password = postString('password');
    $confirmPassword = postString('confirm_password');

    if ($fullname === '' || $username === '' || $email === '' || $password === '' || $confirmPassword === '') {
        authResponse(400, false, 'Please complete all fields.');
    }
    if (!preg_match('/\A.{1,200}\z/u', $fullname) || str_contains($fullname, "\0")) {
        authResponse(400, false, 'Please enter a valid full name of up to 200 characters.');
    }
    if (!preg_match('/\A[A-Za-z0-9_]{3,50}\z/', $username)) {
        authResponse(400, false, 'Username must be 3–50 characters and contain only letters, numbers, or underscores.');
    }
    if (strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        authResponse(400, false, 'Please enter a valid email address.');
    }
    if (strlen($password) < 8 || strlen($password) > AUTH_BCRYPT_MAX_BYTES || str_contains($password, "\0")) {
        authResponse(400, false, 'Use a password between 8 and ' . AUTH_BCRYPT_MAX_BYTES . ' bytes with no null characters.');
    }
    if ($password !== $confirmPassword) {
        authResponse(400, false, 'Passwords do not match.');
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require __DIR__ . '/config.php';
    $conn->set_charset('utf8mb4');

    $check = $conn->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
    $check->bind_param('ss', $username, $email);
    $check->execute();
    $result = $check->get_result();

    if ($result->num_rows > 0) {
        authResponse(409, false, 'That username or email is already in use.');
    }
    $check->close();

    $hashedPassword = password_hash($password, AUTH_PASSWORD_ALGORITHM);
    $insert = $conn->prepare("INSERT INTO users (fullname, username, email, password, role) VALUES (?, ?, ?, ?, 'player')");
    $insert->bind_param('ssss', $fullname, $username, $email, $hashedPassword);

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
