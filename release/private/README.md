# Air release candidate configuration

The web bundle is deliberately disabled until a private config is installed. Create a separate directory **outside** the subdomain public_html, with restrictive permissions, and copy `config.example.php` to `config.php`. Set `AIR_CONFIG` to its absolute path (or put `air-private/config.php` alongside public_html). No production data, secrets, or real accounts belong in this repository. The SQLite database must use a new path in the private directory. Do not reuse staging beta or any existing database.

The sandbox is protected by server HTTP Basic authentication and uses only fictional accounts, credits and deposits. Production mode requires explicit approval, HTTPS, verified email delivery, real policies and configured merchant instructions; it does not implement an automated payment gateway. Initial owner is provisioned only via the local CLI command, not a web endpoint. Verify PHP 8.2 PDO SQLite, host mail delivery, TLS, file permissions, backups and restoration before accepting real users.

### V9 offline exercise (schema 6)

AirProviderExercise.php is a fixture-only sandbox owner workflow. migration-6.sql creates fixed illustrative creative catalog revisions, sample jobs, state events and an independent sample-credit journal. The migration/installer executes it only on explicit sandbox mode. exercise_* dispatch always requires authenticated owner and sandbox. No remote URL, API keys, transport, provider account, actual ledger/customer-order mutation or live purchases are present in the new exercise. Do not deploy this feature as a live remote adapter.
