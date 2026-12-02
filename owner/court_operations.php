<?php

require_once __DIR__ . '/reservation_operations.php';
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
    $court = ownerRows($db, 'SELECT court_id, facility_id, court_status, weekly_hours_configured FROM courts
        WHERE court_id = ? AND facility_id = ? FOR UPDATE', [$courtId, $facilityId])[0] ?? null;
    if ($court === null) {
        throw new OwnerError('Court not available.', 404);
    }
    return $court + ['listing_status' => $facility['listing_status']];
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

function ownerSaveCourt(mysqli $db, int $ownerId, string $action, int $id): array
{
    $name = ownerText('court_name', 100);
    $rate = postString('hourly_rate');
    if (!preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $rate)) {
        throw new OwnerError('Enter a nonnegative hourly rate with up to two decimal places.', 400);
    }
    if ($action === 'create_court') {
        ownerLockFacility($db, $ownerId, $id);
        $db->execute_query('INSERT INTO courts (facility_id, court_name, hourly_rate) VALUES (?, ?, ?)', [$id, $name, $rate]);
        ownerAudit($db, $ownerId, $action, 'court', (int) $db->insert_id, ['name' => $name, 'hourly_rate' => $rate]);
        return ['facility' => $id, 'message' => 'Court created.'];
    }
    $court = ownerLockCourt($db, $ownerId, $id);
    $status = postString('court_status');
    $mode = postString('disable_mode');
    if (!in_array($status, ['Active', 'Inactive', 'Maintenance'], true)
        || !in_array($mode, ['', 'block', 'cancel'], true)) {
        throw new OwnerError('Choose a supported court status and disable option.', 400);
    }
    $cancelled = 0;
    if ($status !== 'Active' && $court['court_status'] === 'Active') {
        $bookings = ownerRows($db, "SELECT r.reservation_id, r.reservation_status
            FROM reservations r JOIN court_schedules s ON s.schedule_id = r.active_schedule_id
            WHERE s.court_id = ? AND s.start_time > UTC_TIMESTAMP()
              AND (r.reservation_status <> 'Held' OR r.hold_expires_at > UTC_TIMESTAMP())
            ORDER BY s.schedule_id, r.reservation_id FOR UPDATE", [$id]);
        if ($bookings && $mode === '') {
            throw new OwnerError('Future bookings exist. Choose Block new bookings to keep them, or Cancel future bookings and record full refunds.', 409);
        }
        if ($bookings && $mode === 'cancel') {
            $reason = ownerText('disable_reason', 1000);
            foreach ($bookings as $booking) {
                $reservationId = (int) $booking['reservation_id'];
                $db->execute_query("UPDATE reservations SET reservation_status = 'Cancelled', cancelled_by = 'owner',
                    cancellation_reason = ?, cancelled_at = UTC_TIMESTAMP(), refund_required = 1, hold_expires_at = NULL
                    WHERE reservation_id = ?", [$reason, $reservationId]);
                ownerAudit($db, $ownerId, 'court_disable_cancel', 'reservation', $reservationId, [
                    'court_id' => $id, 'previous_status' => $booking['reservation_status'],
                    'status' => 'Cancelled', 'reason' => $reason, 'refund_required' => true,
                ]);
                ++$cancelled;
            }
        }
    }
    $db->execute_query('UPDATE courts SET court_name = ?, hourly_rate = ?, court_status = ? WHERE court_id = ?',
        [$name, $rate, $status, $id]);
    $regenerated = [];
    if ($status === 'Active' && $court['court_status'] !== 'Active') {
        $regenerated = ownerGenerateCalendar($db, array_replace($court, ['court_status' => 'Active']));
    }
    ownerAudit($db, $ownerId, $action, 'court', $id, ['name' => $name, 'hourly_rate' => $rate,
        'previous_status' => $court['court_status'], 'status' => $status, 'disable_mode' => $mode, 'cancelled' => $cancelled,
        'regenerated' => $regenerated]);
    return ['facility' => (int) $court['facility_id'], 'message' => $cancelled
        ? "Court saved. Full refunds were flagged for $cancelled reservations." : 'Court saved.'];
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
