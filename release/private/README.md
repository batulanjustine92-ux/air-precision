# Air release candidate configuration

The web bundle is deliberately disabled until a private config is installed. Create a separate directory **outside** the subdomain public_html, with restrictive permissions, and copy `config.example.php` to `config.php`. Set `AIR_CONFIG` to its absolute path (or put `air-private/config.php` alongside public_html). No production data, secrets, or real accounts belong in this repository. The SQLite database must use a new path in the private directory. Do not reuse staging beta or any existing database.

The sandbox is protected by server HTTP Basic authentication and uses only fictional accounts, credits and deposits. Production mode requires explicit approval, HTTPS, verified email delivery, real policies and configured merchant instructions; it does not implement an automated payment gateway. Initial owner is provisioned only via the local CLI command, not a web endpoint. Verify PHP 8.2 PDO SQLite, host mail delivery, TLS, file permissions, backups and restoration before accepting real users.

### V9 offline exercise (schema 6)

AirProviderExercise.php is a fixture-only sandbox owner workflow. migration-6.sql creates fixed illustrative creative catalog revisions, sample jobs, state events and an independent sample-credit journal. The migration/installer executes it only on explicit sandbox mode. exercise_* dispatch always requires authenticated owner and sandbox. No remote URL, API keys, transport, provider account, actual ledger/customer-order mutation or live purchases are present in the new exercise. Do not deploy this feature as a live remote adapter.

### Optional Ari (Groq) private activation

Install `AriGroq.php` and `ari-groq-config.php` alongside the **existing private** App.php/config.php. Never put either helper or the secret sidecar under public_html. The helper does not edit your existing config.php, account data, database, or other provider settings. Existing deployments can keep using their original inline/environment Groq configuration until the private sidecar is installed.

On the hosting terminal (Bash), change into the directory containing the installed private config and run these commands. The credential must be entered only into the silent terminal prompt, not in chat or a command argument:

```bash
unset _AIR_SETUP_KEY
read -r -s -p 'Groq API key: ' _AIR_SETUP_KEY
printf '\n'
printf '%s\n' "$_AIR_SETUP_KEY" | php ari-groq-config.php enable "$PWD/config.php"
unset _AIR_SETUP_KEY
```

The command validates the key shape locally and atomically creates `ari-groq.secret.json` in this same directory with mode **0600**. The existing config is not rewritten. A missing or group/other-writable private directory, non-regular/symlink sidecar, malformed key, or wrong host/mode is rejected. A valid sidecar overrides legacy inline/environment settings. An invalid/insecure or explicitly disabled sidecar fails closed rather than falling back to any old key.

For the protected sandbox, the configuration origin must be exactly `https://air-staging.suavetaps.xyz`. The existing sandbox Basic authentication and HTTPS requirements remain unchanged; the CLI enable command provides the explicit sandbox opt-in. For production, the existing owner approval requirement remains. The connector always uses Groq's fixed HTTPS endpoint and model; no URL or model input is accepted by the helper. The helper never makes a provider request or prints a credential.

Review readiness or disable use without changing other settings:

```bash
php ari-groq-config.php status "$PWD/config.php"
php ari-groq-config.php disable "$PWD/config.php"
```

Disable writes a private disabled sidecar with **no key** so that even an older inline or environment key cannot activate Ari. If a legacy Groq key previously existed elsewhere, remove/revoke it separately; the helper deliberately preserves the main configuration. Enabling again replaces the sidecar with the newly supplied key. Rotation uses the same enable command.

Readiness confirms configuration, host gate and the PHP CLI cURL extension only; it is not a connection test. The owner Integrations page shows web/PHP readiness. The selected Ari AI topics remain opt-in, and free text/account records are never sent. CLI output is metadata only. No real inference is tested by setup, status, or disable. Do not distribute the sidecar or include it in source/public bundles; keep it outside webroot and protect any private backups.

Schema 7 adds owner-managed platform categories and service assignments. Original service IDs, base classifications, historical orders, and rates remain intact. Platform tags describe legitimate creative work and do not activate external purchasing. Use Catalog & pricing → Categories, then Manage catalog to assign a service.
