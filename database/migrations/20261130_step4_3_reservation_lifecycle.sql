-- PickleReserve Step 4.3 Phase 2
-- Apply only after review, first to a disposable MySQL 8.0 database.
-- This migration intentionally does not backfill agreed_amount. NULL preserves
-- historical reservations whose booking-time price cannot be verified.
-- MySQL DDL implicitly commits. Take a disposable backup before applying.

ALTER TABLE reservations
    MODIFY COLUMN reservation_status ENUM(
        'Pending', 'Approved', 'Confirmed', 'Checked In', 'Completed',
        'No-Show', 'Cancelled', 'Expired', 'Rejected'
    ) NOT NULL DEFAULT 'Pending',
    ADD COLUMN agreed_amount DECIMAL(10,2) NULL AFTER cancellation_reason,
    ADD COLUMN rejection_reason TEXT NULL AFTER agreed_amount,
    ADD COLUMN rejected_by INT NULL AFTER rejection_reason,
    ADD COLUMN rejected_at DATETIME NULL AFTER rejected_by,
    MODIFY COLUMN active_schedule_id INT GENERATED ALWAYS AS (
        CASE
            WHEN reservation_status IN ('Pending', 'Approved', 'Confirmed', 'Checked In')
            THEN schedule_id
            ELSE NULL
        END
    ) STORED,
    ADD INDEX fk_pr_res_rejected_by (rejected_by),
    ADD CONSTRAINT fk_pr_res_rejected_by
        FOREIGN KEY (rejected_by) REFERENCES users(id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT chk_pr_res_agreed_amount
        CHECK (agreed_amount IS NULL OR agreed_amount >= 0);

-- Future booking creation must provide a nonnegative agreed_amount. This schema
-- keeps NULL valid only for historical compatibility until the Player workflow
-- is implemented and can enforce a booking-time snapshot.
