ALTER TABLE paymongo_demo_checkouts
    MODIFY checkout_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NULL,
    MODIFY checkout_url VARCHAR(1000) NULL,
    ADD COLUMN intent_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE AFTER checkout_url;
