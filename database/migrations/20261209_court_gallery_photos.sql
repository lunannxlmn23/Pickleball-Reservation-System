CREATE TABLE IF NOT EXISTS court_photos (
    photo_id INT NOT NULL AUTO_INCREMENT,
    court_id INT NOT NULL,
    photo_path VARCHAR(255) NOT NULL,
    caption VARCHAR(120) DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (photo_id),
    KEY idx_court_photos_court_order (court_id, sort_order, photo_id),
    CONSTRAINT fk_pr_court_photos_court FOREIGN KEY (court_id) REFERENCES courts (court_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO court_photos (court_id, photo_path, sort_order)
SELECT c.court_id, c.photo_path, 0
FROM courts c
WHERE c.photo_path IS NOT NULL
  AND c.photo_path <> ''
  AND NOT EXISTS (
      SELECT 1 FROM court_photos p
      WHERE p.court_id = c.court_id AND p.photo_path = c.photo_path
  );
