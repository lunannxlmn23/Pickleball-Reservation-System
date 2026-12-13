-- Requires 20261201_player_booking_holds.sql for audit_logs and expiring holds.
-- Existing cancellation reasons and reservation statuses are retained.
ALTER TABLE reservations
    ADD COLUMN cancelled_by ENUM('owner') NULL AFTER cancellation_reason,
    ADD COLUMN cancelled_at DATETIME NULL AFTER cancelled_by,
    ADD COLUMN refund_required BOOLEAN NOT NULL DEFAULT FALSE AFTER cancelled_at;

CREATE TRIGGER pr_reservations_prevent_delete
BEFORE DELETE ON reservations
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reservations are retained for history';
