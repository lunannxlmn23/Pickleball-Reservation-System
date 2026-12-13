<?php

require_once __DIR__ . '/admin_data.php';
require_once __DIR__ . '/reviews.php';
require_once __DIR__ . '/../shared/refund_policy.php';
denyDirectAccess(__FILE__);

function adminOverview(mysqli $db): array
{
    $complete = adminCompleteApplication();
    $counts = adminRows($db, "SELECT
        (SELECT COUNT(*) FROM owner_applications a WHERE a.application_status = 'pending' AND $complete) AS pending,
        (SELECT COUNT(*) FROM facilities f WHERE f.listing_status = 'Active' AND EXISTS (
            SELECT 1 FROM facility_owners fo WHERE fo.facility_id = f.facility_id AND fo.assignment_status = 'Active')) AS live,
        (SELECT COUNT(*) FROM users WHERE role = 'player') AS players")[0];
    $applications = adminRows($db, "SELECT a.application_id, u.fullname, a.business_name FROM owner_applications a
        JOIN users u ON u.id = a.user_id WHERE a.application_status = 'pending' AND $complete
        ORDER BY a.application_date DESC, a.application_id DESC LIMIT 5");
    try {
        $latestReports = adminRows($db, "SELECT q.report_id, q.reason, q.created_at, f.facility_name, c.court_name,
            v.rating, reporter.fullname AS reporter
            FROM review_reports q
            JOIN reservation_reviews v ON v.review_id = q.review_id
            JOIN reservations r ON r.reservation_id = v.reservation_id
            JOIN court_schedules s ON s.schedule_id = r.schedule_id
            JOIN courts c ON c.court_id = s.court_id
            JOIN facilities f ON f.facility_id = c.facility_id
            JOIN users reporter ON reporter.id = q.reported_by
            WHERE q.decision IS NULL
            ORDER BY q.created_at DESC, q.report_id DESC LIMIT 5");
        $counts['reports'] = adminRows($db, 'SELECT COUNT(*) AS total FROM review_reports WHERE decision IS NULL')[0]['total'];
    } catch (mysqli_sql_exception $error) {
        if (!databaseSchemaError($error)) {
            throw $error;
        }
        error_log('PickleReserve Admin review report summary unavailable code=' . $error->getCode());
        $latestReports = null;
        $counts['reports'] = null;
    }
    return [$counts, $applications, $latestReports];
}

function adminPaymentsOverview(mysqli $db, ?int $facility): array
{
    $from = 'FROM facilities facility JOIN courts c ON c.facility_id = facility.facility_id
        JOIN court_schedules s ON s.court_id = c.court_id JOIN reservations r ON r.schedule_id = s.schedule_id
        LEFT JOIN payments p ON p.reservation_id = r.reservation_id
        LEFT JOIN refunds f ON f.payment_id = p.payment_id WHERE 1=1';
    $args = [];
    if ($facility !== null) {
        $from .= ' AND facility.facility_id = ?';
        $args[] = $facility;
    }
    $summary = adminRows($db, "SELECT COUNT(CASE WHEN p.payment_status = 'Paid' THEN 1 END) AS verified,
        COALESCE(SUM(CASE WHEN p.payment_status = 'Paid' THEN " . RESERVATION_PAYMENT_TOTAL . " END),0) AS amount,
        COUNT(CASE WHEN p.payment_status = 'Pending Verification' THEN 1 END) AS pending $from", $args)[0];
    $date = 'COALESCE(r.refund_required_at,r.cancelled_at,r.updated_at,r.created_at)';
    $age = "GREATEST(0,TIMESTAMPDIFF(DAY,$date,UTC_TIMESTAMP()))";
    $overdue = "$age >= COALESCE(r.overdue_refund_days_snapshot,7)";
    $due = $from . ' AND ' . RESERVATION_REFUND_DUE;
    $dueAmount = RESERVATION_REFUND_DUE_AMOUNT;
    try {
        $summary['overdue'] = adminRows($db, "SELECT facility.facility_name, COUNT(*) AS total $due AND $overdue
            GROUP BY facility.facility_id, facility.facility_name ORDER BY total DESC", $args);
        $refunds = adminPage($db, $due, "facility.facility_name, ($dueAmount) AS amount, $age AS age_days, ($overdue) AS overdue",
            "$date, r.reservation_id", $args, 'page');
    } catch (mysqli_sql_exception $error) {
        if (!databaseSchemaError($error)) {
            throw $error;
        }
        error_log('PickleReserve Admin refund overview unavailable code=' . $error->getCode());
        $summary['overdue'] = [];
        $refunds = null;
    }
    return [$summary, $refunds];
}

function adminAuditPage(mysqli $db): array
{
    $from = 'FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_id WHERE 1=1';
    $args = [];
    if (adminFilter('actor') !== '') {
        $from .= ' AND (LOCATE(?,u.fullname) OR CAST(a.actor_id AS CHAR) = ?)';
        $args = [adminFilter('actor'), adminFilter('actor')];
    }
    if (adminFilter('operation') !== '') {
        $from .= ' AND a.action_name = ?';
        $args[] = adminFilter('operation');
    }
    adminDateFilter($from, $args, 'a.created_at');
    return adminPage($db, $from, 'a.actor_id, u.fullname, a.action_name, a.target_type, a.target_id, a.details, a.created_at',
        'a.created_at DESC, a.log_id DESC', $args, 'page');
}

function adminModerateListing(mysqli $db, int $admin, int $facility, string $action, string $reason): string
{
    $listing = adminFacility($db, $facility, true);
    $suspend = $action === 'suspend_listing';
    $allowed = $suspend ? ['Active'] : ['Suspended', 'Rejected'];
    if (!in_array($listing['listing_status'], $allowed, true)) {
        throw new AdminError('The listing is no longer in the required state.', 409);
    }
    $db->execute_query('UPDATE facilities SET listing_status = ? WHERE facility_id = ?',
        [$suspend ? 'Suspended' : 'Active', $facility]);
    $owners = adminRows($db, "SELECT owner_id FROM facility_owners WHERE facility_id = ? AND assignment_status = 'Active'", [$facility]);
    foreach ($owners as $owner) {
        notifyUser($db, (int) $owner['owner_id'], ($suspend ? 'Facility suspended: ' : 'Facility reinstated: ')
            . $listing['facility_name'] . '. Reason: ' . $reason);
    }
    if ($suspend) {
        $rows = adminRows($db, "SELECT r.reservation_id, r.player_id, r.booking_reference, r.reservation_status
            FROM courts c JOIN court_schedules s ON s.court_id = c.court_id
            JOIN reservations r ON r.active_schedule_id = s.schedule_id
            WHERE c.facility_id = ? AND s.start_time > UTC_TIMESTAMP()
              AND r.reservation_status IN ('Held','Confirmed') FOR UPDATE OF r", [$facility]);
        foreach ($rows as $row) {
            $id = (int) $row['reservation_id'];
            $refund = $row['reservation_status'] === 'Confirmed';
            $db->execute_query("UPDATE reservations SET reservation_status = 'Cancelled', cancelled_by = 'admin',
                cancellation_reason = ?, cancelled_at = UTC_TIMESTAMP(), hold_expires_at = NULL,
                refund_required = ?, refund_required_at = IF(? = 1, UTC_TIMESTAMP(), NULL)
                WHERE reservation_id = ?", [$reason, (int) $refund, (int) $refund, $id]);
            adminAudit($db, $admin, 'listing_cancel_reservation', 'reservation', $id,
                ['reason' => $reason, 'previous_status' => $row['reservation_status'], 'refund_required' => $refund]);
            notifyUser($db, (int) $row['player_id'], 'Booking ' . $row['booking_reference'] . ' was cancelled because its facility was suspended.'
                . ($refund ? ' A full refund is required.' : ''));
        }
    }
    return $suspend ? 'Facility suspended.' : 'Facility reinstated.';
}

function adminDisputes(mysqli $db, ?int $id = null, bool $latest = false): array
{
    $from = 'FROM disputes d JOIN reservations r ON r.reservation_id = d.reservation_id
        JOIN users p ON p.id = r.player_id JOIN court_schedules s ON s.schedule_id = r.schedule_id
        JOIN courts c ON c.court_id = s.court_id JOIN facilities f ON f.facility_id = c.facility_id';
    if ($id !== null) {
        $from .= ' ' . RESERVATION_CANCELLATION_AUDIT . ' LEFT JOIN payments pay ON pay.reservation_id = r.reservation_id
            LEFT JOIN refunds rf ON rf.payment_id = pay.payment_id AND rf.refund_status = \'Completed\'
            LEFT JOIN attendance t ON t.reservation_id = r.reservation_id
            LEFT JOIN users actor ON actor.id = COALESCE(r.no_show_confirmed_by, r.completed_by)
            LEFT JOIN users cancellation_actor ON cancellation_actor.id = (
                SELECT al.actor_id FROM audit_logs al WHERE al.target_type = \'reservation\'
                  AND al.target_id = r.reservation_id AND al.action_name IN (\'cancel_reservation\',\'listing_cancel_reservation\',\'court_disable_cancel\')
                ORDER BY al.log_id DESC LIMIT 1)
            WHERE d.dispute_id = ?';
        return adminRows($db, "SELECT d.*, p.fullname, f.facility_name, c.court_name, r.booking_reference, r.reservation_status,
            r.refund_required, r.refund_done_at, r.refund_reference, rf.refund_id AS completed_refund_id,
            r.cancellation_reason, cancellation.details AS cancellation_details,
            s.start_time, s.end_time, t.check_in, t.check_out,
            COALESCE(actor.fullname, cancellation_actor.fullname) AS result_actor,
            COALESCE(r.no_show_confirmed_at,r.completed_at,r.cancelled_at) AS result_time,
            pay.payment_status, (pay.amount + pay.balance_paid_amount) AS amount, pay.receipt_path IS NOT NULL AS has_receipt
            $from", [$id])[0] ?? throw new AdminError('Dispute not found.', 404);
    }
    $select = 'd.dispute_id, d.created_at, d.decision, p.fullname, f.facility_name';
    if ($latest) {
        return adminRows($db, "SELECT $select $from WHERE d.decision IS NULL ORDER BY d.created_at DESC, d.dispute_id DESC LIMIT 5");
    }
    return adminPage($db, $from, $select, 'd.decision IS NOT NULL, d.created_at DESC, d.dispute_id DESC', [], 'page');
}

function adminDecideDispute(mysqli $db, int $admin, int $id, string $decision, string $reason): string
{
    if (!in_array($decision, ['uphold', 'overturn_no_show', 'require_refund'], true)) {
        throw new AdminError('Choose a dispute decision.', 400);
    }
    $target = adminRows($db, 'SELECT c.facility_id, d.reservation_id FROM disputes d
        JOIN reservations r ON r.reservation_id = d.reservation_id JOIN court_schedules s ON s.schedule_id = r.schedule_id
        JOIN courts c ON c.court_id = s.court_id WHERE d.dispute_id = ?', [$id])[0] ?? null;
    if (!$target) {
        throw new AdminError('Dispute not found.', 404);
    }
    adminFacility($db, (int) $target['facility_id'], true);
    $reservationId = (int) $target['reservation_id'];
    $row = adminRows($db, 'SELECT player_id, reservation_status, cancelled_by, refund_done_at, no_show_confirmed_by FROM reservations WHERE reservation_id = ? FOR UPDATE',
        [$reservationId])[0];
    $dispute = adminRows($db, 'SELECT decision FROM disputes WHERE dispute_id = ? FOR UPDATE', [$id])[0];
    if ($dispute['decision'] !== null || ($decision === 'overturn_no_show' && $row['reservation_status'] !== 'No-Show')) {
        throw new AdminError('This decision is no longer available.', 409);
    }
    $payment = adminRows($db, "SELECT payment_status FROM payments WHERE reservation_id = ? FOR UPDATE", [$reservationId])[0] ?? null;
    $refund = $decision === 'require_refund' || ($decision === 'overturn_no_show' && $payment !== null);
    $ownerBalance = null;
    if ($decision === 'require_refund' && $row['cancelled_by'] === 'owner') {
        $balance = adminRows($db, 'SELECT (' . RESERVATION_OWNER_REFUND_BALANCE . ') AS balance
            FROM reservations r LEFT JOIN payments p ON p.reservation_id=r.reservation_id
            LEFT JOIN refunds f ON f.payment_id=p.payment_id WHERE r.reservation_id=? FOR UPDATE', [$reservationId])[0]['balance'];
        $refund = $row['refund_done_at'] === null && (float) $balance > 0;
        $ownerBalance = $refund ? $balance : '0.00';
    }
    if ($decision === 'overturn_no_show') {
        $db->execute_query("UPDATE reservations SET reservation_status = 'Cancelled', cancelled_by = 'admin',
            cancelled_at = UTC_TIMESTAMP(), cancellation_reason = ? WHERE reservation_id = ?", [$reason, $reservationId]);
    }
    if ($refund) {
        $db->execute_query('UPDATE reservations SET refund_required_at = COALESCE(refund_required_at, cancelled_at, UTC_TIMESTAMP()),
            refund_required = 1 WHERE reservation_id = ?', [$reservationId]);
    }
    $db->execute_query('UPDATE disputes SET decision = ?, decision_reason = ?, decided_by = ?, decided_at = UTC_TIMESTAMP()
        WHERE dispute_id = ?', [$decision, $reason, $admin, $id]);
    $notification = 'Dispute #' . $id . ' decision: ' . str_replace('_', ' ', $decision) . '. Reason: ' . $reason;
    if ($ownerBalance !== null) {
        $notification .= $refund ? '. Refund due: PHP ' . $ownerBalance . '.' : '. No monetary refund balance remains.';
    }
    notifyUser($db, (int) $row['player_id'], $notification);
    $owners = adminRows($db, "SELECT owner_id FROM facility_owners WHERE facility_id = ? AND assignment_status = 'Active'
        UNION SELECT id FROM users WHERE id = ? AND role = 'owner'", [$target['facility_id'], $row['no_show_confirmed_by']]);
    foreach ($owners as $owner) {
        notifyUser($db, (int) $owner['owner_id'], $notification);
    }
    if ($decision !== 'uphold' || $row['cancelled_by'] === 'owner') {
        adminAudit($db, $admin, $decision, 'reservation', $reservationId, ['reason' => $reason, 'dispute_id' => $id, 'refund_required' => $refund]
            + ($ownerBalance !== null ? ['refund_due_amount' => $ownerBalance] : []));
    }
    return 'Dispute decision recorded.';
}

function adminExecuteAction(mysqli $db, int $adminId): string
{
    $action = postString('action');
    $fields = match ($action) {
        'edit_profile' => ['id', 'fullname', 'username', 'email'],
        'approve_application' => ['id'],
        'repair_application_assignment' => ['id', 'barangay_id', 'facility_type', 'facility_address', 'reason'],
        'reject_application', 'suspend_user', 'reactivate_user' => ['id', 'reason'],
        'suspend_listing', 'reinstate_listing' => ['id', 'reason'],
        'decide_dispute', 'resolve_review_report' => ['id', 'decision', 'reason'],
        'assign_owner' => ['id', 'owner_id', 'reason'],
        'deactivate_assignment' => ['id', 'facility_id', 'reason'],
        'change_password' => ['id', 'current_password', 'new_password', 'confirm_password'],
        'save_platform_settings' => array_keys(ADMIN_RULE_LIMITS),
        default => throw new AdminError('This Admin action is unavailable.', 400),
    };
    if (array_diff(array_keys($_POST), ['action', 'csrf_token', ...$fields])) {
        throw new AdminError('Unexpected Admin request fields.', 400);
    }
    $id = match ($action) {
        'save_platform_settings' => null,
        'change_password' => $adminId,
        default => adminId($_POST['id'] ?? null),
    };
    $reason = in_array('reason', $fields, true) ? adminText('reason', 500) : str_replace('_', ' ', $action);
    $message = match ($action) {
        'edit_profile' => adminEditProfile($db, $id),
        'approve_application' => adminReviewApplication($db, $adminId, $id, true),
        'repair_application_assignment' => adminReviewApplication($db, $adminId, $id, true, true),
        'suspend_listing', 'reinstate_listing' => adminModerateListing($db, $adminId, $id, $action, $reason),
        'decide_dispute' => adminDecideDispute($db, $adminId, $id, postString('decision'), $reason),
        'resolve_review_report' => adminResolveReviewReport($db, $adminId, $id, postString('decision'), $reason),
        'reject_application' => adminReviewApplication($db, $adminId, $id, false),
        'suspend_user', 'reactivate_user' => adminChangeUserStatus($db, $adminId, $id, $action === 'suspend_user'),
        'change_password' => adminChangePassword($db, $adminId),
        'assign_owner' => adminAssignOwner($db, $id, adminId($_POST['owner_id'] ?? null)),
        'deactivate_assignment' => adminDeactivateAssignment($db, adminId($_POST['facility_id'] ?? null), $id),
        'save_platform_settings' => adminSaveSettings($db, $adminId),
    };
    $targetType = match ($action) {
        'approve_application', 'reject_application', 'repair_application_assignment' => 'owner_application',
        'suspend_listing', 'reinstate_listing' => 'facility_listing',
        'decide_dispute' => 'dispute',
        'resolve_review_report' => 'review_report',
        'assign_owner', 'deactivate_assignment' => 'facility_owner_assignment',
        'edit_profile', 'change_password', 'suspend_user', 'reactivate_user' => 'user',
        default => 'platform_settings',
    };
    $auditDetails = ['reason' => $reason];
    if (in_array($action, ['decide_dispute', 'resolve_review_report'], true)) {
        $auditDetails['decision'] = postString('decision');
    }
    if ($action === 'save_platform_settings') {
        $auditDetails['settings'] = adminSettings($db);
    }
    if ($action === 'assign_owner') {
        $auditDetails['owner_id'] = adminId($_POST['owner_id']);
    }
    if ($action === 'deactivate_assignment') {
        $auditDetails['facility_id'] = adminId($_POST['facility_id']);
    }
    adminAudit($db, $adminId, $action, $targetType, $id, $auditDetails);
    return $message;
}
