<?php

require_once __DIR__ . '/../app/player/paymongo_demo.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
ini_set('display_errors', '0');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$secret = paymongoDemoSetting('PAYMONGO_WEBHOOK_SECRET');
if ($secret === '' || paymongoDemoKey() === null) {
    http_response_code(503);
    exit;
}

$signature = [];
foreach (explode(',', $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '') as $part) {
    [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');
    $signature[$name] = $value;
}
$body = file_get_contents('php://input', false, null, 0, 262145);
$stamp = $signature['t'] ?? '';
if ($body === false || strlen($body) > 262144 || !ctype_digit($stamp) || abs(time() - (int) $stamp) > 300
    || !hash_equals(hash_hmac('sha256', $stamp . '.' . $body, $secret), $signature['te'] ?? '')) {
    http_response_code(401);
    exit;
}

$event = json_decode($body, true);
$attributes = $event['data']['attributes'] ?? $event['data'] ?? [];
$kind = $attributes['type'] ?? null;
$checkout = match ($kind) {
    'checkout_session.payment.paid' => $attributes['data']['id'] ?? null,
    'payment.paid' => $attributes['data']['attributes']['payment_intent_id'] ?? null,
    default => null,
};
if (($attributes['livemode'] ?? null) !== false || !is_string($checkout)) {
    echo '{"received":true}';
    exit;
}

try {
    $db = playerDb();
    $column = $kind === 'payment.paid' ? 'intent_id' : 'checkout_id';
    $registered = $db->execute_query("SELECT payment_id FROM paymongo_demo_checkouts WHERE $column=?", [$checkout])->fetch_assoc();
    if ($registered && $registered['payment_id'] === null) {
        paymongoDemoVerify($db, $checkout);
    }
    echo '{"received":true}';
} catch (Throwable $error) {
    error_log('PayMongo demo webhook failed: ' . get_class($error) . ' (' . $error->getCode() . ')');
    http_response_code(503);
    echo '{"received":false}';
}
