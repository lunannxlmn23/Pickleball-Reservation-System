-- PickleReserve Phase 2 foundation: Player booking holds and policy snapshots.
-- Requires 20261130_step4_3_reservation_lifecycle.sql first.
-- Review and apply only to a backed-up disposable MySQL 8.0 database first.
-- This migration does not backfill booking-time prices or policy for history.

ALTER TABLE courts
    ADD COLUMN deposit_percent DECIMAL(5,2) NULL AFTER hourly_rate,
    ADD CONSTRAINT chk_pr_court_deposit_percent
        CHECK (deposit_percent IS NULL OR (deposit_percent BETWEEN 20 AND 100 AND deposit_percent = ROUND(deposit_percent)));

ALTER TABLE reservations
    MODIFY COLUMN reservation_status ENUM(
        'Pending', 'Approved', 'Confirmed', 'Checked In', 'Completed',
        'No-Show', 'Cancelled', 'Expired', 'Rejected', 'Held'
    ) NOT NULL DEFAULT 'Pending',
    ADD COLUMN hold_expires_at DATETIME NULL AFTER rejected_at,
    ADD COLUMN hourly_rate_snapshot DECIMAL(10,2) NULL AFTER hold_expires_at,
    ADD COLUMN deposit_percent_snapshot DECIMAL(5,2) NULL AFTER hourly_rate_snapshot,
    ADD COLUMN deposit_amount_snapshot DECIMAL(10,2) NULL AFTER deposit_percent_snapshot,
    ADD COLUMN cancellation_policy_snapshot VARCHAR(1000) NULL AFTER deposit_amount_snapshot,
    MODIFY COLUMN active_schedule_id INT GENERATED ALWAYS AS (
        CASE
            WHEN reservation_status IN ('Pending', 'Approved', 'Confirmed', 'Checked In', 'Held')
            THEN schedule_id ELSE NULL
        END
    ) STORED,
    ADD CONSTRAINT chk_pr_res_hourly_snapshot
        CHECK (hourly_rate_snapshot IS NULL OR hourly_rate_snapshot >= 0),
    ADD CONSTRAINT chk_pr_res_deposit_percent_snapshot
        CHECK (deposit_percent_snapshot IS NULL OR deposit_percent_snapshot BETWEEN 20 AND 100),
    ADD CONSTRAINT chk_pr_res_deposit_amount_snapshot
        CHECK (deposit_amount_snapshot IS NULL OR deposit_amount_snapshot >= 0),
    ADD CONSTRAINT chk_pr_res_held_snapshot
        CHECK (reservation_status <> 'Held' OR (
            hold_expires_at IS NOT NULL
            AND hourly_rate_snapshot IS NOT NULL
            AND deposit_percent_snapshot IS NOT NULL
            AND deposit_amount_snapshot IS NOT NULL
            AND cancellation_policy_snapshot IS NOT NULL
        ));

CREATE TABLE platform_settings (
    setting_key VARCHAR(64) NOT NULL,
    setting_value VARCHAR(100) NOT NULL,
    updated_by INT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key),
    KEY idx_pr_settings_updated_by (updated_by),
    CONSTRAINT fk_pr_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO platform_settings (setting_key, setting_value) VALUES
    ('slot_hold_minutes', '15'),
    ('deposit_min_percent', '20'),
    ('deposit_max_percent', '100'),
    ('default_deposit_percent', '20'),
    ('cancellation_window_hours', '24');

CREATE TABLE audit_logs (
    log_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id INT NOT NULL,
    action_name VARCHAR(80) NOT NULL,
    target_type VARCHAR(80) NOT NULL,
    target_id BIGINT UNSIGNED NULL,
    details JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (log_id),
    KEY idx_pr_audit_actor_created (actor_id, created_at),
    KEY idx_pr_audit_target (target_type, target_id, created_at),
    CONSTRAINT fk_pr_audit_actor FOREIGN KEY (actor_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- uq_active_schedule remains the database-level guard. The transaction locks
-- the schedule row, releases only an expired Held row, then inserts one new hold.
-- Pending/Approved/Confirmed/Checked In reservations continue to block the slot.
