# PickleReserve final QA report

## Final Owner dashboard refinement

- The upper-right Manage Courts action is the only Add Court link. Dashboard, Reservations, Courts, Schedules, Refunds Due, Earnings and Reviews use module-specific empty states. Manage Schedules shows one upper-right Add Schedule control, disabled when no active court is eligible. Only eligible courts appear in its form.
- Normal Admin approval now verifies the existing application and grants Owner access. It sends no location fields and creates no facility. The Owner confirms the approved facility name and enters the actual location and court details in Manage Courts. The existing audited repair remains available for exceptional corrections.
- The actual `pickleball_reservation` schema had zero barangay rows. A private dump was restored into disposable MySQL, with all 25 table row counts matching. The seed inserted nine rows in the restore rehearsal and affected zero on rerun. The authorized execution then added and verified exactly nine rows in the actual schema. The real Owner application remained approved and unassigned. No facility or court was created for that account.
- Against the actual database, server-side pages rendered successfully in a temporary PHP copy using read-only connections and isolated sessions. Application #1’s Owner could load Dashboard, Courts and Add Court. The Owner form confirmed the approved facility name, showed the location and court controls and listed the exact nine choices. The Player discovery filter listed those same nine choices. This verified rendering and account eligibility. Signing in and saving the first court from the real Owner’s browser remain manual.
- Chrome used only synthetic data for writes. It verified the seven requested Owner module pages plus Add Court at 360, 768, 1024 and 1280 px, with no page overflow. It verified one Add Court link on Courts, disabled Add Schedule before setup, enabled Add Schedule after an active court existed, normal Admin approval without location fields, Owner selection of Rizal, and a Player hold after publication. Schedule details, edit prefill, failed first-court rollback and duplicate rejection passed. The targeted run reported no PHP warning or fatal error. Remote CDN resources were blocked in the browser harness. Full accessibility and unrelated populated control combinations remain outside this run.
- 212 route cases passed, up from 205 with seven empty-state and placement cases. 199 MySQL assertions passed, up from 198 with the check that approval leaves facility creation to the Owner. Seven multipart upload cases, four seed guard cases, booking rules, PHP lint, JavaScript syntax and `git diff --check` passed.

Core files changed for this refinement are `app/admin/admin_data.php`, `app/admin/operations.php`, `public/admin/dashboard.php`, `public/owner/dashboard.php`, `app/views/owner/controls.php`, `app/views/owner/financial_report.php`, `tests/admin_operations_mysql.php`, and `tests/role_routes.php`. The previous working-tree changes remain in place.

Disposable Chrome screenshots. [Dashboard](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/OwnerRefinementQA-8399b7bfebd54b81874aae42bba5cdc8/screenshots/owner-dashboard.png) · [Reservations](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/OwnerRefinementQA-8399b7bfebd54b81874aae42bba5cdc8/screenshots/owner-reservations.png) · [Courts](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/OwnerRefinementQA-8399b7bfebd54b81874aae42bba5cdc8/screenshots/owner-courts.png) · [Schedules](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/OwnerRefinementQA-8399b7bfebd54b81874aae42bba5cdc8/screenshots/owner-schedules.png) · [Refunds Due](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/OwnerRefinementQA-8399b7bfebd54b81874aae42bba5cdc8/screenshots/owner-refunds_due.png) · [Earnings](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/OwnerRefinementQA-8399b7bfebd54b81874aae42bba5cdc8/screenshots/owner-earnings.png) · [Reviews](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/OwnerRefinementQA-8399b7bfebd54b81874aae42bba5cdc8/screenshots/owner-reviews.png) · [Add Court barangay field](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/OwnerRefinementQA-8399b7bfebd54b81874aae42bba5cdc8/screenshots/owner-barangay-options.png)

## Owner interface and self-service first court

The five supplied references were reviewed against the existing Owner interface. The dashboard retains its four database-backed cards and recent-reservation section with no assignment. Reservations retains the approved transitions and private receipt links. Courts now offers first-facility setup and an availability switch. Schedules now offers slot details and a date-specific edit link through the existing calendar safeguards. CSS, navigation roles and database schema were preserved.

The previous blanket missing-assignment screen blocked approved Owners from starting setup. The first-court form now takes a database-backed barangay, actual address and supported facility classification. It derives the facility name from the approved application, locks the Owner and application, and saves the unpublished facility, active assignment and court in one transaction. The action rejects client-supplied facility IDs, previous assignments and duplicate submissions. Admin verification and audited assignment correction remain available.

The updated regression suite passed 205 route cases, 98 Admin and 100 Owner MySQL assertions, the booking rules suite and four seed guard cases. PHP lint passed for 64 files, JavaScript syntax passed for six files, and Intelephense reported zero diagnostics. The new tests cover invalid deposit rollback, failed foreign-facility submissions, duplicate provisioning, and pricing preservation when toggling court availability.

Chrome passed the synthetic approved Owner flow from dashboard zero metrics through first-court setup, failed deposit rollback, repeated submission denial, court details and availability toggles, and schedule save, view and prefilled edit. The unpublished court was absent from Player discovery. After publication, the Player selected a time, confirmed a hold and reached Pay Deposit with the correct facility instructions. This follow-up tested the changed paths on a disposable copy. A production retest and a fresh exhaustive visual comparison of all viewport and control combinations remain outstanding.

Disposable screenshot evidence. [Owner dashboard before setup](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/OwnerFirstCourtQA-19999d3faaeb4fcfac7a4c2721c8f814/screenshots/owner-empty-dashboard.png) · [Facility and first court](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/OwnerFirstCourtQA-19999d3faaeb4fcfac7a4c2721c8f814/screenshots/owner-add-first-court.png) · [Add Schedule](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/OwnerFirstCourtQA-19999d3faaeb4fcfac7a4c2721c8f814/screenshots/owner-add-schedule.png)

## Barangay and Owner assignment follow-up

Starting checkpoint `6193851` on `codex/schema-reconcile`. The preceding QA results are retained below.

| Severity | Finding | Correction |
| --- | --- | --- |
| High | The Admin dropdown read the intended table, but the configured `pickleball_reservation` schema contained zero barangay rows. | Added `database/seed_sogod_barangays.sql`, shared the existing database source through `app/shared/barangays.php`, and made the empty Admin provisioning state actionable while retaining rejection. |
| Medium | Player discovery could search location text but could not select an exact barangay. | Added the database-backed selector, integer validation, exact facility foreign-key filter and verified location display. Published, available, active court rules still apply. |
| High | The approved application for Luna’s PickleBall Courts had both document records but the original database had no facility or assignment records for it. | Verified application #1 and the recorded Barangay Rizal address by read-only query. Existing approval and audited repair are reused. Actual repair is **Blocked** on live authorization, verified backup and independent classification verification. |

The source changes are in `database/seed_sogod_barangays.sql`, `app/shared/barangays.php`, `app/admin/admin_data.php`, `public/admin/dashboard.php`, `app/player/player_data.php`, `public/player/dashboard.php`, and `app/views/player/dashboard.php`. The route and MySQL regressions were extended in `tests/role_routes.php`, `tests/role_routes_fixture.php`, and `tests/admin_operations_mysql.php`. No stylesheet changed. There is no schema migration for this update.

On disposable MySQL, the seed retained equivalent Barangay Rizal and Zone V rows and their IDs, preserved an unrelated row, filled the seven other missing locations, and affected zero rows on rerun. The original database has only been read. See [the setup and repair steps](IMPLEMENTATION_NOTES.md#owner-assignment-and-reporting).

Chrome verified all nine options in both selectors, approved a synthetic Owner with Rizal, and rendered all eight Owner views for the resulting unpublished facility. Owner Settings showed Rizal. Player discovery showed a valid empty result for a barangay without eligible slots and returned HTTP 400 for an unknown ID. A second real HTTP test published a newly configured Rizal court, found it through the exact filter, then exercised deposit submission, verification, cancellation and manual refund recording. The Chrome regression covered 29 screens at four widths and verified the two-worker booking race and private receipt access. Exhaustive click-through of all historical controls remains incomplete.

A separate Chrome test started with a synthetic approved Owner who had no assignment. Admin used Provision Missing Facility and then the disposable database showed one active assignment, a Pending Approval facility in Rizal, and exactly one audit entry for the repair. The original approved account was left unchanged.

Temporary browser evidence from synthetic records only. [Admin verified barangay](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/BarangayQA-a17bcc549a17444e94fea039243e6f75/screenshots/admin-verified-barangay.png) · [Admin repair form](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/BarangayRepairQA-dfb2239d0d1846cbbce353e5411d8027/screenshots/admin-provision-missing-facility.png) · [Owner Settings after repair](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/BarangayRepairQA-dfb2239d0d1846cbbce353e5411d8027/screenshots/owner-settings-after-repair.png) · [All assigned Owner views and Player filter](C:/Users/Admin/AppData/Local/Temp/PickleReserve-Cancellation-53c98ef63e9a4a6fbe97e21fad53155e/BarangayQA-a17bcc549a17444e94fea039243e6f75/screenshots)

Final focused results were 201 route cases, 92 Admin and 100 Owner MySQL assertions, seven multipart upload cases, four seed guard cases, and the booking rules suite. The six added Admin assertions cover invalid barangay rollback behavior, the stored relationship, positive and negative location results, suspension exclusion and required repair reason. Two added routes verify the Admin empty state and invalid Player location. PHP lint passed for 64 files, JavaScript syntax passed for six files, and Intelephense reported zero diagnostics across the same 64 PHP files.

| Owner module | Current coverage | Evidence or gap |
| --- | --- | --- |
| Dashboard | PARTIALLY WORKING | Assigned unpublished zero-record state and scoped metrics verified. Populated dashboard pagination remains outside this pass. |
| Reservations | PARTIALLY WORKING | Browser rendered the assigned page. Real HTTP confirmation and cancellation passed. Status and time-boundary assertions passed. All dialog and filter combinations remain outstanding. |
| Courts | PASS | Real HTTP created and edited courts while unpublished. Automated tests covered pricing, deposit bounds and deactivation guards. |
| Schedules | PASS | The rolling weekly schedule generated and supplied available one-hour slots. Automated tests covered date overrides and protection of actively booked slots. |
| Refunds Due | PASS | Real HTTP cancellation produced a due refund, authorized recording succeeded and repeat recording was rejected. |
| Earnings | PARTIALLY WORKING | Browser rendered the assigned empty state. MySQL verified recorded net totals. Full browser filter interaction remains outstanding. |
| Settings | PARTIALLY WORKING | Chrome verified Rizal after assignment. Real HTTP saved payment instructions and published. Facility settings field permutations remain outstanding. |
| Reviews | PARTIALLY WORKING | Browser rendered the assigned empty state. MySQL verified scoped review, reply and report behavior. Moderation click-through remains outstanding. |

December 4, 2026, Asia/Manila. Audited branch `codex/schema-reconcile` from `d390997` with a clean starting working tree. The app ran from a temporary copy of the public document root with a separately verified loopback MySQL 8.0.45 instance. The original database was outside this pass’s execution scope. No migrations or schema changes were needed for these corrections.

## Confirmed issues and corrections

| Severity | Issue and evidence | Root cause and correction |
| --- | --- | --- |
| High | Admin approval and assignment repair opened with no valid barangay options. Chrome requests for a populated application list logged two PHP warnings. | The row-rendering closure in `public/admin/dashboard.php` omitted the barangay list from its lexical scope. Captured the list and added fixture tests for the original approval and legacy repair forms in `tests/role_routes.php` and `tests/role_routes_fixture.php`. |
| Medium | Admin Payments continued counting an already completed historical refund as due. A rollback-only MySQL assertion reproduced the mismatch with Owner reporting. | Admin checked only the newer reservation completion fields. `app/admin/operations.php` now excludes completed historical refund records and supplies that state to the read-only dispute display in `app/views/admin/operations.php`. `tests/admin_operations_mysql.php` covers both views. |
| Medium | Simulating an unavailable database caused the hold-expiry job to emit an uncaught fatal stack trace. The other scheduler jobs had the same unhandled connection path. | Connection initialization ran outside the transaction handlers. All three jobs now register a CLI error handler in `app/shared/job_runtime.php`. They exit nonzero and report the job, error class and code without dumping a stack trace. |
| Low | The Owner application status screen showed a garbled middle dot after a successful registration. | `public/owner/application.php` contained the spurious character in its markup. Replaced the separator with an HTML entity. |
| Low | The screenshot showed an IDE type diagnostic in the fake database class. | The fixture declared its own classes under the same names as native mysqli types. Gave the fixture classes their own names and kept test-only runtime aliases in the isolated PHP process. A standalone Intelephense scan of the saved files did not reproduce that diagnostic. |

## Source and security checks

- PHP lint, JavaScript parser checks and the installed Intelephense server were run across the tracked source. The analyzer operates on saved files. Live VS Code problem state and unsaved editor buffers were outside the scan.
- Checked role entry points, rendered local URLs, protected document routes, CSRF and action fields, authentication, ownership comparisons, exception handling and SQL bindings. Booking and receipt checks used two synthetic Player sessions. Automated tests cover suspended accounts, wrong roles, foreign Owner IDs, refund and booking status transitions, audit writes, rollback and deletion protections. Browser execution exercises the built-in server with the same public routes used locally.
- Prepared statements and HTML escaping were reviewed in the exercised data paths. This was a functional and defensive review, with no external penetration test. HTTPS-only cookie behavior, production deployment settings, and third-party CDN availability remain outside the loopback run.

## Executed tests and reruns

| Check | Final observed result |
| --- | --- |
| PHP, JavaScript and Intelephense | 63 PHP files linted, six JavaScript files parsed, 63 saved PHP files reported zero Intelephense diagnostics. Initial pass covered 62 PHP files before the new CLI helper. |
| Encoding and include scan | 83 tracked source files checked for UTF-8/BOM/replacement characters and 106 literal includes resolved before the new CLI helper. The observed valid-UTF-8 garbled separator was also verified in Chrome and corrected explicitly. |
| Route regression | 199 request cases passed, plus timing, audit and delete checks. The baseline run passed 197 cases. Two added populated application tests exercise the previously missed approval and repair dropdowns. |
| MySQL integration | 98 Owner and 86 Admin assertions passed. Writes inside these suites were rolled back. The first Admin pass had 84 assertions. An added historical-refund check reproduced the issue before its fix. |
| Rules, seeding and uploads | Booking money/deposit suite, four seed refusal cases and seven HTTP multipart cases passed on the initial and final passes. |
| Scheduler jobs | Generation and a repeat run kept the rolling count stable. Expiry released a hold and created one audit row. Two reminder runs generated one delivery marker and one notice. After the fix, all three jobs returned a nonzero exit cleanly when the sandbox copy simulated a database connection failure. |
| Chrome role and booking screens | 29 pages at each of 360, 768, 1024 and 1280 px, for 116 checks. No page overflow or unlabelled visible fields were reported in the implemented checks. Keyboard drawer and notification checks passed. Two independent HTTP workers produced one hold and one conflict. |
| Chrome sign-in and approval | Actual sign-in form and role redirect passed for all three roles. Search controls in the sampled views submitted. Registration uploaded two synthetic documents, retained pending Player access, and exposed the document only through the protected Admin route. The Admin selected a barangay and approved in the browser. The approved Owner saw the unpublished facility, and a foreign facility URL returned 404. No PHP warning or fatal error appeared in the final browser logs. |
| Chrome account forms | All three roles successfully saved profile text containing punctuation and literal angle brackets, rejected an incorrect current password and accepted the correct current password when updating the synthetic account hash. Player reminder-time selection persisted after reloading and was restored. |

## Database integrity

- `database/schema_check.sql` returned 318 PASS and zero FAIL against the disposable schema. The six Player experience and review tables were present. The reservation delete guard was present and no reservation foreign key used cascading deletion.
- Read-only aggregate checks returned zero duplicate active slot IDs, duplicate court/start timestamps, orphan reservations, orphan payments, orphan refunds, and orphan active assignments. There were no approved Owners missing assignments in the disposable snapshot measured. The prior project review recorded one such Owner in the original database. That repair was neither rechecked nor applied in this pass.
- The concurrent test used two independent PHP workers. One request returned 200 and the other 409. The database contained one reservation and one active hold for that slot, with zero payment rows before receipt submission.
- The disposable MySQL and PHP listeners on 19363, 19364 and 19365 were confirmed closed after verification. Synthetic evidence and the disposable database files were retained.

## Functional coverage

**PASS** requires evidence for the core interaction listed. **PARTIALLY WORKING** means the page or selected functions passed while some controls still need direct verification. Coverage applies to the disposable copy only.

| Role | Module | Status | Evidence or remaining verification |
| --- | --- | --- | --- |
| Admin | Dashboard | PARTIALLY WORKING | Chrome rendered overview at four widths. All card and list interactions were outside the click-through. |
| Admin | Users | PARTIALLY WORKING | Browser view and search; MySQL suspend/reactivate. All filter and pagination combinations still need browser coverage. |
| Admin | Owner Applications | PASS | Chrome verified pending registration, private document access, populated barangay dropdown and approval. Route and MySQL tests cover legacy repair, rejection, duplicate requests and draft exclusion. |
| Admin | Facility Listings | PARTIALLY WORKING | Browser view; MySQL suspension, reinstatement and assignment. All Admin listing forms still need direct browser submission. |
| Admin | Platform Rules | PARTIALLY WORKING | Browser view; MySQL validation and audited writes. Each rule input still needs browser interaction. |
| Admin | Disputes | PARTIALLY WORKING | Browser view and MySQL decisions, deadlines and foreign Player denial. Evidence interaction and all decision controls still need browser coverage. |
| Admin | Payments | PARTIALLY WORKING | Browser view and MySQL aggregate/due checks. Facility filtering and page navigation need direct browser coverage. |
| Admin | Audit Log | PARTIALLY WORKING | Browser view and MySQL actor/action filtering. Full control combinations not yet exercised in Chrome. |
| Admin | Settings | PASS | Chrome profile persistence and current-password validation passed. |
| Admin | Review Reports | PARTIALLY WORKING | Browser view and role checks. Moderation was outside the browser write sequence. |
| Owner | Dashboard | PARTIALLY WORKING | Browser render and MySQL facility scope and metrics. Populated Recent pagination needs more direct browser coverage. |
| Owner | Reservations | PARTIALLY WORKING | Browser render and actual Owner receipt confirmation; MySQL attendance, cancellation and status checks. Every dialog and action still needs browser interaction. |
| Owner | Courts | PARTIALLY WORKING | Browser render and MySQL create/edit/disable. Browser confirmation and deactivation forms need fuller coverage. |
| Owner | Schedules | PARTIALLY WORKING | Browser render; MySQL calendar and protection of booked schedules. Calendar form permutations and pagination need browser coverage. |
| Owner | Refunds Due | PARTIALLY WORKING | Browser render; MySQL manual completion, duplicate prevention and cross-Owner protection. Browser interaction coverage incomplete. |
| Owner | Earnings | PARTIALLY WORKING | Browser render and MySQL recorded net amount. All date and status filter combinations need browser coverage. |
| Owner | Settings | PARTIALLY WORKING | Chrome profile and password forms passed. MySQL account writes also passed for unassigned Owners. Remaining facility settings need more browser coverage. |
| Owner | Reviews | PARTIALLY WORKING | Browser render; MySQL scoping, one reply and one report. Browser submission and Admin moderation coverage incomplete. |
| Player | Dashboard | PARTIALLY WORKING | Chrome render and keyboard notification and drawer controls. Populated recent booking actions and full notification interaction coverage incomplete. |
| Player | Book Court | PARTIALLY WORKING | Chrome rendered eligible court results. Browser interaction across the complete filter matrix is outstanding. |
| Player | Select Date and Time | PARTIALLY WORKING | Chrome verified calendar and slot screen. Full date selection and slot-button traversal outstanding. |
| Player | Reserve Court | PASS | Real pages served from the current PHP copy. Competing HTTP requests exercised the booking handler and one hold succeeded. |
| Player | Pay Deposit | PASS | Chrome verified countdown and the Player submitted a valid receipt. Private ownership checks rejected a different Player. |
| Player | Booking Confirmation | PASS | Chrome verified Pending Verification after receipt and Confirmed after Owner approval. |
| Player | My Reservations | PARTIALLY WORKING | Browser list/detail and search. Every eligible action and pagination path not yet exercised in Chrome. |
| Player | Profile | PASS | Chrome verified profile save, literal text and current-password validation. |
| Player | Settings | PARTIALLY WORKING | Chrome verified reminder-time persistence. Every preference-toggle combination still needs direct verification. |
| Player | Become an Owner | PARTIALLY WORKING | Browser page, document submission and pending Player access. Rejected resubmission and all alternate access paths need direct browser coverage. |

## Readiness and manual verification remaining

The verified workflows passed. Full release sign-off remains open pending broader populated browser controls, original database comparison, end-to-end review moderation, notification toggle combinations and a full accessibility audit. The responsive sample checks page overflow, drawer behavior and visible form labels at 360, 768, 1024 and 1280 px. Screen-reader and production browser coverage remain outstanding. The optional participant count, public rating placement and final Player cancellation policy remain subject to prior product decisions.

Review the changes before committing. The existing repair workflow is available to an Admin who can verify the affected original application and facility relationship. Apply that repair only when separately authorized on the original database.
