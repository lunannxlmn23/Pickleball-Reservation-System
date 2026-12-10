<?php

require_once __DIR__ . '/../../app/owner/owner_data.php';
requireRouteRole('owner', __FILE__);
require_once __DIR__ . '/../../app/shared/payment_receipt.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new OwnerError('This page accepts read-only requests.', 405);
    }
    $byPaymentId = !array_key_exists('reservation_id', $_GET);
    $id = ownerInteger($_GET[$byPaymentId ? 'id' : 'reservation_id'] ?? null);
    if ($id === null) {
        throw new OwnerError('Receipt not found.', 404);
    }
    $owner = ownerSessionId();
    $db = ownerDb();
    ownerAccount($db, $owner);
    $payment = paymentReceiptRow($db, $id, $owner, 'owner', $byPaymentId);
    sendPaymentReceipt($payment, ($_GET['download'] ?? null) === '1', ($_GET['original'] ?? null) === '1');
} catch (OwnerError|PrivateStorageError|PaymentReceiptError $error) {
    http_response_code($error->getCode());
    header('Content-Type: text/plain; charset=UTF-8');
    echo $error->getMessage();
} catch (Throwable $error) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    error_log('PickleReserve private receipt error (' . get_class($error) . ').');
    echo 'The receipt could not be opened.';
}
