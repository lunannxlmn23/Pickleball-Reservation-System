<?php

require_once __DIR__ . '/reservation_operations.php';
require_once __DIR__ . '/application_fields.php';
require_once __DIR__ . '/../shared/barangays.php';
denyDirectAccess(__FILE__);

function ownerLockFacility(mysqli $db, int $ownerId, int $facilityId): array
{
    $visible = ownerRows($db, "SELECT f.facility_id FROM facility_owners a JOIN facilities f ON f.facility_id = a.facility_id
        WHERE f.facility_id = ? AND a.owner_id = ? AND a.assignment_status = 'Active'", [$facilityId, $ownerId])[0] ?? null;
    if ($visible === null) {
        throw new OwnerError('Facility not available.', 404);
    }
    $facility = ownerRows($db, 'SELECT facility_id, listing_status FROM facilities WHERE facility_id = ? FOR UPDATE', [$facilityId])[0] ?? null;
    ownerAccount($db, $ownerId, true);
    $assignment = ownerRows($db, 'SELECT assignment_status FROM facility_owners WHERE facility_id = ? AND owner_id = ? FOR UPDATE',
        [$facilityId, $ownerId])[0] ?? null;
    if ($facility === null || ($assignment['assignment_status'] ?? null) !== 'Active') {
        throw new OwnerError('Facility not available.', 404);
    }
    return $facility;
}

function ownerLockCourt(mysqli $db, int $ownerId, int $courtId): array
{
    $target = ownerRows($db, "SELECT c.facility_id FROM courts c JOIN facility_owners a ON a.facility_id = c.facility_id
        WHERE c.court_id = ? AND a.owner_id = ? AND a.assignment_status = 'Active'", [$courtId, $ownerId])[0] ?? null;
    if ($target === null) {
        throw new OwnerError('Court not available.', 404);
    }
    $facilityId = (int) $target['facility_id'];
    // The facility lock serializes this with booking, reservation, and assignment changes.
    $facility = ownerLockFacility($db, $ownerId, $facilityId);
    $court = ownerRows($db, 'SELECT court_id, facility_id, court_status, weekly_hours_configured, barangay_id, address, court_name FROM courts
        WHERE court_id = ? AND facility_id = ? FOR UPDATE', [$courtId, $facilityId])[0] ?? null;
    if ($court === null) {
        throw new OwnerError('Court not available.', 404);
    }
    return $court + ['listing_status' => $facility['listing_status']];
}

function ownerDeleteCourt(mysqli $db, int $ownerId, int $courtId): array
{
    $court = ownerLockCourt($db, $ownerId, $courtId);
    if (!in_array($court['listing_status'], ['Active', 'Pending Approval'], true)) {
        throw new OwnerError('An Admin must reinstate this facility before a court can be deleted.', 409);
    }

    $reservation = ownerRows($db, 'SELECT r.reservation_id FROM court_schedules s
        JOIN reservations r ON r.schedule_id = s.schedule_id
        WHERE s.court_id = ? LIMIT 1 FOR UPDATE', [$courtId]);
    if ($reservation) {
        throw new OwnerError('This court has reservation records. Set it to Inactive to keep its booking history.', 409);
    }

    $photos = array_column(ownerCourtPhotosByCourt($db, [$courtId])[$courtId] ?? [], 'photo_path');
    if (ownerHasCourtPhotoColumn($db)) {
        $legacyPhoto = ownerRows($db, 'SELECT photo_path FROM courts WHERE court_id = ?', [$courtId])[0]['photo_path'] ?? null;
        if ($legacyPhoto !== null) {
            $photos[] = $legacyPhoto;
        }
    }
    $photoPrefix = 'assets/uploads/courts/court_' . $courtId . '_';
    $photos = array_values(array_unique(array_filter($photos, static fn (string $path): bool => str_starts_with($path, $photoPrefix))));

    try {
        $db->execute_query('DELETE FROM court_date_hours WHERE court_id = ?', [$courtId]);
        $db->execute_query('DELETE FROM court_weekly_hours WHERE court_id = ?', [$courtId]);
        $db->execute_query('DELETE FROM court_schedules WHERE court_id = ?', [$courtId]);
        $db->execute_query('DELETE FROM courts WHERE court_id = ?', [$courtId]);
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() === 1451) {
            throw new OwnerError('This court is linked to existing records. Set it to Inactive to keep those records.', 409);
        }
        throw $error;
    }

    $facilityId = (int) $court['facility_id'];
    ownerAudit($db, $ownerId, 'delete_court', 'court', $courtId, [
        'facility_id' => $facilityId,
        'name' => $court['court_name'],
        'previous_status' => $court['court_status'],
    ]);
    return ['facility' => $facilityId, 'deleted_photo_paths' => $photos, 'message' => 'Court deleted.'];
}

function ownerSavePaymentInstructions(mysqli $db, int $ownerId, int $facilityId): array
{
    $instructions = trim(str_replace("\r\n", "\n", postString('instructions')));
    if (!mb_check_encoding($instructions, 'UTF-8') || mb_strlen($instructions) > 1000
        || preg_match('/[\x00-\x09\x0B-\x1F\x7F]/', $instructions)) {
        throw new OwnerError('Enter payment instructions using up to 1,000 characters.', 400);
    }
    ownerLockFacility($db, $ownerId, $facilityId);
    try {
        $db->execute_query('INSERT INTO facility_payment_instructions (facility_id, instructions) VALUES (?, ?) AS incoming
            ON DUPLICATE KEY UPDATE instructions=incoming.instructions', [$facilityId, $instructions]);
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() === 1146) throw new OwnerError('Payment instructions are unavailable until the database is updated.', 503);
        throw $error;
    }
    ownerAudit($db, $ownerId, 'save_payment_instructions', 'facility', $facilityId, []);
    return ['facility' => $facilityId, 'message' => 'Payment instructions saved.'];
}

function ownerText(string $field, int $length): string
{
    $value = trim(postString($field));
    if ($value === '' || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $length
        || preg_match('/[\x00-\x1F\x7F]/', $value)) {
        throw new OwnerError('Enter a valid ' . str_replace('_', ' ', $field) . '.', 400);
    }
    return $value;
}

function ownerFirstFacilityApplication(mysqli $db, int $ownerId, bool $lock = false): ?array
{
    $assignmentLock = $lock ? ' FOR UPDATE' : '';
    if (ownerRows($db, 'SELECT facility_owner_id FROM facility_owners WHERE owner_id = ? LIMIT 1' . $assignmentLock, [$ownerId])) {
        return null;
    }
    return ownerRows($db, "SELECT a.application_id, a.business_name, a.contact_number FROM owner_applications a
        WHERE a.user_id = ? AND a.application_status = 'approved' AND " . completeOwnerApplicationCondition() .
        " AND NOT EXISTS (SELECT 1 FROM audit_logs l WHERE l.target_type = 'owner_application'
            AND l.target_id = a.application_id AND l.action_name = 'provision_application_facility')" .
        ($lock ? ' FOR UPDATE OF a' : ''), [$ownerId])[0] ?? null;
}

function ownerPostedCourtLocation(): array
{
    $barangay = ownerInteger($_POST['barangay_id'] ?? null);
    $address = ownerText('address', 500);
    if ($barangay === null) {
        throw new OwnerError('Select a valid court barangay.', 400);
    }
    return [$barangay, $address];
}

function ownerValidateBarangay(mysqli $db, ?int $barangay, bool $firstFacility = false): void
{
    // First-court setup serializes the duplicate facility check in this barangay.
    if ($barangay === null || !ownerRows($db, 'SELECT barangay_id FROM barangays WHERE barangay_id = ?' . ($firstFacility ? ' FOR UPDATE' : ''), [$barangay])) {
        throw new OwnerError('Select a valid barangay.', 400);
    }
}

function ownerCreateFirstCourt(mysqli $db, int $ownerId): array
{
    // The approval and repair paths also lock the applicant before the application.
    ownerAccount($db, $ownerId, true);
    $application = ownerFirstFacilityApplication($db, $ownerId, true);
    if ($application === null) {
        throw new OwnerError('First facility setup requires an approved application and no previous assignment.', 409);
    }
    [$barangay, $address] = ownerPostedCourtLocation();
    $type = postString('facility_type');
    if (!in_array($type, ['Public', 'Private'], true)) {
        throw new OwnerError('Select the facility classification.', 400);
    }
    ownerValidateBarangay($db, $barangay, true);
    $name = $application['business_name'];
    $contact = trim((string) ($application['contact_number'] ?? ''));
    $contactValue = ($contact !== '' && strlen($contact) <= 20) ? $contact : null;
    if (ownerRows($db, 'SELECT facility_id FROM facilities WHERE barangay_id = ?
        AND facility_name = ? AND address = ? LIMIT 1 FOR UPDATE', [$barangay, $name, $address])) {
        throw new OwnerError('This facility is already listed. Ask an Admin to verify the assignment.', 409);
    }
    $db->execute_query("INSERT INTO facilities (barangay_id, facility_name, address, facility_type, contact_number, listing_status)
        VALUES (?, ?, ?, ?, ?, 'Pending Approval')", [$barangay, $name, $address, $type, $contactValue]);
    $facility = (int) $db->insert_id;
    $db->execute_query("INSERT INTO facility_owners (facility_id, owner_id, assignment_status) VALUES (?, ?, 'Active')",
        [$facility, $ownerId]);
    ownerAudit($db, $ownerId, 'provision_application_facility', 'owner_application', (int) $application['application_id'],
        ['facility_id' => $facility, 'owner_id' => $ownerId, 'source' => 'owner_first_court']);
    $result = ownerSaveCourt($db, $ownerId, 'create_court', $facility);
    $result['message'] .= ' Your facility is unpublished.';
    return $result;
}

const OWNER_MAX_COURT_PHOTOS = 6;

function ownerCollectCourtPhotoUploads(): array
{
    $uploads = [];
    if (isset($_FILES['court_photos']) && is_array($_FILES['court_photos'])) {
        $bundle = $_FILES['court_photos'];
        if (is_array($bundle['error'] ?? null)) {
            $count = count($bundle['error']);
            for ($i = 0; $i < $count; ++$i) {
                $err = $bundle['error'][$i] ?? UPLOAD_ERR_NO_FILE;
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $uploads[] = [
                    'name' => $bundle['name'][$i] ?? '',
                    'type' => $bundle['type'][$i] ?? '',
                    'tmp_name' => $bundle['tmp_name'][$i] ?? '',
                    'error' => $err,
                    'size' => $bundle['size'][$i] ?? 0,
                ];
            }
        } elseif (($bundle['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploads[] = $bundle;
        }
    }
    if (isset($_FILES['court_photo']) && is_array($_FILES['court_photo'])) {
        $single = $_FILES['court_photo'];
        if (($single['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploads[] = $single;
        }
    }
    return $uploads;
}

function ownerStoreSingleCourtPhotoFile(int $courtId, array $file): string
{
    if (!is_int($file['error'] ?? null) || $file['error'] !== UPLOAD_ERR_OK) {
        if (($file['error'] ?? null) === UPLOAD_ERR_INI_SIZE || ($file['error'] ?? null) === UPLOAD_ERR_FORM_SIZE) {
            throw new OwnerError('Each court photo must be 5 MB or smaller.', 400);
        }
        throw new OwnerError('Court photo upload failed. Please choose valid images and try again.', 400);
    }
    $tmp = $file['tmp_name'] ?? '';
    $size = (int) ($file['size'] ?? 0);
    if (!is_string($tmp) || $tmp === '' || !is_uploaded_file($tmp)) {
        throw new OwnerError('Invalid court photo upload.', 400);
    }
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        throw new OwnerError('Each court photo must be between 1 byte and 5 MB.', 400);
    }
    $mime = null;
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->file($tmp);
        if (is_string($detected)) {
            $mime = $detected;
        }
    }
    if ($mime === null) {
        $imgInfo = @getimagesize($tmp);
        $mime = is_array($imgInfo) && isset($imgInfo['mime']) ? (string) $imgInfo['mime'] : '';
    }
    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extMap[$mime])) {
        throw new OwnerError('Upload JPG, PNG, or WebP court photos only.', 400);
    }
    $dir = __DIR__ . '/../../public/assets/uploads/courts';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new OwnerError('Could not prepare court photo storage.', 500);
    }
    $filename = sprintf('court_%d_%s.%s', $courtId, bin2hex(random_bytes(8)), $extMap[$mime]);
    $destination = $dir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmp, $destination)) {
        throw new OwnerError('Could not save the uploaded court photo.', 500);
    }
    return 'assets/uploads/courts/' . $filename;
}

function ownerDeleteCourtPhotoFile(?string $relativePath): void
{
    if ($relativePath === null || !preg_match('#\Aassets/uploads/courts/court_\d+_[a-f0-9]+\.(jpg|png|webp)\z#', $relativePath)) {
        return;
    }
    $base = realpath(__DIR__ . '/../../public/assets/uploads/courts');
    $full = realpath(__DIR__ . '/../../public/' . $relativePath);
    if ($base !== false && $full !== false && str_starts_with($full, rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) && is_file($full)) {
        @unlink($full);
    }
}

function ownerSyncCourtPhotos(mysqli $db, int $courtId, array $uploads, array $removePhotoIds = []): array
{
    $hasTable = ownerHasCourtPhotosTable($db);
    $hasCol = ownerHasCourtPhotoColumn($db);
    if (($uploads || $removePhotoIds) && !$hasTable && !$hasCol) {
        throw new OwnerError('Court photo uploads require applying the court photo database update.', 503);
    }
    if (!$uploads && !$removePhotoIds) {
        return [];
    }

    $storedPaths = [];
    $filesToDeleteAfter = [];
    try {
        if ($hasTable) {
            $existing = ownerRows(
                $db,
                'SELECT photo_id, photo_path, sort_order FROM court_photos WHERE court_id = ? ORDER BY sort_order, photo_id FOR UPDATE',
                [$courtId]
            );
            $removeSet = [];
            foreach ($removePhotoIds as $rawId) {
                $pid = ownerInteger($rawId);
                if ($pid !== null) {
                    $removeSet[$pid] = true;
                }
            }
            $remaining = [];
            $toDeleteRows = [];
            foreach ($existing as $row) {
                if (isset($removeSet[(int) $row['photo_id']])) {
                    $toDeleteRows[] = $row;
                } else {
                    $remaining[] = $row;
                }
            }
            if (count($remaining) + count($uploads) > OWNER_MAX_COURT_PHOTOS) {
                throw new OwnerError('You can upload up to ' . OWNER_MAX_COURT_PHOTOS . ' photos per court.', 400);
            }
            foreach ($uploads as $file) {
                $storedPaths[] = ownerStoreSingleCourtPhotoFile($courtId, $file);
            }
            foreach ($toDeleteRows as $row) {
                $db->execute_query('DELETE FROM court_photos WHERE photo_id = ? AND court_id = ?', [(int) $row['photo_id'], $courtId]);
                $filesToDeleteAfter[] = (string) $row['photo_path'];
            }
            $nextOrder = 0;
            foreach ($remaining as $row) {
                $nextOrder = max($nextOrder, ((int) $row['sort_order']) + 1);
            }
            foreach ($storedPaths as $path) {
                $db->execute_query(
                    'INSERT INTO court_photos (court_id, photo_path, sort_order) VALUES (?, ?, ?)',
                    [$courtId, $path, $nextOrder++]
                );
            }
            if ($hasCol) {
                $cover = $remaining[0]['photo_path'] ?? ($storedPaths[0] ?? null);
                $db->execute_query('UPDATE courts SET photo_path = ? WHERE court_id = ?', [$cover, $courtId]);
            }
        } else {
            if (count($uploads) > 1) {
                throw new OwnerError('Multiple court photos require applying the court gallery database update.', 503);
            }
            if ($uploads) {
                $previous = ownerRows($db, 'SELECT photo_path FROM courts WHERE court_id = ?', [$courtId])[0]['photo_path'] ?? null;
                $path = ownerStoreSingleCourtPhotoFile($courtId, $uploads[0]);
                $storedPaths[] = $path;
                $db->execute_query('UPDATE courts SET photo_path = ? WHERE court_id = ?', [$path, $courtId]);
                if (is_string($previous) && $previous !== '' && $previous !== $path) {
                    $filesToDeleteAfter[] = $previous;
                }
            }
        }
    } catch (Throwable $e) {
        foreach ($storedPaths as $path) {
            ownerDeleteCourtPhotoFile($path);
        }
        throw $e;
    }

    foreach ($filesToDeleteAfter as $oldPath) {
        ownerDeleteCourtPhotoFile($oldPath);
    }
    return $storedPaths;
}

function ownerSaveCourt(mysqli $db, int $ownerId, string $action, int $id): array
{
    $statusOnly = $action === 'set_court_status';
    $court = $action === 'create_court' ? null : ownerLockCourt($db, $ownerId, $id);
    if ($statusOnly && !in_array($court['listing_status'], ['Active', 'Pending Approval'], true)) {
        throw new OwnerError('An Admin must reinstate this facility before availability can change.', 409);
    }
    $name = $statusOnly ? null : ownerText('court_name', 100);
    $rate = $statusOnly ? null : postString('hourly_rate');
    if (!$statusOnly && !preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $rate)) {
        throw new OwnerError('Enter a nonnegative hourly rate with up to two decimal places.', 400);
    }
    if ($action === 'create_court') {
        ownerLockFacility($db, $ownerId, $id);
        [$barangay, $address] = ownerPostedCourtLocation();
        ownerValidateBarangay($db, $barangay);
        $deposit = ownerPostedDeposit($db);
        $status = array_key_exists('court_status', $_POST) ? postString('court_status') : 'Active';
        if (!in_array($status,['Active','Inactive','Maintenance'],true)) {
            throw new OwnerError('Choose a valid court status.',400);
        }
        $uploads = ownerCollectCourtPhotoUploads();
        $db->execute_query('INSERT INTO courts (facility_id, court_name, hourly_rate, deposit_percent, court_status, barangay_id, address)
            VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, $name, $rate, $deposit, $status, $barangay, $address]);
        $newCourtId = (int) $db->insert_id;
        $storedPhotos = ownerSyncCourtPhotos($db, $newCourtId, $uploads);
        ownerAudit($db, $ownerId, $action, 'court', $newCourtId,
            ['name' => $name, 'hourly_rate' => $rate, 'deposit_percent' => $deposit, 'status' => $status,
                'barangay_id' => $barangay, 'address' => $address]
            + ($storedPhotos ? ['photos_added' => count($storedPhotos)] : []));
        return ['facility' => $id, 'court' => $newCourtId, 'message' => $name . ' saved. Set its weekly hours when you’re ready.'];
    }
    $locationChange = [];
    if (!$statusOnly && (array_key_exists('barangay_id', $_POST) || array_key_exists('address', $_POST))) {
        [$barangay, $address] = ownerPostedCourtLocation();
        ownerValidateBarangay($db, $barangay);
        if ($barangay !== (int) $court['barangay_id'] || $address !== $court['address']) {
            $locationChange = ['barangay_id' => $barangay, 'address' => $address,
                'previous_barangay_id' => $court['barangay_id'], 'previous_address' => $court['address']];
        }
    }
    $changeDeposit = array_key_exists('deposit_percent', $_POST);
    $deposit = $changeDeposit ? ownerPostedDeposit($db) : null;
    $status = postString('court_status');
    $mode = postString('disable_mode');
    if (!in_array($status, ['Active', 'Inactive', 'Maintenance'], true)
        || !in_array($mode, ['', 'block', 'cancel'], true)) {
        throw new OwnerError('Choose a supported court status and disable option.', 400);
    }
    $cancelled = 0;
    if ($status !== 'Active' && $court['court_status'] === 'Active') {
        $bookings = ownerRows($db, "SELECT r.reservation_id, r.reservation_status, r.player_id, r.booking_reference,
              r.hold_expires_at, s.start_time, (r.reservation_status = 'Held' AND " . RESERVATION_HOLD_PROTECTED . ") AS protected_hold
            FROM reservations r JOIN court_schedules s ON s.schedule_id = r.active_schedule_id
            WHERE s.court_id = ? AND s.start_time > UTC_TIMESTAMP()
              AND (r.reservation_status <> 'Held' OR r.hold_expires_at > UTC_TIMESTAMP() OR " . RESERVATION_HOLD_PROTECTED . ")
            ORDER BY s.schedule_id, r.reservation_id FOR UPDATE", [$id]);
        if ($bookings && $mode === '') {
            throw new OwnerError('Future bookings exist. Choose Block new bookings to keep them, or Cancel future bookings and record refunds due.', 409);
        }
        if ($bookings && $mode === 'cancel') {
            $reason = ownerText('disable_reason', 1000);
            foreach ($bookings as $booking) {
                if ($booking['protected_hold'] || !in_array($booking['reservation_status'], ['Held', 'Confirmed'], true)) {
                    throw new OwnerError('A future booking is ineligible for cancellation. Keep existing bookings or resolve any receipts under review first.', 409);
                }
            }
            foreach ($bookings as $booking) {
                $refundNotice = ownerCancelReservation($db, $ownerId, $booking, $booking['start_time'], $booking['start_time'], $reason, 'facility', $id);
                notifyPlayerBooking($db, (int) $booking['player_id'], 'cancellation',
                    'Reservation ' . $booking['booking_reference'] . ' was cancelled because the court was disabled.' . $refundNotice);
                ++$cancelled;
            }
        }
    }
    if ($statusOnly) {
        $db->execute_query('UPDATE courts SET court_status = ? WHERE court_id = ?', [$status, $id]);
    } else {
        $db->execute_query('UPDATE courts SET court_name = ?, hourly_rate = ?, court_status = ? WHERE court_id = ?',
            [$name, $rate, $status, $id]);
    }
    if ($changeDeposit) {
        $db->execute_query('UPDATE courts SET deposit_percent = ? WHERE court_id = ?', [$deposit, $id]);
    }
    if ($locationChange) {
        $db->execute_query('UPDATE courts SET barangay_id = ?, address = ? WHERE court_id = ?', [$barangay, $address, $id]);
        $affected = ownerRows($db, "SELECT r.player_id, r.booking_reference FROM court_schedules s
            JOIN reservations r ON r.active_schedule_id = s.schedule_id
            WHERE s.court_id = ? AND s.end_time > UTC_TIMESTAMP()
              AND (r.reservation_status <> 'Held' OR r.hold_expires_at > UTC_TIMESTAMP() OR " . RESERVATION_HOLD_PROTECTED . ')', [$id]);
        foreach ($affected as $booking) {
            notifyUser($db, (int) $booking['player_id'],
                'The court location for reservation ' . $booking['booking_reference'] . ' changed. Check your reservation details for the updated address.');
        }
    }
    $storedPhotos = [];
    $removePhotoIds = is_array($_POST['remove_photo_ids'] ?? null) ? $_POST['remove_photo_ids'] : [];
    if (!$statusOnly) {
        $uploads = ownerCollectCourtPhotoUploads();
        $storedPhotos = ownerSyncCourtPhotos($db, $id, $uploads, $removePhotoIds);
    }
    $regenerated = [];
    if ($status === 'Active' && $court['court_status'] !== 'Active') {
        $regenerated = ownerGenerateCalendar($db, array_replace($court, ['court_status' => 'Active']));
    }
    ownerAudit($db, $ownerId, $action, 'court', $id, ['name' => $name, 'hourly_rate' => $rate,
        'previous_status' => $court['court_status'], 'status' => $status, 'disable_mode' => $mode, 'cancelled' => $cancelled,
        'regenerated' => $regenerated]
        + ($changeDeposit ? ['deposit_percent' => $deposit] : [])
        + $locationChange
        + ($storedPhotos ? ['photos_added' => count($storedPhotos)] : [])
        + ($removePhotoIds ? ['photos_removed' => count($removePhotoIds)] : []));
    return ['facility' => (int) $court['facility_id'], 'message' => $cancelled
        ? "Court saved. Cancelled $cancelled reservations and recorded any refunds due." : 'Court saved.'];
}

function ownerDepositBounds(mysqli $db, bool $lock = false): array
{
    $settings = array_column(ownerRows($db, "SELECT setting_key, setting_value FROM platform_settings
        WHERE setting_key IN ('deposit_min_percent', 'deposit_max_percent')" . ($lock ? ' FOR SHARE' : ''), []),
        'setting_value', 'setting_key');
    $min = filter_var($settings['deposit_min_percent'] ?? null, FILTER_VALIDATE_INT);
    $max = filter_var($settings['deposit_max_percent'] ?? null, FILTER_VALIDATE_INT);
    if ($min === false || $max === false || $min < 20 || $max > 100 || $min > $max) {
        throw new OwnerError('Deposit limits are unavailable. Contact an Admin.', 503);
    }
    return [$min, $max];
}

function ownerPostedDeposit(mysqli $db): ?int
{
    $value = $_POST['deposit_percent'] ?? '';
    if ($value === '') {
        return null;
    }
    [$min, $max] = ownerDepositBounds($db, true);
    $deposit = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => $min, 'max_range' => $max],
    ]) : false;
    if ($deposit === false) {
        throw new OwnerError("Enter a whole deposit percentage from $min to $max, or leave it blank to use the platform default.", 400);
    }
    return $deposit;
}

function ownerSaveGrace(mysqli $db, int $ownerId, int $facilityId): array
{
    ownerLockFacility($db, $ownerId, $facilityId);
    $minutes = filter_var(postString('grace_minutes'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1440]]);
    if ($minutes === false) {
        throw new OwnerError('Enter a grace period from 0 to 1440 minutes.', 400);
    }
    $db->execute_query('UPDATE facilities SET no_show_grace_minutes = ?, no_show_grace_override = TRUE WHERE facility_id = ?', [$minutes, $facilityId]);
    ownerAudit($db, $ownerId, 'save_no_show_grace', 'facility', $facilityId, ['minutes' => $minutes]);
    return ['facility' => $facilityId, 'message' => 'No-show grace period saved.'];
}

function ownerCanPublishListing(string $status): bool
{
    // Pending Approval is also the initial state for a new facility.
    return $status === 'Pending Approval';
}

function ownerPublishListing(mysqli $db, int $ownerId, int $facilityId): array
{
    $facility = ownerLockFacility($db, $ownerId, $facilityId);
    if (!ownerCanPublishListing($facility['listing_status'])) {
        if ($facility['listing_status'] === 'Rejected' || $facility['listing_status'] === 'Suspended') {
            throw new OwnerError('An Admin must reinstate this listing.', 409);
        }
        throw new OwnerError('This listing cannot be published from its current status.', 409);
    }
    $verified = ownerRows($db, "SELECT application_id FROM owner_applications WHERE user_id = ? AND application_status = 'approved' FOR UPDATE",
        [$ownerId]);
    $profile = ownerRows($db, "SELECT f.facility_id FROM facilities f JOIN barangays b ON b.barangay_id = f.barangay_id
        WHERE f.facility_id = ? AND CHAR_LENGTH(TRIM(f.facility_name)) > 0 AND CHAR_LENGTH(TRIM(f.address)) > 0
        AND EXISTS (SELECT 1 FROM courts c WHERE c.facility_id = f.facility_id AND c.court_status = 'Active')", [$facilityId]);
    if (!$verified || !$profile) {
        throw new OwnerError('An approved Owner application, facility name, address, barangay and active court are required.', 409);
    }
    $db->execute_query("UPDATE facilities SET listing_status = 'Active' WHERE facility_id = ?", [$facilityId]);
    $courts = ownerRows($db, "SELECT court_id, facility_id, court_status, weekly_hours_configured FROM courts
        WHERE facility_id = ? AND court_status = 'Active' ORDER BY court_id FOR UPDATE", [$facilityId]);
    foreach ($courts as $court) {
        ownerGenerateCalendar($db, $court + ['listing_status' => 'Active']);
    }
    ownerAudit($db, $ownerId, 'publish_listing', 'facility', $facilityId,
        ['reason' => 'Verified Owner published a complete listing', 'previous_status' => $facility['listing_status']]);
    return ['facility' => $facilityId, 'message' => 'Facility published.'];
}
