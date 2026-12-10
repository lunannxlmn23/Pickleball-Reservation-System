<?php

require_once __DIR__ . '/auth.php';
denyDirectAccess(__FILE__);

const RESERVATION_REFUND_GRACE_MINUTES = 15;

function reservationRefundCutoff(string $start): string
{
    return (new DateTimeImmutable($start, new DateTimeZone('UTC')))
        ->modify('+' . RESERVATION_REFUND_GRACE_MINUTES . ' minutes')->format('Y-m-d H:i:s');
}

function reservationRefundEligible(string $status, ?string $checkIn, bool $depositPaid, string $start, string $now): bool
{
    return $status === 'Confirmed' && $checkIn === null && $depositPaid && $now < reservationRefundCutoff($start);
}
