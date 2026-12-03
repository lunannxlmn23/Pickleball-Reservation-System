<?php

require_once __DIR__ . '/../../app/player/player_data.php';
require_once __DIR__ . '/../../app/shared/private_storage.php';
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
    $row = $db->execute_query('SELECT p.receipt_path FROM payments p JOIN reservations r ON r.reservation_id=p.reservation_id
        WHERE r.reservation_id=? AND r.player_id=?', [$id,$player])->fetch_assoc();
    $key = (string) ($row['receipt_path'] ?? '');
    if (!str_starts_with($key,'payment-receipts/')) throw new PlayerError('Receipt not found.',404);
    $file = privateStoredFile($key);
    header('Content-Type: ' . $file['mime']);
    header('Content-Disposition: attachment; filename="receipt-' . $id . '.' . pathinfo($file['path'],PATHINFO_EXTENSION) . '"');
    readfile($file['path']);
} catch (PlayerError|PrivateStorageError $error) {
    http_response_code($error->getCode());
    echo $error->getMessage();
} catch (Throwable $error) {
    http_response_code(503);
    echo 'Receipt unavailable.';
}
