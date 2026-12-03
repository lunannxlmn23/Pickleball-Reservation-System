<?php

require_once __DIR__ . '/../../app/admin/admin_data.php';
requireRouteRole('admin', __FILE__);
require_once __DIR__ . '/../../app/shared/private_storage.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new AdminError('This page accepts read-only requests.', 405);
    }
    $documentId = adminId($_GET['id'] ?? null);
    $admin = adminSessionId();
    $db = adminDb();
    adminAccount($db, $admin);
    $document = adminRows($db, 'SELECT d.storage_key FROM owner_application_documents d
        JOIN owner_applications a ON a.application_id = d.application_id WHERE d.document_id = ? AND '
        . adminCompleteApplication(), [$documentId])[0] ?? null;
    if (!$document) {
        throw new AdminError('Document not found.', 404);
    }
    $file = privateStoredFile((string) $document['storage_key']);
    header('Content-Type: ' . $file['mime']);
    header('Content-Disposition: attachment; filename="owner-application-' . $documentId . '"');
    header('Content-Length: ' . (string) filesize($file['path']));
    readfile($file['path']);
} catch (AdminError|PrivateStorageError $error) {
    http_response_code($error->getCode());
    echo htmlspecialchars($error->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
} catch (Throwable $error) {
    http_response_code(503);
    error_log('PickleReserve protected application document error (' . get_class($error) . ').');
    echo 'The document could not be opened.';
}
