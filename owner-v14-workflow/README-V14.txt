AIR V14 | Owner workflow (protected staging)
==========================================
One coordinated patch for Admin > Integrations; current panel look preserved.
- Search stored provider records by name, category, type or ID. Paginate
  20 at a time; use one-tap queue counts, unverified basis, latest changes,
  and reset. Latest removals are a count, not imported items.
- Mark metadata reviewed or hold it. Decisions are private triage only.
  They are NOT approval of a service's legitimacy, sale, or order.
  A change to the record's observed metadata invalidates the prior review.
  Stale snapshots remain readable but decisions are paused.
- Metadata decisions saved only under ~/.air-owner-catalog-review-v1,
  with private mode 0700 and 0600 files; no customer data or provider keys.
  Existing observer directory ~/.air-readonly-observer-v1 is read-only to
  this feature. Review writes do not modify the observer, provider or DB.
- Read-only observer freshness, balance, pilot and catalog counts stay
  visible. Metric label/value spacing improved; compact mobile cards.
- Quick links to operations, catalog, finance and audit. Filters refresh
  only the review panel instead of rerendering the whole admin screen.
- Fictional pricing calculator for sample cost, manually chosen test exchange
  rate, fees, sample price, break-even/profit/margin. Exact decimal arithmetic
  and conservative cost rounding; it does not prefill real rates, query FX,
  publish or save actual prices.
- Existing fictional ordering, wallet, support, refund and reconciliation
  rehearsal unchanged. No real customer integration, service mapping,
  import, order dispatch, provider operations or real payments implemented.

Install only on exact previously verified owner-review staging version.
  bash install-v14-admin.sh
Installer validates pinned source checksums, protected staging schema 8,
old code hashes, and a read-only real snapshot page without printing service
names, IDs, credentials or provider URL. Backups only the four source files
it replaces. Adds new private review-queue class and admin-only CSS. Does
not update database/configuration/.htaccess/production/cron. If the baseline
or snapshot preflight differs, installation stops before changing files.
Keep the current minute-17 cron's private air-cron.* checkout intact.
Open the authenticated staging Admin > Integrations and inspect the queue.
For a reversible host UI check, choose one already-authorized metadata row
and mark it Hold (not an order or service approval); confirm it is visible
through the Hold filter. Do not publish any third-party service.

Offline verification (no actual provider HTTP): 33/33 new queue and access
checks on PHP 8.2 and 8.4; 28/28 observer checks on both runtimes; 17/17 new
UI/calculator checks; 8/8 observer UI checks; 64/64 CGI/CLI boundary and
isolation checks on PHP 8.4; 102/102 existing integration, 34/34 fictional
provider exercise and 20/20 adapter regression checks on PHP 8.2
(306 total suite checks, with repeated runtime checks not double-counted).
Installer fixture verified exact baseline rejection, injected partial
installation rollback, successful installation, source backup and
idempotent reinstallation. No database, private config, .htaccess, catalog
snapshot, provider credentials or cron checkout changed. Real authenticated
staging browser and real snapshot review records still require verification.
