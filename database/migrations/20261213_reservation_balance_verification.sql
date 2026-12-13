-- Keep final settlement separate from the original deposit and receipt.
ALTER TABLE payments
    ADD COLUMN balance_paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    ADD COLUMN balance_verified_at DATETIME NULL,
    ADD COLUMN balance_verified_by INT NULL,
    ADD COLUMN balance_payment_reference VARCHAR(500) NULL,
    ADD CONSTRAINT fk_pr_payment_balance_verifier FOREIGN KEY (balance_verified_by) REFERENCES users(id),
    ADD CONSTRAINT chk_pr_payment_balance_verification CHECK (
        (balance_paid_amount = 0 AND balance_verified_at IS NULL AND balance_verified_by IS NULL AND balance_payment_reference IS NULL)
        OR (balance_paid_amount > 0 AND balance_verified_at IS NOT NULL AND balance_verified_by IS NOT NULL AND balance_payment_reference IS NOT NULL)
    );
