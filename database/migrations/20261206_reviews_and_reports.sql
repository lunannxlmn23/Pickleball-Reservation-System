-- Apply after the 20261204 reconciliation. Review scope comes from the booking.
CREATE TABLE IF NOT EXISTS reservation_reviews (
    review_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    body VARCHAR(1000) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    owner_reply VARCHAR(1000) NULL,
    replied_by INT NULL,
    replied_at DATETIME NULL,
    UNIQUE KEY uq_review_reservation (reservation_id),
    CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT fk_review_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(reservation_id) ON DELETE RESTRICT,
    CONSTRAINT fk_review_reply_actor FOREIGN KEY (replied_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS review_reports (
    report_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    review_id INT NOT NULL,
    reported_by INT NOT NULL,
    reason VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decision ENUM('hidden','dismissed') NULL,
    resolved_by INT NULL,
    resolved_at DATETIME NULL,
    moderation_reason VARCHAR(500) NULL,
    UNIQUE KEY uq_report_review (review_id),
    KEY idx_review_report_queue (decision, created_at),
    CONSTRAINT fk_report_review FOREIGN KEY (review_id) REFERENCES reservation_reviews(review_id) ON DELETE RESTRICT,
    CONSTRAINT fk_report_actor FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_report_moderator FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_review_report_resolution CHECK (
        (decision IS NULL AND resolved_by IS NULL AND resolved_at IS NULL AND moderation_reason IS NULL)
        OR (decision IS NOT NULL AND resolved_by IS NOT NULL AND resolved_at IS NOT NULL AND moderation_reason IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
