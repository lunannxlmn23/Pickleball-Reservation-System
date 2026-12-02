# PickleReserve Implementation Notes

Updated: December 1, 2026

## Business choices kept from the existing project

- The first facility listing still needs Admin review and the matching public-facility authorization or private-owner consent document. This remains an established launch rule in `PROJECT_PROGRESS.md` and the current schema.
- Multiple Owners may manage a facility. The existing `facility_owners` join table remains the source of ownership and authorization.
- Booking approval follows manual Owner verification of the recorded GCash or bank-transfer payment. No gateway is configured, so the app must not label a click or an uploaded receipt as a successful payment.
- Check-in remains an Owner-recorded action for the first release; no QR workflow is established.
- The existing one-hour schedule and 15-minute no-show grace period remain in place.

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

## Gateway adapter status

No payment gateway is configured. The implementation keeps the existing manual verification workflow and does not fake successful payments. A provider adapter and validated idempotent webhook still need to be selected and configured before automatic payment confirmation or automated refunds can be offered.
