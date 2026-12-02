# Phase 3 disposable development seed

Apply the repository migrations in date and filename order to an empty verified
disposable schema. Confirm the dedicated listener and data directory before
running the seed. Use the test administrator password through the local
`PICKLERESERVE_SEED_DB_PASSWORD` environment variable.

```powershell
$env:PICKLERESERVE_ENV = 'test'
php tests/seed_admin_demo.php --confirm-disposable "$env:LOCALAPPDATA\PickleReserve-TestEnvironment\MySQL-Data" pickle_admin_test 19363
```

The script prints the four synthetic login credentials. Re-running it verifies
the existing accounts and preserves fixture state, including expired holds and
any decisions made during testing. Use a new disposable schema for fresh data.
The approved Owner is seeded directly. No real application documents or receipt
files are created. The Pending reservation is a sample payment record only.

The Phase 3 integration suite uses the synthetic seed in the temporary
`pickle_cancel_validation` schema. After independently checking its listener
and process options, run `php tests/admin_operations_mysql.php <verified-data-dir>`.
The test rolls back its synthetic writes.
