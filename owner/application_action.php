<?php

require_once __DIR__ . '/owner_data.php';
requireRouteRole('owner', __FILE__, true);
require_once __DIR__ . '/../private_storage.php';

runAuthPost(static function (): void {
    $newFiles = [];
    try {
        $userId = ownerSessionId();
        $db = ownerDb();
        $account = ownerRows($db, 'SELECT role FROM users WHERE id = ?', [$userId])[0] ?? null;
        if (!in_array($account['role'] ?? null, routeRoles('owner', 'application_action.php'), true)) {
            throw new OwnerError('Only a Player can submit an Owner application.', 403);
        }
        if (!is_string($_SESSION['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], postString('csrf_token'))) {
            throw new OwnerError('Invalid request token. Reload and try again.', 403);
        }
        $existing = ownerRows($db, 'SELECT application_status FROM owner_applications WHERE user_id = ?', [$userId])[0] ?? null;
        if (!ownerApplicationCanSubmit($account['role'], $existing['application_status'] ?? null)) {
            throw new OwnerError('An application is already under review or has been approved.', 409);
        }
        if (array_diff(array_keys($_POST), ['csrf_token', 'business_name', 'business_type', 'business_address', 'contact_number'])
            || array_diff(array_keys($_FILES), ['business_document', 'facility_document'])
            || count($_FILES) !== 2) {
            throw new OwnerError('Complete the application and attach both documents.', 400);
        }

        $businessName = trim(postString('business_name'));
        $businessType = postString('business_type');
        $address = trim(postString('business_address'));
        $contact = trim(postString('contact_number'));
        if ($businessName === '' || !mb_check_encoding($businessName, 'UTF-8') || mb_strlen($businessName) > 150
            || !in_array($businessType, ['individual', 'company', 'community', 'other'], true)
            || $address === '' || !mb_check_encoding($address, 'UTF-8') || mb_strlen($address) > 500
            || $contact === '' || !preg_match('/\A[+()0-9 .-]{7,30}\z/', $contact)) {
            throw new OwnerError('Enter valid business details and a contact number.', 400);
        }

        $newFiles['business'] = storeOwnerApplicationDocument($_FILES['business_document']);
        $newFiles['facility'] = storeOwnerApplicationDocument($_FILES['facility_document']);
        $oldFiles = [];
        $db->begin_transaction();
        try {
            $lockedAccount = ownerRows($db, 'SELECT role FROM users WHERE id = ? FOR UPDATE', [$userId])[0] ?? null;
            if (!in_array($lockedAccount['role'] ?? null, routeRoles('owner', 'application_action.php'), true)) {
                throw new OwnerError('Only a Player can submit an Owner application.', 403);
            }
            $application = ownerRows($db, 'SELECT application_id, application_status FROM owner_applications WHERE user_id = ? FOR UPDATE', [$userId])[0] ?? null;
            if (!ownerApplicationCanSubmit($lockedAccount['role'], $application['application_status'] ?? null)) {
                throw new OwnerError('An application is already under review or has been approved.', 409);
            }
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
            foreach ($newFiles as $storageKey) {
                removePrivateStoredFile($storageKey);
            }
            throw $error;
        }
        foreach ($oldFiles as $storageKey) {
            removePrivateStoredFile((string) $storageKey);
        }
        authResponse(200, true, 'Owner application submitted for Admin review.', ['redirect' => 'application.php']);
    } catch (OwnerError|PrivateStorageError $error) {
        foreach ($newFiles as $storageKey) {
            removePrivateStoredFile($storageKey);
        }
        authResponse($error->getCode(), false, $error->getMessage());
    } catch (mysqli_sql_exception $error) {
        foreach ($newFiles as $storageKey) {
            removePrivateStoredFile($storageKey);
        }
        if (in_array($error->getCode(), [1062, 1205, 1213], true)) {
            authResponse(409, false, 'Another request changed the application. Reload and try again.');
        }
        throw $error;
    } catch (Throwable $error) {
        foreach ($newFiles as $storageKey) {
            removePrivateStoredFile($storageKey);
        }
        throw $error;
    }
});
