<?php

function completeOwnerApplicationCondition(): string
{
    return "CHAR_LENGTH(TRIM(a.business_name)) > 0 AND a.business_type IS NOT NULL
        AND CHAR_LENGTH(TRIM(a.business_address)) > 0 AND CHAR_LENGTH(TRIM(a.contact_number)) > 0
        AND (SELECT COUNT(DISTINCT d.document_type) FROM owner_application_documents d
            WHERE d.application_id = a.application_id AND CHAR_LENGTH(TRIM(d.storage_key)) > 0
              AND d.document_type IN ('business','facility')) = 2";
}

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
