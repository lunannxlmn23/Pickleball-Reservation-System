# Owner dashboard backend handoff

Use the existing Owner layout and styles. All times displayed and date filters use Asia/Manila. Stored timestamps are UTC. Monetary values are Philippine pesos. Escape all database and user-provided text before rendering.

## Routes and common contracts

- `GET /owner/dashboard.php` accepts `view=dashboard|reservations|courts|schedules|refunds_due|earnings|settings|reviews` and an optional positive `facility` ID. The server selects the first authorized facility when the ID is omitted. Invalid filters return HTTP 400. A facility or court outside the signed-in Owner’s scope returns 404.
- `POST /owner/actions.php` requires a signed-in active Owner, `csrf_token` from the session, a hidden `action` field and only the listed input names. Keep `action` separate from the submit button so JavaScript and keyboard submission send it consistently. The response follows the existing action response and dashboard redirect conventions. Display returned validation messages near the initiating control.
- `GET /owner/payment_receipt.php?id=<payment_id>` checks the current Owner’s active facility assignment before streaming the private receipt. Never use the stored receipt path as a browser URL.
- `/owner/application.php` and `/owner/application_action.php` retain the existing onboarding exceptions. Other Owner pages are Owner-only. Sign Out uses the existing shared control.
- Facility-level modules show the assignment message only when the signed-in Owner has no active assignment. Settings still shows account forms. A valid assigned facility can have zero courts, reservations, refunds, recorded payments or reviews. Render the corresponding empty state.

## Dashboard and Reservations

- `$portfolio` contains `total` reservation records, `active` current slot-holding bookings whose slots have not ended and whose holds have not expired, and `players` distinct historical bookers across assigned facilities. Label the latter **Unique Players**. `available_courts` counts active courts at published facilities with a bookable one-hour slot in the next 30 days. `active_courts` and `courts` count active and total assigned courts separately.
- `$reservations` contains `rows`, `total`, `page`, and `pages`. Dashboard Recent Reservations displays five rows per selected-facility page. Reservations displays 20. Preserve `reservation_page`, `search` (Player or court name), `reservation_status`, `date` (YYYY-MM-DD), and optional `court` in navigation. The dashboard’s reservation action opens the scoped `reservation` ID.
- Available status filters are Held, Pending, Approved, Confirmed, Checked In, Completed, No-Show, Cancelled, Expired, and Rejected. Approved remains historical.
- Receipt verification uses `confirm_reservation` and rejection uses `reject_reservation` with a reason. `check_in`, `mark_completed`, and `mark_no_show` take `reservation_id`. Check-in is allowed from slot start until slot end. A Checked In reservation can be completed as soon as check-in is recorded. No-Show uses the configured grace period and requires no check-in. `cancel_reservation` takes `reservation_id` and a reason and is limited to unexpired Held or confirmed strictly before start. Keep the private receipt link, historical unavailable-amount state, and validation messages. There is no delete or reschedule action.

## Courts and Schedules

- Unassigned Owners with a complete, approved application can open `?view=courts&mode=add`. The first-court form submits `create_first_court` with the Owner’s database-backed `barangay_id`, `facility_type`, `court_name`, `hourly_rate`, `deposit_percent`, and `court_status` plus CSRF. The form displays the registered address. The server uses the application’s business name and registered address by default, accepts an optional `address` override, and refuses any existing facility ID or assignment history. Facility creation, assignment, and court creation succeed or roll back together.
- The court list switch submits `set_court_status` with `court_id`, `court_status`, and CSRF. Future-booking conflicts direct the Owner to the existing Edit Court options.
- Schedule rows open a read-only slot dialog. Edit opens the existing date override form with the court and Manila date selected. The edit applies to the date’s operating hours, with active reservations protected by the calendar generator.

- `$courtPage` has `rows`, `total`, `page`, and `pages`. Filters are `search`, `status` (Active, Inactive, Maintenance), `type` (the facility’s Public/Private classification), and `page`. Location comes from the assigned facility address and barangay.
- `create_court` takes `facility_id`, `court_name`, `hourly_rate`, `deposit_percent`, and `court_status`. `edit_court` uses `court_id` in place of `facility_id`. It also supports `disable_mode` and `disable_reason` for explicit conflict handling. Blocking new bookings preserves existing reservations. Bulk cancellation uses the same eligibility rules as individual cancellation and only flags Confirmed bookings for a full refund. If an ineligible booking exists, show the conflict and keep the existing bookings.
- `$schedules` contains `rows`, `total`, `page`, and `pages`. Filters are `court`, `date`, `search`, and `schedule_page`. `$calendar` contains existing weekly hours and overrides for the selected court. Existing slot controls use `create_schedule` with `court_id` and `start` in local YYYY-MM-DDTHH:MM format, `block_schedule` with `schedule_id` and `reason`, and `reopen_schedule` with `schedule_id`.
- `save_weekly_hours` takes `court_id` and `weekly[weekday][open|close]`, weekdays 1 through 7. `save_date_hours` uses `court_id`, `local_date`, `opens`, and `closes`. Both time fields empty record a closure. `remove_date_hours` takes `court_id` and `local_date`. Times are whole hours in HH:00 format. Use 24:00 for midnight closing. An assigned Pending Approval facility can configure its calendar before publication. Suspended and rejected listings require Admin reinstatement. Existing holds and bookings stay protected.

## Refunds Due and Earnings

- `$reportTotals` holds selected-facility totals independent of row filters. Refund figures are `due`, `outstanding`, `overdue`, and `completed`. Earnings figures are `verified` (count), `month` (gross verified amount recorded this Manila calendar month), `completed` (refund count), and `net` (all-time verified recorded payments minus completed recorded refunds). Awaiting and rejected receipts and unpaid balances are excluded from earnings.
- `$report` holds the paginated rows. Filters are `search`, `from`, `to` (inclusive local dates), `status`, and `page`. Refunds open on Due, with Completed and All history available. Earnings uses actual payment statuses.
- `record_refund` takes `reservation_id` and required `refund_reference` (reference or completion note). It records the timestamp, audits the action, and notifies the Player. Keep the completion control off completed rows. The system records a manual refund and never transfers money. The overdue date uses the reservation snapshot, with seven days for historical records without a snapshot.

## Settings

- `$profile` contains `fullname`, `username`, and `email`. `save_profile` accepts those fields. `change_password` accepts `current_password`, `new_password`, and `confirm_password`. Require the current password and display validation or uniqueness errors alongside the form.
- `save_facility_profile` accepts `facility_id`, `facility_name`, `address`, `contact_number`, and `description`. Barangay, classification, verified ownership and application documents stay read-only here.
- `save_payment_instructions` accepts `facility_id` and `instructions`. `publish_listing` takes `facility_id` and preserves existing readiness checks. `save_no_show_grace` takes `facility_id` and `grace_minutes` and retains the existing permitted bounds. No new unpublish action is introduced.

## Reviews and onboarding

- `$reviews` contains the facility-scoped rows and pagination. Use `search`, `rating` (1–5), and `page`. The Owner sees the Verified Player label, booking reference, rating and date. A hidden review presents its moderation state, with its text and reply withheld.
- `reply_to_review` and `report_review` use `review_id` and `text`, one reply per visible review and one report. The existing Player eligibility rules and Admin moderation remain in place. Keep public ratings placement pending the facility-versus-court decision.
- Normal Admin review approves or rejects the submitted application without location fields. An approved Owner uses Add Court to select the facility barangay and save the first court. Exceptional Admin repair remains an audited backend action and requires a verified barangay, Public/Private classification and a reason. Existing listings and previous assignments remain subject to duplicate and ownership checks.
