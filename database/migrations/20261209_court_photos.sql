-- Add optional court photo path for Owner-uploaded court photos shown to Players.
ALTER TABLE courts
    ADD COLUMN photo_path VARCHAR(255) NULL AFTER court_status;
