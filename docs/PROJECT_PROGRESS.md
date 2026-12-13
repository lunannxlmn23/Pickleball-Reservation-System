# PickleReserve – Project Development Progress

**Project:** PickleReserve – Reservation Management System  
**Course:** IT 307 – Event Driven Programming  
**Status Date:** December 4, 2026

**Current Branch:** `codex/schema-reconcile`

**Baseline HEAD:** `6193851`. Barangay integration changes are in the working tree.

## v3 implementation update

### Final Owner refinement and barangay rollout

- Normal Admin approval grants Owner access and leaves facility creation and actual location entry to the Owner. Manage Courts is the sole Add Court entry. Manage Schedules enables its header action only when an eligible active court exists.
- The authorized nine barangay rows are now present in the actual application database after an isolated backup restore confirmed row counts across 25 tables. Read-only rendering verified both real-data dropdowns and the existing approved Owner’s setup form. The Owner’s facility and first court still await their own submission.
- Chrome checked the changed Owner screens at 360, 768, 1024 and 1280 px and exercised the synthetic approval, first-court, schedule and booking flow. See the [QA evidence](FINAL_QA_REPORT.md).

### Owner interface references and first-court setup

- Matched the five supplied references to the existing Owner Dashboard, Reservations, Courts, and Schedules layouts. Kept operational routes Owner-only and omitted participant count and Indoor/Outdoor fields because they are outside the approved schema.
- Added approved-Owner setup from Add Court, record-specific empty states before setup, court availability switches, and schedule view and edit controls. Facility creation and first court save use one transaction. No database schema changes were needed.

### Sogod barangays and existing Owner repair

- Read-only inspection confirmed that the application uses `pickleball_reservation` and its `barangays` table was empty. Application #1 was approved and had both document records, but neither a facility nor an assignment existed. The recorded address specifies Barangay Rizal. Facility classification was not verified.
- Added an idempotent seed for the nine approved locations. Admin and Player now use the same location list, with an exact barangay filter in Player discovery and an explicit Admin empty state. The audited approval and repair transactions are reused. Authorization for the actual database seed and repair is still pending.

### Owner operations and facility assignment

- Read-only inspection found one approved active Owner with no assignment history or matching facility. The prior approval code promoted the account and notified the applicant without provisioning a facility or assignment. Owner scope itself already included unpublished assignments.
- Admin approval now provisions one Pending Approval facility and its active Owner assignment inside the application decision transaction. The Admin confirms the barangay and Public/Private classification against the application documents because the form stores a free-text address. An audited repair action handles the documented orphaned approval. It requires a reason and refuses to overwrite an existing listing or assignment. No original database rows were changed.
- Assigned unpublished facilities can configure courts and one-hour schedules before publishing. Player visibility still requires a published facility. The Owner modules now expose paginated reservation, court, schedule, refund, payment and review records. Profile and password settings stay usable without a facility assignment.
- The new reports count recorded manual receipts and refunds. They do not transfer funds. See the [Owner frontend handoff](OWNER_FRONTEND_HANDOFF.md) for endpoint and data contracts.
- The disposable HTTP run exercised Owner registration and approval, all Owner views, unpublished setup, publication, Player booking and receipt submission, Owner verification, cancellation and manual refund recording. It exposed a weekday field-order validation bug. The same request passed after the fix.
- Verification passed 98 Owner and 84 Admin MySQL assertions, 197 route cases, seven multipart upload cases, four seed-guard cases, the booking rules suite, PHP lint, and `git diff --check`. The HTTP run also verified that a ₱240/hour court at 25% recorded a ₱60 deposit and that refund completion preserved the original payment record.

| Area | Files changed in this pass |
| --- | --- |
| Admin approval and repair | `app/admin/admin_data.php`, `app/admin/operations.php`, `public/admin/dashboard.php` |
| Owner operations and reports | `app/owner/court_operations.php`, `app/owner/owner_data.php`, `app/owner/reservation_operations.php`, `app/owner/schedule_calendar.php`, `app/owner/reporting.php` (new), `app/owner/settings.php` (new), `app/shared/reviews.php` |
| Owner routes and form integration | `public/owner/dashboard.php`, `public/owner/actions.php`, `app/views/owner/controls.php`, `app/views/owner/financial_report.php` (new) |
| Regression tests | `tests/admin_operations_mysql.php`, `tests/owner_operations_mysql.php`, `tests/role_routes.php`, `tests/role_routes_fixture.php` |
| Documentation | `PROJECT_PROGRESS.md`, `PLAN_V3_CHECKLIST.md`, `IMPLEMENTATION_NOTES.md`, `OWNER_FRONTEND_HANDOFF.md` (new) |

- Separated browser entry points and static assets in `public/` from PHP operations and templates in `app/`. Existing page and form URLs are preserved under the new document root. See the [project layout and local launch command](../README.md).

### Follow-up review

- Reviewed the eight v3 Player references and refined the shared header, Player sidebar, booking progress, confirmation, discovery cards, and notification preferences. Fixed narrow-screen overflow on Owner onboarding and labeled illustrative court photos.
- Fixed browser form submissions across all three dashboards. A hidden field named `action` shadowed the form's URL in JavaScript. Verified real browser submissions for Player booking, receipts, and profile, Owner payment instructions, and Admin platform rules.
- Verified the concurrent booking race on two disposable PHP workers against MySQL 8.0.45. One request obtained the hold and the other returned an availability conflict.
- Tested the rolling schedule, hold expiry and audit, and reminder deduplication jobs. The [checklist](PLAN_V3_CHECKLIST.md) retains remaining policy decisions and verification gaps.

- Added Player availability, slot selection, reservation review, deposit submission, confirmation, history, profile, and settings views.
- Player receipt submission uses the existing hold workflow and displays Pending Verification until the assigned Owner confirms the receipt. The reservation never moves money.
- Added facility payment instructions, Player notification preferences, booking reminders, and login and hold rate limits in migration `20261205_player_experience.sql`.
- The [v3 checklist](PLAN_V3_CHECKLIST.md) tracks verification and remaining decisions. The [setup notes](IMPLEMENTATION_NOTES.md) cover deployment order and background jobs.
- The authorized localhost upgrade applied the 20261204 reconciliation and 20261205 Player experience migration to `pickleball_reservation`. A local backup was restore-tested on disposable MySQL first. All 318 schema checks passed, and row counts matched for all 17 original tables.
- After the upgrade, Admin Disputes, Payments, Platform Rules, Audit Log, and Users and the Player dashboard, booking, and settings pages rendered against the upgraded database with the notification bell available. Notification delivery, unread counts, and account isolation were tested on the disposable restore. There was no active Owner account in the original database for a live dashboard check.
- Phase 4 reservation reviews and moderation are enabled on localhost. An eligible Player can review a Completed, undisputed booking within 14 days. Assigned Owners can reply once and report a review. Admins can hide a reported review or dismiss the report with a reason. Decisions are audited and send in-app notifications. Public rating placement awaits approval.
- Role switching, participant count, and the final Player cancellation policy remain on the roadmap.

---

## 1. Project Overview

PickleReserve is a court reservation management system for public and private pickleball facilities in Sogod, Southern Leyte, Philippines.

### System Roles

- **Admin:** Manages users, Owner applications, facility authorization approvals, facility assignments, and system monitoring.
- **Owner:** Manages assigned facilities, courts, schedules, reservations, payments, and attendance.
- **Player:** Browses approved facilities, reserves courts, submits payment receipts, and monitors reservation status.

The system supports multiple Owners managing multiple facilities.


### Reservation statuses and transitions

These are the stored values and the transitions currently exposed by the application.
All Owner actions require an active assignment to the reservation's facility.

| Status | Meaning | Allowed outgoing transitions |
| --- | --- | --- |
| `Held` | Temporary unpaid slot hold | Player submits a receipt → `Pending`. Owner can confirm an eligible free or paid hold → `Confirmed`, reject with a reason → `Rejected`, or cancel an unexpired hold → `Cancelled`. System expires eligible unpaid holds → `Expired`. |
| `Pending` | Reservation awaiting an Owner decision, typically with a receipt under review | Owner confirms when payment rules allow → `Confirmed`, or rejects with a reason → `Rejected`. No standard Owner cancellation. |
| `Approved` | Legacy approval that still holds the slot | No individual transition in the current UI. |
| `Confirmed` | Owner confirmed the reservation | Owner checks in → `Checked In`, marks an unchecked-in reservation after its grace period → `No-Show`, or cancels before slot start with a reason and full refund flag → `Cancelled`. |
| `Checked In` | Owner recorded attendance | Owner completes with a recorded check-in → `Completed`. |
| `Completed` | Owner completed a checked-in reservation | None. |
| `No-Show` | Owner recorded that the Player did not check in | Admin can overturn through a dispute → `Cancelled`. A recorded payment triggers a refund flag. |
| `Cancelled` | Reservation cancelled without deleting its history | None. Refund recording and dispute decisions can update associated data without changing the status. |
| `Expired` | Unpaid hold timed out | None. |
| `Rejected` | Owner declined a hold or pending reservation | None. |

The Player booking action creates a `Held` reservation. An explicit Owner court
closure can bulk-cancel future active holds, including `Pending`, `Approved`,
`Confirmed`, and `Checked In`, and flags full refunds. Admin facility suspension
bulk-cancels future `Held` and `Confirmed` reservations and flags refunds for
`Confirmed`. Active slots are held by `Held`, `Pending`, `Approved`,
`Confirmed`, and `Checked In`. Disputes have a separate decision record.

---

## 2. Development Progress

| Step | Development Task | Status |
|---|---|---|
| 1 | Authentication and session security | COMPLETE |
| 2 | Database audit and SQL A migration | COMPLETE |
| 3 | Admin dashboard and management | COMPLETE – 66/66 tests passed |
| 4.1 | Owner dashboard | COMPLETE – committed in `1bedb50` |
| 4.2 | Facility schedule management | COMPLETE – committed in `1bedb50` |
| 4.3 Phase 1 | Owner reservation management | IMPLEMENTED – security validated; see outstanding checks below |
| 4.4 | Owner application and protected verification documents | IMPLEMENTED IN CODE – migration pending |
| 4.5 | Owner facility, court, pricing, and opening-hours management | NOT STARTED |
| 5.1 | Player facility search, availability, and temporary holds | IMPLEMENTED IN CODE – migration pending |
| 5.2 | Player deposit receipt submission and manual Owner confirmation | IMPLEMENTED IN CODE – migration and private storage configuration pending |
| 6 | Payment gateway, refunds, disputes, and settlement | PARTIAL – existing manual payment workflow retained; no gateway or ledger |
| 7 | Full-system integration and security testing | PENDING |

---

## 3. Completed Work

### Step 1 – Authentication and Session Security

- Secure login and registration.
- Password hashing and legacy password migration.
- Session security improvements.
- Role-based dashboard access.
- CSRF-protected logout.
- Login and registration validation.

**Status:** Completed and tested.

### Step 2 – Database Audit

- Verified all 12 expected database tables.
- Reviewed relationships, indexes, foreign keys, and CHECK constraints.
- Applied SQL A migration.
- Added the missing reservation-to-schedule foreign key.
- Verified database integrity and backup recovery.

**Status:** Completed and verified.

### Step 3 – Admin Core

Implemented and tested:

- Database-backed Admin dashboard metrics.
- User search, pagination, and profile editing.
- Owner application approval and rejection.
- Facility Owner assignment and deactivation.
- Multiple Owners per facility.
- Read-only reservation, court, schedule, and facility views.
- CSRF and role-based access protection.
- Transaction rollback and stale-request handling.

**Test result: 66/66 checks passed.**

Important: These tests used a separate disposable database and PHP environment. The live application database was not modified.

---

## 4. Current Git Status

- Branch: `main`
- Latest commit: `1093db1`
- Remote: `origin/main`
- Working tree: Changes from the December 1 integration are uncommitted.

The Admin implementation is already present in the committed repository. Its latest test results were obtained using disposable copies. The working tree was clean at the latest repository inspection.

---

## 5. Owner Dashboard and Facility Operations – Step 4

### Owner Dashboard and Facility Operations

Before implementation, audit the existing Owner dashboard and identify missing functionality.

Expected features:

1. Owner can view assigned facilities only.
2. Owner can manage assigned courts.
3. Owner can create and manage court schedules.
4. Owner can view reservations for assigned facilities.
5. Owner can verify uploaded payment receipts.
6. Owner can manually check players in and out.
7. Owner can confirm eligible No-Shows.
8. Owner can process eligible cancellation and refund requests.

### Important Security Rules

- Check the current database role on every protected request.
- Verify active facility assignment before every Owner operation.
- Prevent Owners from accessing facilities assigned to other Owners.
- Use POST requests and CSRF protection for mutations.
- Use prepared statements and database transactions.
- Do not allow Owners to manage system-wide users or Admin functions.

### Step 4.1 – Owner Dashboard

**Status:** Complete and committed in `1bedb50`.

### Step 4.2 – Facility Schedule Management

**Status:** Complete and committed in `1bedb50`.

### Step 4.3 Phase 1 – Reservation Management

**Status:** Implemented in commit `1093db1` and security validated against a disposable MySQL database.

- Migration: `database/migrations/20261130_step4_3_reservation_lifecycle.sql`.
- Owner implementation: `owner/owner_data.php`, `owner/actions.php`, and `owner/dashboard.php`.
- Validation report records successful HTTP authorization/CSRF, facility-scope, free and paid confirmation, payment matching, rejection and stale-state, database concurrency using independent connections, rollback, slot-hold uniqueness, PHP syntax, Git diff, and focused UI checks.

Outstanding validation:

- Explicitly verify a valid-CSRF request from an Owner without an active facility assignment.
- Simultaneous HTTP concurrency has not been tested; concurrency validation used independent database connections.
- Visually inspect responsive layouts at desktop, tablet, and mobile widths.
- Reusable full automated regression suites for Steps 4.1 and 4.2 are unavailable.

The December 1 master prompt explicitly authorizes continuing into Owner onboarding and Player booking. Work below preserves the earlier completed steps; new code is not production-ready until the listed migrations and environment setup are reviewed.

### December 1 Integration – Owner Onboarding and Player Booking

**Status:** Implemented in code; database migrations have not been run.

- Added the system audit and unresolved business-decision notes in `SYSTEM_AUDIT.md` and `IMPLEMENTATION_NOTES.md`.
- Added Owner application details and required private business/facility document uploads with a protected Admin download route. Existing Admin approve/reject logic continues to promote only approved Players.
- Added Player discovery/history with schema-aware reads. New holds, receipt submission, and Owner-scoped receipt review are implemented but remain disabled until all required booking columns/settings are reconciled.
- Added Admin controls for hold length and proposed deposit/cancellation defaults. Admin mutations now create audit records.
- Added an idempotent CLI hold-expiry task. Hosting must schedule it explicitly; booking requests also release an expired hold while holding the schedule row lock.
- Retained initial Admin facility listing approval, authorization evidence, Owner assignment model, manual GCash/bank transfer, and Owner payment verification.
- The live schema changed during this session from 12 to 13 tables without a migration command being issued. It contains only part of the expected new schema. Do not apply the listed migration files as-is; first establish the DDL change history and prepare a reconciled migration.
- Private uploads are disabled until `PICKLERESERVE_PRIVATE_STORAGE` points to a restricted directory outside the document root.
- The disposable MySQL/PHP test ports recorded below are unavailable. Only schema metadata was read; no application row write or migration command was issued in this session. The unexpected partial schema change is documented in `IMPLEMENTATION_NOTES.md`.

---

## 6. Important Business Rules

| Rule | Requirement |
|---|---|
| Reservation duration | Fixed at 60 minutes |
| No-Show grace period | 15 minutes |
| Payment verification | Manual Owner verification |
| Payment methods | GCash and bank transfer |
| Booking confirmation | After payment verification, except free reservations |
| Check-in/out | Manual, no QR for V1 |
| No-Show refund | Non-refundable by default |
| Refund transfers | Manual transfer; system records status |
| Public facility | Government authorization required |
| Private facility | Owner/operator consent required |
| Facility listing | Requires Admin approval |

A possible No-Show must be confirmed by the Owner. The system must not automatically finalize it.

---

## 7. Remaining Work

- [x] Complete Step 4.1 Owner dashboard.
- [x] Complete Step 4.2 facility schedule management.
- [x] Implement and security-validate Step 4.3 Phase 1 reservation management.
- [ ] Verify valid-CSRF request from an Owner without an active facility assignment.
- [ ] Test simultaneous HTTP concurrency.
- [ ] Visually inspect responsive layout at desktop, tablet, and mobile widths.
- [ ] Develop reusable full regression suites for Steps 4.1 and 4.2, if available.
- [x] Add Owner application submission, rejection resubmission, private documents, and Admin review/download UI (code only; migration pending).
- [ ] Create/edit facilities and courts, configure Owner deposit rates and opening hours, and manage closures.
- [ ] Complete payment receipt submission and verification.
- [x] Implement Player dashboard, location/name search, date selection, live schedule browsing, and transactional slot holds (code only; migration pending).
- [x] Implement payment receipt submission and Owner manual verification (code only; migration and private storage configuration pending).
- [ ] Implement automatic payment gateway adapter/webhooks and refunds; no gateway is configured.
- [ ] Implement cancellation, review, check-in, no-show, disputes, append-only financial ledger, and payouts.
- [ ] Implement notifications, reports, review moderation, and the remaining Admin settings.
- [ ] Implement No-Show and attendance workflows.
- [ ] Complete end-to-end testing for all roles.
- [ ] Perform security and authorization testing.
- [ ] Review and apply all three pending migrations in a disposable database; the documented disposable database ports are currently unavailable.
- [ ] Set `PICKLERESERVE_PRIVATE_STORAGE` outside the web root and schedule `cron/expire_holds.php` on the hosting provider.

---

## 8. Testing and Environment Notes

The isolated Admin testing environment was separate from the live project.

- Replacement MySQL: `127.0.0.1:19363`
- Replacement PHP: `127.0.0.1:19364`
- Database: `pickle_admin_test`
- Application account: `pickle_admin_app`

The replacement MySQL and PHP processes were created for disposable testing. Keep credentials private and never commit them to Git.

Do not assume these services will remain available after restarting the computer.

The original disposable services and live database were left untouched during Admin testing.

---

## 9. December 1 Verification

- PHP syntax check passed for all 26 PHP files.
- `tests/booking_rules.php` checks integer-cent arithmetic, deposit bounds/rounding, decimal comparisons, Manila date parsing, and rejection of a path-traversal storage key.
- Read-only Player availability/history queries executed successfully against the current database metadata; the booking readiness check correctly reports unavailable. No account rows were read for this check.
- Full database integration, simultaneous HTTP booking attempts, hold-expiry tests, private upload/download tests, and responsive visual checks were not run. The disposable database ports are unavailable, and the live schema is in a partial state; do not use it for writes or tests.
- Private storage also needs `PICKLERESERVE_PRIVATE_STORAGE` configured outside the public web root before uploads can be exercised.

## 10. Development Rules

1. Preserve working features unless a change is necessary.
2. Inspect existing files before implementing new functionality.
3. Use synthetic records for testing.
4. Never experiment directly on the live database.
5. Do not execute database migrations without reviewing and approving them.
6. Keep changes limited to the approved development task.
7. Run PHP syntax checks after PHP changes.
8. Test all roles and authorization boundaries.
9. Review Git changes before committing.
10. Update this document after completing each major development step.

---

**Current Status:** Steps 4.1 and 4.2 remain complete. Step 4.3 Phase 1 remains implemented but its migration compatibility is affected by the unexpected partial schema state. Owner onboarding and Player booking code are added but must not be used until the schema is reconciled, private storage is configured, and disposable integration tests pass.
