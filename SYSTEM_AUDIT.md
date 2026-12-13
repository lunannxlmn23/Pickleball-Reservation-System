# PickleReserve System Audit

Audit date: December 1, 2026. The live MySQL schema was inspected with read-only metadata queries. No migration command or application data write was issued during this work.

**Unexpected schema drift:** the first read-only inspection showed 12 tables. A later read-only inspection showed `owner_application_documents` and new Owner-application and reservation columns. The current schema has `Held` and snapshot/expiry columns, but still lacks `reservations.agreed_amount`, rejection fields other than `rejected_at`, `courts.deposit_percent`, `platform_settings`, and `audit_logs`. The timing and cause of this partial DDL change are unknown. Do not apply the current migration files to this state: some statements would collide with columns already present, while required columns/tables are still absent. Reconcile the schema in a separately reviewed migration after confirming the change history. No application rows or document contents were queried.

## Current implementation

| Area | Classification | Evidence and findings |
|---|---|---|
| Registration and login | Already implemented | Registration creates Players by default. Passwords use `password_hash`; legacy plaintext passwords are upgraded after a successful login. Sessions use strict mode, HTTP-only cookies, SameSite=Lax, and login ID rotation. |
| Roles and access | Partially implemented | Admin and Owner requests check the current database role. The Player page currently checks only the session role. Login has no rate limit or account-status field to enforce. |
| Admin dashboard | Partially implemented | User search/profile editing, Owner application approval/rejection, facility authorization review, assignments, reservations, courts, and schedules exist. This change adds deposit/hold settings, application document review, and audit rows. Reports, ledger, disputes, payouts, and broader settings remain incomplete. |
| Owner dashboard | Partially implemented | Assigned-facility scoping, schedule creation/block/reopen, reservation decisions, manual receipt verification, and protected receipt viewing now exist in code. Owners still cannot create facilities/courts, edit their own deposit rate, or manage openings/closures. |
| Player experience | Partially implemented | The page now tolerates the current partial schema for facility search and reservation history. Transactional holds and receipt submission are enabled only when all required schema/settings exist; they remain disabled on the current database. Cancellation, check-in, reviews, and rating filters remain absent. |
| Facilities and courts | Partially implemented | Facilities, courts, barangays, permissions, and assignments are stored. Initial listing approval and government/private authorization checks are established project rules. Owners do not create or edit their own facilities or courts. |
| Availability | Partially implemented | `court_schedules` stores explicit one-hour schedules with a unique court/start constraint. Owners create individual slots and can block/reopen them. Opening-hours generation and closures are absent. |
| Reservations | Partially implemented | Reservations have a generated `active_schedule_id` and unique index that prevent two active reservations on one schedule. There is no temporary hold or booking-time price/policy snapshot in the live schema. |
| Payments and refunds | Partially implemented | One payment and one refund per reservation are supported. This change adds private receipt upload and Owner manual verification in code. No gateway, webhook, ledger, or automatic refund exists. |
| Attendance | Partially implemented | A unique attendance row per reservation records check-in/out. Owner UI currently displays it read-only. |
| Applications and verification | Partially implemented | Application status/reviewer/rejection are stored and Admin decisions exist. This change adds business details, required private documents, and protected Admin downloads in code; its migration remains pending. |
| Reviews, disputes, payouts, audit, notifications | Not implemented | No corresponding live tables or workflows were found. |
| Frontend and responsiveness | Partially implemented | Forest-green/lime styling exists. Admin has a responsive sidebar; Owner has a basic responsive table layout. Player pages are absent. Shared styling is limited and some dashboard styles are inline. |
| Database migrations | Needs correction | The live schema is now in a partial state: `Held` and some new columns are present, while `agreed_amount`, other rejection fields, settings, and audit tables are absent. The existing migration sequence is not safe to rerun as written. Reconcile before application use. |
| Configuration and uploads | Needs correction | Database settings were stored in root `config.php` at audit time. The current file is `config/database.php`. New upload routes require `PICKLERESERVE_PRIVATE_STORAGE` outside the public web root. Authorization-evidence upload is still missing. |

## Live schema inventory

The live database now contains 13 tables: `users`, `owner_applications`, `owner_application_documents`, `facilities`, `facility_owners`, `court_permissions`, `barangays`, `courts`, `court_schedules`, `reservations`, `payments`, `refunds`, and `attendance`. `owner_applications` and `reservations` have some new columns; the exact missing pieces are listed above. `platform_settings` and `audit_logs` are absent.

Existing integrity features include foreign keys, unique facility/court and court/schedule keys, one payment/refund/attendance row per reservation, a one-hour schedule check, and a generated active-reservation key with a unique constraint. These structures should be extended and reused rather than duplicated.

## Existing business rules retained

The progress tracker and live schema establish these launch rules: facility listings require Admin approval and authorization evidence; multiple Owners may be assigned to a facility; reservations last one hour; booking confirmation follows manual Owner payment verification; supported methods are GCash and bank transfer; check-in is manual; and a possible no-show requires Owner confirmation. These rules remain in effect while the proposed workflows are added. Proposed cancellation, deposit, commission, and payout defaults are not treated as final policy.

## Change plan and affected surfaces

| Planned change | Files/tables affected | Data protection |
|---|---|---|
| Preserve this audit and map roadmap status | `SYSTEM_AUDIT.md`, `PROJECT_PROGRESS.md`, new `IMPLEMENTATION_NOTES.md` | Documentation only; completed steps stay completed. |
| Add booking snapshots and expiring holds | New migration after `20261130_step4_3_reservation_lifecycle.sql`; `reservations`, generated `active_schedule_id` | Nullable history-compatible columns; no old booking prices are invented; keep the existing unique active-slot key. |
| Add Player availability and booking actions | `player/dashboard.php`, new `player/player_data.php`, `player/actions.php` | Query only live published listings and server-validate every selected schedule. |
| Make private verification evidence operable | New private-storage helper; Player payment receipt and Owner receipt routes; Owner application route; Admin application document route; existing `payments` table | Store opaque filenames outside document root; enforce MIME/size; authorize downloads against current Owner assignment or Admin role. |
| Expire unpaid holds | New CLI task under `cron/` and lazy expiry in booking transaction | Idempotent updates; release only expired `Held` reservations; never expire a payment-verified reservation. |
| Complete later roadmap phases | Owner facility management, Admin operations, disputes, ledger, reviews, payouts, notifications, and reports | Not represented as completed until implemented and exercised. |

## Environment and verification limits

PHP 8.5.1 and MySQL 8.0.45 are available. The optional disposable PHP/MySQL ports documented by the existing progress file are not running. The configured live database was used only for read-only schema inspection; no migration command was issued. Because its schema changed during the session and is now partial, do not use it for integration tests. Database-dependent integration and concurrency tests must run against a newly verified disposable database after the schema is reconciled.
