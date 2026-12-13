-- Apply after the 20261204 migrations or their reconciliation.
CREATE TABLE IF NOT EXISTS facility_payment_instructions (
    facility_id INT NOT NULL PRIMARY KEY,
    instructions VARCHAR(1000) NOT NULL,
    CONSTRAINT fk_pr_payment_instructions_facility FOREIGN KEY (facility_id)
        REFERENCES facilities(facility_id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS player_notification_preferences (
    user_id INT NOT NULL PRIMARY KEY,
    confirmations BOOLEAN NOT NULL DEFAULT TRUE,
    reminders BOOLEAN NOT NULL DEFAULT FALSE,
    cancellations BOOLEAN NOT NULL DEFAULT TRUE,
    reminder_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    CONSTRAINT chk_pr_reminder_minutes CHECK (reminder_minutes IN (15,30,60,120,1440)),
    CONSTRAINT fk_pr_preferences_player FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS booking_reminder_delivery (
    reservation_id INT NOT NULL PRIMARY KEY,
    delivered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pr_reminder_reservation FOREIGN KEY (reservation_id)
        REFERENCES reservations(reservation_id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS request_rate_limits (
    scope VARCHAR(24) NOT NULL,
    subject_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    window_number BIGINT UNSIGNED NOT NULL,
    attempts INT UNSIGNED NOT NULL,
    PRIMARY KEY (scope,subject_hash,window_number),
    INDEX idx_pr_rate_window (scope,window_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
