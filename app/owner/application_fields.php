<?php

function ownerApplicationFields(): array
{
    $businessName = trim(postString('business_name'));
    $businessType = postString('business_type');
    $address = trim(postString('business_address'));
    $contact = trim(postString('contact_number'));
    if ($businessName === '' || !mb_check_encoding($businessName, 'UTF-8') || mb_strlen($businessName) > 150
        || !in_array($businessType, ['individual', 'company', 'community', 'other'], true)
        || $address === '' || !mb_check_encoding($address, 'UTF-8') || mb_strlen($address) > 500
        || $contact === '' || !preg_match('/\A[+()0-9 .-]{7,30}\z/', $contact)) {
        throw new InvalidArgumentException('Enter valid business details and a contact number.');
    }

    return [$businessName, $businessType, $address, $contact];
}
