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
    $contact = trim(postString('contact_number'));
    $description = trim(postString('description'));
    if (($contact !== '' && !preg_match('/\A[+()0-9 .-]{7,20}\z/', $contact))
        || !mb_check_encoding($description, 'UTF-8') || mb_strlen($description) > 2000) {
        throw new OwnerError('Enter a valid contact number and description.', 400);
    }
    $db->execute_query('UPDATE facilities SET facility_name=?,address=?,contact_number=?,description=? WHERE facility_id=?',
        [$name,$address,$contact ?: null,$description ?: null,$facility]);
    ownerAudit($db, $owner, 'save_facility_profile', 'facility', $facility, []);
    return ['facility'=>$facility,'message'=>'Facility profile saved.'];
}
