<?php

require_once __DIR__ . '/owner_data.php';

runAuthPost(static function (): void {
    try {
        $ownerId = ownerSessionId();
        $db = ownerDb();
        ownerAccount($db, $ownerId);
        if (!is_string($_SESSION['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], postString('csrf_token'))) {
            throw new OwnerError('Invalid request token. Reload the dashboard and try again.', 403);
        }

        $action = postString('action');
        $fields = match ($action) {
            'create_schedule' => ['court_id', 'start'],
            'block_schedule' => ['schedule_id', 'reason'],
            'reopen_schedule' => ['schedule_id'],
            default => throw new OwnerError('This schedule action is unavailable.', 400),
        };
        if (array_diff(array_keys($_POST), ['action', 'csrf_token', ...$fields])) {
            throw new OwnerError('Unexpected schedule request fields.', 400);
        }
        $id = ownerInteger($_POST[$fields[0]] ?? null);
        if ($id === null) {
            throw new OwnerError('Select a valid court or schedule.', 400);
        }
        $start = $action === 'create_schedule' ? ownerManilaDate(postString('start'), 'Y-m-d\TH:i') : null;
        $reason = $action === 'block_schedule' ? trim(postString('reason')) : null;
        if ($reason !== null && ($reason === '' || !mb_check_encoding($reason, 'UTF-8')
            || mb_strlen($reason, 'UTF-8') > 255 || preg_match('/[\x00-\x1F\x7F]/', $reason))) {
            throw new OwnerError('Enter a block reason of 1 to 255 characters.', 400);
        }

        $db->begin_transaction();
        try {
            $context = ownerChangeSchedule($db, $ownerId, $action, $id, $start, $reason);
            $db->commit();
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }

        $message = match ($action) {
            'create_schedule' => 'Schedule created.',
            'block_schedule' => 'Schedule blocked.',
            'reopen_schedule' => 'Schedule reopened.',
        };
        $_SESSION['owner_schedule_notice'] = $message;
        $redirect = 'dashboard.php?' . http_build_query($context);
        if (!str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            header_remove('Content-Type');
            header('Location: ' . $redirect, true, 303);
            return;
        }
        authResponse(200, true, $message, ['redirect' => $redirect]);
    } catch (OwnerError $error) {
        authResponse($error->getCode(), false, $error->getMessage());
    } catch (mysqli_sql_exception $error) {
        if (in_array($error->getCode(), [1062, 1205, 1213], true)) {
            authResponse(409, false, 'The schedule conflicts with another request. Reload and try again.');
        }
        throw $error;
    }
});
