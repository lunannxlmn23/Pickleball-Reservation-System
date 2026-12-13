# PickleReserve Implementation Notes

## Owner assignment and reporting

Approved Owners with a complete documented application and no assignment history can open **Owner Dashboard → Add Court** to create their first facility and court. The form shows the approved business name and registered address and asks the Owner to select the database-backed barangay and Public or Private facility classification. A single transaction creates the Pending Approval facility, active assignment, first court, and audit records. The Owner cannot submit an existing facility ID. An Owner with an existing facility adds courts under that facility and inherits its location.

The Owner first-court selector and Player Book Court filter both read `barangays`. Before rollout, confirm the application schema name and obtain approval for a live data change. Make a restorable backup and verify it on a separate disposable schema. In MySQL Workbench select the approved schema, open [the Sogod barangay seed](../database/seed_sogod_barangays.sql), and execute it once. The seed adds missing location names and retains existing IDs, names and unrelated rows. It treats an optional Barangay prefix and Poblacion suffix on Zone names as equivalent. Verify the names with `SELECT barangay_id, barangay_name FROM barangays ORDER BY barangay_name;` and confirm the Owner and Player selectors render the records.

For approved application #1, sign in as the Owner and open **Manage Courts → Add Court**. Confirm the approved facility name and registered address, select the actual barangay and classification, and provide the first-court details. The actual database now has all nine approved barangays following the authorized seed and verified backup restore. This Owner’s facility has not been created.

The Owner application records a business name and a free-text address. It has no facility foreign key. Admin approval verifies the documented application, grants Owner access and sends a notification. The Owner signs in after approval, provides the actual facility details and creates their first court through the Owner dashboard. The default Pending Approval listing stays outside Player discovery until published.

The exceptional Admin repair remains available through the authorized, audited backend action. Admin verifies the facility details against the supporting documents and records the repair reason. The repair records the application, Owner and new facility in the audit record. It refuses any assignment history or exact existing match in the selected barangay. Review similar names and addresses before proceeding.

The [Owner frontend handoff](OWNER_FRONTEND_HANDOFF.md) defines metric scope, routes, form inputs and empty states. Confirmed refund reporting uses the recorded payment amount, or the explicit amount on a completed historical refund record. Rows without a reliable historical amount show it as unavailable. The reporting scope is the selected facility, with monthly verified totals based on Manila calendar boundaries.

Proposed schema changes pending approval include nullable court description and location detail, a separate nullable Indoor/Outdoor/Mixed classification, an approved surface vocabulary, and private court-photo storage with a scoped upload and an authorized serving route. Backward-compatible nullable columns would preserve historical entries. Public/Private continues to classify facilities and is never used for court type or surface. Public facility ratings could aggregate reservation-linked reviews while retaining the court in each review’s context. Public court ratings instead aggregate at the court level. Either option can reuse the current review linkage and needs an approved publication and moderation policy.

The December 1, 2026 notes below document earlier decisions. See **PickleReserve v3 setup** for current deployment instructions.

## Business choices kept from the existing project

- The first facility listing still needs Admin review and the matching public-facility authorization or private-owner consent document. This remains an established launch rule in `PROJECT_PROGRESS.md` and the current schema.
- Multiple Owners may manage a facility. The existing `facility_owners` join table remains the source of ownership and authorization.
- Booking approval follows manual Owner verification of the recorded GCash or bank-transfer payment. No gateway is configured, so the app must not label a click or an uploaded receipt as a successful payment.
- Check-in remains an Owner-recorded action for the first release; no QR workflow is established.
- Each schedule is one hour. Owners can mark a booking No-Show after its scheduled end.

## Decisions still open before production

1. Consecutive reservations on the same court: not yet restricted or explicitly approved as a policy.
2. Rating scope: facility versus individual court is undecided; there is no review schema yet.
3. Confirmation: the existing release requires manual Owner confirmation after payment verification.
4. Check-in: the existing release uses Owner confirmation; QR codes are not enabled.
5. Refund gateway fees: undecided. Refund processing is manual in the current design.
6. Commission and payout schedule: undecided; do not calculate or release production payouts yet.
7. Multiple facilities per Owner: supported by the current many-to-many assignment schema.
8. Launch notification channels: email and in-app are proposed; neither is configured in the current project. SMS remains future work.

## Proposed defaults requiring confirmation

The proposed 60-minute slot is already established. The 15-minute hold is being added for unpaid bookings. Deposit percentage, 24-hour free-cancellation window, 24-hour dispute window, 14-day review window, 48-hour review editing, commission, and payout timing are not approved production policy. Any new booking must snapshot the policy it was shown; older reservations retain unknown historical terms rather than receiving invented values.

## Payment and storage deployment requirements

Owner application uploads accept two JPG, PNG, or PDF documents, up to 5 MB each.
Enable PHP Fileinfo, set `upload_max_filesize = 5M` or higher, and set
`post_max_size = 12M` or higher for multipart overhead. Restart the PHP worker
after changing its configuration. Set `PICKLERESERVE_PRIVATE_STORAGE` to an
absolute path outside every public document root or web alias. The PHP worker
needs write access to the parent directory if the private directory does not yet
exist.

- The current project has manual GCash/bank-transfer records only. There is no gateway SDK, credential, webhook, sandbox, or automatic refund service configured.
- Payment evidence must be stored in the directory configured by `PICKLERESERVE_PRIVATE_STORAGE`, outside the web document root. Do not enable uploads until this is configured and access to that directory is restricted to the PHP process.
- A receipt is evidence for Owner review, not payment confirmation. Only an authorized Owner verification action may mark it paid.
- If a verified external payment is later reported after a hold expires, record and process the appropriate manual refund; do not silently reactivate the expired booking.

## Migration state and recovery

The live database changed from 12 to 13 tables during this session, despite no migration command being issued. It now has the Owner-document table, Owner business fields, and some reservation hold/snapshot columns, but it is missing `agreed_amount`, several rejection fields, `courts.deposit_percent`, `platform_settings`, and `audit_logs`. The current SQL files are not safe to apply to that partial state because they may collide with columns already present.

The Player dashboard now reads the current partial schema safely: it falls back to `NULL` for missing snapshot/deposit columns and proposed defaults when platform settings are absent. It can show court discovery and reservation history; it disables new holds until the full booking schema is reconciled. The server-side booking endpoint enforces the same readiness check.

Do not apply the migration files to the live database as-is. First establish who or what made the DDL change and take a verified backup. Then prepare one reconciliation migration against an inspected snapshot, test it in a disposable MySQL 8.0 database with synthetic records, and review the exact diff before applying it. The disposable ports in the prior progress notes are currently unavailable. No migration command was issued in this change.

After reconciliation, set `PICKLERESERVE_PRIVATE_STORAGE` to a restricted path outside the public document root and schedule `cron/expire_holds.php` through the hosting provider's actual scheduler. Creating the PHP file alone does not run it.

## Payment gateway

The standard payment flow uses uploaded receipts and manual Owner verification. The optional PayMongo adapter is test-mode only. It records the sandbox payment result for Owner review and leaves real payment and refund records separate.
# PickleReserve v3 setup

Serve only the `public/` directory. On Windows, run `serve.cmd` from the project root for local review; it works when PowerShell script execution is disabled. It checks Fileinfo and enables it for the PHP worker, then sets the upload limits and private-storage path. A bare `php -S` command does not apply these required settings. PHP modules load `config/database.php` by filesystem path. See the [project layout](../README.md).

Use PHP with `mysqli`, `mbstring`, and `fileinfo`, plus MySQL 8.0. Configure the application database account on the target deployment. Use a separate application copy and configuration for local validation. Keep `PICKLERESERVE_PRIVATE_STORAGE` on an absolute, writable path outside the web root. Set PHP upload limits to permit 5 MB per file and enough room for the two-file Owner application and multipart overhead. For example, use `upload_max_filesize=5M` and `post_max_size=12M`.

1. Back up the target schema and data and rehearse against a disposable copy. Bring the schema through the 20261204 migrations or follow [the reconciliation notes](../database/RECONCILE_20261204.md) for an existing installation.
2. Apply `database/migrations/20261205_player_experience.sql` before enabling the v3 settings, manual payment instructions, reminders, and login and hold rate limits. This migration creates four independent tables. It preserves existing reservation rows and snapshots.
3. Set manual deposit instructions under Owner Settings for each active facility. Players with a live hold can read those instructions. A receipt submission remains Pending until the assigned Owner verifies it.
4. Configure the following CLI jobs in cron or Windows Task Scheduler. Use the deployment PHP binary, a working directory at the application root, and the same application configuration as the web server. Capture job exit codes and logs.

| Script | Suggested interval | Effect |
| --- | --- | --- |
| `php cron/expire_holds.php` | Every minute | Expires eligible unpaid holds, releases their slots, and records the change in the audit log. Notifies Players and assigned Owners. |
| `php cron/send_booking_reminders.php` | Every minute | Sends one in-app reminder per eligible upcoming confirmation and prunes old rate-limit counters. |
| `php cron/generate_owner_slots.php` | Daily | Refreshes the rolling Owner schedule window. |

The default reminder preference is off. Players can select a reminder lead time under Settings. Booking confirmation and Owner cancellation alerts default to on. Governance and dispute notices remain available independently of these preferences. Use the deployment's web server to deny direct access to configuration, SQL, documentation, and test paths, and serve the site over HTTPS.

## Windows scheduler and deployment review

### Reservation lifecycle scheduler

On localhost, run `php cron/expire_holds.php` from the app root when testing automatic processing. For unattended local operation, create a Windows Task Scheduler task that runs the full path to `php.exe` with `cron/expire_holds.php` as its argument, the application root as its start directory, and a trigger repeating every minute. Use the disposable app copy's database configuration for tests.

In production, configure one job in the hosting scheduler. For example, a Linux crontab entry is `* * * * * cd /path/to/PickleReserve && /usr/bin/php cron/expire_holds.php`. The worker uses database UTC, locks reservation rows in batches, and commits hold expirations with their audit and notifications. Concurrent runs skip locked work and can pick it up on the next run.

Run `php cron/expire_holds.php --inspect` to check overdue bookings in read-only mode. The `no_shows_due` count identifies ended Confirmed bookings without a valid check-in for Owner review. Owners mark attendance outcomes from Reservations. The Player refund cutoff keeps its existing policy.

### Early completion and Owner refunds

Early completion uses the normal Completed status and records the actual checkout and completion times. Availability and the locked booking check treat an overlapping Completed reservation as occupying its original slot until the scheduled end. The original slot times, payment, and check-in stay on the record.

For eligible Owner cancellations, PickleReserve uses the recorded verified payment and deducts completed refund records. The cancellation audit records the category and balance at cancellation. Refunds Due and earnings show the remaining obligation. Earnings deduct completed refunds from recorded net, with the balance due shown separately. To close the obligation, send the outstanding amount externally and record the transfer reference in PickleReserve. Existing partial refund entries and payment evidence remain in place. Player-requested and No-Show refund rules continue to use their existing workflow.

### Cancellation categories, facility rules, and disputes

Apply `database/migrations/20261213_facility_booking_rules.sql` to enable the optional facility rules field. It adds one nullable column and leaves historical booking terms as recorded. Owners publish one rule per line in Facility Information. Booking review shows those rules and binds the hold request to the version displayed. A rules edit between review and hold requires the Player to review again. Rules added or edited later cannot justify withholding a refund for an earlier booking.

Owner cancellations require a category and detailed reason. Facility or Equipment Issue, Owner-Related Cancellation, and Other Reason return the verified payment less completed refunds. The same calculation applies to every pre-start cancellation. During the slot, Player Misconduct with a cited rule from the original booking can leave the reservation with no new refund obligation. With no applicable disclosed rule, the full remaining verified payment is due. Existing obligations remain payable. The Owner's report and cited rule are retained for review, and a misconduct cancellation does not change the Player's account status.

Players can file a misconduct dispute after the slot ends within the booking's dispute window, including when the Owner recorded no refund. The Admin Disputes view reuses evidence access and the existing decisions. A decision requiring a refund on an Owner cancellation opens only the remaining verified amount. The Owner records the external transfer manually. Dispute access does not confer routine court, schedule, or reservation controls.

### Reviews & Reports

After the 20261204 reconciliation, apply `database/migrations/20261206_reviews_and_reports.sql` to the selected PickleReserve schema. The script can be rerun on a compatible schema and adds two tables. It leaves existing reservations untouched. Verify that an eligible Player can submit a review, the assigned Owner can report it from **Reviews**, and the Admin can resolve it from **Reviews & Reports**. Rollback after real reviews have been collected should use the backup and preserve any new review and moderation records for recovery.

- In Task Scheduler, create one task per CLI job. Set **Program/script** to the absolute PHP CLI executable, **Add arguments** to the quoted absolute script path, and **Start in** to the application directory. Run with a dedicated account that can read the deployment configuration and write to the designated log directory.
- Use a one-minute repeating trigger for expiry and reminders, and a daily trigger for slot generation. Set each task to skip a new instance when its previous run is still executing. Enable task history and capture standard output and standard error to a restricted location if you use a task wrapper. Investigate any nonzero exit code, then rerun against the same verified environment.
- Before rollout, confirm the DB target, verify a restorable schema and data backup plus private uploads, and put application writers and jobs into maintenance. Rehearse on a disposable copy. Keep the previous application revision and deployment configuration available.
- In MySQL Workbench, select and independently verify the intended schema, enable **Stop script execution on error**, then run the ordered reconciliation and schema checks described in the [reconciliation runbook](../database/RECONCILE_20261204.md). Apply `20261205_player_experience.sql` after verification. Confirm the four new tables have their expected keys and that existing users, bookings, and schema checks are intact. The follow-up UI review adds no migration.
- Smoke-test an existing account in each role and check private assets and scheduled jobs before reopening traffic. Never run development fixtures on production.
- MySQL DDL commits implicitly. If rollout fails, stop writers and jobs, preserve the failed state for diagnosis, and restore the verified pre-deployment backup alongside the previous application revision and private upload state. Verify users, reservations, and files before reopening. Assess the impact of any writes made since the backup before restoring.
