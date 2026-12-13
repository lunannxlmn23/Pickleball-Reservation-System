<?php

require_once __DIR__ . '/owner_data.php';
denyDirectAccess(__FILE__);

function ownerFinancialReport(mysqli $db, int $owner, int $facility, bool $refunds, array $filters, int $size = 20): array
{
    // Both payments.reservation_id and refunds.payment_id are unique.
    $cancellationAudit = RESERVATION_CANCELLATION_AUDIT;
    $from = "FROM facility_owners a JOIN courts c ON c.facility_id=a.facility_id
        JOIN court_schedules s ON s.court_id=c.court_id JOIN reservations r ON r.schedule_id=s.schedule_id
        JOIN users u ON u.id=r.player_id LEFT JOIN payments p ON p.reservation_id=r.reservation_id
        LEFT JOIN refunds f ON f.payment_id=p.payment_id
        $cancellationAudit
        WHERE a.owner_id=? AND a.facility_id=? AND a.assignment_status='Active'";
    $values = [$owner,$facility];
    $opened = 'COALESCE(r.refund_required_at,r.cancelled_at,f.created_at,r.updated_at,r.created_at)';
    $completed = "COALESCE(r.refund_done_at,CASE WHEN f.refund_status='Completed' THEN f.processed_at END)";
    $due = RESERVATION_REFUND_DUE;
    $dueAmount = RESERVATION_REFUND_DUE_AMOUNT;
    $isCompleted = "(NOT $due AND (r.refund_done_at IS NOT NULL OR COALESCE(f.refund_status='Completed',FALSE)))";
    $received = RESERVATION_PAYMENT_RECEIVED;
    $paidRefund = RESERVATION_REFUND_PAID_AMOUNT;
    $overdue = "TIMESTAMPADD(DAY,COALESCE(r.overdue_refund_days_snapshot,7),$opened)<=UTC_TIMESTAMP()";
    $date = $refunds ? $opened : 'COALESCE(p.verified_at,p.submitted_at,p.created_at)';
    $from .= $refunds ? " AND ($due OR $isCompleted OR f.refund_id IS NOT NULL)" : ' AND p.payment_id IS NOT NULL';
    $month = new DateTimeImmutable('first day of this month midnight',new DateTimeZone('Asia/Manila'));
    $summary = ownerRows($db, "SELECT
        COUNT(CASE WHEN $due THEN 1 END) AS due,
        COALESCE(SUM($dueAmount),0) AS outstanding,
        COUNT(CASE WHEN $due AND $overdue THEN 1 END) AS overdue,
        COUNT(CASE WHEN $isCompleted THEN 1 END) AS completed,
        COUNT(CASE WHEN $received THEN 1 END) AS verified,
        COALESCE(SUM(CASE WHEN $received AND p.verified_at>=? AND p.verified_at<? THEN p.amount ELSE 0 END
            + CASE WHEN p.balance_verified_at>=? AND p.balance_verified_at<? THEN p.balance_paid_amount ELSE 0 END),0) AS month,
        COALESCE(SUM(CASE WHEN $received THEN " . RESERVATION_PAYMENT_TOTAL . " END),0)-COALESCE(SUM($paidRefund),0) AS net
        $from", [ownerUtc($month),ownerUtc($month->modify('+1 month')),ownerUtc($month),ownerUtc($month->modify('+1 month')),...$values])[0];
    if ($filters['search'] !== '') {
        $from .= ' AND (LOCATE(?,u.fullname)>0 OR LOCATE(?,r.booking_reference)>0 OR LOCATE(?,c.court_name)>0)';
        array_push($values,$filters['search'],$filters['search'],$filters['search']);
    }
    foreach (['from'=>'>=','to'=>'<'] as $key=>$operator) {
        if ($filters[$key] !== null) {
            $from .= " AND $date $operator ?";
            $values[] = ownerUtc($key === 'to' ? $filters[$key]->modify('+1 day') : $filters[$key]);
        }
    }
    $status = $filters['status'];
    if ($refunds && $status === 'Due') {
        $from .= " AND $due";
    } elseif ($refunds && $status === 'Completed') {
        $from .= " AND $isCompleted";
    } elseif (!$refunds && $status !== '') {
        $from .= ' AND p.payment_status=?';
        $values[] = $status;
    }
    $select = "r.reservation_id,r.booking_reference,u.fullname,c.court_name,p.payment_id," . RESERVATION_PAYMENT_TOTAL . " AS amount,p.payment_status,
        p.receipt_path,p.verified_at,f.refund_id,f.refund_status,COALESCE(r.cancellation_reason,f.refund_reason) AS reason,
        JSON_UNQUOTE(JSON_EXTRACT(cancellation.details, '$.category')) AS cancellation_category,
        $due AS refund_required,r.refund_reference,$opened AS opened,$completed AS completed,$isCompleted AS is_completed,
        ($overdue) AS overdue,
        COALESCE(($dueAmount), ($paidRefund)) AS refund_amount";
    return [$summary, ownerPage($db,$from,$select,"$date DESC,r.reservation_id DESC",$values,$filters['page'],$size)];
}
