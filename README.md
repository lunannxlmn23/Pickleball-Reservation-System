# PickleReserve

PickleReserve is a framework-free PHP and MySQL court booking application for Players, Owners, and Admins.

## Project layout

```text
public/              Web document root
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
config/              Local configuration, outside the web root
  database.php       Database connection settings
```

## Local development

Point the web server at the project's **`public/` directory**. On Windows, run `serve.cmd` from the project folder. This launcher works even when PowerShell script execution is disabled:

```powershell
.\serve.cmd
```

Open [PickleReserve](http://localhost:8000/) or [sign in](http://localhost:8000/login.php). Use the launcher each time you start the local server. It serves `public/`, checks that PHP can load Fileinfo before starting, and configures the upload limits and private storage used by payment receipts, owner applications, and dispute evidence. If port 8000 already has a development server or the site reports that Fileinfo is disabled, stop that server and restart it with `serve.cmd`.

Existing page and form URLs, including `/admin/dashboard.php`, `/owner/application.php`, and `/player/dashboard.php`, use the same paths. Only static asset URLs have moved. For an isolated review, copy both `public/` and `app/` and supply disposable connection settings in `config/database.php`.

For localhost links, use the URL path relative to the document root. Open `/login.php` or `/player/dashboard.php?view=book`. The `public/` prefix is a filesystem location. Dashboard views use query parameters after the PHP filename.

### PayMongo test checkout

Apply the [PayMongo checkout migration](database/migrations/20261209_paymongo_demo.sql) and then the [Payment Intents migration](database/migrations/20261209_paymongo_payment_intents.sql). In the root `.env`, set `PAYMONGO_SECRET_KEY` and `PAYMONGO_PUBLIC_KEY` to your PayMongo test keys. After holding a court, select Card, GCash, or Maya in PickleReserve. For Card, enter the PayMongo test Visa `4343 4343 4343 4345`, a future expiry such as `12/31`, and a three-digit security code such as `111`. GCash, Maya, and cards requiring 3-D Secure open the payment provider's authorization page. PickleReserve verifies the payment with PayMongo before confirming the reservation. Test deposits stay outside financial reports.

For a hosted app, set `PAYMONGO_RETURN_BASE_URL` to its public HTTPS base URL. For payment verification if a player closes the page, register `/paymongo_webhook.php` on the app's public HTTPS address in PayMongo Test Mode for `payment.paid` and set `PAYMONGO_WEBHOOK_SECRET` to the endpoint's signing secret. The hold-expiry job closes abandoned payment requests when it runs.

Apply the [player refund request migration](database/migrations/20261209_player_refund_requests.sql) to enable **Request Refund** on eligible paid bookings. Players who have not checked in can request a refund until 15 minutes after the scheduled start. The request cancels the reservation and notifies the facility. Test refunds appear on the booking without creating a real refund obligation.

### If sign-in requires a database upgrade

In MySQL Workbench, verify the schema used by `config/database.php` and run the [read-only schema check](database/schema_check.sql). A failure for `users.account_status` prevents sign-in because that column enforces account suspension. Follow the [reconciliation runbook](database/RECONCILE_20261204.md) to back up and restore-test the database, apply the catch-up script, and verify the result. Then apply the [Player experience migration](database/migrations/20261205_player_experience.sql) for payment instructions, notification preferences and reminders, and request limits.

**Get Started** offers Player and Owner registration. New Owner applicants submit account details and both verification documents in one form. The application remains pending until an Admin decides it. Existing Players use **Become an Owner** from their dashboard.

Keep private uploads outside the project directory. The Windows launcher defaults to `%LOCALAPPDATA%\PickleReserve\PrivateUploads` when no storage path is configured, and sets PHP upload limits for two 5 MB documents. Production deploys neither the development fixtures nor the PHP built-in server. See the [setup and deployment instructions](IMPLEMENTATION_NOTES.md), [schema reconciliation guide](database/RECONCILE_20261204.md), and [project progress](PROJECT_PROGRESS.md).
