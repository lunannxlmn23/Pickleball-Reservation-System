<?php

function takeRequestAllowance(mysqli $db, string $scope, string $subject, int $seconds, int $limit): bool
{
    $window = intdiv(time(), $seconds);
    $hash = hash('sha256', $subject);
    try {
        $db->execute_query('INSERT INTO request_rate_limits (scope,subject_hash,window_number,attempts)
            VALUES (?,?,?,LAST_INSERT_ID(1))
            ON DUPLICATE KEY UPDATE attempts=LAST_INSERT_ID(LEAST(attempts+1, ?))',
            [$scope, $hash, $window, $limit + 1]);
    } catch (mysqli_sql_exception $error) {
        if ($error->getCode() === 1146) {
            // Preserve the earlier deployment until its separate migration is applied.
            return true;
        }
        throw $error;
    }
    return (int) $db->insert_id <= $limit;
}
