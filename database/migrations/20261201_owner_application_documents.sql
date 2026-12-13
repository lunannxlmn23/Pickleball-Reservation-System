-- PickleReserve Phase 1: business details and protected verification evidence.
-- Apply after 20261130_step4_3_reservation_lifecycle.sql.
-- Evidence files live outside the web root; this table stores opaque storage keys only.

ALTER TABLE owner_applications
    ADD COLUMN business_name VARCHAR(150) NULL AFTER user_id,
    ADD COLUMN business_type ENUM('individual', 'company', 'community', 'other') NULL AFTER business_name,
    ADD COLUMN business_address VARCHAR(500) NULL AFTER business_type,
    ADD COLUMN contact_number VARCHAR(30) NULL AFTER business_address;

CREATE TABLE owner_application_documents (
    document_id INT NOT NULL AUTO_INCREMENT,
    application_id INT NOT NULL,
    document_type ENUM('business', 'facility') NOT NULL,
    storage_key VARCHAR(100) NOT NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (document_id),
    UNIQUE KEY uq_pr_owner_document_type (application_id, document_type),
    UNIQUE KEY uq_pr_owner_document_storage (storage_key),
    CONSTRAINT fk_pr_owner_document_application
        FOREIGN KEY (application_id) REFERENCES owner_applications (application_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
