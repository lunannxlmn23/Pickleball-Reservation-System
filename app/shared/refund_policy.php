<?php

require_once __DIR__ . '/auth.php';
denyDirectAccess(__FILE__);

const RESERVATION_REFUND_GRACE_MINUTES = 15;
const RESERVATION_CANCELLATION_CATEGORIES = [
    'facility' => 'Facility or Equipment Issue',
    'owner' => 'Owner-Related Cancellation',
    'misconduct' => 'Player Misconduct',
    'other' => 'Other Reason',
];
const RESERVATION_RULES_SEPARATOR = "\n\nFacility rules disclosed before booking:\n";
const RESERVATION_CANCELLATION_AUDIT = "LEFT JOIN audit_logs cancellation ON cancellation.log_id = (
    SELECT al.log_id FROM audit_logs al WHERE al.target_type='reservation' AND al.target_id=r.reservation_id
        AND al.action_name IN ('cancel_reservation','court_disable_cancel') ORDER BY al.log_id DESC LIMIT 1)";

function reservationDisclosedRules(?string $snapshot): array
{
    $rules = explode(RESERVATION_RULES_SEPARATOR, $snapshot ?? '', 2)[1] ?? '';
    return $rules === '' ? [] : explode("\n", $rules);
}
// Expressions use the reservation, payment, and refund aliases r, p, and f.
const RESERVATION_PAYMENT_RECEIVED = "(p.payment_status='Paid' OR (p.payment_status IN ('Refunded','Refund Pending') AND p.verified_at IS NOT NULL))";
const RESERVATION_VERIFIED_PAYMENT = "CASE WHEN p.verified_at IS NOT NULL AND p.verified_by IS NOT NULL
    AND p.payment_status IN ('Paid','Refund Pending','Refunded') THEN p.amount ELSE 0 END";
const RESERVATION_RECORDED_REFUND = "CASE WHEN f.refund_status='Completed' THEN f.refund_amount
    WHEN p.payment_status='Refunded' THEN (" . RESERVATION_VERIFIED_PAYMENT . ") ELSE 0 END";
const RESERVATION_OWNER_REFUND_BALANCE = 'GREATEST((' . RESERVATION_VERIFIED_PAYMENT . ') - (' . RESERVATION_RECORDED_REFUND . '), 0)';
const RESERVATION_REFUND_DUE = "(r.refund_required=1 AND r.refund_done_at IS NULL AND CASE
    WHEN r.cancelled_by='owner' THEN " . RESERVATION_OWNER_REFUND_BALANCE . ">0
    ELSE NOT COALESCE(f.refund_status='Completed',FALSE) END)";
const RESERVATION_REFUND_DUE_AMOUNT = 'CASE WHEN ' . RESERVATION_REFUND_DUE . " THEN CASE
    WHEN r.cancelled_by='owner' THEN " . RESERVATION_OWNER_REFUND_BALANCE . '
    WHEN ' . RESERVATION_PAYMENT_RECEIVED . ' THEN p.amount END END';
const RESERVATION_REFUND_PAID_AMOUNT = "CASE WHEN r.cancelled_by='owner' AND r.refund_done_at IS NOT NULL
    AND (" . RESERVATION_VERIFIED_PAYMENT . ")>0 THEN (" . RESERVATION_VERIFIED_PAYMENT . ")
    WHEN f.refund_status='Completed' THEN f.refund_amount
    WHEN r.refund_done_at IS NOT NULL AND " . RESERVATION_PAYMENT_RECEIVED . ' THEN p.amount END';

function reservationRefundCutoff(string $start): string
{
    return (new DateTimeImmutable($start, new DateTimeZone('UTC')))
        ->modify('+' . RESERVATION_REFUND_GRACE_MINUTES . ' minutes')->format('Y-m-d H:i:s');
}

function reservationRefundEligible(string $status, ?string $checkIn, bool $depositPaid, string $start, string $now): bool
{
    return $status === 'Confirmed' && $checkIn === null && $depositPaid && $now < reservationRefundCutoff($start);
}
