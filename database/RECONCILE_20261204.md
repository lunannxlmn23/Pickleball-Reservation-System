# PickleReserve schema reconciliation through 20261204

The reconciliation is for the audited partial PickleReserve schema on
MySQL 8.0.45. It also accepts the fully migrated schema. It does not select
a database. It inserts missing settings only, keeps existing values, and
leaves historical booking snapshots unset.

## Original schema comparison

The original `users` primary key is `id INT NOT NULL AUTO_INCREMENT`
(signed). The `player`, `owner`, and `admin` role enum matches. The
existing ten reservation statuses already match, including `Rejected`
and `Held`. The generated `active_schedule_id` expression and
`uq_active_schedule` match, as do the court/start unique key and
one-hour checks. The reconciliation leaves these definitions in place.

The missing tables are `platform_settings`, `audit_logs`,
`court_weekly_hours`, `court_date_hours`, `notifications`, and
`disputes`. All columns, indexes and constraints of those tables are
therefore missing as well. Their exact expected definitions appear in
the CREATE statements in the reconciliation and as individual rows in
the metadata checker.

| Migration | Statement-level comparison |
| --- | --- |
| `20261130_step4_3_reservation_lifecycle` | The single ALTER is reflected partially. `Rejected` and `rejected_at` are present. `agreed_amount`, `rejection_reason`, `rejected_by`, index and FK `fk_pr_res_rejected_by`, and check `chk_pr_res_agreed_amount` are missing. |
| `20261201_owner_application_documents` | Both the ALTER (four business/contact fields) and the document CREATE are reflected in the schema. |
| `20261201_player_booking_holds` | The court ALTER is missing (`deposit_percent` and `chk_pr_court_deposit_percent`). The reservation ALTER is reflected in full (`Held`, expiry, four snapshots, generated expression, and four snapshot checks). The platform settings CREATE, its five seed keys, and the audit log CREATE are absent because the tables are absent. |
| `20261202_owner_reservation_cancellation` | The ALTER (`cancelled_by`, `cancelled_at`, `refund_required`) is missing. The reservation delete trigger is absent from the metadata visible to the original connection. |
| `20261203_owner_operations` | All six statements are missing. Facilities lacks `no_show_grace_minutes` and `chk_pr_no_show_grace`. Reservations lacks `completed_at`, `completed_by`, `refund_done_at`, `refund_done_by`, `refund_reference`, FKs and supporting indexes `fk_pr_completed_by` and `fk_pr_refund_done_by`, and `idx_pr_refund_due`. Both calendar tables are missing. Courts lacks `weekly_hours_configured` and schedules lacks `calendar_closed`. |
| `20261203_reservation_status_audit` | The nullable actor change has no target yet because `audit_logs` is absent. |
| `20261204_admin_foundation` | Both statements are missing (`users.account_status`, `notifications`). |
| `20261204_admin_operations` | All final effects are missing: `cancelled_by` has no existing definition to widen, four refund/policy columns are missing (`refund_required_at`, `no_show_grace_snapshot`, `dispute_window_snapshot`, `overdue_refund_days_snapshot`), `facilities.no_show_grace_override` is missing, three additional setting keys have no target table, and `disputes` is missing. The historical execution of the facility override UPDATE cannot be determined from metadata. The reconcile script initializes that new override from a pre-existing nondefault grace value if present. |

There were no extra table, column, index or constraint definitions in
the original compared with the reference. Some SHOW CREATE output
prints utf8mb4 explicitly in the reference and inherits it from the table
in the original. The effective collations match. Metadata shows final
structure, not which migration file ran. It does not prove trigger absence
if the inspection account lacks trigger metadata access.

On the disposable schema-only clone, the checker found 101 missing
objects (6 tables, 54 columns, 17 indexes, 23 constraints and 1 trigger).
It found no mismatched existing definitions. The first reconciliation
reported 38 DDL changes and 8 setting rows inserted. The next run reported
0 and 0. All 318 schema checks passed after reconciliation.

## Backup and run in MySQL Workbench

If sign-in reports that a database upgrade is required, check the PHP error log
for `missing=users.account_status`. The status column enforces account suspension
and must be present for sign-in and dashboard access. Run the read-only schema
check before deciding whether to apply the reconciliation. Adding the status
column alone leaves other known gaps, including notification and audit tables.

1. Schedule a maintenance window and stop application writers and
   scheduled booking jobs. In **Server → Data Export**, export the selected
   PickleReserve schema with **Dump Structure and Data** to a self-contained
   file. Include routines, triggers and events. Protect the export as
   account data, verify it can be restored to a separate test database,
   and back up private receipt/application storage separately. Record the
   deployment revision and schema grants.
2. Connect with an account authorized for this maintenance. It needs to
   see all target metadata and be able to create/execute/drop the helper
   routine, alter/create tables, insert settings, initialize facility
   overrides when needed, and create the reservation trigger. Use MySQL
   8.0.29 or later within 8.0 for `CREATE TRIGGER IF NOT EXISTS`; validation
   targets 8.0.45. Use the normal MySQL string escaping mode
   (without `NO_BACKSLASH_ESCAPES`).
3. In **Schemas**, double-click the intended database so it is the bold
   default. In a separate tab, run `SELECT DATABASE();` and verify the name.
   Open **File → Open SQL Script** and run `schema_check.sql` using the
   toolbar lightning bolt that runs the entire script when no text is
   selected. Save the PASS/FAIL results. Inspect unexpected failures
   before proceeding.
4. Open `reconcile_20261204.sql` using **File → Open SQL Script**.
   Enable **Stop script execution on error** (red breakpoint icon).
   Keep it enabled for the entire run. MySQL requires trigger creation
   outside the temporary procedure, so continuing after a failed guard
   could execute the top-level trigger statement against a wrong schema.
   With no text selected, use the lightning bolt for the whole script.
   Keep the `DELIMITER` directives. Check the Output pane and result
   grid for `ddl_changes` and `setting_rows_added`.
5. Run `schema_check.sql` again. All expected objects should PASS. The
   checker reads metadata only and cannot verify setting row values.
   In the reconciled environment check that all eight keys are present:
   `slot_hold_minutes`, `deposit_min_percent`, `deposit_max_percent`,
   `default_deposit_percent`, `cancellation_window_hours`,
   `default_no_show_grace_minutes`, `dispute_window_hours`, and
   `overdue_refund_days`. Existing custom values should still be present.
   Verify sign-in with an existing Admin and confirm the dashboard opens
   before resuming users. Never run the development seed on the original
   database.

[MySQL Workbench SQL Query Toolbar](https://dev.mysql.com/doc/workbench/en/wb-sql-editor-toolbar.html)

## Failure, rerun and recovery

MySQL DDL commits implicitly. A failed script can leave earlier changes
in place and may leave `pr_reconcile_20261204` in the selected schema.
Stop and inspect the failing statement and schema check. If the helper
remains, verify it is the one created by this file before dropping it
and retrying. Reconnect or release the advisory lock from the same
connection if the error occurred outside the procedure. Leave an
unrelated same-name procedure untouched.

The reconcile handles the observed shape and compatible reruns. It
stops on conflicting existing definitions or on an incomplete version of
a required whole table, instead of guessing how to reconstruct it.
On a successful second execution the helper procedure is created and
removed again, but no persistent schema or setting changes should be
reported. If a new feature has already written data, dropping the added
columns or tables would discard that work. To undo a deployment, keep
writers stopped, preserve a copy of the failed state, restore the
verified pre-change dump and matching application revision, and check
your original accounts before reopening.

[MySQL statements that cause implicit commits](https://dev.mysql.com/doc/refman/8.0/en/implicit-commit.html)
