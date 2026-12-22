# Repeat the local QA without the hosting account

Tests use disposable local records only. The release package does not contain test credentials, databases, fixtures, screenshots or development dependencies.

1. Install the QA dependencies to an external directory, e.g. `/tmp/air-qa-runtime`: `npm install --ignore-scripts --no-audit --no-fund @php-wasm/cli@3.1.72 @sparticuz/chromium@158.0.1 playwright@1.62.1`. These are development-only; do not include them in deployment.
2. `PHP=8.2 /tmp/air-qa-runtime/node_modules/.bin/php-wasm-cli release/tests/integration.php`. This executes PHP 8.2 and PDO SQLite with isolated test data. Run PHP lint against each `release/private/*.php` and `release/public/*.php`.
3. `AIR_QA_DEPS=/tmp/air-qa-runtime AIR_QA_OUTPUT=/tmp/air-screens node release/tests/browser.mjs`. The test harness starts an ephemeral loopback HTTPS server, uses a synthetic Basic Auth realm, executes actual api.php in a PHP 8.2 WASM runtime with SQLite, and uses a headless Chromium browser. It generates page screenshots and machine-readable checks. The self-signed local certificate is trusted only by this test browser; no TLS policy is changed for deployment. Browser web security remains enabled.
4. Run `python3 release/build.py` to generate the strict release package with SHA-256 manifest. Extract outside the webroot; see DEPLOY.md.
5. Execute the final acceptance on the actual staging host using an isolated new database, approved service catalog and test-only payment references. Actual mail, gateway integrations and production host configuration remain independent validation gates.

Schema 2: run `AIR_QA_DEPS=/tmp/air-qa-runtime node release/tests/guards.mjs` for server-entry gates. Rehearse the version 1 to 2 migration only on a disposable backed-up copy of the prior candidate; check service records are unchanged, settings defaults exist, repeated migrations no-op, and version 2 backup/restore integrity.

Schema 3: the existing private migration supports an isolated backed-up v1 or v2 candidate copy. The v3 rehearsal used a v2 copy, preserved manual service records and workspace settings, verified the new mirror/review tables were empty, repeated migration as a no-op and restored a v3 backup with integrity checks. The browser suite exercises Concierge without network requests, the fixture mirror preview/apply, genuine review consent/publication/withdrawal and all existing customer/admin routes.
