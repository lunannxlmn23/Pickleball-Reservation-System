<?php

function barangayOptions(mysqli $db): array
{
    return $db->query('SELECT barangay_id, barangay_name FROM barangays ORDER BY barangay_name, barangay_id')
        ->fetch_all(MYSQLI_ASSOC);
}
