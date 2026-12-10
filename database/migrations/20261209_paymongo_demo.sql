CREATE TABLE IF NOT EXISTS paymongo_demo_checkouts (
    reservation_id INT NOT NULL PRIMARY KEY,
    checkout_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    checkout_url VARCHAR(1000) NOT NULL,
    payment_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE,
    payment_method VARCHAR(20) NULL,
    paid_at DATETIME NULL,
    closed_at DATETIME NULL,
    CONSTRAINT fk_demo_checkout_reservation FOREIGN KEY (reservation_id)
        REFERENCES reservations (reservation_id) ON DELETE CASCADE
) ENGINE=InnoDB;
