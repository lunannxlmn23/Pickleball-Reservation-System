<?php

require_once __DIR__ . '/../../app/player/account.php';
requireRouteRole('player', __FILE__, true);

runAuthPost(static function (): void {
    if (!is_string($_SESSION['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], postString('csrf_token'))) {
        authResponse(403, false, 'Your session expired. Reload and try again.');
    }
    $action = postString('action');
    if (!in_array($action, ['profile','password','preferences'], true)) authResponse(400,false,'Unknown account action.');
    try {
        $db = playerDb();
        $id = playerId($db);
        $db->begin_transaction();
        try {
            $message = playerSaveAccount($db,$id,$action);
            $db->commit();
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }
        if ($action === 'profile') $_SESSION['fullname'] = trim(postString('fullname'));
        if ($action === 'password') session_regenerate_id(true);
        $_SESSION['player_feedback'] = $message;
        authResponse(200,true,$message,['redirect' => 'dashboard.php?view=' . ($action === 'preferences' ? 'settings' : 'profile')]);
    } catch (PlayerError $error) {
        authResponse($error->getCode(),false,$error->getMessage());
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() === 1062) authResponse(409,false,'That username or email is already in use.');
        throw $error;
    }
});
