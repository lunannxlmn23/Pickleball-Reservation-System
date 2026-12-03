<?php

require_once __DIR__ . '/../app/shared/auth.php';
require_once __DIR__ . '/../app/shared/registration.php';

runAuthPost(static function (): void {
    try {
        [$fullname, $appUsername, $email, $plainPassword] = registrationFields();
    } catch (RegistrationError $error) {
        authResponse(400, false, $error->getMessage());
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require __DIR__ . '/../config/database.php';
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
