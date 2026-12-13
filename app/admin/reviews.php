<?php

require_once __DIR__ . '/admin_data.php';
denyDirectAccess(__FILE__);

function adminReviewReports(mysqli $db, string $status): array
{
    $from = 'FROM review_reports q JOIN reservation_reviews v ON v.review_id=q.review_id
        JOIN reservations r ON r.reservation_id=v.reservation_id JOIN court_schedules s ON s.schedule_id=r.schedule_id
        JOIN courts c ON c.court_id=s.court_id JOIN facilities f ON f.facility_id=c.facility_id
        JOIN users u ON u.id=r.player_id JOIN users reporter ON reporter.id=q.reported_by WHERE 1=1';
    $args = [];
    if ($status === 'open') {
        $from .= ' AND q.decision IS NULL';
    } elseif ($status !== 'all') {
        $from .= ' AND q.decision=?';
        $args[] = $status;
    }
    return adminPage($db, $from, 'q.*,v.rating,v.body,v.owner_reply,r.booking_reference,
        c.court_name,f.facility_name,u.fullname AS reviewer,reporter.fullname AS reporter',
        'q.decision IS NOT NULL, q.created_at DESC, q.report_id DESC', $args, 'page');
}

function adminResolveReviewReport(mysqli $db, int $admin, int $report, string $decision, string $reason): string
{
    if (!in_array($decision, ['hidden','dismissed'], true)) {
        throw new AdminError('Choose a report decision.', 400);
    }
    $row = $db->execute_query('SELECT q.decision,q.reported_by,r.player_id FROM review_reports q
        JOIN reservation_reviews v ON v.review_id=q.review_id JOIN reservations r ON r.reservation_id=v.reservation_id
        WHERE q.report_id=? FOR UPDATE OF q', [$report])->fetch_assoc();
    if (!$row) throw new AdminError('Review report not found.', 404);
    if ($row['decision'] !== null) throw new AdminError('This report has already been resolved.', 409);
    $db->execute_query('UPDATE review_reports SET decision=?,resolved_by=?,resolved_at=UTC_TIMESTAMP(),moderation_reason=?
        WHERE report_id=?', [$decision, $admin, $reason, $report]);
    notifyUser($db, (int) $row['reported_by'], 'Your review report was resolved: ' . $decision . '.');
    if ($decision === 'hidden') {
        notifyUser($db, (int) $row['player_id'], 'An Admin hid your reservation review after moderation.');
    }
    return $decision === 'hidden' ? 'Review hidden.' : 'Report dismissed.';
}
