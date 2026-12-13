-- Apply before deploying court-based discovery and booking.
ALTER TABLE courts
    ADD COLUMN barangay_id INT NULL,
    ADD COLUMN address VARCHAR(500) NULL,
    ADD INDEX idx_pr_courts_barangay (barangay_id),
    ADD CONSTRAINT fk_pr_courts_barangay FOREIGN KEY (barangay_id) REFERENCES barangays(barangay_id);

-- Preserve the previously displayed venue address when it can be distinguished
-- from an Owner application address, including on reassigned listings.
UPDATE courts c
JOIN facilities f ON f.facility_id = c.facility_id
JOIN barangays b ON b.barangay_id = f.barangay_id
SET c.barangay_id = b.barangay_id,
    c.address = TRIM(REGEXP_REPLACE(f.address, '[[:space:]]+', ' '))
WHERE CHAR_LENGTH(TRIM(REGEXP_REPLACE(f.address, '[[:space:]]+', ' '))) > 0
  AND NOT EXISTS (
      SELECT 1 FROM facility_owners fo JOIN owner_applications a ON a.user_id = fo.owner_id
      WHERE fo.facility_id = f.facility_id
        AND TRIM(REGEXP_REPLACE(a.business_address, '[[:space:]]+', ' ')) COLLATE utf8mb4_unicode_ci
            = TRIM(REGEXP_REPLACE(f.address, '[[:space:]]+', ' '))
  )
  AND NOT EXISTS (
      SELECT 1 FROM audit_logs l JOIN owner_applications a ON a.application_id = l.target_id
      WHERE l.target_type = 'owner_application' AND l.action_name = 'provision_application_facility'
        AND JSON_UNQUOTE(JSON_EXTRACT(l.details, '$.facility_id')) = CAST(f.facility_id AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_bin
        AND TRIM(REGEXP_REPLACE(a.business_address, '[[:space:]]+', ' ')) COLLATE utf8mb4_unicode_ci
            = TRIM(REGEXP_REPLACE(f.address, '[[:space:]]+', ' '))
  );
