<?php

require_once __DIR__ . '/court_operations.php';
denyDirectAccess(__FILE__);

function ownerSaveAccount(mysqli $db, int $id, string $action): string
{
    ownerAccount($db, $id, true);
    if ($action === 'change_password') {
        $hash = ownerRows($db, 'SELECT password FROM users WHERE id=?', [$id])[0]['password'];
        $current = postString('current_password');
        $new = postString('new_password');
        if (strlen($current) > 4096 || !password_verify($current, $hash) || strlen($new) < 8
            || strlen($new) > AUTH_BCRYPT_MAX_BYTES || str_contains($new, "\0") || $new !== postString('confirm_password')) {
            throw new OwnerError('Check your current password and enter matching new passwords of 8 to 72 bytes.', 400);
        }
        $db->execute_query('UPDATE users SET password=? WHERE id=?', [password_hash($new, AUTH_PASSWORD_ALGORITHM), $id]);
    } else {
        $name = ownerText('fullname', 200);
        $username = trim(postString('username'));
        $email = trim(postString('email'));
        if (!preg_match('/\A[A-Za-z0-9_]{3,50}\z/', $username) || strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new OwnerError('Enter a valid username and email address.', 400);
        }
        try {
            $db->execute_query('UPDATE users SET fullname=?,username=?,email=? WHERE id=?', [$name,$username,$email,$id]);
        } catch (mysqli_sql_exception $error) {
            if ($error->getCode() === 1062) throw new OwnerError('That username or email is already in use.', 409);
            throw $error;
        }
    }
    ownerAudit($db, $id, $action, 'user', $id, []);
    return $action === 'change_password' ? 'Password updated.' : 'Profile saved.';
}

function ownerSaveFacilityProfile(mysqli $db, int $owner, int $facility): array
{
    $listing = ownerLockFacility($db, $owner, $facility);
    if (!in_array($listing['listing_status'], ['Active', 'Pending Approval'], true)) {
        throw new OwnerError('An Admin must reinstate this listing before its profile can change.', 409);
    }
    $name = ownerText('facility_name', 150);
    $address = ownerText('address', 500);
    $barangay = null;
    if (array_key_exists('barangay_id', $_POST)) {
        $barangay = ownerInteger($_POST['barangay_id']);
        ownerValidateBarangay($db, $barangay);
    }
    $contact = trim(postString('contact_number'));
    $description = trim(postString('description'));
    if (($contact !== '' && !preg_match('/\A[+()0-9 .-]{7,20}\z/', $contact))
        || !mb_check_encoding($description, 'UTF-8') || mb_strlen($description) > 2000) {
        throw new OwnerError('Enter a valid contact number and description.', 400);
    }
    $db->execute_query('UPDATE facilities SET facility_name=?,barangay_id=COALESCE(?,barangay_id),address=?,contact_number=?,description=? WHERE facility_id=?',
        [$name,$barangay,$address,$contact ?: null,$description ?: null,$facility]);
    $details = $barangay === null ? [] : ['barangay_id' => $barangay];
    if (array_key_exists('booking_rules', $_POST)) {
        $rules = is_string($_POST['booking_rules']) ? trim(str_replace(["\r\n", "\r"], "\n", $_POST['booking_rules'])) : null;
        if ($rules === null || !mb_check_encoding($rules, 'UTF-8') || mb_strlen($rules) > 600
            || preg_match('/[\x00-\x09\x0B-\x1F\x7F]/', $rules)) {
            throw new OwnerError('Enter facility rules of up to 600 characters, one rule per line.', 400);
        }
        $rules = implode("\n", array_filter(array_map('trim', explode("\n", $rules)), static fn (string $line): bool => $line !== ''));
        if (!playerHasColumn(playerSchemaCapabilities($db), 'facilities', 'booking_rules')) {
            throw new OwnerError('Facility booking rules require the database upgrade.', 503);
        }
        $db->execute_query('UPDATE facilities SET booking_rules=? WHERE facility_id=?', [$rules === '' ? null : $rules, $facility]);
        $details['booking_rules'] = $rules;
    }
    ownerAudit($db, $owner, 'save_facility_profile', 'facility', $facility, $details);
    return ['facility'=>$facility,'message'=>'Facility profile saved.'];
}
