<?php

require_once __DIR__ . '/../../app/admin/admin_data.php';
require_once __DIR__ . '/../../app/shared/private_storage.php';
requireRouteRole('admin', __FILE__);
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new AdminError('Method not allowed.', 405);
    }
    $db = adminDb();
    adminAccount($db, adminSessionId());
    $id = adminId($_GET['id'] ?? null);
    $kind = $_GET['kind'] ?? '';
    $column = match ($kind) {
        'receipt' => 'p.receipt_path',
        'evidence' => 'd.evidence_key',
        default => throw new AdminError('File not found.', 404),
    };
    $row = adminRows($db, "SELECT $column AS storage_key FROM disputes d
        LEFT JOIN payments p ON p.reservation_id = d.reservation_id WHERE d.dispute_id = ?", [$id])[0] ?? null;
    $key = (string) ($row['storage_key'] ?? '');
    if (!str_starts_with($key, $kind === 'receipt' ? 'payment-receipts/' : 'dispute-evidence/')) {
        throw new AdminError('File not found.', 404);
    }
    $file = privateStoredFile($key);
    header('Content-Type: ' . $file['mime']);
    header('Content-Disposition: attachment; filename="dispute-' . $kind . '-' . $id . '.' . pathinfo($file['path'], PATHINFO_EXTENSION) . '"');
    readfile($file['path']);
} catch (AdminError|PrivateStorageError $error) {
    http_response_code($error->getCode());
    echo $error->getMessage();
} catch (Throwable $error) {
    http_response_code(503);
    echo 'File unavailable.';
}
