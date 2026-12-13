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
    $admin = adminSessionId();
    $db = adminDb();
    adminAccount($db, $admin);
    $documentId = adminId($_GET['id'] ?? null);
    $mode = $_GET['mode'] ?? 'download';
    if (!in_array($mode, ['preview', 'download'], true)) {
        throw new AdminError('Choose a valid document action.', 400);
    }
    $document = adminRows($db, 'SELECT d.storage_key, d.document_type FROM owner_application_documents d
        JOIN owner_applications a ON a.application_id = d.application_id WHERE d.document_id = ? AND '
        . adminCompleteApplication(), [$documentId])[0] ?? null;
    if (!$document || !str_starts_with((string) $document['storage_key'], 'owner-applications/')) {
        throw new AdminError('Document not found.', 404);
    }
    $file = privateStoredFile((string) $document['storage_key']);
    $extension = match ($file['mime']) {
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    };
    $type = $document['document_type'] === 'business' ? 'business' : 'facility';
    $disposition = $mode === 'preview' ? 'inline' : 'attachment';
    header('Content-Type: ' . $file['mime']);
    header('Content-Disposition: ' . $disposition . '; filename="' . $type . '-document-' . $documentId . '.' . $extension . '"');
    header('Content-Length: ' . (string) filesize($file['path']));
    readfile($file['path']);
} catch (PrivateStorageError $error) {
    http_response_code($error->getCode());
    header('Content-Type: text/plain; charset=UTF-8');
    if ($error->getCode() === 404) {
        echo 'The submitted file is no longer available.';
    } else {
        error_log('PickleReserve application document storage: ' . $error->reason);
        if ($error->reason === 'fileinfo_unavailable') {
            header('X-Document-Error: fileinfo-unavailable');
            echo 'Document previews require PHP Fileinfo. Start the local server with serve.cmd or ask your site administrator to enable Fileinfo.';
        } else {
            echo 'Document storage is temporarily unavailable.';
        }
    }
} catch (AdminError $error) {
    http_response_code($error->getCode());
    header('Content-Type: text/plain; charset=UTF-8');
    echo $error->getMessage();
} catch (Throwable $error) {
    http_response_code(503);
    error_log('PickleReserve protected application document error (' . get_class($error) . ').');
    echo 'The document could not be opened.';
}
