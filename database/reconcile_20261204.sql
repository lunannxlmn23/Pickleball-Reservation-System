-- Catch-up migration for the audited PickleReserve schema and the fully migrated schema.
-- Select the intended schema first. Run on a disposable clone before any deployment.
-- A temporary procedure in the selected schema provides guards and Workbench-compatible flow control.
-- Execute with stop-on-error enabled. MySQL requires CREATE TRIGGER at top level.
SET @pr_reconcile_ddl=NULL, @pr_reconcile_settings=NULL, @pr_reconcile_trigger_missing=NULL;
DELIMITER $$
CREATE PROCEDURE pr_reconcile_20261204()
SQL SECURITY INVOKER
BEGIN
  DECLARE changed INT DEFAULT 0;
  DECLARE incompatible INT DEFAULT 0;
  DECLARE lock_name VARCHAR(64);
  DECLARE locked INT DEFAULT 0;
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    IF locked = 1 THEN DO RELEASE_LOCK(lock_name); END IF;
    RESIGNAL;
  END;

  IF DATABASE() IS NULL OR NOT EXISTS (
    SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND CONSTRAINT_NAME='PRIMARY' AND COLUMN_NAME='id'
  ) OR NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users'
      AND COLUMN_NAME='id' AND COLUMN_TYPE='int' AND EXTRA='auto_increment'
  ) OR NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations'
      AND COLUMN_NAME='active_schedule_id' AND EXTRA='STORED GENERATED'
  ) OR NOT EXISTS (
    SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='facility_owners' AND TABLE_TYPE='BASE TABLE'
  ) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Select a compatible PickleReserve schema before running reconciliation.';
  END IF;

  SET lock_name=CONCAT('pr-reconcile:',LEFT(SHA2(DATABASE(),256),48));
  SELECT GET_LOCK(lock_name,0) INTO locked;
  IF COALESCE(locked,0) <> 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Another reconciliation is running, or the schema lock is unavailable.';
  END IF;

  -- Require existing definitions to match before the first persistent change.
  -- The only supported definition upgrades are the owner-only cancellation actor
  -- enum and the early audit actor NOT NULL definition.
  WITH expected AS (
  SELECT j.k, j.t, j.n, j.sig FROM JSON_TABLE(
'[
["table","attendance","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","audit_logs","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","barangays","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","court_date_hours","","[\\"InnoDB\\",\\"utf8mb4_0900_ai_ci\\"]"],
["table","court_permissions","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","court_schedules","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","court_weekly_hours","","[\\"InnoDB\\",\\"utf8mb4_0900_ai_ci\\"]"],
["table","courts","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","disputes","","[\\"InnoDB\\",\\"utf8mb4_0900_ai_ci\\"]"],
["table","facilities","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","facility_owners","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","notifications","","[\\"InnoDB\\",\\"utf8mb4_0900_ai_ci\\"]"],
["table","owner_application_documents","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","owner_applications","","[\\"InnoDB\\",\\"utf8mb4_0900_ai_ci\\"]"],
["table","payments","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","platform_settings","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","refunds","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","reservations","","[\\"InnoDB\\",\\"utf8mb4_unicode_ci\\"]"],
["table","users","","[\\"InnoDB\\",\\"utf8mb4_0900_ai_ci\\"]"],
["column","attendance","attendance_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","attendance","reservation_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","attendance","check_in","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","attendance","check_out","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","attendance","recorded_by","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","attendance","created_at","[\\"timestamp\\",\\"YES\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","audit_logs","log_id","[\\"bigint unsigned\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","audit_logs","actor_id","[\\"int\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","audit_logs","action_name","[\\"varchar(80)\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","audit_logs","target_type","[\\"varchar(80)\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","audit_logs","target_id","[\\"bigint unsigned\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","audit_logs","details","[\\"json\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","audit_logs","created_at","[\\"datetime\\",\\"NO\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","barangays","barangay_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","barangays","barangay_name","[\\"varchar(100)\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","court_date_hours","court_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","court_date_hours","local_date","[\\"date\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","court_date_hours","opens_minute","[\\"smallint unsigned\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","court_date_hours","closes_minute","[\\"smallint unsigned\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","court_permissions","permission_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","court_permissions","facility_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","court_permissions","permission_type","[\\"enum(''Government Authorization'',''Private Owner Consent'')\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","court_permissions","authorized_representative","[\\"varchar(150)\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","court_permissions","representative_position","[\\"varchar(100)\\",\\"YES\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","court_permissions","document_path","[\\"varchar(500)\\",\\"YES\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","court_permissions","permission_status","[\\"enum(''Pending'',''Approved'',''Rejected'',''Expired'')\\",\\"NO\\",\\"Pending\\",\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","court_permissions","verified_by","[\\"int\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","court_permissions","verified_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","court_permissions","valid_until","[\\"date\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","court_permissions","submitted_at","[\\"timestamp\\",\\"YES\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","court_schedules","schedule_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","court_schedules","court_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","court_schedules","start_time","[\\"datetime\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","court_schedules","end_time","[\\"datetime\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","court_schedules","schedule_status","[\\"enum(''Available'',''Blocked'')\\",\\"NO\\",\\"Available\\",\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","court_schedules","block_reason","[\\"varchar(255)\\",\\"YES\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","court_schedules","created_at","[\\"timestamp\\",\\"YES\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","court_schedules","calendar_closed","[\\"tinyint(1)\\",\\"NO\\",\\"0\\",null,\\"\\",\\"\\"]"],
["column","court_weekly_hours","court_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","court_weekly_hours","weekday","[\\"tinyint unsigned\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","court_weekly_hours","opens_minute","[\\"smallint unsigned\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","court_weekly_hours","closes_minute","[\\"smallint unsigned\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","courts","court_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","courts","facility_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","courts","court_name","[\\"varchar(100)\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","courts","hourly_rate","[\\"decimal(10,2)\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","courts","deposit_percent","[\\"decimal(5,2)\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","courts","court_status","[\\"enum(''Active'',''Inactive'',''Maintenance'')\\",\\"NO\\",\\"Active\\",\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","courts","created_at","[\\"timestamp\\",\\"YES\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","courts","weekly_hours_configured","[\\"tinyint(1)\\",\\"NO\\",\\"0\\",null,\\"\\",\\"\\"]"],
["column","disputes","dispute_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","disputes","reservation_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","disputes","reason","[\\"varchar(500)\\",\\"NO\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","disputes","evidence_key","[\\"varchar(100)\\",\\"YES\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","disputes","created_at","[\\"datetime\\",\\"NO\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","disputes","decision","[\\"enum(''uphold'',''overturn_no_show'',''require_refund'')\\",\\"YES\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","disputes","decision_reason","[\\"varchar(500)\\",\\"YES\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","disputes","decided_by","[\\"int\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","disputes","decided_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","facilities","facility_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","facilities","barangay_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","facilities","facility_name","[\\"varchar(150)\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","facilities","facility_type","[\\"enum(''Public'',''Private'')\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","facilities","address","[\\"text\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","facilities","description","[\\"text\\",\\"YES\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","facilities","contact_number","[\\"varchar(20)\\",\\"YES\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","facilities","listing_status","[\\"enum(''Pending Approval'',''Active'',''Rejected'',''Suspended'')\\",\\"NO\\",\\"Pending Approval\\",\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","facilities","created_at","[\\"timestamp\\",\\"YES\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","facilities","no_show_grace_minutes","[\\"smallint unsigned\\",\\"NO\\",\\"15\\",null,\\"\\",\\"\\"]"],
["column","facilities","no_show_grace_override","[\\"tinyint(1)\\",\\"NO\\",\\"0\\",null,\\"\\",\\"\\"]"],
["column","facility_owners","facility_owner_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","facility_owners","facility_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","facility_owners","owner_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","facility_owners","assignment_status","[\\"enum(''Active'',''Inactive'')\\",\\"NO\\",\\"Active\\",\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","facility_owners","assigned_at","[\\"timestamp\\",\\"YES\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","notifications","notification_id","[\\"bigint unsigned\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","notifications","user_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","notifications","message","[\\"varchar(750)\\",\\"NO\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","notifications","created_at","[\\"datetime\\",\\"NO\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","notifications","read_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","owner_application_documents","document_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","owner_application_documents","application_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","owner_application_documents","document_type","[\\"enum(''business'',''facility'')\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","owner_application_documents","storage_key","[\\"varchar(100)\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","owner_application_documents","uploaded_at","[\\"datetime\\",\\"NO\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","owner_applications","application_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","owner_applications","user_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","owner_applications","business_name","[\\"varchar(150)\\",\\"YES\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","owner_applications","business_type","[\\"enum(''individual'',''company'',''community'',''other'')\\",\\"YES\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","owner_applications","business_address","[\\"varchar(500)\\",\\"YES\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","owner_applications","contact_number","[\\"varchar(30)\\",\\"YES\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","owner_applications","application_status","[\\"enum(''pending'',''approved'',''rejected'')\\",\\"NO\\",\\"pending\\",\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","owner_applications","application_date","[\\"timestamp\\",\\"YES\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","owner_applications","reviewed_by","[\\"int\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","owner_applications","reviewed_at","[\\"timestamp\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","owner_applications","rejection_reason","[\\"varchar(500)\\",\\"YES\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","payments","payment_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","payments","reservation_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","payments","payment_method","[\\"enum(''GCash'',''Bank Transfer'')\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","payments","amount","[\\"decimal(10,2)\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","payments","receipt_path","[\\"varchar(500)\\",\\"YES\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","payments","payment_status","[\\"enum(''Unpaid'',''Pending Verification'',''Paid'',''Rejected'',''Refund Pending'',''Refunded'')\\",\\"NO\\",\\"Unpaid\\",\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","payments","verified_by","[\\"int\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","payments","verification_notes","[\\"text\\",\\"YES\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","payments","submitted_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","payments","verified_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","payments","created_at","[\\"timestamp\\",\\"YES\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","platform_settings","setting_key","[\\"varchar(64)\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","platform_settings","setting_value","[\\"varchar(100)\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","platform_settings","updated_by","[\\"int\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","platform_settings","updated_at","[\\"datetime\\",\\"NO\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED on update CURRENT_TIMESTAMP\\",\\"\\"]"],
["column","refunds","refund_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","refunds","payment_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","refunds","refund_amount","[\\"decimal(10,2)\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","refunds","refund_method","[\\"enum(''GCash'',''Bank Transfer'')\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","refunds","refund_reason","[\\"text\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","refunds","refund_status","[\\"enum(''Pending'',''Processing'',''Completed'',''Failed'',''Rejected'')\\",\\"NO\\",\\"Pending\\",\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","refunds","approved_by","[\\"int\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","refunds","processed_by","[\\"int\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","refunds","processed_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","refunds","created_at","[\\"timestamp\\",\\"YES\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","reservations","reservation_id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","reservations","booking_reference","[\\"varchar(30)\\",\\"NO\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","reservations","schedule_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","player_id","[\\"int\\",\\"NO\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","reservation_status","[\\"enum(''Pending'',''Approved'',''Confirmed'',''Checked In'',''Completed'',''No-Show'',''Cancelled'',''Expired'',''Rejected'',''Held'')\\",\\"NO\\",\\"Pending\\",\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","reservations","no_show_flagged_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","no_show_confirmed_by","[\\"int\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","no_show_confirmed_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","cancellation_reason","[\\"text\\",\\"YES\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","reservations","cancelled_by","[\\"enum(''owner'',''admin'')\\",\\"YES\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","reservations","cancelled_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","refund_required","[\\"tinyint(1)\\",\\"NO\\",\\"0\\",null,\\"\\",\\"\\"]"],
["column","reservations","agreed_amount","[\\"decimal(10,2)\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","rejection_reason","[\\"text\\",\\"YES\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","reservations","rejected_by","[\\"int\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","rejected_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","hold_expires_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","hourly_rate_snapshot","[\\"decimal(10,2)\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","deposit_percent_snapshot","[\\"decimal(5,2)\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","deposit_amount_snapshot","[\\"decimal(10,2)\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","cancellation_policy_snapshot","[\\"varchar(1000)\\",\\"YES\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","reservations","created_at","[\\"timestamp\\",\\"YES\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED\\",\\"\\"]"],
["column","reservations","updated_at","[\\"timestamp\\",\\"YES\\",\\"CURRENT_TIMESTAMP\\",null,\\"DEFAULT_GENERATED on update CURRENT_TIMESTAMP\\",\\"\\"]"],
["column","reservations","active_schedule_id","[\\"int\\",\\"YES\\",null,null,\\"STORED GENERATED\\",\\"(case when (`reservation_status` in (_utf8mb4\\\\\\\\''Pending\\\\\\\\'',_utf8mb4\\\\\\\\''Approved\\\\\\\\'',_utf8mb4\\\\\\\\''Confirmed\\\\\\\\'',_utf8mb4\\\\\\\\''Checked In\\\\\\\\'',_utf8mb4\\\\\\\\''Held\\\\\\\\'')) then `schedule_id` else NULL end)\\"]"],
["column","reservations","completed_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","completed_by","[\\"int\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","refund_done_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","refund_done_by","[\\"int\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","refund_reference","[\\"varchar(500)\\",\\"YES\\",null,\\"utf8mb4_unicode_ci\\",\\"\\",\\"\\"]"],
["column","reservations","refund_required_at","[\\"datetime\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","no_show_grace_snapshot","[\\"smallint unsigned\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","dispute_window_snapshot","[\\"smallint unsigned\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","reservations","overdue_refund_days_snapshot","[\\"smallint unsigned\\",\\"YES\\",null,null,\\"\\",\\"\\"]"],
["column","users","id","[\\"int\\",\\"NO\\",null,null,\\"auto_increment\\",\\"\\"]"],
["column","users","username","[\\"varchar(100)\\",\\"NO\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","users","fullname","[\\"varchar(200)\\",\\"NO\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","users","email","[\\"varchar(200)\\",\\"YES\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","users","password","[\\"varchar(250)\\",\\"NO\\",null,\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","users","role","[\\"enum(''player'',''owner'',''admin'')\\",\\"NO\\",\\"player\\",\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["column","users","account_status","[\\"enum(''Active'',''Suspended'')\\",\\"NO\\",\\"Active\\",\\"utf8mb4_0900_ai_ci\\",\\"\\",\\"\\"]"],
["index","attendance","fk_pr_att_recorded_by","[1,\\"BTREE\\",\\"YES\\",\\"recorded_by::A\\"]"],
["index","attendance","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"attendance_id::A\\"]"],
["index","attendance","reservation_id","[0,\\"BTREE\\",\\"YES\\",\\"reservation_id::A\\"]"],
["index","audit_logs","idx_pr_audit_actor_created","[1,\\"BTREE\\",\\"YES\\",\\"actor_id::A,created_at::A\\"]"],
["index","audit_logs","idx_pr_audit_target","[1,\\"BTREE\\",\\"YES\\",\\"target_type::A,target_id::A,created_at::A\\"]"],
["index","audit_logs","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"log_id::A\\"]"],
["index","barangays","barangay_name","[0,\\"BTREE\\",\\"YES\\",\\"barangay_name::A\\"]"],
["index","barangays","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"barangay_id::A\\"]"],
["index","court_date_hours","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"court_id::A,local_date::A\\"]"],
["index","court_permissions","fk_pr_cp_facility","[1,\\"BTREE\\",\\"YES\\",\\"facility_id::A\\"]"],
["index","court_permissions","fk_pr_cp_verified_by","[1,\\"BTREE\\",\\"YES\\",\\"verified_by::A\\"]"],
["index","court_permissions","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"permission_id::A\\"]"],
["index","court_schedules","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"schedule_id::A\\"]"],
["index","court_schedules","uq_court_time","[0,\\"BTREE\\",\\"YES\\",\\"court_id::A,start_time::A\\"]"],
["index","court_weekly_hours","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"court_id::A,weekday::A\\"]"],
["index","courts","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"court_id::A\\"]"],
["index","courts","uq_court_name","[0,\\"BTREE\\",\\"YES\\",\\"facility_id::A,court_name::A\\"]"],
["index","disputes","fk_pr_dispute_admin","[1,\\"BTREE\\",\\"YES\\",\\"decided_by::A\\"]"],
["index","disputes","idx_pr_dispute_queue","[1,\\"BTREE\\",\\"YES\\",\\"decision::A,created_at::A\\"]"],
["index","disputes","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"dispute_id::A\\"]"],
["index","disputes","reservation_id","[0,\\"BTREE\\",\\"YES\\",\\"reservation_id::A\\"]"],
["index","facilities","fk_pr_facilities_barangay","[1,\\"BTREE\\",\\"YES\\",\\"barangay_id::A\\"]"],
["index","facilities","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"facility_id::A\\"]"],
["index","facility_owners","fk_pr_fo_owner","[1,\\"BTREE\\",\\"YES\\",\\"owner_id::A\\"]"],
["index","facility_owners","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"facility_owner_id::A\\"]"],
["index","facility_owners","uq_facility_owner","[0,\\"BTREE\\",\\"YES\\",\\"facility_id::A,owner_id::A\\"]"],
["index","notifications","idx_pr_notifications_user","[1,\\"BTREE\\",\\"YES\\",\\"user_id::A,read_at::A,notification_id::A\\"]"],
["index","notifications","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"notification_id::A\\"]"],
["index","owner_application_documents","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"document_id::A\\"]"],
["index","owner_application_documents","uq_pr_owner_document_storage","[0,\\"BTREE\\",\\"YES\\",\\"storage_key::A\\"]"],
["index","owner_application_documents","uq_pr_owner_document_type","[0,\\"BTREE\\",\\"YES\\",\\"application_id::A,document_type::A\\"]"],
["index","owner_applications","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"application_id::A\\"]"],
["index","owner_applications","reviewed_by","[1,\\"BTREE\\",\\"YES\\",\\"reviewed_by::A\\"]"],
["index","owner_applications","user_id","[0,\\"BTREE\\",\\"YES\\",\\"user_id::A\\"]"],
["index","payments","fk_pr_pay_verified_by","[1,\\"BTREE\\",\\"YES\\",\\"verified_by::A\\"]"],
["index","payments","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"payment_id::A\\"]"],
["index","payments","reservation_id","[0,\\"BTREE\\",\\"YES\\",\\"reservation_id::A\\"]"],
["index","platform_settings","idx_pr_settings_updated_by","[1,\\"BTREE\\",\\"YES\\",\\"updated_by::A\\"]"],
["index","platform_settings","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"setting_key::A\\"]"],
["index","refunds","fk_pr_ref_approved_by","[1,\\"BTREE\\",\\"YES\\",\\"approved_by::A\\"]"],
["index","refunds","fk_pr_ref_processed_by","[1,\\"BTREE\\",\\"YES\\",\\"processed_by::A\\"]"],
["index","refunds","payment_id","[0,\\"BTREE\\",\\"YES\\",\\"payment_id::A\\"]"],
["index","refunds","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"refund_id::A\\"]"],
["index","reservations","booking_reference","[0,\\"BTREE\\",\\"YES\\",\\"booking_reference::A\\"]"],
["index","reservations","fk_pr_completed_by","[1,\\"BTREE\\",\\"YES\\",\\"completed_by::A\\"]"],
["index","reservations","fk_pr_refund_done_by","[1,\\"BTREE\\",\\"YES\\",\\"refund_done_by::A\\"]"],
["index","reservations","fk_pr_res_no_show","[1,\\"BTREE\\",\\"YES\\",\\"no_show_confirmed_by::A\\"]"],
["index","reservations","fk_pr_res_rejected_by","[1,\\"BTREE\\",\\"YES\\",\\"rejected_by::A\\"]"],
["index","reservations","fk_pr_reservation_schedule","[1,\\"BTREE\\",\\"YES\\",\\"schedule_id::A\\"]"],
["index","reservations","idx_player_reservations","[1,\\"BTREE\\",\\"YES\\",\\"player_id::A\\"]"],
["index","reservations","idx_pr_refund_due","[1,\\"BTREE\\",\\"YES\\",\\"refund_required::A,refund_done_at::A\\"]"],
["index","reservations","idx_reservation_status","[1,\\"BTREE\\",\\"YES\\",\\"reservation_status::A\\"]"],
["index","reservations","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"reservation_id::A\\"]"],
["index","reservations","uq_active_schedule","[0,\\"BTREE\\",\\"YES\\",\\"active_schedule_id::A\\"]"],
["index","users","email","[0,\\"BTREE\\",\\"YES\\",\\"email::A\\"]"],
["index","users","PRIMARY","[0,\\"BTREE\\",\\"YES\\",\\"id::A\\"]"],
["index","users","username","[0,\\"BTREE\\",\\"YES\\",\\"username::A\\"]"],
["constraint","attendance","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","attendance","reservation_id","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","attendance","fk_pr_att_recorded_by","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"recorded_by:users.id:local\\"]"],
["constraint","attendance","fk_pr_att_reservation","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"reservation_id:reservations.reservation_id:local\\"]"],
["constraint","attendance","attendance_chk_1","[\\"CHECK\\",\\"YES\\",\\"((`check_out` is null) or ((`check_in` is not null) and (`check_out` >= `check_in`)))\\",null,null,null]"],
["constraint","audit_logs","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","audit_logs","fk_pr_audit_actor","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"RESTRICT\\",\\"RESTRICT\\",\\"actor_id:users.id:local\\"]"],
["constraint","barangays","barangay_name","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","barangays","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","court_date_hours","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","court_date_hours","fk_pr_date_court","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"RESTRICT\\",\\"RESTRICT\\",\\"court_id:courts.court_id:local\\"]"],
["constraint","court_date_hours","chk_pr_date_window","[\\"CHECK\\",\\"YES\\",\\"(((`opens_minute` is null) and (`closes_minute` is null)) or ((`opens_minute` is not null) and (`closes_minute` is not null) and (`closes_minute` <= 1440) and (`closes_minute` >= (`opens_minute` + 60)) and ((`opens_minute` % 60) = 0) and ((`closes_minute` % 60) = 0)))\\",null,null,null]"],
["constraint","court_permissions","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","court_permissions","fk_pr_cp_facility","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"facility_id:facilities.facility_id:local\\"]"],
["constraint","court_permissions","fk_pr_cp_verified_by","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"verified_by:users.id:local\\"]"],
["constraint","court_schedules","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","court_schedules","uq_court_time","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","court_schedules","fk_pr_cs_court","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"court_id:courts.court_id:local\\"]"],
["constraint","court_schedules","court_schedules_chk_1","[\\"CHECK\\",\\"YES\\",\\"(`end_time` = (`start_time` + interval 1 hour))\\",null,null,null]"],
["constraint","court_schedules","court_schedules_chk_2","[\\"CHECK\\",\\"YES\\",\\"(`end_time` > `start_time`)\\",null,null,null]"],
["constraint","court_weekly_hours","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","court_weekly_hours","fk_pr_weekly_court","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"RESTRICT\\",\\"RESTRICT\\",\\"court_id:courts.court_id:local\\"]"],
["constraint","court_weekly_hours","chk_pr_weekly_weekday","[\\"CHECK\\",\\"YES\\",\\"(`weekday` between 1 and 7)\\",null,null,null]"],
["constraint","court_weekly_hours","chk_pr_weekly_window","[\\"CHECK\\",\\"YES\\",\\"((`closes_minute` <= 1440) and (`closes_minute` >= (`opens_minute` + 60)) and ((`opens_minute` % 60) = 0) and ((`closes_minute` % 60) = 0))\\",null,null,null]"],
["constraint","courts","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","courts","uq_court_name","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","courts","fk_pr_courts_facility","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"facility_id:facilities.facility_id:local\\"]"],
["constraint","courts","chk_pr_court_deposit_percent","[\\"CHECK\\",\\"YES\\",\\"((`deposit_percent` is null) or ((`deposit_percent` between 20 and 100) and (`deposit_percent` = round(`deposit_percent`,0))))\\",null,null,null]"],
["constraint","courts","courts_chk_1","[\\"CHECK\\",\\"YES\\",\\"(`hourly_rate` >= 0)\\",null,null,null]"],
["constraint","disputes","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","disputes","reservation_id","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","disputes","fk_pr_dispute_admin","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"RESTRICT\\",\\"RESTRICT\\",\\"decided_by:users.id:local\\"]"],
["constraint","disputes","fk_pr_dispute_reservation","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"RESTRICT\\",\\"RESTRICT\\",\\"reservation_id:reservations.reservation_id:local\\"]"],
["constraint","facilities","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","facilities","fk_pr_facilities_barangay","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"barangay_id:barangays.barangay_id:local\\"]"],
["constraint","facilities","chk_pr_no_show_grace","[\\"CHECK\\",\\"YES\\",\\"(`no_show_grace_minutes` <= 1440)\\",null,null,null]"],
["constraint","facility_owners","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","facility_owners","uq_facility_owner","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","facility_owners","fk_pr_fo_facility","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"facility_id:facilities.facility_id:local\\"]"],
["constraint","facility_owners","fk_pr_fo_owner","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"owner_id:users.id:local\\"]"],
["constraint","notifications","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","notifications","fk_pr_notification_user","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"RESTRICT\\",\\"RESTRICT\\",\\"user_id:users.id:local\\"]"],
["constraint","owner_application_documents","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","owner_application_documents","uq_pr_owner_document_storage","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","owner_application_documents","uq_pr_owner_document_type","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","owner_application_documents","fk_pr_owner_document_application","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"RESTRICT\\",\\"RESTRICT\\",\\"application_id:owner_applications.application_id:local\\"]"],
["constraint","owner_applications","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","owner_applications","user_id","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","owner_applications","owner_applications_ibfk_1","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"user_id:users.id:local\\"]"],
["constraint","owner_applications","owner_applications_ibfk_2","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"reviewed_by:users.id:local\\"]"],
["constraint","payments","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","payments","reservation_id","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","payments","fk_pr_pay_reservation","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"reservation_id:reservations.reservation_id:local\\"]"],
["constraint","payments","fk_pr_pay_verified_by","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"verified_by:users.id:local\\"]"],
["constraint","payments","payments_chk_1","[\\"CHECK\\",\\"YES\\",\\"(`amount` > 0)\\",null,null,null]"],
["constraint","platform_settings","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","platform_settings","fk_pr_settings_updated_by","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"RESTRICT\\",\\"RESTRICT\\",\\"updated_by:users.id:local\\"]"],
["constraint","refunds","payment_id","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","refunds","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","refunds","fk_pr_ref_approved_by","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"approved_by:users.id:local\\"]"],
["constraint","refunds","fk_pr_ref_payment","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"payment_id:payments.payment_id:local\\"]"],
["constraint","refunds","fk_pr_ref_processed_by","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"processed_by:users.id:local\\"]"],
["constraint","refunds","refunds_chk_1","[\\"CHECK\\",\\"YES\\",\\"(`refund_amount` > 0)\\",null,null,null]"],
["constraint","reservations","booking_reference","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","reservations","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","reservations","uq_active_schedule","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","reservations","fk_pr_completed_by","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"RESTRICT\\",\\"RESTRICT\\",\\"completed_by:users.id:local\\"]"],
["constraint","reservations","fk_pr_refund_done_by","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"RESTRICT\\",\\"RESTRICT\\",\\"refund_done_by:users.id:local\\"]"],
["constraint","reservations","fk_pr_reservation_schedule","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"RESTRICT\\",\\"RESTRICT\\",\\"schedule_id:court_schedules.schedule_id:local\\"]"],
["constraint","reservations","fk_pr_res_no_show","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"no_show_confirmed_by:users.id:local\\"]"],
["constraint","reservations","fk_pr_res_player","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"NO ACTION\\",\\"NO ACTION\\",\\"player_id:users.id:local\\"]"],
["constraint","reservations","fk_pr_res_rejected_by","[\\"FOREIGN KEY\\",\\"YES\\",null,\\"RESTRICT\\",\\"RESTRICT\\",\\"rejected_by:users.id:local\\"]"],
["constraint","reservations","chk_pr_res_agreed_amount","[\\"CHECK\\",\\"YES\\",\\"((`agreed_amount` is null) or (`agreed_amount` >= 0))\\",null,null,null]"],
["constraint","reservations","chk_pr_res_deposit_amount_snapshot","[\\"CHECK\\",\\"YES\\",\\"((`deposit_amount_snapshot` is null) or (`deposit_amount_snapshot` >= 0))\\",null,null,null]"],
["constraint","reservations","chk_pr_res_deposit_percent_snapshot","[\\"CHECK\\",\\"YES\\",\\"((`deposit_percent_snapshot` is null) or (`deposit_percent_snapshot` between 20 and 100))\\",null,null,null]"],
["constraint","reservations","chk_pr_res_held_snapshot","[\\"CHECK\\",\\"YES\\",\\"((`reservation_status` <> _utf8mb4\\\\\\\\''Held\\\\\\\\'') or ((`hold_expires_at` is not null) and (`hourly_rate_snapshot` is not null) and (`deposit_percent_snapshot` is not null) and (`deposit_amount_snapshot` is not null) and (`cancellation_policy_snapshot` is not null)))\\",null,null,null]"],
["constraint","reservations","chk_pr_res_hourly_snapshot","[\\"CHECK\\",\\"YES\\",\\"((`hourly_rate_snapshot` is null) or (`hourly_rate_snapshot` >= 0))\\",null,null,null]"],
["constraint","users","email","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["constraint","users","PRIMARY","[\\"PRIMARY KEY\\",\\"YES\\",null,null,null,null]"],
["constraint","users","username","[\\"UNIQUE\\",\\"YES\\",null,null,null,null]"],
["trigger","reservations","pr_reservations_prevent_delete","[\\"BEFORE\\",\\"DELETE\\",\\"SIGNAL SQLSTATE ''45000'' SET MESSAGE_TEXT = ''Reservations are retained for history''\\"]"]
]', '$[*]' COLUMNS (
    k VARCHAR(16) PATH '$[0]', t VARCHAR(64) PATH '$[1]', n VARCHAR(64) PATH '$[2]', sig VARCHAR(2048) PATH '$[3]'
  )) AS j
),
  actual AS (
SELECT 'table' AS k,TABLE_NAME AS t,'' AS n,JSON_ARRAY(ENGINE,TABLE_COLLATION) AS sig
FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'
UNION ALL
SELECT 'column',TABLE_NAME,COLUMN_NAME,JSON_ARRAY(COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,COLLATION_NAME,EXTRA,GENERATION_EXPRESSION)
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
UNION ALL
SELECT 'index',TABLE_NAME,INDEX_NAME,JSON_ARRAY(NON_UNIQUE,INDEX_TYPE,IS_VISIBLE,
 GROUP_CONCAT(CONCAT_WS(':',COALESCE(COLUMN_NAME,EXPRESSION),COALESCE(SUB_PART,''),COALESCE(COLLATION,'')) ORDER BY SEQ_IN_INDEX))
FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE,INDEX_TYPE,IS_VISIBLE
UNION ALL
SELECT 'constraint',t.TABLE_NAME,t.CONSTRAINT_NAME,JSON_ARRAY(t.CONSTRAINT_TYPE,t.ENFORCED,c.CHECK_CLAUSE,r.UPDATE_RULE,r.DELETE_RULE,
 (SELECT GROUP_CONCAT(CONCAT(k.COLUMN_NAME,':',k.REFERENCED_TABLE_NAME,'.',k.REFERENCED_COLUMN_NAME,':',IF(k.REFERENCED_TABLE_SCHEMA=DATABASE(),'local','external')) ORDER BY k.ORDINAL_POSITION)
  FROM information_schema.KEY_COLUMN_USAGE k WHERE k.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND k.TABLE_NAME=t.TABLE_NAME AND k.CONSTRAINT_NAME=t.CONSTRAINT_NAME AND k.REFERENCED_TABLE_NAME IS NOT NULL))
FROM information_schema.TABLE_CONSTRAINTS t
LEFT JOIN information_schema.CHECK_CONSTRAINTS c ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME AND t.CONSTRAINT_TYPE='CHECK'
LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND r.TABLE_NAME=t.TABLE_NAME AND r.CONSTRAINT_NAME=t.CONSTRAINT_NAME
WHERE t.CONSTRAINT_SCHEMA=DATABASE()
UNION ALL
SELECT 'trigger',EVENT_OBJECT_TABLE,TRIGGER_NAME,JSON_ARRAY(ACTION_TIMING,EVENT_MANIPULATION,ACTION_STATEMENT)
FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
  ),
  repairable(k,t,n) AS (
    SELECT 'column','court_schedules','calendar_closed'
    UNION ALL
    SELECT 'column','courts','deposit_percent'
    UNION ALL
    SELECT 'column','courts','weekly_hours_configured'
    UNION ALL
    SELECT 'column','facilities','no_show_grace_minutes'
    UNION ALL
    SELECT 'column','facilities','no_show_grace_override'
    UNION ALL
    SELECT 'column','reservations','cancelled_by'
    UNION ALL
    SELECT 'column','reservations','cancelled_at'
    UNION ALL
    SELECT 'column','reservations','refund_required'
    UNION ALL
    SELECT 'column','reservations','agreed_amount'
    UNION ALL
    SELECT 'column','reservations','rejection_reason'
    UNION ALL
    SELECT 'column','reservations','rejected_by'
    UNION ALL
    SELECT 'column','reservations','completed_at'
    UNION ALL
    SELECT 'column','reservations','completed_by'
    UNION ALL
    SELECT 'column','reservations','refund_done_at'
    UNION ALL
    SELECT 'column','reservations','refund_done_by'
    UNION ALL
    SELECT 'column','reservations','refund_reference'
    UNION ALL
    SELECT 'column','reservations','refund_required_at'
    UNION ALL
    SELECT 'column','reservations','no_show_grace_snapshot'
    UNION ALL
    SELECT 'column','reservations','dispute_window_snapshot'
    UNION ALL
    SELECT 'column','reservations','overdue_refund_days_snapshot'
    UNION ALL
    SELECT 'column','users','account_status'
    UNION ALL
    SELECT 'index','reservations','fk_pr_completed_by'
    UNION ALL
    SELECT 'index','reservations','fk_pr_refund_done_by'
    UNION ALL
    SELECT 'index','reservations','fk_pr_res_rejected_by'
    UNION ALL
    SELECT 'index','reservations','idx_pr_refund_due'
    UNION ALL
    SELECT 'constraint','courts','chk_pr_court_deposit_percent'
    UNION ALL
    SELECT 'constraint','facilities','chk_pr_no_show_grace'
    UNION ALL
    SELECT 'constraint','reservations','fk_pr_completed_by'
    UNION ALL
    SELECT 'constraint','reservations','fk_pr_refund_done_by'
    UNION ALL
    SELECT 'constraint','reservations','fk_pr_res_rejected_by'
    UNION ALL
    SELECT 'constraint','reservations','chk_pr_res_agreed_amount'
    UNION ALL
    SELECT 'trigger','reservations','pr_reservations_prevent_delete'
  )
  SELECT COUNT(*) INTO incompatible
  FROM expected e LEFT JOIN actual a ON a.k=e.k AND BINARY a.t=BINARY e.t AND BINARY a.n=BINARY e.n
  WHERE (a.k IS NULL AND NOT (
      EXISTS (SELECT 1 FROM repairable m WHERE m.k=e.k AND m.t=e.t AND m.n=e.n)
      OR (e.t IN ('audit_logs','court_date_hours','court_weekly_hours','disputes','notifications','platform_settings') AND NOT EXISTS (SELECT 1 FROM actual x WHERE x.k='table' AND x.t=e.t))
    ))
    OR (a.k IS NOT NULL AND NOT (CAST(a.sig AS JSON) = CAST(e.sig AS JSON))
      AND NOT (e.k='column' AND e.t='reservations' AND e.n='cancelled_by'
        AND CAST(a.sig AS JSON)=JSON_ARRAY('enum(''owner'')','YES',NULL,'utf8mb4_unicode_ci','',''))
      AND NOT (e.k='column' AND e.t='audit_logs' AND e.n='actor_id'
        AND CAST(a.sig AS JSON)=JSON_ARRAY('int','NO',NULL,NULL,'','')));
  IF incompatible <> 0 OR EXISTS (
    SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()
      AND DELETE_RULE='CASCADE' AND (TABLE_NAME='reservations' OR REFERENCED_TABLE_NAME='reservations')
  ) OR EXISTS (
    SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME IN ('audit_logs','court_date_hours','court_weekly_hours','disputes','notifications','platform_settings') AND TABLE_TYPE <> 'BASE TABLE'
  ) OR EXISTS (
    SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
      AND TRIGGER_NAME='pr_reservations_prevent_delete' AND EVENT_OBJECT_TABLE <> 'reservations'
  ) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unexpected or incomplete schema definition. Run schema_check.sql and review the differences.';
  END IF;

  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='court_schedules' AND COLUMN_NAME='calendar_closed') THEN
    ALTER TABLE court_schedules ADD COLUMN `calendar_closed` tinyint(1) NOT NULL DEFAULT '0' AFTER `created_at`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='courts' AND COLUMN_NAME='deposit_percent') THEN
    ALTER TABLE courts ADD COLUMN `deposit_percent` decimal(5,2) DEFAULT NULL AFTER `hourly_rate`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='courts' AND COLUMN_NAME='weekly_hours_configured') THEN
    ALTER TABLE courts ADD COLUMN `weekly_hours_configured` tinyint(1) NOT NULL DEFAULT '0' AFTER `created_at`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='facilities' AND COLUMN_NAME='no_show_grace_minutes') THEN
    ALTER TABLE facilities ADD COLUMN `no_show_grace_minutes` smallint unsigned NOT NULL DEFAULT '15' AFTER `created_at`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='facilities' AND COLUMN_NAME='no_show_grace_override') THEN
    ALTER TABLE facilities ADD COLUMN `no_show_grace_override` tinyint(1) NOT NULL DEFAULT '0' AFTER `no_show_grace_minutes`;
    UPDATE facilities SET no_show_grace_override=1 WHERE no_show_grace_minutes<>15;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='cancelled_by') THEN
    ALTER TABLE reservations ADD COLUMN `cancelled_by` enum('owner','admin') COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `cancellation_reason`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='cancelled_at') THEN
    ALTER TABLE reservations ADD COLUMN `cancelled_at` datetime DEFAULT NULL AFTER `cancelled_by`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='refund_required') THEN
    ALTER TABLE reservations ADD COLUMN `refund_required` tinyint(1) NOT NULL DEFAULT '0' AFTER `cancelled_at`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='agreed_amount') THEN
    ALTER TABLE reservations ADD COLUMN `agreed_amount` decimal(10,2) DEFAULT NULL AFTER `refund_required`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='rejection_reason') THEN
    ALTER TABLE reservations ADD COLUMN `rejection_reason` text COLLATE utf8mb4_unicode_ci AFTER `agreed_amount`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='rejected_by') THEN
    ALTER TABLE reservations ADD COLUMN `rejected_by` int DEFAULT NULL AFTER `rejection_reason`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='completed_at') THEN
    ALTER TABLE reservations ADD COLUMN `completed_at` datetime DEFAULT NULL AFTER `active_schedule_id`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='completed_by') THEN
    ALTER TABLE reservations ADD COLUMN `completed_by` int DEFAULT NULL AFTER `completed_at`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='refund_done_at') THEN
    ALTER TABLE reservations ADD COLUMN `refund_done_at` datetime DEFAULT NULL AFTER `completed_by`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='refund_done_by') THEN
    ALTER TABLE reservations ADD COLUMN `refund_done_by` int DEFAULT NULL AFTER `refund_done_at`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='refund_reference') THEN
    ALTER TABLE reservations ADD COLUMN `refund_reference` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `refund_done_by`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='refund_required_at') THEN
    ALTER TABLE reservations ADD COLUMN `refund_required_at` datetime DEFAULT NULL AFTER `refund_reference`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='no_show_grace_snapshot') THEN
    ALTER TABLE reservations ADD COLUMN `no_show_grace_snapshot` smallint unsigned DEFAULT NULL AFTER `refund_required_at`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='dispute_window_snapshot') THEN
    ALTER TABLE reservations ADD COLUMN `dispute_window_snapshot` smallint unsigned DEFAULT NULL AFTER `no_show_grace_snapshot`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND COLUMN_NAME='overdue_refund_days_snapshot') THEN
    ALTER TABLE reservations ADD COLUMN `overdue_refund_days_snapshot` smallint unsigned DEFAULT NULL AFTER `dispute_window_snapshot`;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='account_status') THEN
    ALTER TABLE users ADD COLUMN `account_status` enum('Active','Suspended') NOT NULL DEFAULT 'Active' AFTER `role`;
    SET changed=changed+1;
  END IF;
  IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations'
      AND COLUMN_NAME='cancelled_by' AND BINARY COLUMN_TYPE='enum(''owner'')') THEN
    ALTER TABLE reservations MODIFY COLUMN cancelled_by ENUM('owner','admin') COLLATE utf8mb4_unicode_ci NULL;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='courts' AND CONSTRAINT_NAME='chk_pr_court_deposit_percent') THEN
    ALTER TABLE courts ADD CONSTRAINT `chk_pr_court_deposit_percent` CHECK (((`deposit_percent` is null) or ((`deposit_percent` between 20 and 100) and (`deposit_percent` = round(`deposit_percent`,0)))));
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='facilities' AND CONSTRAINT_NAME='chk_pr_no_show_grace') THEN
    ALTER TABLE facilities ADD CONSTRAINT `chk_pr_no_show_grace` CHECK ((`no_show_grace_minutes` <= 1440));
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND INDEX_NAME='fk_pr_res_rejected_by') THEN
    ALTER TABLE reservations ADD KEY `fk_pr_res_rejected_by` (`rejected_by`);
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND INDEX_NAME='fk_pr_completed_by') THEN
    ALTER TABLE reservations ADD KEY `fk_pr_completed_by` (`completed_by`);
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND INDEX_NAME='fk_pr_refund_done_by') THEN
    ALTER TABLE reservations ADD KEY `fk_pr_refund_done_by` (`refund_done_by`);
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND INDEX_NAME='idx_pr_refund_due') THEN
    ALTER TABLE reservations ADD KEY `idx_pr_refund_due` (`refund_required`,`refund_done_at`);
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND CONSTRAINT_NAME='fk_pr_completed_by') THEN
    ALTER TABLE reservations ADD CONSTRAINT `fk_pr_completed_by` FOREIGN KEY (`completed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND CONSTRAINT_NAME='fk_pr_refund_done_by') THEN
    ALTER TABLE reservations ADD CONSTRAINT `fk_pr_refund_done_by` FOREIGN KEY (`refund_done_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND CONSTRAINT_NAME='fk_pr_res_rejected_by') THEN
    ALTER TABLE reservations ADD CONSTRAINT `fk_pr_res_rejected_by` FOREIGN KEY (`rejected_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='reservations' AND CONSTRAINT_NAME='chk_pr_res_agreed_amount') THEN
    ALTER TABLE reservations ADD CONSTRAINT `chk_pr_res_agreed_amount` CHECK (((`agreed_amount` is null) or (`agreed_amount` >= 0)));
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='platform_settings') THEN
    CREATE TABLE `platform_settings` (
      `setting_key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
      `setting_value` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
      `updated_by` int DEFAULT NULL,
      `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`setting_key`),
      KEY `idx_pr_settings_updated_by` (`updated_by`),
      CONSTRAINT `fk_pr_settings_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_logs') THEN
    CREATE TABLE `audit_logs` (
      `log_id` bigint unsigned NOT NULL AUTO_INCREMENT,
      `actor_id` int DEFAULT NULL,
      `action_name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
      `target_type` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
      `target_id` bigint unsigned DEFAULT NULL,
      `details` json DEFAULT NULL,
      `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`log_id`),
      KEY `idx_pr_audit_actor_created` (`actor_id`,`created_at`),
      KEY `idx_pr_audit_target` (`target_type`,`target_id`,`created_at`),
      CONSTRAINT `fk_pr_audit_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='court_weekly_hours') THEN
    CREATE TABLE `court_weekly_hours` (
      `court_id` int NOT NULL,
      `weekday` tinyint unsigned NOT NULL,
      `opens_minute` smallint unsigned NOT NULL,
      `closes_minute` smallint unsigned NOT NULL,
      PRIMARY KEY (`court_id`,`weekday`),
      CONSTRAINT `fk_pr_weekly_court` FOREIGN KEY (`court_id`) REFERENCES `courts` (`court_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
      CONSTRAINT `chk_pr_weekly_weekday` CHECK ((`weekday` between 1 and 7)),
      CONSTRAINT `chk_pr_weekly_window` CHECK (((`closes_minute` <= 1440) and (`closes_minute` >= (`opens_minute` + 60)) and ((`opens_minute` % 60) = 0) and ((`closes_minute` % 60) = 0)))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='court_date_hours') THEN
    CREATE TABLE `court_date_hours` (
      `court_id` int NOT NULL,
      `local_date` date NOT NULL,
      `opens_minute` smallint unsigned DEFAULT NULL,
      `closes_minute` smallint unsigned DEFAULT NULL,
      PRIMARY KEY (`court_id`,`local_date`),
      CONSTRAINT `fk_pr_date_court` FOREIGN KEY (`court_id`) REFERENCES `courts` (`court_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
      CONSTRAINT `chk_pr_date_window` CHECK ((((`opens_minute` is null) and (`closes_minute` is null)) or ((`opens_minute` is not null) and (`closes_minute` is not null) and (`closes_minute` <= 1440) and (`closes_minute` >= (`opens_minute` + 60)) and ((`opens_minute` % 60) = 0) and ((`closes_minute` % 60) = 0))))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notifications') THEN
    CREATE TABLE `notifications` (
      `notification_id` bigint unsigned NOT NULL AUTO_INCREMENT,
      `user_id` int NOT NULL,
      `message` varchar(750) NOT NULL,
      `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `read_at` datetime DEFAULT NULL,
      PRIMARY KEY (`notification_id`),
      KEY `idx_pr_notifications_user` (`user_id`,`read_at`,`notification_id`),
      CONSTRAINT `fk_pr_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
    SET changed=changed+1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='disputes') THEN
    CREATE TABLE `disputes` (
      `dispute_id` int NOT NULL AUTO_INCREMENT,
      `reservation_id` int NOT NULL,
      `reason` varchar(500) NOT NULL,
      `evidence_key` varchar(100) DEFAULT NULL,
      `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `decision` enum('uphold','overturn_no_show','require_refund') DEFAULT NULL,
      `decision_reason` varchar(500) DEFAULT NULL,
      `decided_by` int DEFAULT NULL,
      `decided_at` datetime DEFAULT NULL,
      PRIMARY KEY (`dispute_id`),
      UNIQUE KEY `reservation_id` (`reservation_id`),
      KEY `idx_pr_dispute_queue` (`decision`,`created_at`),
      KEY `fk_pr_dispute_admin` (`decided_by`),
      CONSTRAINT `fk_pr_dispute_admin` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
      CONSTRAINT `fk_pr_dispute_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
    SET changed=changed+1;
  END IF;
  IF EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_logs'
      AND COLUMN_NAME='actor_id' AND IS_NULLABLE='NO') THEN
    ALTER TABLE audit_logs MODIFY COLUMN actor_id INT NULL;
    SET changed=changed+1;
  END IF;

  SELECT NOT EXISTS (SELECT 1 FROM information_schema.TRIGGERS
    WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME='pr_reservations_prevent_delete')
  INTO @pr_reconcile_trigger_missing;

  INSERT INTO platform_settings (setting_key, setting_value)
  SELECT defaults.setting_key, defaults.setting_value
  FROM (
    SELECT 'slot_hold_minutes' AS setting_key, '15' AS setting_value
    UNION ALL
    SELECT 'deposit_min_percent', '20'
    UNION ALL
    SELECT 'deposit_max_percent', '100'
    UNION ALL
    SELECT 'default_deposit_percent', '20'
    UNION ALL
    SELECT 'cancellation_window_hours', '24'
    UNION ALL
    SELECT 'default_no_show_grace_minutes', '15'
    UNION ALL
    SELECT 'dispute_window_hours', '48'
    UNION ALL
    SELECT 'overdue_refund_days', '7'
  ) defaults
  LEFT JOIN platform_settings current_rules ON current_rules.setting_key=defaults.setting_key
  WHERE current_rules.setting_key IS NULL;

  SET @pr_reconcile_settings=ROW_COUNT(), @pr_reconcile_ddl=changed;
END$$
DELIMITER ;
CALL pr_reconcile_20261204();
CREATE TRIGGER IF NOT EXISTS pr_reservations_prevent_delete
BEFORE DELETE ON reservations FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reservations are retained for history';
DROP PROCEDURE pr_reconcile_20261204;
DO RELEASE_LOCK(CONCAT('pr-reconcile:',LEFT(SHA2(DATABASE(),256),48)));
SELECT @pr_reconcile_ddl+@pr_reconcile_trigger_missing AS ddl_changes, @pr_reconcile_settings AS setting_rows_added;
