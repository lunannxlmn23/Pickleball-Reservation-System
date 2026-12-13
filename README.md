# PickleReserve

PickleReserve is a framework-free PHP and MySQL court booking application for Players, Owners, and Admins.

## Project layout

```text
index.php            Main landing-page entry point
public/              Web document root
  index.php          Adapter to the repository root entry point
  admin/             Admin pages, actions, and protected downloads
  owner/             Owner pages, actions, and onboarding
  player/            Player pages, actions, and protected downloads
  assets/            Browser stylesheets, scripts, and images
app/                 Internal PHP code
  admin/             Platform operations and queries
  owner/             Facility operations and queries
  player/            Account, booking, and dispute queries
  shared/            Authentication, notifications, uploads, and request limits
  views/             Role templates and shared dashboard components
database/            Migrations, reconciliation, and schema verification
cron/                PHP CLI background jobs
tests/               Test suites and disposable test fixtures
docs/                Implementation notes, handoff, and QA history
config/              Local configuration, outside the web root
  database.php       Database connection settings
serve.cmd            Windows development launcher
serve.ps1            PowerShell development launcher
```

## Local development

Point the web server at the project's **`public/` directory**. On Windows, run `serve.cmd` from the project folder. This launcher works even when PowerShell script execution is disabled:

```powershell
.\serve.cmd
```

Open [PickleReserve](http://localhost:8000/) or [sign in](http://localhost:8000/login.php). Use the launcher each time you start the local server. It serves `public/`, checks that PHP can load Fileinfo before starting, and configures the upload limits and private storage used by payment receipts, owner applications, and dispute evidence. If port 8000 already has a development server or the site reports that Fileinfo is disabled, stop that server and restart it with `serve.cmd`.

On Windows, the PHP development server defaults to `%LOCALAPPDATA%\PickleReserve\PrivateUploads`. `PICKLERESERVE_PRIVATE_STORAGE` overrides that folder and is required for other web runtimes. For an existing deployment, point it at the original private upload folder and enable PHP Fileinfo. The database stores file references, so restoring a database also requires preserving or restoring its private uploads.

Existing page and form URLs, including `/admin/dashboard.php`, `/owner/application.php`, and `/player/dashboard.php`, use the same paths. Both `/` and `/index.php` reach the root entry point through the adapter in `public/`. For an isolated review, copy `index.php`, `public/`, and `app/`, and supply disposable connection settings in `config/database.php`.

For localhost links, use the URL path relative to the document root. Open `/login.php` or `/player/dashboard.php?view=book`. The `public/` prefix is a filesystem location. Dashboard views use query parameters after the PHP filename.

### PayMongo test checkout

Apply the [PayMongo checkout migration](database/migrations/20261209_paymongo_demo.sql) and then the [Payment Intents migration](database/migrations/20261209_paymongo_payment_intents.sql). In the root `.env`, set `PAYMONGO_SECRET_KEY` and `PAYMONGO_PUBLIC_KEY` to your PayMongo test keys. After holding a court, select Card, GCash, or Maya in PickleReserve. For Card, enter the PayMongo test Visa `4343 4343 4343 4345`, a future expiry such as `12/31`, and a three-digit security code such as `111`. GCash, Maya, and cards requiring 3-D Secure open the payment provider's authorization page. PickleReserve records the provider's test payment result and puts the reservation in Pending for manual Owner review. Test deposits stay outside financial reports.

For a hosted app, set `PAYMONGO_RETURN_BASE_URL` to its public HTTPS base URL. For payment verification if a player closes the page, register `/paymongo_webhook.php` on the app's public HTTPS address in PayMongo Test Mode for `payment.paid` and set `PAYMONGO_WEBHOOK_SECRET` to the endpoint's signing secret. The hold-expiry job closes abandoned payment requests when it runs.

Apply the [player refund request migration](database/migrations/20261209_player_refund_requests.sql) to enable **Request Refund** on eligible paid bookings. Players who have not checked in can request a refund until 15 minutes after the scheduled start. The request cancels the reservation and notifies the facility. Test refunds appear on the booking without creating a real refund obligation.

### Court locations

Apply the [court locations migration](database/migrations/20261213_court_locations.sql) before deploying court-based discovery. Owners set the Sogod barangay and street address under **Courts → Add Court** or **Edit Court**. Players search by these court locations and see the address before checkout. Courts at the same facility can have different addresses.

The migration copies existing venue addresses when they can be distinguished from Owner registration addresses. Courts with unresolved locations remain in the Owner dashboard for review and stay out of new Player booking results until an Owner adds their location. Updating an address keeps existing reservations attached to the court and notifies Players with upcoming bookings.

### Reservation lifecycle

- The existing CLI job, `php cron/expire_holds.php`, expires unpaid Held reservations at the recorded hold deadline (15 minutes by default). A valid receipt moves the hold to Pending for manual review. Expiration releases the reservation's slot so a future, available slot can be booked again.
- After the slot ends, an assigned Owner can select **Mark No-Show** in Reservations for a Confirmed booking with no valid check-in. The booking stays Confirmed until the Owner acts. PickleReserve records who marked it and notifies the Player. The Player gets their full dispute window from the time the No-Show is recorded.
- An assigned Owner checks in a Confirmed Player during the scheduled slot. **Check Out** records the departure and marks the reservation Completed in one action. If the Player voluntarily leaves early, the slot stays reserved until its scheduled end.
- Apply the [balance verification migration](database/migrations/20261213_reservation_balance_verification.sql) before deploying the reservation workflow. Players pay the remaining balance at the facility. The Owner uses **Record On-Site Payment** to confirm collection and enter the receipt reference. Both dashboards distinguish a verified deposit, full payment, and pending, partial, or full refunds. PayMongo checkout in this repository is a test integration. Owners record real manual refunds after completing the transfer externally.
- Owners must choose Facility or Equipment Issue, Owner-Related Cancellation, Player Misconduct, or Other Reason and enter a detailed reason. All pre-start Owner cancellations and all in-slot Owner cancellations owe the verified payment less completed refunds, except documented in-slot Player misconduct that cites a rule disclosed at booking. That exception never removes an existing obligation. Unpaid bookings and sandbox deposits create no monetary obligation. Owners transfer and record refunds manually.
- After the [facility booking rules migration](database/migrations/20261213_facility_booking_rules.sql), Owners can publish rules in Facility Information. Players see the rules before reserving, and the reservation retains the version they saw. Older bookings or bookings without a matching disclosed rule receive the normal refund. Players can dispute misconduct cancellations from reservation details after the scheduled slot ends, within the existing dispute window.
- On localhost, `serve.cmd` starts only the web server. Run the lifecycle command manually against the intended local database, or use Windows Task Scheduler to run it every minute. On production, schedule the same command every minute through the host's scheduler. Pages reflect the saved changes on the next request. A new booking can also release an eligible expired hold for its requested slot immediately.
- To inspect overdue records without updating them, run `php cron/expire_holds.php --inspect`. It reports aggregate counts in a read-only transaction and skips payment-provider calls. [Scheduler setup](docs/IMPLEMENTATION_NOTES.md#reservation-lifecycle-scheduler)

### If sign-in requires a database upgrade

In MySQL Workbench, verify the schema used by `config/database.php` and run the [read-only schema check](database/schema_check.sql). A failure for `users.account_status` prevents sign-in because that column enforces account suspension. Follow the [reconciliation runbook](database/RECONCILE_20261204.md) to back up and restore-test the database, apply the catch-up script, and verify the result. Then apply the [Player experience migration](database/migrations/20261205_player_experience.sql) for payment instructions, notification preferences and reminders, and request limits.

**Get Started** offers Player and Owner registration. New Owner applicants submit account details and both verification documents in one form. The application remains pending until an Admin decides it. Existing Players use **Become an Owner** from their dashboard.

Keep private uploads outside the project directory. The Windows launcher defaults to `%LOCALAPPDATA%\PickleReserve\PrivateUploads` when no storage path is configured, and sets PHP upload limits for two 5 MB documents. Production deploys neither the development fixtures nor the PHP built-in server. See the [setup and deployment instructions](docs/IMPLEMENTATION_NOTES.md), [schema reconciliation guide](database/RECONCILE_20261204.md), and [project progress](docs/PROJECT_PROGRESS.md).
