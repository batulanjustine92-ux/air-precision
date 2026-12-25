AIR read-only existing-order observation (owner terminal only)
25 December 2026

Run bash run-existing-order-status.sh in the private checkout. It reads the
already accepted pilot receipt in the owner's private home directory in SQLite
query-only mode, using the saved provider order ID. It does not print the ID,
provider URL, key, target or raw response, and never writes to that receipt.
Enter the matching dummy provider endpoint and key privately. Only status and
balance JSON POST actions are implemented; no add, cancel, refill, refund,
customer wallet or catalog changes. Share only final JSON if desired.

Fields: observed UTC time, normalized provider status, USD charge, currency,
start count (null if not yet available), remaining quantity, quoted-charge
comparison and observed net balance decrease compared with recorded pre-order
balance. Provider status "completed" plus zero remains is a provider-reported
completion, not independent fulfillment or final settlement. A balance delta
is not transaction evidence and does not automatically trigger a refund.
A status observation is retained even if the balance read fails. Unknown
states/errors fail closed; never interpret as absence of an order or retry add.

Validated: 24/24 synthetic checks on PHP 8.2.37 and 8.4.28 (using a disposable
private receipt and injected fixtures, no real HTTP by Dot).
php test-status.php runs offline. Actual host status lookup is the next gate.

Proposed next-stage cron design (not installed or running):
- First verify real response schema against this existing order. Then use a
  read-only pending-order observer with a bounded interval agreed to the
  provider rate limits, no overlap (flock), batch status only within documented
  limits and bounded HTTP timeouts. Save last checked, last valid observation,
  status, charge, start count and remains; mark stale/unknown on failed reads.
  Treat per-order errors individually. Never submit/cancel/refill on a timer.
- Separately, slower catalog + balance snapshot job, storing only normalized
  service ID/type/category/rate/min/max/refill/cancel and exact USD base rate
  for owner review and difference detection. Never silently import unapproved
  services, overwrite displayed customer prices or assume currency conversion.
- Credentials will be owner-managed in restricted local storage outside web
  roots, not command args, repositories, output logs or customer-facing routes.
  Confirm CLI PHP, cron availability and private paths, manually test the
  exact job command, then explicitly approve the schedule. Logs are redacted,
  deduplicated, rotated and alerts errors-only. No cron installation here.
- Partial/cancel final settlement/refunds require separate provider-specific
  rules, verified balance movements and exactly-once customer ledger review.
