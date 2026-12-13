-- Requires the Owner cancellation migration. Existing reservation enum is unchanged.
ALTER TABLE facilities
    ADD COLUMN no_show_grace_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    ADD CONSTRAINT chk_pr_no_show_grace CHECK (no_show_grace_minutes <= 1440);

ALTER TABLE reservations
    ADD COLUMN completed_at DATETIME NULL,
    ADD COLUMN completed_by INT NULL,
    ADD COLUMN refund_done_at DATETIME NULL,
    ADD COLUMN refund_done_by INT NULL,
    ADD COLUMN refund_reference VARCHAR(500) NULL,
    ADD CONSTRAINT fk_pr_completed_by FOREIGN KEY (completed_by) REFERENCES users(id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD CONSTRAINT fk_pr_refund_done_by FOREIGN KEY (refund_done_by) REFERENCES users(id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    ADD INDEX idx_pr_refund_due (refund_required, refund_done_at);

CREATE TABLE court_weekly_hours (
    court_id INT NOT NULL,
    weekday TINYINT UNSIGNED NOT NULL,
    opens_minute SMALLINT UNSIGNED NOT NULL,
    closes_minute SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (court_id, weekday),
    CONSTRAINT fk_pr_weekly_court FOREIGN KEY (court_id) REFERENCES courts(court_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_pr_weekly_weekday CHECK (weekday BETWEEN 1 AND 7),
    CONSTRAINT chk_pr_weekly_window CHECK (
        closes_minute <= 1440 AND closes_minute >= opens_minute + 60
        AND MOD(opens_minute, 60) = 0 AND MOD(closes_minute, 60) = 0
    )
) ENGINE=InnoDB;

CREATE TABLE court_date_hours (
    court_id INT NOT NULL,
    local_date DATE NOT NULL,
    opens_minute SMALLINT UNSIGNED NULL,
    closes_minute SMALLINT UNSIGNED NULL,
    PRIMARY KEY (court_id, local_date),
    CONSTRAINT fk_pr_date_court FOREIGN KEY (court_id) REFERENCES courts(court_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_pr_date_window CHECK (
        (opens_minute IS NULL AND closes_minute IS NULL) OR
        (opens_minute IS NOT NULL AND closes_minute IS NOT NULL AND closes_minute <= 1440
         AND closes_minute >= opens_minute + 60
         AND MOD(opens_minute, 60) = 0 AND MOD(closes_minute, 60) = 0)
    )
) ENGINE=InnoDB;

ALTER TABLE courts ADD COLUMN weekly_hours_configured BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE court_schedules
    ADD COLUMN calendar_closed BOOLEAN NOT NULL DEFAULT FALSE;
