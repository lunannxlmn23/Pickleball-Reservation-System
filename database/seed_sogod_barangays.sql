-- Select the verified PickleReserve schema before executing this data seed.
-- Keep existing IDs and names. Treat an optional Barangay prefix and the
-- Poblacion suffix on Zone names as equivalent. The unique name index also
-- protects exact names if two sessions run the seed at the same time.
INSERT INTO barangays (barangay_name)
SELECT seed.barangay_name
FROM JSON_TABLE(
    '["San Pedro","Zone V Poblacion","Rizal","San Roque","Zone I","Pandan","Zone II","Zone III","Zone IV"]',
    '$[*]' COLUMNS (barangay_name VARCHAR(100) PATH '$')
) AS seed
WHERE NOT EXISTS (
    SELECT 1 FROM barangays AS existing
    WHERE REGEXP_REPLACE(
        REGEXP_REPLACE(LOWER(TRIM(REGEXP_REPLACE(existing.barangay_name, '[[:space:]]+', ' '))), '^barangay ', ''),
        '^(zone (i|ii|iii|iv|v)) poblacion$', '$1'
    ) COLLATE utf8mb4_unicode_ci =
    REGEXP_REPLACE(LOWER(seed.barangay_name), '^(zone (i|ii|iii|iv|v)) poblacion$', '$1') COLLATE utf8mb4_unicode_ci
)
ON DUPLICATE KEY UPDATE barangay_id = barangays.barangay_id;
