<?php

require_once __DIR__ . '/../../app/player/player_data.php';
require_once __DIR__ . '/../../app/shared/payment_receipt.php';
requireRouteRole('player', __FILE__);
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new PlayerError('Method not allowed.', 405);
    }
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) throw new PlayerError('Receipt not found.', 404);
    $db = playerDb();
    $player = playerId($db);
    $row = paymentReceiptRow($db, $id, $player, 'player');
    sendPaymentReceipt($row, ($_GET['download'] ?? null) === '1', ($_GET['original'] ?? null) === '1');
} catch (PlayerError|PrivateStorageError|PaymentReceiptError $error) {
    http_response_code($error->getCode());
    header('Content-Type: text/plain; charset=UTF-8');
    echo $error->getMessage();
} catch (Throwable $error) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    error_log('PickleReserve receipt error (' . get_class($error) . ').');
    echo 'Receipt unavailable.';
}
