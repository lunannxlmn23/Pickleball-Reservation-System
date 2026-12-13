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
const RESERVATION_PAYMENT_TOTAL = '(p.amount + p.balance_paid_amount)';
const RESERVATION_VERIFIED_PAYMENT = "CASE WHEN p.verified_at IS NOT NULL AND p.verified_by IS NOT NULL
    AND p.payment_status IN ('Paid','Refund Pending','Refunded') THEN " . RESERVATION_PAYMENT_TOTAL . ' ELSE 0 END';
const RESERVATION_RECORDED_REFUND = "CASE WHEN f.refund_status='Completed' THEN f.refund_amount
    WHEN p.payment_status='Refunded' THEN (" . RESERVATION_VERIFIED_PAYMENT . ") ELSE 0 END";
const RESERVATION_OWNER_REFUND_BALANCE = 'GREATEST((' . RESERVATION_VERIFIED_PAYMENT . ') - (' . RESERVATION_RECORDED_REFUND . '), 0)';
const RESERVATION_REFUND_DUE = "(r.refund_required=1 AND r.refund_done_at IS NULL AND CASE
    WHEN (" . RESERVATION_VERIFIED_PAYMENT . ")>0 OR r.cancelled_by='owner' THEN " . RESERVATION_OWNER_REFUND_BALANCE . ">0
    ELSE NOT COALESCE(f.refund_status='Completed',FALSE) END)";
const RESERVATION_REFUND_DUE_AMOUNT = 'CASE WHEN ' . RESERVATION_REFUND_DUE . ' THEN CASE
    WHEN (' . RESERVATION_VERIFIED_PAYMENT . ")>0 OR r.cancelled_by='owner' THEN " . RESERVATION_OWNER_REFUND_BALANCE . '
    WHEN ' . RESERVATION_PAYMENT_RECEIVED . ' THEN p.amount END END';
const RESERVATION_REFUND_PAID_AMOUNT = 'CASE WHEN r.refund_done_at IS NOT NULL
    AND (' . RESERVATION_VERIFIED_PAYMENT . ')>0 THEN (' . RESERVATION_VERIFIED_PAYMENT . ")
    WHEN f.refund_status='Completed' THEN f.refund_amount
    WHEN p.payment_status='Refunded' OR (r.refund_done_at IS NOT NULL AND " . RESERVATION_PAYMENT_RECEIVED . ') THEN p.amount END';
const RESERVATION_REFUND_PENDING = "(r.refund_done_at IS NULL AND (" . RESERVATION_REFUND_DUE . " OR f.refund_status IN ('Pending','Processing')))";

const RESERVATION_BALANCE_TO_VERIFY = "CASE WHEN r.reservation_status IN ('Confirmed','Checked In','Completed')
    AND p.payment_status='Paid' AND p.verified_at IS NOT NULL AND p.verified_by IS NOT NULL
    AND p.balance_verified_at IS NULL AND p.amount > 0 AND r.agreed_amount > p.amount
    AND r.refund_required=0 AND r.refund_done_at IS NULL AND COALESCE(f.refund_status,'') NOT IN ('Pending','Processing','Completed')
    THEN r.agreed_amount - p.amount END";

function reservationPaymentLabel(array $booking): string
{
    $paid = (float) ($booking['verified_payment'] ?? 0);
    $refunded = (float) ($booking['refund_paid_amount'] ?? 0);
    $total = $booking['agreed_amount'] ?? null;
    $paymentStatus = $booking['payment_status'] ?? null;
    return match (true) {
        $refunded > 0 && $paid > 0 && $refunded >= $paid => 'Refunded',
        $refunded > 0 && $paid > 0 => 'Partially Refunded',
        !empty($booking['refund_pending']) => 'Refund Pending',
        $refunded > 0 || !empty($booking['refund_done_at']) => 'Refund Recorded',
        $paymentStatus === 'Refunded' || $paymentStatus === 'Refund Pending' => $paymentStatus,
        !empty($booking['demo_paid_at']) => ($booking['cancelled_by'] ?? null) === 'player'
            ? 'Test Refund Requested' : 'Deposit Paid (Test)',
        $total !== null && (float) $total === 0.0 => 'No Payment Required',
        $paid > 0 && $total !== null && $paid >= (float) $total => 'Paid in Full',
        $paid > 0 && $total !== null => 'Deposit Verified',
        $paymentStatus === 'Paid' && $paid === 0.0 => 'Payment Recorded',
        default => $paymentStatus ?? 'Unpaid',
    };
}

function reservationRefundCutoff(string $start): string
{
    return (new DateTimeImmutable($start, new DateTimeZone('UTC')))
        ->modify('+' . RESERVATION_REFUND_GRACE_MINUTES . ' minutes')->format('Y-m-d H:i:s');
}

function reservationRefundEligible(string $status, ?string $checkIn, bool $depositPaid, string $start, string $now): bool
{
    return $status === 'Confirmed' && $checkIn === null && $depositPaid && $now < reservationRefundCutoff($start);
}
