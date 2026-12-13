ALTER TABLE reservations
    MODIFY COLUMN cancelled_by ENUM('owner','admin') NULL,
    ADD COLUMN refund_required_at DATETIME NULL,
    ADD COLUMN no_show_grace_snapshot SMALLINT UNSIGNED NULL,
    ADD COLUMN dispute_window_snapshot SMALLINT UNSIGNED NULL,
    ADD COLUMN overdue_refund_days_snapshot SMALLINT UNSIGNED NULL;

ALTER TABLE facilities ADD COLUMN no_show_grace_override BOOLEAN NOT NULL DEFAULT FALSE;
UPDATE facilities SET no_show_grace_override = TRUE WHERE no_show_grace_minutes <> 15;

INSERT INTO platform_settings (setting_key, setting_value) VALUES
    ('default_no_show_grace_minutes','15'), ('dispute_window_hours','48'), ('overdue_refund_days','7');

CREATE TABLE disputes (
    dispute_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL UNIQUE,
    reason VARCHAR(500) NOT NULL,
    evidence_key VARCHAR(100) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decision ENUM('uphold','overturn_no_show','require_refund') NULL,
    decision_reason VARCHAR(500) NULL,
    decided_by INT NULL,
    decided_at DATETIME NULL,
    INDEX idx_pr_dispute_queue (decision, created_at),
    CONSTRAINT fk_pr_dispute_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(reservation_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pr_dispute_admin FOREIGN KEY (decided_by) REFERENCES users(id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
