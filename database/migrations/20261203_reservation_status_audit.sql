-- Automated hold expiry has no signed-in user. Keep the FK for human actors.
ALTER TABLE audit_logs MODIFY COLUMN actor_id INT NULL;
