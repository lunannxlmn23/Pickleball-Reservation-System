-- Optional facility rules shown before booking. Existing bookings keep their original terms.
ALTER TABLE facilities ADD COLUMN booking_rules VARCHAR(600) NULL;
