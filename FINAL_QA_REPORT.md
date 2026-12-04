# PickleReserve final QA report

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
