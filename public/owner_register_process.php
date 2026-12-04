<?php

require_once __DIR__ . '/../app/shared/auth.php';
require_once __DIR__ . '/../app/shared/registration.php';
require_once __DIR__ . '/../app/shared/private_storage.php';
require_once __DIR__ . '/../app/owner/application_fields.php';
require_once __DIR__ . '/../app/shared/request_limits.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
ini_set('display_errors', '0');
header('Cache-Control: no-store');
startAuthSession();
if (!empty($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? '';
    header('Location: ' . ($role === 'admin' ? DASHBOARD_ROUTES['admin'] : OWNER_APPLICATION_ROUTE), true, 303);
    exit;
}

$files = [];
try {
    $maxPost = ini_parse_quantity((string) ini_get('post_max_size'));
    if ($maxPost > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $maxPost && !$_POST && !$_FILES) {
        throw new RegistrationError('The upload exceeds the server limit. Use documents that are 5 MB or smaller.');
    }
    $token = $_SESSION['owner_registration_csrf'] ?? null;
    if (!is_string($token) || !hash_equals($token, postString('csrf_token'))) {
        throw new RegistrationError('The form expired. Please try again.');
    }
    [$fullname, $usernameInput, $email, $passwordInput] = registrationFields();
    $application = ownerApplicationFields();
    if (!isset($_FILES['business_document'], $_FILES['facility_document'])) {
        throw new RegistrationError('Attach both verification documents.');
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require __DIR__ . '/../config/database.php';
    $conn->set_charset('utf8mb4');
    if (!takeRequestAllowance($conn, 'owner_register', $_SERVER['REMOTE_ADDR'] ?? 'unknown', 300, 10)) {
        throw new RegistrationError('Too many attempts. Try again in five minutes.');
    }
    $hash = password_hash($passwordInput, AUTH_PASSWORD_ALGORITHM);
    foreach (['business', 'facility'] as $type) {
        $files[$type] = storeOwnerApplicationDocument($_FILES[$type . '_document']);
    }

    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Unable to regenerate the session ID.');
    }
    $conn->begin_transaction();
    try {
        $conn->execute_query("INSERT INTO users (fullname,username,email,password,role) VALUES (?,?,?,?,'player')",
            [$fullname, $usernameInput, $email, $hash]);
        $userId = (int) $conn->insert_id;
        $conn->execute_query("INSERT INTO owner_applications
            (user_id,business_name,business_type,business_address,contact_number,application_status)
            VALUES (?,?,?,?,?,'pending')", [$userId, ...$application]);
        $applicationId = (int) $conn->insert_id;
        foreach ($files as $type => $key) {
            $conn->execute_query('INSERT INTO owner_application_documents (application_id,document_type,storage_key) VALUES (?,?,?)',
                [$applicationId, $type, $key]);
        }
        $conn->commit();
    } catch (Throwable $error) {
        $conn->rollback();
        throw $error;
    }
    $_SESSION = ['user_id' => $userId, 'role' => 'player', 'fullname' => $fullname];
    header('Location: ' . OWNER_APPLICATION_ROUTE, true, 303);
} catch (Throwable $error) {
    foreach ($files as $key) {
        removePrivateStoredFile($key);
    }
    $_SESSION['owner_registration_error'] = match (true) {
        $error instanceof RegistrationError, $error instanceof InvalidArgumentException,
        $error instanceof PrivateStorageError => $error->getMessage(),
        $error instanceof mysqli_sql_exception && $error->getCode() === 1062
            => 'That username or email is already in use. Sign in to apply with your existing account.',
        default => 'The application could not be saved. Please try again.',
    };
    $reason = $error instanceof PrivateStorageError ? ' reason=' . $error->reason : '';
    error_log('PickleReserve Owner registration failed: ' . get_class($error) . ' code=' . $error->getCode() . $reason);
    header('Location: register.php?as=owner', true, 303);
}
