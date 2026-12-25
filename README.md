# AIR V13.2 — TEST ONLY, DO NOT DEPLOY
This branch is for a disposable host rehearsal only. It has no release directory, public web root, deployment pipeline, private configuration, real credentials, database, or provider access. Do not merge it or deploy it into any website.

The encoded fixture archive contains locally injected synthetic PHP/SQLite tests, isolated copies of source and schema, and the offline test runner. See MANIFEST.txt for the exact files. The only change from the verified package's executable fixture is omission of the unused example configuration. No live order API call will be made. PHP 8.2.37 and PHP 8.4 local testing passed 234 distinct checks.

Clone this branch in your account HOME (not a domain directory or public_html), then run bash run-host-rehearsal.sh. The runner verifies the package SHA256, requires PHP 8.2 CLI with PDO SQLite, ctype, proc_open and exec, and creates a new private directory. It saves its output there. No FDR deploy/restart step is applicable. If PHP CLI is different, select the PHP 8.2 CLI via PHP_BIN.

The result is a host compatibility gate only, not evidence of live provider ordering or a commercial release.
