<?php

require_once __DIR__ . '/../shared/auth.php';
require_once __DIR__ . '/../shared/barangays.php';
require_once __DIR__ . '/../shared/refund_policy.php';
denyDirectAccess(__FILE__);

final class PlayerError extends RuntimeException {}

// Normal receipt submissions move Held to Pending atomically. Keep older
// Held rows with payment evidence from being released as unpaid holds.
const RESERVATION_HOLD_PROTECTED = "EXISTS (SELECT 1 FROM payments p WHERE p.reservation_id = r.reservation_id
    AND (p.payment_status = 'Paid' OR (p.payment_status = 'Pending Verification'
        AND p.receipt_path <> '' AND p.submitted_at < r.hold_expires_at
        AND p.amount = r.deposit_amount_snapshot)))";

function playerAmountCents(string $amount): int
{
    if (!preg_match('/\A(\d{1,8})\.(\d{2})\z/', $amount, $parts)) {
        throw new PlayerError('The court rate is invalid.', 409);
    }
    return ((int) $parts[1] * 100) + (int) $parts[2];
}

function playerDepositCents(int $rateCents, int $percent): int
{
    if ($rateCents < 0 || $percent < 20 || $percent > 100) {
        throw new PlayerError('The deposit settings are invalid.', 409);
    }
    return intdiv(($rateCents * $percent) + 50, 100);
}

function playerFormatMoneyCents(int $cents): string
{
    if ($cents < 0) {
        throw new PlayerError('The amount cannot be negative.', 409);
    }
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

function playerDb(): mysqli
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require __DIR__ . '/../../config/database.php';
    $conn->set_charset('utf8mb4');
    $conn->query("SET SESSION time_zone = '+00:00'");
    return $conn;
}

function playerId(mysqli $db): int
{
    startAuthSession();
    $id = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new PlayerError('Sign in to view your bookings.', 401);
    }
    $account = $db->execute_query("SELECT id FROM users WHERE id = ? AND role = 'player' AND account_status = 'Active'", [$id])->fetch_assoc();
    if (!$account) {
        throw new PlayerError('Player access is required.', 403);
    }
    return (int) $id;
}

function playerManilaDate(mixed $value): DateTimeImmutable
{
    $date = is_string($value) && !str_contains($value, "\0")
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Manila')) : false;
    if (!$date || $date->format('Y-m-d') !== $value) {
        throw new PlayerError('Choose a valid play date.', 400);
    }
    return $date;
}

function playerSchemaCapabilities(mysqli $db): array
{
    $rows = $db->query("SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME IN ('reservations', 'courts', 'court_photos', 'court_schedules', 'platform_settings', 'disputes',
                'facility_payment_instructions', 'player_notification_preferences', 'reservation_reviews', 'review_reports',
                'paymongo_demo_checkouts', 'payments', 'facilities')")->fetch_all(MYSQLI_ASSOC);
    $columns = [];
    foreach ($rows as $row) {
        $columns[$row['TABLE_NAME']][$row['COLUMN_NAME']] = $row['COLUMN_TYPE'];
    }
    $required = ['agreed_amount', 'hold_expires_at', 'hourly_rate_snapshot', 'deposit_percent_snapshot',
        'deposit_amount_snapshot', 'cancellation_policy_snapshot', 'active_schedule_id'];
    $bookingReady = isset($columns['platform_settings']['setting_key'], $columns['platform_settings']['setting_value'])
        && str_contains($columns['reservations']['reservation_status'] ?? '', "'Held'");
    foreach ($required as $column) {
        $bookingReady = $bookingReady && isset($columns['reservations'][$column]);
    }
    return ['columns' => $columns, 'booking_ready' => $bookingReady];
}

function playerHasColumn(array $schema, string $table, string $column): bool
{
    return isset($schema['columns'][$table][$column]);
}

function playerRefundRequestsAvailable(array $schema): bool
{
    return str_contains($schema['columns']['reservations']['cancelled_by'] ?? '', "'player'")
        && playerHasColumn($schema, 'reservations', 'refund_required_at')
        && playerHasColumn($schema, 'reservations', 'refund_done_at');
}

function playerBookingRulesToken(int $slot, string $rules): string
{
    return hash_hmac('sha256', $slot . "\n" . $rules, $_SESSION['booking_rules_key']);
}

function playerReservationAudit(mysqli $db, ?int $actor, string $action, int $reservationId, ?string $previous, string $status): void
{
    $db->execute_query("INSERT INTO audit_logs (actor_id, action_name, target_type, target_id, details, created_at)
        VALUES (?, ?, 'reservation', ?, ?, UTC_TIMESTAMP())", [$actor, $action, $reservationId, json_encode([
            'previous_status' => $previous, 'status' => $status, 'source' => $actor === null ? 'system' : 'player',
        ], JSON_THROW_ON_ERROR)]);
}

function playerRules(mysqli $db, ?array $schema = null): array
{
    $schema ??= playerSchemaCapabilities($db);
    $settingsAvailable = playerHasColumn($schema, 'platform_settings', 'setting_key')
        && playerHasColumn($schema, 'platform_settings', 'setting_value');
    $rows = $settingsAvailable
        ? $db->query('SELECT setting_key, setting_value FROM platform_settings')->fetch_all(MYSQLI_ASSOC)
        : [];
    $settings = array_column($rows, 'setting_value', 'setting_key');
    $rules = [
        'slot_hold_minutes' => (int) ($settings['slot_hold_minutes'] ?? 15),
        'deposit_min_percent' => (int) ($settings['deposit_min_percent'] ?? 20),
        'deposit_max_percent' => (int) ($settings['deposit_max_percent'] ?? 100),
        'default_deposit_percent' => (int) ($settings['default_deposit_percent'] ?? 20),
        'cancellation_window_hours' => (int) ($settings['cancellation_window_hours'] ?? 24),
        'default_no_show_grace_minutes' => (int) ($settings['default_no_show_grace_minutes'] ?? 15),
        'dispute_window_hours' => (int) ($settings['dispute_window_hours'] ?? 48),
        'overdue_refund_days' => (int) ($settings['overdue_refund_days'] ?? 7),
        'settings_available' => $settingsAvailable,
    ];
    if ($rules['slot_hold_minutes'] < 1 || $rules['slot_hold_minutes'] > 60
        || $rules['deposit_min_percent'] < 20 || $rules['deposit_max_percent'] > 100
        || $rules['deposit_min_percent'] > $rules['deposit_max_percent']
        || $rules['default_deposit_percent'] < $rules['deposit_min_percent']
        || $rules['default_deposit_percent'] > $rules['deposit_max_percent']
        || $rules['cancellation_window_hours'] < 0 || $rules['cancellation_window_hours'] > 720) {
        throw new PlayerError('The booking settings are invalid. Contact an Admin.', 503);
    }
    return $rules;
}

function playerCalendarCondition(array $schema): string
{
    if (!playerHasColumn($schema, 'court_schedules', 'calendar_closed')
        || !playerHasColumn($schema, 'courts', 'weekly_hours_configured')) {
        return '1 = 1';
    }
    // Philippine time is UTC+08:00. Use an offset so MySQL needs no time-zone tables.
    $local = "CONVERT_TZ(s.start_time, '+00:00', '+08:00')";
    $minute = "(HOUR($local) * 60 + MINUTE($local))";
    $wholeHour = "MOD($minute, 60) = 0 AND SECOND($local) = 0";
    return "CASE
        WHEN EXISTS (SELECT 1 FROM court_date_hours d WHERE d.court_id = c.court_id AND d.local_date = DATE($local))
        THEN EXISTS (SELECT 1 FROM court_date_hours d WHERE d.court_id = c.court_id AND d.local_date = DATE($local)
            AND d.opens_minute <= $minute AND d.closes_minute >= $minute + 60 AND $wholeHour)
        WHEN c.weekly_hours_configured = 1
        THEN EXISTS (SELECT 1 FROM court_weekly_hours w WHERE w.court_id = c.court_id AND w.weekday = WEEKDAY($local) + 1
            AND w.opens_minute <= $minute AND w.closes_minute >= $minute + 60 AND $wholeHour)
        ELSE s.calendar_closed = 0
        END";
}

// Candidate slot s may overlap a legacy or off-grid slot on the same court.
function playerSlotHasConflict(array $schema, bool $lock = false): string
{
    $holdExpiry = playerHasColumn($schema, 'reservations', 'hold_expires_at')
        ? "(r.reservation_status <> 'Held' OR r.hold_expires_at IS NULL OR r.hold_expires_at > UTC_TIMESTAMP())"
        : "r.reservation_status <> 'Held'";
    if (playerHasColumn($schema, 'reservations', 'hold_expires_at') && playerHasColumn($schema, 'reservations', 'deposit_amount_snapshot')
        && playerHasColumn($schema, 'payments', 'receipt_path') && playerHasColumn($schema, 'payments', 'submitted_at')) {
        $holdExpiry = "($holdExpiry OR " . RESERVATION_HOLD_PROTECTED . ')';
    }
    return "EXISTS (SELECT 1 FROM court_schedules booked JOIN reservations r ON r.schedule_id=booked.schedule_id
        WHERE booked.court_id=s.court_id AND booked.start_time<s.end_time AND booked.end_time>s.start_time
            AND booked.end_time>UTC_TIMESTAMP()
            AND ((r.reservation_status IN ('Pending','Approved','Confirmed','Checked In','Held') AND $holdExpiry)
                OR r.reservation_status='Completed')" . ($lock ? ' LIMIT 1 FOR UPDATE OF r' : '') . ')';
}

function playerAvailableSlots(mysqli $db, string $search, DateTimeImmutable $day, array $schema,
    string $type = '', ?int $court = null, ?DateTimeImmutable $through = null, ?int $barangay = null,
    bool $allUpcoming = false): array
{
    $start = $day->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $end = ($through ?? $day->modify('+1 day'))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $depositColumn = playerHasColumn($schema, 'courts', 'deposit_percent') ? 'c.deposit_percent' : 'NULL';
    $photoColumn = playerHasColumn($schema, 'courts', 'photo_path') ? 'c.photo_path' : 'NULL';
    $calendar = playerCalendarCondition($schema);
    $conflict = playerSlotHasConflict($schema);
    $bookingRules = playerHasColumn($schema, 'facilities', 'booking_rules') ? 'f.booking_rules' : 'NULL';
    $dateRange = $allUpcoming ? 's.start_time >= ?' : 's.start_time >= ? AND s.start_time < ?';
    $sql = "SELECT f.facility_id, f.facility_name, c.address, f.description, f.facility_type, b.barangay_name,
            c.court_id, c.court_name, c.hourly_rate, $depositColumn AS deposit_percent, $photoColumn AS photo_path, $bookingRules AS booking_rules,
            s.schedule_id, s.start_time, s.end_time
        FROM facilities f
        JOIN courts c ON c.facility_id = f.facility_id AND c.court_status = 'Active'
        JOIN barangays b ON b.barangay_id = c.barangay_id
        JOIN court_schedules s ON s.court_id = c.court_id AND s.schedule_status = 'Available'
        WHERE f.listing_status = 'Active'
            AND CHAR_LENGTH(TRIM(c.address)) > 0
            AND ($calendar)
            AND EXISTS (SELECT 1 FROM facility_owners a WHERE a.facility_id = f.facility_id AND a.assignment_status = 'Active')
            AND $dateRange
            AND s.start_time > UTC_TIMESTAMP()
            AND s.end_time = TIMESTAMPADD(HOUR,1,s.start_time)
            AND NOT $conflict";
    $values = $allUpcoming ? [$start] : [$start, $end];
    if ($search !== '') {
        $sql .= " AND (f.facility_name LIKE ? ESCAPE '!' OR c.address LIKE ? ESCAPE '!' OR b.barangay_name LIKE ? ESCAPE '!' OR c.court_name LIKE ? ESCAPE '!')";
        $term = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        array_push($values, $term, $term, $term, $term);
    }
    if ($type !== '') {
        $sql .= ' AND f.facility_type = ?';
        $values[] = $type;
    }
    if ($barangay !== null) {
        $sql .= ' AND c.barangay_id = ?';
        $values[] = $barangay;
    }
    if ($court !== null) {
        $sql .= ' AND c.court_id = ?';
        $values[] = $court;
    }
    $sql .= ' ORDER BY s.start_time, f.facility_name, c.court_name' . ($through !== null ? ' LIMIT 900' : '');
    return $db->execute_query($sql, $values)->fetch_all(MYSQLI_ASSOC);
}

function playerReservations(mysqli $db, int $player, array $schema, string $search = '', string $status = '',
    int $offset = 0, int $limit = 100, ?int $id = null): array
{
    $agreedAmount = playerHasColumn($schema, 'reservations', 'agreed_amount') ? 'r.agreed_amount' : 'NULL';
    $depositAmount = playerHasColumn($schema, 'reservations', 'deposit_amount_snapshot')
        ? 'r.deposit_amount_snapshot' : 'NULL';
    $holdExpires = playerHasColumn($schema, 'reservations', 'hold_expires_at') ? 'r.hold_expires_at' : 'NULL';
    $depositPercent = playerHasColumn($schema, 'reservations', 'deposit_percent_snapshot') ? 'r.deposit_percent_snapshot' : 'NULL';
    $policy = playerHasColumn($schema, 'reservations', 'cancellation_policy_snapshot') ? 'r.cancellation_policy_snapshot' : 'NULL';
    $rejection = playerHasColumn($schema, 'reservations', 'rejection_reason') ? 'r.rejection_reason' : 'NULL';
    $hasRefunds = playerRefundRequestsAvailable($schema);
    $refundFields = $hasRefunds ? 'r.cancelled_by, r.refund_done_at, (' . RESERVATION_REFUND_DUE_AMOUNT . ') AS refund_due_amount,
        (' . RESERVATION_REFUND_PAID_AMOUNT . ') AS refund_paid_amount, (' . RESERVATION_REFUND_PENDING . ') AS refund_pending,
        (' . RESERVATION_BALANCE_TO_VERIFY . ') AS on_site_balance'
        : 'NULL AS cancelled_by, NULL AS refund_done_at, NULL AS refund_due_amount, NULL AS refund_paid_amount, 0 AS refund_pending,
            NULL AS on_site_balance';
    $refundJoin = $hasRefunds ? 'LEFT JOIN refunds f ON f.payment_id=p.payment_id' : '';
    $cancellationAudit = $hasRefunds ? RESERVATION_CANCELLATION_AUDIT : '';
    $cancellationDetails = $hasRefunds ? 'cancellation.details' : 'NULL';
    $photoColumn = playerHasColumn($schema, 'courts', 'photo_path') ? 'c.photo_path' : 'NULL';
    $demoJoin = playerHasColumn($schema, 'paymongo_demo_checkouts', 'checkout_id');
    $demoId = playerHasColumn($schema, 'paymongo_demo_checkouts', 'intent_id') ? 'COALESCE(d.intent_id, d.checkout_id)' : 'd.checkout_id';
    $demoFields = $demoJoin ? "$demoId AS demo_checkout_id, d.paid_at AS demo_paid_at, d.payment_method AS demo_method"
        : 'NULL AS demo_checkout_id, NULL AS demo_paid_at, NULL AS demo_method';
    $demoTable = $demoJoin ? 'LEFT JOIN paymongo_demo_checkouts d ON d.reservation_id=r.reservation_id' : '';
    return $db->execute_query("SELECT r.reservation_id, r.booking_reference, r.reservation_status,
            $agreedAmount AS agreed_amount, $depositAmount AS deposit_amount_snapshot, $holdExpires AS hold_expires_at,
            $depositPercent AS deposit_percent_snapshot, $policy AS cancellation_policy_snapshot,
            $rejection AS rejection_reason, r.cancellation_reason, $refundFields, $cancellationDetails AS cancellation_details,
            facility.facility_name, facility.facility_id, c.address, b.barangay_name, facility.facility_type, facility.description,
            c.court_name, $photoColumn AS photo_path, s.start_time, s.end_time,
            p.payment_status, p.amount AS recorded_payment, (" . RESERVATION_VERIFIED_PAYMENT . ") AS verified_payment,
            p.receipt_path IS NOT NULL AS has_receipt, t.check_in, t.check_out, $demoFields
        FROM reservations r
        JOIN court_schedules s ON s.schedule_id = r.schedule_id
        JOIN courts c ON c.court_id = s.court_id
        JOIN facilities facility ON facility.facility_id = c.facility_id
        LEFT JOIN barangays b ON b.barangay_id = c.barangay_id
        LEFT JOIN payments p ON p.reservation_id = r.reservation_id
        $refundJoin
        $cancellationAudit
        LEFT JOIN attendance t ON t.reservation_id = r.reservation_id
        $demoTable
        WHERE r.player_id = ? AND LOCATE(?, c.court_name)>0 AND (?='' OR r.reservation_status=?)
            AND (? IS NULL OR r.reservation_id=?)
        ORDER BY r.created_at DESC, r.reservation_id DESC LIMIT ? OFFSET ?",
        [$player, $search, $status, $status, $id, $id, $limit, $offset])->fetch_all(MYSQLI_ASSOC);
}

function playerCourtPhotosByCourt(mysqli $db, array $courtIds, array $schema): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $courtIds), static fn (int $id): bool => $id > 0)));
    if (!$ids || !playerHasColumn($schema, 'court_photos', 'photo_path')) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $rows = $db->execute_query(
        "SELECT photo_id, court_id, photo_path, caption, sort_order
         FROM court_photos
         WHERE court_id IN ($placeholders)
         ORDER BY court_id, sort_order, photo_id",
        $ids
    )->fetch_all(MYSQLI_ASSOC);
    $grouped = [];
    foreach ($rows as $row) {
        $grouped[(int) $row['court_id']][] = $row;
    }
    return $grouped;
}
