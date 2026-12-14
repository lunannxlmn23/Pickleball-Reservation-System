<?php

// Runs in a temporary copy of the application with php -n and without mysqli.
if (PHP_SAPI !== 'cli' || extension_loaded('mysqli')) {
    exit(1);
}

const MYSQLI_REPORT_ERROR = 1;
const MYSQLI_REPORT_STRICT = 2;
const MYSQLI_ASSOC = 1;

if (!function_exists('mysqli_report')) {
    function mysqli_report(int $mode): void {}
}

class FixtureRows
{
    public function __construct(private array $rows) {}
    public function fetch_all(int $mode): array { return $this->rows; }
    public function fetch_assoc(): ?array { return array_shift($this->rows); }
}

final class RouteFixtureDatabase
{
    public int $affected_rows = 0;
    public int $insert_id = 1;
    public static array $writes = [];
    public static string $transaction = '';
    private int $checkpoint;

    public function set_charset(string $charset): void {}
    public function begin_transaction(): void { $this->checkpoint = count(self::$writes); }
    public function commit(): void { self::$transaction = 'committed'; }
    public function rollback(): void
    {
        self::$transaction = 'rolled back';
        self::$writes = array_slice(self::$writes, 0, $this->checkpoint);
    }

    public function query(string $sql): FixtureRows { return $this->execute_query($sql); }

    public function execute_query(string $sql, array $args = []): FixtureRows
    {
        global $fixture;
        $sql = preg_replace('/\s+/', ' ', trim($sql));
        if ((($fixture['missing_notifications'] ?? false) && str_contains($sql, 'FROM notifications'))
            || (($fixture['missing_reports'] ?? false) && str_contains($sql, 'FROM review_reports'))
            || (($fixture['missing_audit'] ?? false) && str_contains($sql, 'FROM audit_logs'))
            || (($fixture['missing_settings'] ?? false) && str_contains($sql, 'FROM platform_settings'))) {
            throw new RouteFixtureSqlException('Synthetic missing table', 1146);
        }
        if (($fixture['missing_refunds'] ?? false) && str_contains($sql, 'r.refund_required_at')) {
            throw new RouteFixtureSqlException('Synthetic missing refund column', 1054);
        }
        if (isset($fixture['application_sql_error']) && str_contains($sql, 'FROM owner_applications WHERE user_id = ?')) {
            throw new RouteFixtureSqlException('Synthetic error', $fixture['application_sql_error']);
        }
        $rows = [];
        if (str_contains($sql, 'FROM users WHERE id = ?')) {
            $role = $fixture['db_role'] ?? $fixture['role'];
            if ((!str_contains($sql, "role = 'owner'") || $role === 'owner')
                && (!str_contains($sql, "role = 'player'") || $role === 'player')
                && (!str_contains($sql, 'account_status') || !($fixture['suspended'] ?? false))) {
                $rows = [['role' => $role, 'id' => $args[0], 'fullname' => 'Synthetic User',
                    'account_status' => ($fixture['suspended'] ?? false) ? 'Suspended' : 'Active']];
            }
        } elseif (str_contains($sql, 'FROM owner_applications WHERE user_id = ?')
            || str_contains($sql, 'FROM owner_applications WHERE user_id=?')) {
            if (isset($fixture['application'])) {
                $rows = [['application_status' => $fixture['application'], 'application_id' => 1,
                    'rejection_reason' => 'Synthetic reason', 'business_type' => 'individual',
                    'application_date' => '2026-01-01']];
            }
        } elseif (($fixture['role'] ?? null) === 'admin' && str_contains($sql, 'FROM facilities f JOIN barangays b ON b.barangay_id = f.barangay_id')) {
            $facility = ['facility_id' => 11, 'facility_name' => 'Synthetic Admin Facility', 'facility_type' => 'Public',
                'listing_status' => 'Active', 'address' => 'Synthetic location', 'barangay_name' => 'Synthetic'];
            if (str_starts_with($sql, 'SELECT COUNT(*)')) {
                $rows = [['total' => 1]];
            } elseif (str_contains($sql, 'WHERE f.facility_id = ?')) {
                $rows = $args === [11] ? [$facility] : [];
            } else {
                $rows = [$facility + ['court_count' => 1, 'owners' => 'Synthetic Owner', 'needs_review' => false]];
            }
        } elseif (($fixture['role'] ?? null) === 'admin' && str_contains($sql, 'FROM court_permissions WHERE facility_id = ?')) {
            $rows = str_starts_with($sql, 'SELECT COUNT(*)') ? [['total' => 1]] : [[
                'permission_type' => 'Government Authorization', 'permission_status' => 'Approved',
                'valid_until' => null, 'has_evidence' => true, 'verified_at' => null,
            ]];
        } elseif (($fixture['role'] ?? null) === 'admin' && str_contains($sql, 'FROM facility_owners a JOIN users u ON u.id = a.owner_id WHERE a.facility_id = ?')) {
            $rows = str_starts_with($sql, 'SELECT COUNT(*)') ? [['total' => 1]] : [[
                'facility_owner_id' => 27, 'assignment_status' => 'Active', 'owner_id' => 7,
                'fullname' => 'Synthetic Owner', 'username' => 'synthetic_owner',
            ]];
        } elseif (str_contains($sql, 'FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_id')) {
            $rows = str_starts_with($sql, 'SELECT COUNT(*)') ? [['total' => 1]] : [[
                'actor_id' => 1, 'fullname' => 'Synthetic Admin', 'action_name' => 'update_platform_rules',
                'target_type' => 'platform_settings', 'target_id' => null,
                'details' => '{"settings":{"slot_hold_minutes":15,"deposit_min_percent":20,"dispute_window_hours":48}}',
                'created_at' => '2026-01-01 00:00:00',
            ]];
        } elseif (str_starts_with($sql, 'SELECT f.facility_id, f.facility_name, f.facility_type')) {
            $this->assertScope($sql, $args, 0);
            $rows = !empty($fixture['unassigned']) ? [] : [['facility_id' => 11, 'facility_name' => 'Owner A Facility', 'facility_type' => 'Public',
                'address' => 'Synthetic location', 'listing_status' => 'Active', 'barangay_id' => 9, 'barangay_name' => 'Synthetic', 'no_show_grace_minutes' => 15]];
        } elseif (str_starts_with($sql, 'SELECT facility_owner_id FROM facility_owners WHERE owner_id = ? LIMIT 1')) {
            $rows = !empty($fixture['unassigned']) ? [] : [['facility_owner_id' => 1]];
        } elseif (str_starts_with($sql, 'SELECT a.application_id, a.business_name, a.contact_number FROM owner_applications a')) {
            if ($args !== [1] || !str_contains($sql, 'a.user_id = ?') || !str_contains($sql, "a.application_status = 'approved'")) {
                throw new LogicException('First-court setup must use the signed-in Owner’s approved application.');
            }
            $rows = !empty($fixture['setup_application']) ? [[
                'application_id' => 1, 'business_name' => 'Synthetic Approved Facility',
                'contact_number' => '555 0100',
            ]] : [];
        } elseif (str_starts_with($sql, 'SELECT c.court_id, c.court_name')) {
            $this->assertScope($sql, $args, 0);
            $rows = [['court_id' => $fixture['created_court_id'] ?? 12, 'court_name' => 'Owner A Court', 'court_status' => 'Active', 'hourly_rate' => '0.00',
                'deposit_percent' => null, 'barangay_id' => 9, 'address' => '12 Synthetic Court Road']];
        } elseif (str_contains($sql, "WHERE setting_key IN ('deposit_min_percent', 'deposit_max_percent')")) {
            $rows = [['setting_key' => 'deposit_min_percent', 'setting_value' => '20'],
                ['setting_key' => 'deposit_max_percent', 'setting_value' => '100']];
        } elseif (str_starts_with($sql, 'SELECT f.facility_id, c.court_id, s.schedule_id')) {
            $this->assertScope($sql, $args, 1);
            if ($args[0] === 14) {
                $rows = [['facility_id' => 11, 'court_id' => 12, 'schedule_id' => 13]];
            }
        } elseif (str_starts_with($sql, 'SELECT p.receipt_path FROM payments p') && str_contains($sql, 'r.player_id=?')) {
            if ($args[1] !== 1) throw new LogicException('Receipt must use the session Player.');
        } elseif (str_starts_with($sql, 'SELECT p.receipt_path FROM payments p')) {
            $this->assertScope($sql, $args, 1);
        } elseif (str_starts_with($sql, 'SELECT c.court_id, c.facility_id FROM courts c')) {
            $this->assertScope($sql, $args, 0);
        } elseif (str_starts_with($sql, 'SELECT f.facility_id FROM facility_owners')
            || str_starts_with($sql, 'SELECT c.facility_id FROM courts c JOIN facility_owners')) {
            $this->assertScope($sql, $args, 1);
            if ((!empty($fixture['facility_profile']) || !empty($fixture['created_court_id'])) && $args[0] === 11) {
                $rows = [['facility_id' => 11]];
            } elseif (!empty($fixture['court_delete_fixture'])
                && $args[0] === (str_starts_with($sql, 'SELECT c.facility_id') ? 12 : 11)) {
                $rows = [['facility_id' => 11]];
            }
        } elseif (str_starts_with($sql, 'SELECT facility_id FROM facilities WHERE barangay_id')) {
            $rows = [];
        } elseif (str_starts_with($sql, 'SELECT facility_id FROM facilities WHERE')) {
            $rows = [['facility_id' => 11, 'no_show_grace_minutes' => 15]];
        } elseif (str_starts_with($sql, 'SELECT facility_id, listing_status FROM facilities WHERE')) {
            $rows = [['facility_id' => 11, 'listing_status' => $fixture['listing_status'] ?? 'Active']];
        } elseif (str_starts_with($sql, 'SELECT court_id, facility_id, court_status, weekly_hours_configured')) {
            if (!empty($fixture['court_delete_fixture']) && $args === [12, 11]) {
                $rows = [['court_id' => 12, 'facility_id' => 11, 'court_status' => 'Active', 'weekly_hours_configured' => 1,
                    'barangay_id' => 9, 'address' => '12 Synthetic Court Road', 'court_name' => 'Owner A Court']];
            }
        } elseif (str_starts_with($sql, 'SELECT r.reservation_id FROM court_schedules s JOIN reservations r ON r.schedule_id = s.schedule_id')) {
            $rows = !empty($fixture['court_reservation_history']) && $args === [12] ? [['reservation_id' => 14]] : [];
        } elseif (str_starts_with($sql, 'SELECT barangay_id FROM barangays WHERE')) {
            if ($args === [9]) $rows = [['barangay_id' => 9]];
        } elseif (str_starts_with($sql, 'SELECT court_id FROM courts WHERE')) {
            $rows = [['court_id' => 12]];
        } elseif (str_starts_with($sql, 'SELECT assignment_status FROM facility_owners')) {
            $rows = [['assignment_status' => $fixture['assignment'] ?? 'Active']];
        } elseif (str_starts_with($sql, 'SELECT schedule_id, start_time, end_time FROM court_schedules')) {
            $rows = [['schedule_id' => 13, 'start_time' => $fixture['start'] ?? '2099-01-01 00:00:00',
                'end_time' => $fixture['end'] ?? '2099-01-01 01:00:00']];
        } elseif (str_starts_with($sql, 'SELECT reservation_id, reservation_status, agreed_amount')) {
            $rows = [['reservation_id' => 14, 'reservation_status' => $fixture['status'],
                'hold_expires_at' => $fixture['expires'] ?? null, 'refund_required' => 0,
                'player_id' => $fixture['no_show_player'] ?? null, 'booking_reference' => 'PR-OWNER-STATUS']];
        } elseif (str_starts_with($sql, 'SELECT check_in, check_out FROM attendance')) {
            $rows = isset($fixture['check_in']) ? [['check_in' => $fixture['check_in'], 'check_out' => null]] : [];
        } elseif (str_starts_with($sql, 'SELECT r.player_id, r.booking_reference, r.refund_required, r.refund_done_at,')) {
            $rows = [['now_utc' => '2026-12-13 00:00:00', 'refund_required' => 0, 'refund_done_at' => null,
                'balance_to_verify' => $fixture['balance_to_verify'] ?? null, 'payment_id' => 18,
                'player_id' => 2, 'booking_reference' => 'PR-OWNER-STATUS',
                'owner_balance' => ($fixture['status'] ?? null) === 'Held' ? '0.00' : '2.00',
                'verified_payment' => ($fixture['status'] ?? null) === 'Held' ? '0.00' : '2.00']];
        } elseif (str_contains($sql, 'COUNT(*) AS total FROM facility_owners')) {
            $this->assertScope($sql, $args, 0);
            $rows = [['total' => ((!empty($fixture['owner_checkout_view']) && str_contains($sql, 'JOIN users player'))
                || (!empty($fixture['court_delete_fixture']) && str_contains($sql, 'LEFT JOIN barangays b ON b.barangay_id=c.barangay_id'))) ? 1 : 0]];
        } elseif (str_contains($sql, 'AS today_count')) {
            $this->assertScope($sql, $args, 6);
            $rows = [array_fill_keys(['today_count', 'upcoming', 'receipts_due', 'results_due', 'recorded'], 0)];
        } elseif (str_contains($sql, 'COUNT(DISTINCT r.player_id) AS players')) {
            $rows = [array_fill_keys(['total','players','active'],0)];
        } elseif (str_contains($sql, 'AS active_courts') && str_contains($sql, 'AS available')) {
            $rows = [array_fill_keys(['courts','active_courts','available'],0)];
        } elseif (str_contains($sql, 'AS outstanding') && str_contains($sql, 'AS net')) {
            $rows = [array_fill_keys(['due','outstanding','overdue','completed','verified','month','net'],0)];
        } elseif (str_starts_with($sql, 'SELECT COUNT(*) AS total FROM reservation_reviews v')) {
            $this->assertScope($sql, $args, 0);
            $rows = [['total'=>0]];
        } elseif (str_contains($sql, 'FROM facility_owners a JOIN courts c ON c.facility_id=a.facility_id')) {
            $this->assertScope($sql, $args, 0);
            $rows = !empty($fixture['court_delete_fixture']) && str_starts_with($sql, 'SELECT c.court_id,c.court_name') ? [[
                'court_id' => 12, 'court_name' => 'Owner A Court', 'court_status' => 'Active', 'hourly_rate' => '150.00',
                'deposit_percent' => 20, 'barangay_id' => 9, 'address' => '12 Synthetic Court Road',
                'barangay_name' => 'Synthetic', 'photo_path' => null,
            ]] : [];
        } elseif (str_contains($sql, 'AVG(v.rating)')) {
            if ($args !== [1, 2, 3, 4, 5, 6] || !str_contains($sql, "r.reservation_status = 'Completed'")
                || !str_contains($sql, "rr.decision = 'hidden'") || !str_contains($sql, 'FROM disputes d')) {
                throw new LogicException('Court ratings must be limited to eligible reviews for listed courts.');
            }
            $rows = [['court_id' => 1, 'rating' => '4.5000', 'review_count' => 2]];
        } elseif (str_contains($sql, 'FROM reservation_reviews v JOIN reservations r')) {
            $this->assertScope($sql, $args, 0);
        } elseif (str_contains($sql, 'AS upcoming') && str_contains($sql, 'r.player_id=?')) {
            $rows = [array_fill_keys(['total', 'cancelled', 'upcoming'], 0)];
        } elseif (!empty($fixture['owner_checkout_view']) && str_starts_with($sql, 'SELECT r.reservation_id, r.booking_reference, r.reservation_status, r.agreed_amount,')) {
            $this->assertScope($sql, $args, 0);
            $start = gmdate('Y-m-d H:i:s', time() - 7200);
            $rows = [[
                'reservation_id' => 14, 'booking_reference' => 'PR-OWNER-VIEW', 'reservation_status' => 'Checked In',
                'agreed_amount' => '10.00', 'deposit_amount_snapshot' => '2.00', 'verified_payment' => '2.00',
                'balance_to_verify' => '8.00', 'payment_status' => 'Paid', 'payment_amount' => '2.00',
                'verified_by' => 1, 'verified_at' => $start, 'start_time' => $start,
                'end_time' => gmdate('Y-m-d H:i:s', time() - 3600), 'check_in' => $start,
                'player_name' => 'Synthetic Player', 'court_name' => 'Synthetic Court',
            ] + array_fill_keys(['hold_expires_at', 'check_out', 'refund_status', 'refund_required', 'refund_done_at',
                'refund_paid_amount', 'refund_pending', 'rejection_reason', 'cancelled_at', 'demo_paid_at'], null)];
        } elseif (str_contains($sql, 'FROM facility_owners a JOIN courts')) {
            $this->assertScope($sql, $args, 0);
        } elseif (str_starts_with($sql, 'UPDATE notifications SET read_at')) {
            if ($args[0] !== 1 || !str_contains($sql, 'WHERE user_id = ? AND read_at IS NULL')) {
                throw new LogicException('Notification write must be scoped to the session account.');
            }
            if (!isset($args[1]) || $args[1] === '14') {
                self::$writes[] = [$sql, $args];
                $this->affected_rows = 1;
            }
        } elseif (str_contains($sql, 'FROM notifications') && str_contains($sql, 'COUNT(*)')) {
            $rows = [['total' => 0]];
        } elseif (str_starts_with($sql, 'SELECT COUNT(*) AS total FROM users WHERE (fullname LIKE')) {
            $rows = [['total' => 0]];
        } elseif (str_contains($sql, 'FROM users WHERE (fullname LIKE')) {
            $rows = [];
        } elseif (!empty($fixture['preview_courts']) && str_starts_with($sql, 'SELECT f.facility_id, f.facility_name, c.address, f.description')) {
            if (isset($fixture['query']['barangay']) && !str_contains($sql, 'AND c.barangay_id = ?')) {
                throw new LogicException('Discovery must filter on the court barangay.');
            }
            if (isset($fixture['all_upcoming']) && $fixture['all_upcoming'] === str_contains($sql, 's.start_time < ?')) {
                throw new LogicException('Unexpected discovery date range.');
            }
            foreach ([1, 1, 2, 3, 4, 5, 6] as $index => $courtId) {
                $slotDay = $index === 1 ? '2099-01-02' : '2099-01-01';
                if (isset($fixture['all_upcoming']) && !$fixture['all_upcoming'] && $slotDay !== '2099-01-01') continue;
                $rows[] = ['court_id' => $courtId, 'court_name' => "Preview Court $courtId",
                    'facility_name' => 'Preview Facility', 'facility_type' => 'Public', 'barangay_name' => 'Rizal', 'address' => '12 North Court Road',
                    'deposit_percent' => null, 'booking_rules' => null, 'description' => null,
                    'hourly_rate' => '150.00', 'schedule_id' => 100 + $index,
                    'start_time' => "$slotDay 06:00:00", 'end_time' => "$slotDay 07:00:00"];
            }
        } elseif (str_starts_with($sql, 'SELECT f.facility_id, f.facility_name, c.address, f.description')) {
            $rows = [];
        } elseif (str_starts_with($sql, 'SELECT schedule_id,start_time,end_time FROM court_schedules WHERE court_id=?')) {
            $rows = [];
        } elseif (str_contains($sql, 'AS pending') && str_contains($sql, 'AS players')) {
            $rows = [array_fill_keys(['pending','live','players'], 0)];
        } elseif (str_starts_with($sql, 'SELECT barangay_id, barangay_name FROM barangays ORDER BY')) {
            $rows = empty($fixture['missing_barangays']) ? [['barangay_id' => 9, 'barangay_name' => 'Synthetic Barangay']] : [];
        } elseif (!empty($fixture['admin_application']) && str_contains($sql, 'FROM owner_applications a JOIN users u')) {
            $applications = [[
                'application_id' => 10, 'application_status' => $fixture['admin_application'], 'application_date' => '2026-01-01',
                'fullname' => 'Synthetic Applicant', 'username' => 'synthetic', 'email' => 'synthetic@example.test',
                'business_name' => 'Synthetic Facility', 'documents' => '{"business":1,"facility":2}', 'can_provision' => true,
                'reviewed_at' => null, 'rejection_reason' => null,
            ]];
            if (!empty($fixture['second_application'])) {
                $applications[] = array_replace($applications[0], [
                    'application_id' => 11, 'fullname' => 'Second Applicant', 'documents' => '{"business":7,"facility":8}',
                ]);
            }
            $rows = str_starts_with($sql, 'SELECT COUNT(*)') ? [['total' => count($applications)]] : $applications;
        } elseif (str_starts_with($sql, 'SELECT COUNT(*) AS total FROM disputes')) {
            $rows = [['total' => 0]];
        } elseif (str_starts_with($sql, 'SELECT COUNT(*) AS total FROM review_reports')) {
            $rows = [['total' => 0]];
        } elseif (str_contains($sql, 'FROM reservation_reviews v') || str_contains($sql, 'FROM review_reports q')) {
            $rows = [];
        } elseif (str_starts_with($sql, 'SELECT facility_id, facility_name FROM facilities ORDER BY')) {
            $rows = [];
        } elseif (str_contains($sql, 'AS verified') && str_contains($sql, "p.payment_status = 'Paid'")) {
            $rows = [['verified' => 2, 'amount' => '150.00', 'pending' => 1]];
        } elseif (str_contains($sql, 'AS active_reservations')) {
            $rows = [array_fill_keys(['reservations', 'active_reservations', 'users', 'active_courts', 'courts'], 0)];
        } elseif (str_contains($sql, 'information_schema.COLUMNS') && !empty($fixture['court_ratings'])) {
            foreach (['reservations' => 'dispute_window_snapshot', 'disputes' => 'dispute_id',
                'reservation_reviews' => 'rating', 'review_reports' => 'decision'] as $table => $column) {
                $rows[] = ['TABLE_NAME' => $table, 'COLUMN_NAME' => $column, 'COLUMN_TYPE' => 'fixture'];
            }
        } elseif (str_contains($sql, 'information_schema.COLUMNS') && ($fixture['booking_ready'] ?? false)) {
            foreach (['reservations' => ['reservation_status', 'agreed_amount', 'hold_expires_at', 'hourly_rate_snapshot',
                'deposit_percent_snapshot', 'deposit_amount_snapshot', 'cancellation_policy_snapshot', 'active_schedule_id'],
                'platform_settings' => ['setting_key', 'setting_value']] as $table => $columns) {
                foreach ($columns as $column) {
                    $rows[] = ['TABLE_NAME' => $table, 'COLUMN_NAME' => $column, 'COLUMN_TYPE' => "enum('Held')"];
                }
            }
            if (!empty($fixture['refund_ready'])) {
                foreach (['cancelled_by', 'refund_required_at', 'refund_done_at'] as $column) {
                    $rows[] = ['TABLE_NAME' => 'reservations', 'COLUMN_NAME' => $column, 'COLUMN_TYPE' => "enum('owner','admin','player')"];
                }
                $rows[] = ['TABLE_NAME' => 'paymongo_demo_checkouts', 'COLUMN_NAME' => 'paid_at', 'COLUMN_TYPE' => 'datetime'];
            }
        } elseif (str_starts_with($sql, 'SELECT r.reservation_status, r.booking_reference, r.cancelled_by')) {
            if (!str_contains($sql, 'WHERE r.player_id=? AND r.reservation_id=? FOR UPDATE OF r') || $args[0] !== 1) {
                throw new LogicException('Refund request must lock a reservation belonging to the player.');
            }
            if ($args[1] === 14) {
                $test = !empty($fixture['test_refund_payment']);
                $rows = [['reservation_status' => 'Confirmed', 'booking_reference' => 'PR-REFUND', 'cancelled_by' => null,
                    'facility_id' => 11, 'start_time' => '2026-12-09 08:00:00',
                    'check_in' => empty($fixture['refund_checked_in']) ? null : '2026-12-09 08:01:00',
                    'test_paid_at' => $test ? '2026-12-09 07:55:00' : null,
                    'payment_status' => $test ? null : 'Paid', 'payment_amount' => $test ? null : '75.00']];
            }
        } elseif ($sql === 'SELECT UTC_TIMESTAMP() AS now_utc') {
            $rows = [['now_utc' => $fixture['refund_now'] ?? '2026-12-09 08:14:59']];
        } elseif (preg_match('/^DELETE FROM (court_date_hours|court_weekly_hours|court_schedules|courts) WHERE court_id = \?$/', $sql)) {
            if ($args !== [12] || empty($fixture['court_delete_fixture'])) {
                throw new LogicException('Unexpected court deletion.');
            }
            if (!empty($fixture['court_delete_fk_conflict']) && str_starts_with($sql, 'DELETE FROM court_schedules')) {
                throw new RouteFixtureSqlException('Synthetic dependent record', 1451);
            }
            self::$writes[] = [$sql, $args];
        } elseif (preg_match('/^(INSERT|UPDATE) /', $sql)) {
            if (str_starts_with($sql, 'UPDATE reservations r SET reservation_status = \'Cancelled\'')) {
                $now = gmdate('Y-m-d H:i:s');
                if ($args[8] <= $now || !in_array($args[6], ['Held', 'Confirmed', 'Checked In'], true)
                    || ($args[6] === 'Checked In' && $args[7] > $now)
                    || ($args[6] === 'Held' && ($fixture['expires'] ?? '') <= $now)) {
                    $this->affected_rows = 0;
                    return new FixtureRows([]);
                }
            }
            if (($fixture['cutoff_reached'] ?? false) && str_starts_with($sql, 'UPDATE reservations')) {
                $this->affected_rows = 0;
                return new FixtureRows([]);
            }
            if (($fixture['audit_fails'] ?? false) && str_starts_with($sql, 'INSERT INTO audit_logs')) {
                throw new RuntimeException('Synthetic audit error');
            }
            self::$writes[] = [$sql, $args];
            if (str_starts_with($sql, 'INSERT INTO facilities') && !empty($fixture['created_court_id'])) $this->insert_id = 11;
            if (str_starts_with($sql, 'INSERT INTO courts') && !empty($fixture['created_court_id'])) $this->insert_id = $fixture['created_court_id'];
            $this->affected_rows = 1;
        } elseif (str_contains($sql, 'p.created_at AS payment_created_at')) {
            if (($fixture['role'] ?? '') === 'owner') {
                $this->assertScope($sql, $args, 1);
            } elseif (!str_contains($sql, 'AND r.player_id=?') || $args[1] !== 1) {
                throw new LogicException('Missing Player receipt scope.');
            }
            if ($args[0] === 14) {
                $rows = [[
                    'booking_reference' => 'PR-RECEIPT', 'agreed_amount' => '150.00', 'deposit_amount_snapshot' => '75.00',
                    'player_name' => 'Synthetic Player', 'court_name' => 'Court A', 'facility_name' => 'Facility A',
                    'start_time' => '2026-12-09 10:00:00', 'end_time' => '2026-12-09 11:00:00',
                    'payment_status' => null, 'payment_method' => null, 'payment_amount' => null, 'verified_at' => null,
                    'submitted_at' => null, 'payment_created_at' => null, 'receipt_path' => null,
                    'demo_paid_at' => '2026-12-09 09:30:00', 'demo_method' => 'GCash', 'provider_reference' => 'pay_synthetic',
                ]];
            }
        } elseif (!str_starts_with($sql, 'SET SESSION time_zone')
            && !str_contains($sql, 'information_schema.COLUMNS')
            && !str_contains($sql, 'FROM platform_settings')
            && !str_contains($sql, 'FROM notifications')
            && !str_contains($sql, 'FROM facility_payment_instructions')
            && !str_contains($sql, 'FROM owner_applications a JOIN users u')
            && !str_contains($sql, 'FROM disputes d JOIN reservations')
            && !str_contains($sql, 'FROM court_weekly_hours h')
            && !str_contains($sql, 'FROM court_date_hours h')
            && !str_contains($sql, 'FROM facilities f JOIN barangays b')
            && !str_contains($sql, 'FROM court_schedules s JOIN courts')
            && !str_contains($sql, 'WHERE r.player_id')
            && !str_contains($sql, 'FROM owner_application_documents WHERE application_id')) {
            throw new LogicException('Unrecognized fixture query: ' . $sql);
        }
        return new FixtureRows($rows);
    }

    private function assertScope(string $sql, array $args, int $ownerParam): void
    {
        if (!preg_match('/a\.owner_id\s*=\s*\?/', $sql) || !preg_match("/a\.assignment_status\s*=\s*'Active'/", $sql)
            || $args[$ownerParam] !== 1) {
            throw new LogicException('Missing active Owner A scope');
        }
    }
}

final class RouteFixtureSqlException extends RuntimeException
{
    public function getSqlState(): string { return 'HY000'; }
}

// Alias only inside the php -n fixture process, where mysqli is absent.
class_alias(RouteFixtureDatabase::class, 'mysqli');
class_alias(RouteFixtureSqlException::class, 'mysqli_sql_exception');

$fixture = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
$entry = $argv[1];
$_SERVER['SCRIPT_FILENAME'] = $entry;
$_SERVER['REQUEST_METHOD'] = $fixture['method'] ?? 'GET';
$_SERVER['HTTP_ACCEPT'] = $fixture['accept'] ?? 'application/json';
$_SERVER['CONTENT_LENGTH'] = $fixture['content_length'] ?? 0;
$_GET = $fixture['query'] ?? [];
$_POST = $fixture['post'] ?? [];
$_FILES = $fixture['files'] ?? [];
require_once $argv[3] . '/app/shared/auth.php';
startAuthSession();
if (isset($fixture['role'])) {
    $_SESSION = ['user_id' => 1, 'role' => $fixture['role'], 'csrf_token' => 'fixture-token'];
    if (isset($fixture['owner_notice'])) $_SESSION['owner_notice'] = $fixture['owner_notice'];
}

ob_start();
register_shutdown_function(static function (): void {
    $body = ob_get_clean();
    echo json_encode([
        'status' => http_response_code() ?: 200,
        'body' => $body,
        'writes' => RouteFixtureDatabase::$writes,
        'transaction' => RouteFixtureDatabase::$transaction,
    ], JSON_THROW_ON_ERROR);
});
require $entry;
