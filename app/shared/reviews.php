<?php

require_once __DIR__ . '/notifications.php';

final class ReviewError extends RuntimeException {}

function reviewText(string $field, int $limit, string $label, bool $optional = false): string
{
    $value = trim(postString($field));
    if ($value === '') {
        if ($optional) {
            return '';
        }
        throw new ReviewError("Enter $label of 1 to $limit characters.", 400);
    }
    if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $limit
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
        throw new ReviewError("Enter $label of 1 to $limit characters.", 400);
    }
    return $value;
}

function reviewEligible(mysqli $db, int $player, int $reservation): bool
{
    return (bool) $db->execute_query("SELECT 1 FROM reservations r
        WHERE r.reservation_id = ? AND r.player_id = ? AND r.reservation_status = 'Completed'
          AND r.completed_at <= UTC_TIMESTAMP() AND r.completed_at > UTC_TIMESTAMP() - INTERVAL 14 DAY
          AND NOT EXISTS (SELECT 1 FROM disputes d WHERE d.reservation_id = r.reservation_id)
          AND NOT EXISTS (SELECT 1 FROM reservation_reviews v WHERE v.reservation_id = r.reservation_id)",
        [$reservation, $player])->fetch_row();
}

function submitReservationReview(mysqli $db, int $player, int $reservation, int $rating, string $body): void
{
    if (!$db->execute_query("SELECT id FROM users WHERE id = ? AND role = 'player' AND account_status = 'Active' FOR UPDATE", [$player])->fetch_row()
        || !$db->execute_query('SELECT reservation_id FROM reservations WHERE reservation_id = ? AND player_id = ? FOR UPDATE',
            [$reservation, $player])->fetch_row()) {
        throw new ReviewError('Reservation not found.', 404);
    }
    if (!reviewEligible($db, $player, $reservation)) {
        throw new ReviewError('This reservation is no longer eligible for a review.', 409);
    }
    $db->execute_query('INSERT INTO reservation_reviews (reservation_id, rating, body) VALUES (?, ?, ?)',
        [$reservation, $rating, $body]);
}

function playerCourtRatings(mysqli $db, array $courtIds): array
{
    if (!$courtIds) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($courtIds), '?'));
    $rows = $db->execute_query("SELECT s.court_id, AVG(v.rating) AS rating, COUNT(*) AS review_count
        FROM reservation_reviews v JOIN reservations r ON r.reservation_id = v.reservation_id
        JOIN court_schedules s ON s.schedule_id = r.schedule_id
        WHERE s.court_id IN ($placeholders) AND r.reservation_status = 'Completed'
            AND NOT EXISTS (SELECT 1 FROM review_reports rr WHERE rr.review_id = v.review_id AND rr.decision = 'hidden')
            AND NOT EXISTS (SELECT 1 FROM disputes d WHERE d.reservation_id = r.reservation_id)
        GROUP BY s.court_id", $courtIds)->fetch_all(MYSQLI_ASSOC);
    return array_column($rows, null, 'court_id');
}

function ownerReviewRows(mysqli $db, int $owner, int $facility, int $page = 1, string $search = '', ?int $rating = null): array
{
    $from = "FROM reservation_reviews v JOIN reservations r ON r.reservation_id=v.reservation_id
        JOIN court_schedules s ON s.schedule_id=r.schedule_id JOIN courts c ON c.court_id=s.court_id
        JOIN facilities f ON f.facility_id=c.facility_id JOIN facility_owners a ON a.facility_id=f.facility_id
        LEFT JOIN review_reports q ON q.review_id=v.review_id
        WHERE a.owner_id=? AND a.facility_id=? AND a.assignment_status='Active'";
    $values = [$owner,$facility];
    if ($rating !== null) {
        $from .= " AND v.rating=? AND (q.decision IS NULL OR q.decision<>'hidden')";
        $values[] = $rating;
    }
    if ($search !== '') {
        $from .= " AND (LOCATE(?,c.court_name)>0 OR LOCATE(?,r.booking_reference)>0
            OR ((q.decision IS NULL OR q.decision<>'hidden') AND LOCATE(?,v.body)>0))";
        array_push($values,$search,$search,$search);
    }
    return ownerPage($db,$from,"v.review_id,v.rating,r.booking_reference,v.created_at,c.court_name,
        CASE WHEN q.decision='hidden' THEN NULL ELSE v.body END AS body,
        CASE WHEN q.decision='hidden' THEN NULL ELSE v.owner_reply END AS owner_reply,
        q.report_id,q.decision",'v.review_id DESC',$values,$page);
}

function ownerReviewAction(mysqli $db, int $owner, int $review, string $action, string $text): int
{
    $facility = $db->execute_query("SELECT c.facility_id FROM reservation_reviews v
        JOIN reservations r ON r.reservation_id=v.reservation_id JOIN court_schedules s ON s.schedule_id=r.schedule_id
        JOIN courts c ON c.court_id=s.court_id JOIN facility_owners a ON a.facility_id=c.facility_id
        WHERE v.review_id=? AND a.owner_id=? AND a.assignment_status='Active'", [$review, $owner])->fetch_row();
    if (!$facility) throw new ReviewError('Review not found.', 404);
    ownerLockFacility($db, $owner, (int) $facility[0]);
    $row = $db->execute_query('SELECT owner_reply FROM reservation_reviews WHERE review_id=? FOR UPDATE', [$review])->fetch_assoc();
    $report = $db->execute_query('SELECT report_id, decision FROM review_reports WHERE review_id=? FOR UPDATE', [$review])->fetch_assoc();
    if ($report && ($action === 'report_review' || $report['decision'] === 'hidden')) {
        throw new ReviewError('This review has already been reported or hidden.', 409);
    }
    if ($action === 'report_review') {
        $db->execute_query('INSERT INTO review_reports (review_id, reported_by, reason) VALUES (?, ?, ?)', [$review, $owner, $text]);
    } else {
        if ($row['owner_reply'] !== null) throw new ReviewError('An Owner reply has already been posted.', 409);
        $db->execute_query('UPDATE reservation_reviews SET owner_reply=?, replied_by=?, replied_at=UTC_TIMESTAMP() WHERE review_id=?',
            [$text, $owner, $review]);
    }
    return (int) $facility[0];
}
