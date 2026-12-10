ALTER TABLE reservations
    MODIFY COLUMN cancelled_by ENUM('owner','admin','player') NULL;
