<?php

require_once __DIR__ . '/../../app/owner/owner_data.php';
require_once __DIR__ . '/../../app/shared/private_storage.php';

function applicationFailure(?int $userId, string $reason, int $status, string $message, array $details = []): never
{
    error_log('PickleReserve Owner application ' . json_encode([
        'user_id' => $userId, 'reason' => $reason,
    ] + $details, JSON_THROW_ON_ERROR));
    authResponse($status, false, $message);
}

function applicationCheckEligibility(?array $account, ?string $status): void
{
    if ($status === 'approved') {
        throw new ApplicationSubmissionError('Your Owner application is already approved.', 409, 'already_approved');
    }
    if (!in_array($account['role'] ?? null, OWNER_ROUTE_EXCEPTIONS['application_action.php'], true)
        || ($account['account_status'] ?? null) !== 'Active') {
        throw new ApplicationSubmissionError('This account cannot apply for Owner access.', 403, 'account_ineligible');
    }
    if (!ownerApplicationCanSubmit($account['role'], $status)) {
        throw new ApplicationSubmissionError('You already have a pending Owner application.', 409, 'already_pending');
    }
}

final class ApplicationSubmissionError extends RuntimeException
{
    public function __construct(string $message, int $status, public readonly string $reason)
    {
        parent::__construct($message, $status);
    }
}

runAuthPost(static function (): void {
    $newFiles = [];
    $userId = null;
    $stage = 'session';
    try {
        startAuthSession();
        $userId = ownerInteger($_SESSION['user_id'] ?? null);
        if ($userId === null) {
            throw new ApplicationSubmissionError('Your session expired. Sign in and try again.', 401, 'session_missing');
        }
        if (!in_array($_SESSION['role'] ?? null, routeRoles('owner', 'application.php'), true)) {
            throw new ApplicationSubmissionError('This account cannot apply for Owner access.', 403, 'wrong_session_role');
        }
        $stage = 'account_and_status';
        $db = ownerDb();
        $account = ownerRows($db, 'SELECT role, account_status FROM users WHERE id = ?', [$userId])[0] ?? null;
        $existing = ownerRows($db, 'SELECT application_status FROM owner_applications WHERE user_id = ?', [$userId])[0] ?? null;
        applicationCheckEligibility($account, $existing['application_status'] ?? null);
        if (!in_array($_SESSION['role'] ?? null, OWNER_ROUTE_EXCEPTIONS['application_action.php'], true)) {
            throw new ApplicationSubmissionError('This account cannot apply for Owner access.', 403, 'wrong_session_role');
        }
        $maxPost = ini_parse_quantity((string) ini_get('post_max_size'));
        if ($maxPost > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $maxPost && !$_POST && !$_FILES) {
            $megabytes = rtrim(rtrim(sprintf('%.2f', $maxPost / 1048576), '0'), '.');
            throw new ApplicationSubmissionError("Files too large. The server accepts up to $megabytes MB per submission, including both files. Each file must be 5 MB or smaller.",
                413, 'post_max_size');
        }
        if (!is_string($_SESSION['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], postString('csrf_token'))) {
            throw new ApplicationSubmissionError('Your session expired. Reload the form or sign in again.', 403, 'csrf_invalid');
        }
        if (array_diff(array_keys($_POST), ['csrf_token', 'business_name', 'business_type', 'business_address', 'contact_number'])
            || array_diff(array_keys($_FILES), ['business_document', 'facility_document'])
            || count($_FILES) !== 2) {
            throw new ApplicationSubmissionError('Complete the application and attach both documents.', 400, 'missing_or_unexpected_fields');
        }

        $businessName = trim(postString('business_name'));
        $businessType = postString('business_type');
        $address = trim(postString('business_address'));
        $contact = trim(postString('contact_number'));
        if ($businessName === '' || !mb_check_encoding($businessName, 'UTF-8') || mb_strlen($businessName) > 150
            || !in_array($businessType, ['individual', 'company', 'community', 'other'], true)
            || $address === '' || !mb_check_encoding($address, 'UTF-8') || mb_strlen($address) > 500
            || $contact === '' || !preg_match('/\A[+()0-9 .-]{7,30}\z/', $contact)) {
            throw new ApplicationSubmissionError('Enter valid business details and a contact number.', 400, 'invalid_business_details');
        }

        $stage = 'business_upload';
        $newFiles['business'] = storeOwnerApplicationDocument($_FILES['business_document']);
        $stage = 'facility_upload';
        $newFiles['facility'] = storeOwnerApplicationDocument($_FILES['facility_document']);
        $stage = 'application_write';
        $oldFiles = [];
        $db->begin_transaction();
        try {
            $lockedAccount = ownerRows($db, 'SELECT role, account_status FROM users WHERE id = ? FOR UPDATE', [$userId])[0] ?? null;
            $application = ownerRows($db, 'SELECT application_id, application_status FROM owner_applications WHERE user_id = ? FOR UPDATE', [$userId])[0] ?? null;
            applicationCheckEligibility($lockedAccount, $application['application_status'] ?? null);
            if ($application) {
                $applicationId = (int) $application['application_id'];
                $oldFiles = array_column(ownerRows($db, 'SELECT storage_key FROM owner_application_documents WHERE application_id = ? FOR UPDATE', [$applicationId]), 'storage_key');
                $db->execute_query("UPDATE owner_applications SET business_name = ?, business_type = ?, business_address = ?,
                    contact_number = ?, application_status = 'pending', application_date = CURRENT_TIMESTAMP,
                    reviewed_by = NULL, reviewed_at = NULL, rejection_reason = NULL WHERE application_id = ?",
                    [$businessName, $businessType, $address, $contact, $applicationId]);
            } else {
                $db->execute_query("INSERT INTO owner_applications
                    (user_id, business_name, business_type, business_address, contact_number, application_status)
                    VALUES (?, ?, ?, ?, ?, 'pending')", [$userId, $businessName, $businessType, $address, $contact]);
                $applicationId = (int) $db->insert_id;
            }
            foreach ($newFiles as $type => $storageKey) {
                $db->execute_query("INSERT INTO owner_application_documents (application_id, document_type, storage_key)
                    VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE storage_key = VALUES(storage_key), uploaded_at = UTC_TIMESTAMP()",
                    [$applicationId, $type, $storageKey]);
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }
        foreach ($oldFiles as $storageKey) {
            removePrivateStoredFile((string) $storageKey);
        }
        authResponse(200, true, 'Owner application submitted for Admin review.', ['redirect' => 'application.php']);
    } catch (Throwable $error) {
        foreach ($newFiles as $storageKey) {
            removePrivateStoredFile($storageKey);
        }
        if ($error instanceof ApplicationSubmissionError || $error instanceof PrivateStorageError) {
            applicationFailure($userId, $error->reason, $error->getCode(), $error->getMessage(), ['stage' => $stage]);
        }
        if ($error instanceof mysqli_sql_exception) {
            [$reason, $status, $message] = match ($error->getCode()) {
                1054, 1146 => ['schema_missing', 503, 'Owner applications are unavailable until the server database is updated.'],
                1062, 1205, 1213 => ['database_conflict', 409, 'Another request changed the application. Reload and try again.'],
                default => ['database_failure', 503, 'The server could not save your application. Try again later.'],
            };
            applicationFailure($userId, $reason, $status, $message, ['stage' => $stage, 'mysql_code' => $error->getCode(),
                'sqlstate' => $error->getSqlState()]);
        }
        applicationFailure($userId, 'unexpected_failure', 503, 'The server could not complete the application. Try again later.',
            ['stage' => $stage, 'type' => get_class($error), 'source' => basename($error->getFile()), 'line' => $error->getLine()]);
    }
});
