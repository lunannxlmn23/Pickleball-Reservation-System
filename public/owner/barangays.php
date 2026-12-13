<?php

require_once __DIR__ . '/../../app/owner/owner_data.php';
require_once __DIR__ . '/../../app/shared/barangays.php';
requireRouteRole('owner', __FILE__, true);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    authResponse(405, false, 'Method not allowed.');
}

try {
    $db = ownerDb();
    ownerAccount($db, ownerSessionId());
    $barangays = barangayOptions($db);
    if (!$barangays) {
        authResponse(503, false, 'No Sogod barangays are currently available.');
    }
    authResponse(200, true, 'Barangays loaded.', ['barangays' => $barangays]);
} catch (OwnerError $error) {
    authResponse($error->getCode(), false, $error->getMessage());
} catch (Throwable $error) {
    error_log('PickleReserve barangay lookup failed: ' . get_class($error));
    authResponse(503, false, 'Unable to load Sogod barangays.');
}
