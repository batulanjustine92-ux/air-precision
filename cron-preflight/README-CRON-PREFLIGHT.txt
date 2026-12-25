AIR read-only observer: manual preflight, NOT scheduled
=====================================================
Scope: owner-only dummy provider account. This is a separate private evidence
store. It never creates a new order, issues a refund, cancels/refills, updates
customer balances, imports/reprices services, or touches production/staging.
The existing receipt (accepted pilot) remains untouched.

What the two jobs do:
 status: reads exactly the existing saved order, and balance; stores last valid
 status, charge, start count, remains, observation time and matching-quote
 evidence. Stops querying once provider-reported completion + zero remaining +
 balance observed are saved. Neither provider completion nor balance movement
 independently proves fulfillment or final settlement.
 catalog: reads services + USD balance. Private normalized snapshot retains
 service ID, name, category, type, exact reported USD rate, min/max, and refill/
 cancel capability when present; nonstandard rate basis marked unverified.
 New/removed/changed IDs and changed fields are recorded when catalog changes.
 No pricing changes or customer-facing import. Empty/ambiguous responses,
 duplicate IDs, unsupported currency, malformed flags, or missing required
 fields fail the whole snapshot rather than silently discarding entries.
 A failed read marks last observation stale/unknown; it keeps last valid
 evidence. Valid status with failed balance is separate partial evidence.
 The private snapshot is not a public dashboard. Logs and shareable terminal
 summaries exclude raw provider data, secrets, endpoint and order ID.

Manual host checks (private home only; outside all public_html/domain roots):
  sha256sum -c PREFLIGHT-SHA256SUMS
  php test-preflight.php
  php test-status.php
  php -v
  command -v php
  command -v crontab || true

Owner next step, only if you agree to keep a local read-only observer credential:
  bash setup-private.sh
This asks for the phrase STORE READ ONLY and concealed endpoint/key. It checks
the accepted pilot receipt and validates endpoint/key shapes without HTTP,
then writes config.json inside ~/.air-readonly-observer-v1 (dir 0700, file
0600). The credential is stored in plaintext on your own host for later
unattended reads; protect hosting login and backups. Prefer a provider-issued
read-only key if available for the same account. Never export/upload the
config, snapshots, receipt, or provider response. Setup will refuse to
overwrite existing configuration. For credential rotation, stop any future
scheduled jobs first; privately archive/remove only observer config.json,
not the existing pilot receipt, then rerun setup.

Manual LIVE read-only preflight:
  bash run-manual.sh status
  bash run-manual.sh catalog
  bash run-manual.sh catalog
Second catalog run should show a baseline and either no changes or legitimate
metadata changes. Send only the terminal JSON summaries if desired; they do
not contain service IDs, names, provider URL, key, destination or order ID.
The provider requires HTTPS, PHP 8.2+ CLI 64-bit, cURL and PDO SQLite.
The observer enforces a private directory and an exclusive nonblocking lock,
exact USD decimal format, bounded HTTP reads, public IPv4 + TLS, no redirects.
A completed pilot needs no further status calls once recorded locally.
If the provider catalog contract differs, stop and review the failed
observation. Do not assume removals or bypass validation.

Suggested future schedule (NOT installed; no crontab modification):
  status job for a pending authorized order: every 10 minutes, using the
  exact manually verified command; terminal pilot completion disables reads.
  catalog and balance: every 60 minutes at an offset from status checks.
Actual interval is subject to provider rate limits and hosting policy.
Use an absolute verified PHP CLI path and private package path. Do not put
secrets in cron arguments, environmental variables, or logs. Verify live
manual preflight and explicitly approve schedule first. No automated
submission, retries, cancellation, refill, refund or customer financial
transition is provided. General customer order monitoring and private
database integration still require a separate tested rollout.

Offline test suite: synthetic data only. No provider HTTP, no new order,
no production or staging writes. No schedule installed.
