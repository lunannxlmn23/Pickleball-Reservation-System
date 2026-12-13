<?php

require_once __DIR__ . '/player_data.php';
denyDirectAccess(__FILE__);

function paymongoDemoSetting(string $name): string
{
    static $settings = null;
    if ($settings === null) {
        $file = __DIR__ . '/../../.env';
        $settings = is_file($file) ? (@parse_ini_file($file, false, INI_SCANNER_RAW) ?: []) : [];
    }
    return trim((string) (getenv($name) ?: ($settings[$name] ?? '')));
}

function paymongoDemoKey(): ?string
{
    $key = paymongoDemoSetting('PAYMONGO_SECRET_KEY');
    return preg_match('/\Ask_test_[A-Za-z0-9_]+\z/', $key) ? $key : null;
}

function paymongoPublicTestKey(): ?string
{
    $key = paymongoDemoSetting('PAYMONGO_PUBLIC_KEY');
    return preg_match('/\Apk_test_[A-Za-z0-9_]+\z/', $key) ? $key : null;
}

function paymongoDemoRequest(string $path, ?array $payload = null): array
{
    $key = paymongoDemoKey();
    if ($key === null) {
        throw new PlayerError('Payment checkout is currently unavailable.', 503);
    }
    $context = stream_context_create(['http' => [
        'method' => $payload === null ? 'GET' : 'POST',
        'header' => "Accept: application/json\r\nContent-Type: application/json\r\nAuthorization: Basic "
            . base64_encode($key . ':'),
        'content' => !$payload ? '' : json_encode($payload, JSON_THROW_ON_ERROR),
        'timeout' => 8,
        'ignore_errors' => true,
        'follow_location' => 0,
    ]]);
    $body = @file_get_contents('https://api.paymongo.com' . $path, false, $context);
    $result = $body === false ? null : json_decode($body, true);
    if (!is_array($result['data'] ?? null)) {
        $status = $http_response_header[0] ?? 'No HTTP response';
        error_log('PayMongo demo request failed: ' . $status);
        $message = preg_match('/\s(401|403)\s/', $status)
            ? 'PayMongo could not authenticate this checkout.'
            : 'PayMongo could not complete this request. Try again shortly.';
        throw new PlayerError($message, 502);
    }
    return $result['data'];
}

function paymongoDemoReturnUrl(int $reservation, string $method): string
{
    $base = rtrim(paymongoDemoSetting('PAYMONGO_RETURN_BASE_URL'), '/');
    if ($base === '') {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if (!preg_match('/\A(?:localhost|127\.0\.0\.1)(?::\d{1,5})?\z/', $host)) {
            throw new PlayerError('Set PAYMONGO_RETURN_BASE_URL to the public address of PickleReserve.', 503);
        }
        $base = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . $host;
    }
    $url = parse_url($base);
    if (!filter_var($base, FILTER_VALIDATE_URL) || !isset($url['host']) || isset($url['user']) || isset($url['pass'])
        || isset($url['query']) || isset($url['fragment'])
        || ($url['scheme'] !== 'https' && !($url['scheme'] === 'http' && in_array($url['host'], ['localhost', '127.0.0.1'], true)))) {
        throw new PlayerError('Payment checkout needs a valid return address.', 503);
    }
    return $base . '/player/dashboard.php?view=book&step=pay&payment=return&id=' . $reservation . '&method=' . rawurlencode($method);
}

function paymongoDemoStart(mysqli $db, int $player, int $id, string $method = 'card'): array
{
    if (!in_array($method, ['card', 'gcash', 'paymaya'], true)) {
        throw new PlayerError('Choose a valid payment method.', 400);
    }
    $intentReady = playerHasColumn(playerSchemaCapabilities($db), 'paymongo_demo_checkouts', 'intent_id');
    $intentField = $intentReady ? 'd.intent_id' : 'NULL AS intent_id';
    $db->begin_transaction();
    try {
        $booking = $db->execute_query("SELECT r.booking_reference, r.deposit_amount_snapshot, d.checkout_id, d.checkout_url, $intentField,
                c.barangay_id, c.address
            FROM reservations r JOIN court_schedules s ON s.schedule_id = r.schedule_id JOIN courts c ON c.court_id = s.court_id
            LEFT JOIN paymongo_demo_checkouts d ON d.reservation_id = r.reservation_id
            WHERE r.reservation_id=? AND r.player_id=? AND r.reservation_status='Held'
                AND r.hold_expires_at>UTC_TIMESTAMP() FOR UPDATE OF r", [$id, $player])->fetch_assoc();
        if (!$booking) {
            throw new PlayerError('This reservation no longer has an active hold.', 409);
        }
        if ($booking['barangay_id'] === null || trim((string) $booking['address']) === '') {
            throw new PlayerError('The court address is unavailable. Contact the facility before paying.', 409);
        }
        $canStartIntent = $intentReady && paymongoPublicTestKey() !== null;
        if (!$canStartIntent && $booking['checkout_url'] !== null) {
            $db->commit();
            return ['redirect' => $booking['checkout_url']];
        }
        if (!$canStartIntent) {
            throw new PlayerError('The in-app payment form is currently unavailable.', 503);
        }
        $amount = playerAmountCents((string) $booking['deposit_amount_snapshot']);
        if ($amount < 100) {
            throw new PlayerError('PayMongo checkout requires a deposit of at least ₱1.00.', 409);
        }
        $return = paymongoDemoReturnUrl($id, $method);
        if ($booking['checkout_id'] !== null) {
            $legacyPath = '/v1/checkout_sessions/' . $booking['checkout_id'];
            $legacy = paymongoDemoRequest($legacyPath)['attributes'] ?? [];
            foreach ($legacy['payments'] ?? [] as $payment) {
                if (($payment['attributes']['status'] ?? null) === 'paid') {
                    $db->commit();
                    return ['redirect' => $return];
                }
            }
            if (($legacy['status'] ?? null) !== 'expired') {
                paymongoDemoRequest($legacyPath . '/expire', []);
            }
        }
        $intentId = $booking['intent_id'];
        $intent = $intentId === null ? null : paymongoDemoRequest('/v1/payment_intents/' . $intentId);
        $current = $intent['attributes'] ?? [];
        $currentStatus = $current['status'] ?? '';
        $switchingMethod = $intent !== null && ($current['payment_method_allowed'] ?? []) !== [$method];
        if ($switchingMethod && in_array($currentStatus, ['awaiting_payment_method', 'awaiting_next_action'], true)) {
            $cancelled = paymongoDemoRequest('/v1/payment_intents/' . $intentId . '/cancel', []);
            if (($cancelled['attributes']['status'] ?? null) !== 'cancelled') {
                throw new PlayerError('The previous payment is still active. Check its status and try again.', 409);
            }
            $currentStatus = 'cancelled';
        }
        if ($intentId === null || $currentStatus === 'cancelled') {
            $intent = paymongoDemoRequest('/v1/payment_intents', ['data' => ['attributes' => [
                'amount' => $amount,
                'currency' => 'PHP',
                'description' => 'Court reservation deposit ' . $booking['booking_reference'],
                'payment_method_allowed' => [$method],
                'metadata' => ['booking_reference' => $booking['booking_reference']],
            ]]]);
            $intentId = $intent['id'] ?? '';
            if (!preg_match('/\Api_[A-Za-z0-9]+\z/', $intentId)) {
                throw new PlayerError('PayMongo did not return a valid payment request.', 502);
            }
            if ($booking['checkout_id'] !== null || $booking['intent_id'] !== null) {
                $db->execute_query('UPDATE paymongo_demo_checkouts SET checkout_id=NULL, checkout_url=NULL, intent_id=?
                    WHERE reservation_id=?', [$intentId, $id]);
            } else {
                $db->execute_query('INSERT INTO paymongo_demo_checkouts (reservation_id, intent_id) VALUES (?, ?)', [$id, $intentId]);
            }
        }
        $attributes = $intent['attributes'] ?? [];
        $status = $attributes['status'] ?? '';
        $clientKey = $attributes['client_key'] ?? null;
        if (($intent['id'] ?? null) !== $intentId || ($attributes['livemode'] ?? false) !== false
            || ($status === 'awaiting_payment_method' && (!is_string($clientKey) || $clientKey === ''))) {
            throw new PlayerError('PayMongo returned an unexpected payment request.', 502);
        }
        $db->commit();
        return ['intent_id' => $intentId, 'client_key' => $clientKey, 'return_url' => $return,
            'status' => $status, 'next_url' => $attributes['next_action']['redirect']['url'] ?? null];
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function paymongoDemoVerify(mysqli $db, string $checkout, ?string &$providerStatus = null): bool
{
    if (!preg_match('/\A(cs|pi)_[A-Za-z0-9]+\z/', $checkout, $type)) {
        return false;
    }
    $isIntent = $type[1] === 'pi';
    $resource = $isIntent ? 'payment_intents' : 'checkout_sessions';
    $column = $isIntent ? 'intent_id' : 'checkout_id';
    $session = paymongoDemoRequest('/v1/' . $resource . '/' . $checkout);
    $attributes = $session['attributes'] ?? [];
    if (($session['id'] ?? null) !== $checkout || ($attributes['livemode'] ?? false) !== false) {
        throw new PlayerError('PayMongo returned an unexpected checkout session.', 502);
    }
    $providerStatus = $attributes['status'] ?? null;
    if ($isIntent && ($attributes['status'] ?? null) !== 'succeeded') {
        return false;
    }
    $paid = null;
    foreach ($attributes['payments'] ?? [] as $payment) {
        if (($payment['attributes']['status'] ?? '') === 'paid') {
            $paid = $payment;
            break;
        }
    }
    if ($paid === null) {
        return false;
    }
    $payment = $paid['attributes'];
    $method = (string) ($payment['source']['type'] ?? $payment['payment_method_type'] ?? '');
    $methods = ['card' => 'Card', 'gcash' => 'GCash', 'paymaya' => 'Maya'];
    if (($payment['livemode'] ?? false) !== false || ($payment['currency'] ?? null) !== 'PHP'
        || !preg_match('/\Apay_[A-Za-z0-9]+\z/', $paid['id'] ?? '')) {
        throw new PlayerError('PayMongo returned an unexpected payment.', 502);
    }

    $db->begin_transaction();
    try {
        $booking = $db->execute_query("SELECT r.reservation_id, r.booking_reference, r.reservation_status,
                r.hold_expires_at, r.deposit_amount_snapshot, d.payment_id
            FROM reservations r JOIN paymongo_demo_checkouts d USING (reservation_id)
            WHERE d.$column=? FOR UPDATE OF r", [$checkout])->fetch_assoc();
        $reference = $isIntent ? ($attributes['metadata']['booking_reference'] ?? '') : ($attributes['reference_number'] ?? '');
        if (!$booking || $reference !== $booking['booking_reference']
            || ($payment['amount'] ?? null) !== playerAmountCents((string) $booking['deposit_amount_snapshot'])) {
            throw new PlayerError('The payment did not match the reservation deposit.', 409);
        }
        if ($booking['payment_id'] === null) {
            $id = (int) $booking['reservation_id'];
            $db->execute_query("UPDATE reservations SET reservation_status='Pending', hold_expires_at=NULL
                WHERE reservation_id=? AND reservation_status='Held' AND hold_expires_at>UTC_TIMESTAMP()", [$id]);
            if ($db->affected_rows !== 1) {
                $db->commit();
                return false;
            }
            $db->execute_query('UPDATE paymongo_demo_checkouts SET payment_id=?, payment_method=?, paid_at=UTC_TIMESTAMP()
                WHERE reservation_id=?', [$paid['id'], $methods[$method] ?? null, $id]);
            playerReservationAudit($db, null, 'submit_paymongo_demo', $id, 'Held', 'Pending');
        }
        $db->commit();
        return true;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function paymongoDemoCloseExpired(mysqli $db): void
{
    $schema = playerSchemaCapabilities($db);
    if (paymongoDemoKey() === null || !playerHasColumn($schema, 'paymongo_demo_checkouts', 'closed_at')) {
        return;
    }
    $intentField = playerHasColumn($schema, 'paymongo_demo_checkouts', 'intent_id') ? 'd.intent_id' : 'NULL AS intent_id';
    $checkouts = $db->query("SELECT d.reservation_id, d.checkout_id, $intentField FROM paymongo_demo_checkouts d JOIN reservations r USING (reservation_id)
        WHERE d.paid_at IS NULL AND d.closed_at IS NULL AND (r.reservation_status<>'Held' OR r.hold_expires_at<=UTC_TIMESTAMP())
        ORDER BY d.reservation_id LIMIT 20")->fetch_all(MYSQLI_ASSOC);
    foreach ($checkouts as $row) {
        $isIntent = $row['intent_id'] !== null;
        $path = $isIntent ? '/v1/payment_intents/' . $row['intent_id'] : '/v1/checkout_sessions/' . $row['checkout_id'];
        try {
            $session = paymongoDemoRequest($path);
            $finished = in_array($session['attributes']['status'] ?? null, ['expired', 'succeeded', 'cancelled'], true);
            foreach ($session['attributes']['payments'] ?? [] as $payment) {
                $finished = $finished || ($payment['attributes']['status'] ?? null) === 'paid';
            }
            if (!$finished) {
                paymongoDemoRequest($path . ($isIntent ? '/cancel' : '/expire'), []);
            }
            $db->execute_query('UPDATE paymongo_demo_checkouts SET closed_at=UTC_TIMESTAMP() WHERE reservation_id=?', [$row['reservation_id']]);
        } catch (PlayerError) {
            // Pending processor authorizations and temporary failures can be retried on the next run.
        }
    }
}
