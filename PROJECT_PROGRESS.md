# PickleReserve – Project Development Progress

**Project:** PickleReserve – Reservation Management System  
**Course:** IT 307 – Event Driven Programming  
**Status Date:** November 27, 2026  
**Current Branch:** `main`

---

## 1. Project Overview

PickleReserve is a court reservation management system for public and private pickleball facilities in Sogod, Southern Leyte, Philippines.

### System Roles

- **Admin:** Manages users, Owner applications, facility authorization approvals, facility assignments, and system monitoring.
- **Owner:** Manages assigned facilities, courts, schedules, reservations, payments, and attendance.
- **Player:** Browses approved facilities, reserves courts, submits payment receipts, and monitors reservation status.

The system supports multiple Owners managing multiple facilities.

---

## 2. Development Progress

| Step | Development Task | Status |
|---|---|---|
| 1 | Authentication and session security | COMPLETE |
| 2 | Database audit and SQL A migration | COMPLETE |
| 3 | Admin dashboard and management | COMPLETE – 66/66 tests passed |
| 4 | Owner dashboard and facility operations | NEXT |
| 5 | Player dashboard and booking workflow | PENDING |
| 6 | Payment and reservation lifecycle | PENDING |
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
- Latest commit: `d3e1815`
- Remote: `origin/main`
- Working tree: Clean
- No uncommitted changes.

The Admin implementation is already present in the committed repository. Its latest test results were obtained using disposable copies.

---

## 5. Next Development Task – Step 4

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

**Implementation must begin with an audit. Do not modify files until the audit findings are reviewed.**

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

- [ ] Complete Owner dashboard audit and implementation.
- [ ] Complete Owner facility and court management.
- [ ] Complete Owner reservation management.
- [ ] Complete payment receipt submission and verification.
- [ ] Implement Player dashboard.
- [ ] Implement facility and court browsing.
- [ ] Implement date and time selection.
- [ ] Implement reservation creation and confirmation.
- [ ] Implement No-Show and attendance workflows.
- [ ] Implement cancellation, rescheduling, and refund workflows.
- [ ] Complete end-to-end testing for all roles.
- [ ] Perform security and authorization testing.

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

## 9. Development Rules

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

**Current Priority: Step 4 – Owner Dashboard and Facility Operations.**