# PickleReserve v3 implementation checklist

Scope comes from the 13 sections of the v3 plan. The original database remains outside deployment scope for this pass. Prior results are historical evidence and are distinguished from this pass's results below.

| Plan section | Requirement | Starting assessment |
| --- | --- | --- |
| 1, 3, 5, 9 | PHP/MySQL, fixed one-hour manual booking, stored statuses and prices | Already present in source. Confirmation, allocation and expiry use existing handlers and SQL constraints. |
| 2, 4, 6.1, 6.7, 10 | Role separation, application review, protected documents, moderation | Already present in source and previously exercised on disposable MySQL. Recheck role matrix. |
| 6.2, 6.4–6.7 | Owner scopes, court/deposit rules, schedule generation, attendance, refunds and disputes | Already present in source and previously exercised on disposable MySQL. |
| 7, 8, 12 | Schema reconciliation and preservation | Prior work validated the reconciliation on a synthetic clone. Deployment to the original database requires separate approval and a verified backup. |
| 6.3, 11 | Shared shell and Player dashboard / five booking screens | Partially implemented. Existing Player page combines discovery, holds, receipts and history. Split these into functional views over existing data and endpoints. |
| 4, 6.3, 11 | Player reservation search, pagination, owned detail and receipt | Partially implemented. Add filtered paging, own-booking detail and protected download. |
| 11 | Player profile and change password | Missing. Implement access-scoped validation and writes. |
| 10, 11 | Player notification preferences, receipt/booking events and reminders | Partially implemented. Add opt-out preferences, booking events and a CLI job for in-app reminders. |
| 6.3, 11 | Court type, photos and payment instructions | Partially implemented. Use existing Public/Private facility type and a labeled image fallback. Add an Owner-managed instruction field. |
| 10 | Login and booking rate limits | Missing. Add persistent counters and keep role, ownership, CSRF and transaction checks. |
| 3, 6.5, 7, 9, 13 | Player cancellation/refunds, Approved semantics and participant count | Pending approval. Preserve current behavior and defer these decisions. |
| 6.8, 12, 13 | Reviews, moderation, role switcher and registration paths | Later phase. Rating scope and registration decisions remain open. |
| 11, 13 | Responsive checks, accessibility and end-to-end verification | Run existing automated suites, add focused checks and attempt browser verification with a disposable copy. |

## Verification and outstanding decisions

| Plan section | Requirement | Result |
| --- | --- | --- |
| 1, 2, 4, 6.1, 6.2, 10 | Roles, Admin governance and assigned-facility operations | Already Existing and Verified. The route suite passed 174 cases, and disposable MySQL passed 83 Owner and 71 Admin assertions. Synthetic Admin, Owner and Player accounts signed in over HTTP. |
| 3, 5, 6.3, 6.4, 7, 9, 11 | Browse, choose an hour, review, hold, upload, and see confirmation | Implemented. An isolated HTTP run exercised the screens and actions through Owner confirmation. It checked the Pending Verification view, rejected a second hold for the same hour, and blocked a second Player from the first Player's receipt and payment page. The extra court-surface taxonomy and verified court photos remain incomplete. Discovery uses the existing Public or Private facility type and an illustrative image. |
| 6.3, 11 | Player reservation history, profile and settings | Implemented. HTTP exercised filtered history, profile update, registration, password change, rejection of incorrect and superseded passwords, and saving and reloading notification preferences. |
| 8, 10, 12 | Additive schema, audit and reminder delivery | Implemented. The four-table migration ran twice on MySQL 8.0.45. The test reminder delivered once and delivered zero on rerun. Deployment and scheduler registration remain outstanding. |
| 10 | Upload protection and request limits | Implemented. Six real multipart cases and four database rate counter assertions passed. The separate v3 migration must be deployed to enable rate limits. |
| 3, 6.5, 7, 9, 13 | Player cancellation and refunds, consecutive slots, Approved semantics, QR check-in, facility limits, participant count and gateway decisions | Pending Approval. Existing reservation statuses and policy remain in force. |
| 6.8, 12, 13 | Ratings and reports, registration variants, and role switching | Planned for a Later Phase. Application navigation follows the current application state. |
| 11, 13 | Visual and accessibility verification | Partially Implemented. Headless Chrome passed sidebar and page-overflow checks for the three dashboard home pages at exact widths of 360, 768, 1024 and 1280 px using saved synthetic pages and local fallback fonts. A full visual comparison of every workflow and a keyboard or assistive technology audit remain outstanding. |

## Follow-up verification

| Plan section | Requirement | Result |
| --- | --- | --- |
| 5, 6.3, 7, 9, 13 | Concurrent hold, manual receipt, and private access | Implemented and verified. Two Player sessions sent concurrent HTTP requests through separate PHP workers. One request returned 200 and one returned 409. SQL confirmed one reservation, one active slot, and zero payments before the receipt step. The winning Player submitted a receipt and the Owner confirmed it. The other Player received 404 for the hold and receipt. Invalid CSRF returned 403. |
| 6.2, 6.3, 10, 12 | Schedule generation, expiration, and reminders | Implemented and verified. The jobs generated a rolling schedule and produced the same count on rerun, expired and audited an overdue hold, and produced one delivery marker and one reminder across two runs. All three jobs returned nonzero after a simulated database-configuration failure in a separate copy. The schedule job now selects active Owner accounts only. |
| 11, 13 | Player design and responsive review | Partially Implemented. Compared the screenshots for Dashboard, Book Court, Select Date & Time, Reserve Court, Confirmation, My Reservations, Profile, and Settings. The shared shell, highlighted metric, progress bar, booking cards, status presentation, and settings controls follow the references. The five-step progress bar preserves Pay Deposit, and submission shows Pending Verification. Chromium exercised 27 role screens across four widths following the mobile overflow fix. Keyboard drawer operation and visible form labels were checked. Physical screen-reader coverage and comprehensive contrast and touch-target assessment remain outstanding. |
| 4, 10, 11, 13 | Browser forms, role sign-in, and session feedback | Implemented and verified in Chromium. Fixed the hidden `action` field shadowing the form URL for all three dashboards. Exercised role redirects, invalid sign-in, cookie flags on loopback, Player logout, profile escaping, booking and receipt buttons, Owner payment instructions, Admin rules, keyboard notification and password controls, and accessible Player table headers. |
| 6.3, 8, 11 | Discovery classification and verified photos | Pending Approval. The current data model has Public/Private facility classification. An optional Indoor/Outdoor/Mixed court classification and a separately governed surface vocabulary could support the reference filters. Nullable values would preserve historical listings. Real photos require a source and a maintenance workflow. Current images visibly say “Illustrative photo.” |
| 6.3, 6.7, 7 | Receipt timing and facility suspension | The timing check is verified. A synthetic HTTP receipt started before expiry and waited on the reservation lock until after expiry. It returned 409 and left no payment, uploaded file or Pending transition. The suspension policy remains Pending Approval. Suspension cancels future Held and Confirmed reservations. Pending remains in Owner review. A future policy can retain Owner review during suspension or introduce an audited review pause and explicit refund handling. |

## Owner completion review

| Plan section | Final Owner refinement | Status |
| --- | --- | --- |
| 6.1, 6.2, 8 | Admin approval followed by Owner location and first court | Implemented and verified on disposable MySQL and Chrome. The actual approved Owner’s form rendered read-only with all nine options. Real first-court submission remains manual. |
| 6.2, 6.4, 11 | Single header actions, empty states and schedule prerequisites | Implemented and verified at all four requested viewport widths. |

| Plan section | Owner reference follow-up | Status |
| --- | --- | --- |
| 6.1, 6.2, 8 | First facility and court after documented approval | Implemented using the existing facility, assignment and audit tables. Existing assignment history requires the audited correction flow. |
| 6.2, 6.4, 7 | Court availability and date-specific schedule controls | Implemented using Owner authorization, existing conflict handling, and fixed one-hour slots. |

| Plan section | Requirement | Current status |
| --- | --- | --- |
| 6.1, 6.2, 8 | Database-backed verified barangay at approval and repair | Implemented. Original rollout is blocked on authorization, a restore-verified backup and classification verification for application #1. |
| 6.3, 8, 11 | Exact barangay filter in Player Book Court | Implemented. The filter uses the same database records as Admin and preserves the existing publication and availability rules. |

| Plan section | Requirement | Result |
| --- | --- | --- |
| 4, 6.1, 6.2, 8, 10 | Approval, Owner promotion, facility and active assignment | Implemented. The disposable suite verified approval after resubmission, duplicate rejection, unpublished operations and documented legacy repair. Repair of the existing original record remains unapplied. |
| 6.2, 6.3, 8, 11 | Dashboard metrics, reservation details and scoped filters | Implemented. Scope and calculations exercised on disposable MySQL. Dashboard counts are portfolio-wide and Recent Reservations lists the selected facility. |
| 6.2, 6.4, 7, 8 | Court rates, deposits, and one-hour weekly and date scheduling | Implemented. Disposable tests cover unpublished generation and published visibility, protected booked slots, and existing court rules. Court-specific description/location, Indoor/Outdoor, surface and actual court photos require approval for schema changes. |
| 6.5, 6.6, 7, 8 | Cancellation, attendance, refund completion and earnings | Implemented. Disposable tests cover status guards, timing boundaries, audit and receipt/refund totals. Existing Player cancellation behavior remains provisional. |
| 6.2, 8, 10, 11 | Owner profile, password, facility information and payment instructions | Implemented. The profile and password writes were exercised for an unassigned synthetic Owner. End-to-end browser validation of all newly connected controls is still outstanding. |
| 6.8, 12, 13 | Read, reply, report and moderate reviews | Implemented for the Owner. Disposable MySQL verified review submission for a completed reservation, scoped lookup, filtering, one reply and one report. Public rating placement awaits approval. Admin moderation was preserved and was outside the latest HTTP smoke test. |

The disposable HTTP workflow exercised Owner registration with two verification uploads, Pending Player access, Admin approval, repeat approval rejection, sign-in as Owner, all eight Owner views, court creation and editing, weekly hours submitted out of order, payment instructions, publication, Player hold and receipt upload, Owner confirmation, cancellation, refund recording and duplicate refund rejection. The database suites covered attendance, check-in and result timing separately. Detailed visual comparison with the nine requested Owner screenshots remains outstanding.

### Decisions still open

| Decision | Implementation impact and options |
| --- | --- |
| Number of Players | A stored count affects booking input, summaries and history. Approve nullable 1–4 data with unknown historical counts, or keep it omitted. |
| Player cancellation and refund policy | The provisional window is shown in booking terms without a Player cancel button. Confirm eligibility, the cutoff, and exceptions before enabling a cancellation write. |
| Approved versus Confirmed | Approved still holds the slot for legacy records. Keep it historical, or define a distinct transition with a data review. |
| Public rating placement | Reservation-linked ratings, Owner replies and reports, and Admin moderation are implemented. Facility-level publication is recommended and awaits approval. Court context is retained through the reservation. |
| Multiple facilities per Owner | Existing assignments support multiple facilities. Keep that behavior, or approve a limit and a grandfathering policy. |
| QR check-in | Continue Owner-recorded attendance, or approve a short-lived QR token design and fallback for a later phase. |
| Role switching | Current approval changes the account’s role. Keep sign-in by assigned role, or approve a role-membership model and a session-aware switch. |
| Payment gateway | Keep manual receipts and manual refund records for v1. A later provider decision would require webhook verification and reconciliation rules. |
| Consecutive bookings | Keep independent one-hour holds, or define eligibility and hold behavior for adjacent bookings. |
| List My Courts registration route | Keep the current Player-to-Owner application path, or approve a separate entry point reusing the same review state machine. |
