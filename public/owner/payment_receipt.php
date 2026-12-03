<?php

require_once __DIR__ . '/../../app/owner/owner_data.php';
requireRouteRole('owner', __FILE__);
require_once __DIR__ . '/../../app/shared/private_storage.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new OwnerError('This page accepts read-only requests.', 405);
    }
    $paymentId = ownerInteger($_GET['id'] ?? null);
    if ($paymentId === null) {
        throw new OwnerError('Receipt not found.', 404);
    }
    $owner = ownerSessionId();
    $db = ownerDb();
    ownerAccount($db, $owner);
    $payment = ownerRows($db, "SELECT p.receipt_path FROM payments p
        JOIN reservations r ON r.reservation_id = p.reservation_id
        JOIN court_schedules s ON s.schedule_id = r.schedule_id
        JOIN courts c ON c.court_id = s.court_id
        JOIN facility_owners a ON a.facility_id = c.facility_id
        WHERE p.payment_id = ? AND a.owner_id = ? AND a.assignment_status = 'Active'
        LIMIT 1", [$paymentId, $owner])[0] ?? null;
    if (!$payment || !is_string($payment['receipt_path']) || $payment['receipt_path'] === '') {
        throw new OwnerError('Receipt not found.', 404);
    }
    $file = privateStoredFile($payment['receipt_path']);
    header('Content-Type: ' . $file['mime']);
    header('Content-Disposition: attachment; filename="payment-receipt-' . $paymentId . '"');
    header('Content-Length: ' . (string) filesize($file['path']));
    readfile($file['path']);
} catch (OwnerError|PrivateStorageError $error) {
    http_response_code($error->getCode());
    echo htmlspecialchars($error->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
} catch (Throwable $error) {
    http_response_code(503);
    error_log('PickleReserve private receipt error (' . get_class($error) . ').');
    echo 'The receipt could not be opened.';
}
