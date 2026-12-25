# Release candidate deployment (not production approval)

This is a new isolated application for legitimate human-led creative and marketing work, not the old synthetic lab, not an import of the legacy SMM script, and not an automated social-engagement provider. PHP 8.2+ with PDO SQLite is required. The current protected beta and public Sites preview remain intact.

## Staging

1. Choose a dedicated staging application document root. Preserve all existing sites and databases. Create a sibling private directory named `air-private` outside public_html.
2. Extract the archive OFF the webroot, then copy **only** contents of `public/` into the new document root. Copy `private/` contents into the private directory. Never upload this archive into a public directory. Remove the archive after extraction.
3. From the server terminal copy `config.example.php` to `config.php`, set mode sandbox, set exact HTTPS origin, set a new absolute database path in the private directory. Keep Basic directory authentication for the entire candidate in staging. All sandbox accounts must use fictional .test emails. Use no real payment details.
4. Run `php install.php /absolute/air-private/config.php` in the private directory to create a new database; it refuses any existing database. Provision the single owner with `php bootstrap-owner.php /absolute/air-private/config.php owner@example.test` and enter a unique fictional password via secure stdin. Do not paste passwords in chat or commit them. The owner can approve fictional credit references and provision/revoke operators.
5. Test login, credit review, request, delivery, acceptance, ticket and profile once end-to-end. Verify HTTPS, directory protection, private source inaccessible, session cookie security, no actual payment, backup and restore. Keep rollback to the previous artifact.
6. Public Sites can host the offline UI simulation; the PHP candidate needs the actual PHP host. Do not deploy the candidate as a Sites Worker or expose its PHP source.

## Production gates

Do NOT change production DNS, deploy to the main site, enable external fulfillment or accept payments yet. Production config fails closed until owner_approved, valid mail sender, mail enabled, HTTPS and approved terms/privacy URLs. Verify actual mail transport and delivery rather than simply enabling a flag. No new signup carries real funds until the real business services, payment and refund policies are approved. Manual reference review is implemented; automated merchant checkout, signed webhooks, refunds/withdrawals, provider OAuth, MFA, Google identity and real marketing service delivery integrations are not configured and need separately approved integrations. Sandbox credits are not real money.

Create a separate fresh production database and owner; do not promote sandbox authentication, balances, or sample records. Configure production secrets and files outside public_html. Set file permissions, HTTPS, server rate limits and security headers; run real browser and host acceptance. Confirm owner authorization before go-live. The application records text-based human fulfillment and revisions; file attachment delivery and external fulfillment are out of scope pending approved storage/operations.

## Backups / recovery

Use `php backup.php backup /private/air.sqlite /private/backups/new-unique-name.sqlite`. Use restricted directories and encrypted/off-server storage chosen by the owner. Rehearse `php backup.php restore-check /private/backups/name.sqlite /private/rehearsal/new.sqlite`. It never overwrites existing files and checks SQLite integrity, schema version and foreign keys. A restore cutover requires stopping writes, verifying the snapshot, and an explicitly approved database configuration change. Never replace or delete other databases. Retain logs without sensitive records and establish retention, incident response and data deletion policy before publication.

## Admin extension / schema v2

A fresh candidate install creates schema version 2. If you have already installed the previous *candidate* (version 1), first make and verify a private backup, then run `php migrate.php /absolute/air-private/config.php`. It refuses unrelated/unsupported schemas, changes only candidate settings and offline-review tables, keeps existing records, is idempotent, and rolls back on failure. Never run it against the protected beta, Suave, or the legacy SQL dump.

New owner-only settings control public catalog visibility, whether new manual creative requests are accepted, and quantity limits. Previously accepted request keys keep their idempotent response even during a pause. Staff can view the fixed fictional offline provider lab in sandbox; only owners can record a scenario review. The lab deliberately contains no API configuration, external URLs/credentials, purchase/fulfillment routes, provider balances or cron integration. Fictional changes never modify live/manual catalog rows, pricing, request states or ledger. Use the manual service form for legitimate human-led work. Aggregate owner reports are calculated from the candidate database and export only grouped counts/totals, not email addresses or payment references.

## Concierge and fictional mirror / schema v3

Fresh installs now use schema 3. Existing isolated v1/v2 candidate copies can upgrade with the existing private migration command after verified backup; it creates separate mirror and customer-review tables without replacing service/account/settings data. No other database is eligible.

Air Concierge is a local guided chat and extractive brief helper. It reads only the already-open user's displayed records, keeps conversation state in the current tab, clears on identity change, and offers navigation or a user-reviewed ticket draft. It is not an external language model and sends no messages automatically. No API credentials or remote AI endpoint are included.

The fictional catalog simulator can preview fixed sample differences and apply them only to a separate sandbox mirror history. It rejects stale previews, handles replay without duplicate revisions, and does not write to actual service records, orders, payment references or balances. In production the simulator is disabled. There is no external API connector, provider payment, scheduled external call or automated fulfillment integration.

Customer review submission requires an owned, completed request; public display requires explicit consent and owner moderation. Reviews are anonymous publicly, with no invented ratings or testimonials. A customer can withdraw consent and a withdrawn review cannot be published again.

## Schema v4 — measured service intelligence and genuine image rendering

The v4 private migration supports backed-up isolated candidate v1/v2/v3 copies and is idempotent. Fresh install uses v4. Support responses are owner-authored, published only when enabled, and used by the local Concierge without an external model.

Service intelligence ranks only enabled creative services with at least three completed requests from three distinct customers in the last 30 days, using the median elapsed time from submission to first delivery. Insufficient history does not produce rankings. Concierge refreshes local metrics on entry if stale and every two minutes while open/visible; no external provider request is triggered by chat. Sandbox metrics are fictional test history only. Approved FAQ answers never trigger actions automatically.

### Optional specific provider: Creatomate original image creation

This is a dedicated integration to the genuine template-based artwork renderer, not a generic SMM or engagement provider. See official [render creation](https://creatomate.com/docs/api/reference/create-a-render), [status](https://creatomate.com/docs/api/reference/get-the-status-of-a-render), [template metadata](https://creatomate.com/docs/api/reference/get-all-templates-in-a-project) and [file lifecycle](https://creatomate.com/docs/api/reference/what-is-a-render).

Default is disabled. Before enabling, confirm your approved, licensed **image-only** template, a genuine manually created Design service (one image/item), a private Creatomate project API key, provider charges/credits, privacy and file retention. Configure creatomate.enabled, template_id, text_element, service_id, daily_limit in the private config and AIR_CREATOMATE_API_KEY securely on the host; never paste the key into chat or Git. Only the fixed provider HTTPS URLs are supported, with no redirect following or arbitrary provider configuration. The actual approved production profile and cURL/TLS support are required. Sandbox stays disabled.

The owner checks the configured approved template metadata, then may consciously approve one image render for an eligible in-progress request, using licensed non-confidential copy. This may consume actual provider credits when eventually enabled. A local unique job is recorded before dispatch; ambiguous transport outcomes stop at uncertain and must be reconciled manually rather than blindly retried. Owner refreshes known provider status after a delay; review a succeeded output and explicitly release it to the owned customer request. The link remains private to the request but provider files have limited retention; set a durable approved storage strategy before relying on them. No automatic provider purchase occurs from customer submission or chat.

All provider QA uses injected fictional responses; no real network call, actual charge or creative render was made. Production identity, mail, eligibility, service pricing, payment method and actual host acceptance remain separate gates. If you select a different genuine provider, its official API contract is needed rather than reusing this specific connector.

## v6 workspace separation and UI update (existing schema v4)

Use `index.html` for the customer workspace and `admin.html` for the dedicated owner/operator sign-in and administration view. Both pages share the same protected PHP API, authentication cookie and private database. All authorization remains server-side; a customer navigating to the admin entry is denied staff data and actions. Mobile and desktop management navigation is separate from customer navigation.

For an already installed v4/v5 sandbox, back up the database with the existing private `backup.php` command and back up each file being replaced outside public_html. Replace only `public/index.html`, `public/admin.html`, `public/air.css`, `public/air.js`, `public/concierge.js`, `private/App.php` and `private/schema.sql`. Keep existing `.htaccess`, authorization, private config, database, provider credentials and `api.php` untouched. Install static assets before entry HTML. Both entry pages carry content-hash query versions for CSS and JavaScript; this is required to avoid old asset caches during an update.

No forced schema migration, new database or new owner is required. A new optional `support_contacts` table is initialized for fresh installs and created transactionally on the first authenticated owner save on existing schema v4. If missing, links remain disabled. The owner can configure approved public HTTPS Telegram, Facebook and Messenger contact links in Administration → Workspace settings; the application never contacts these services, sends a message or requests account credentials. Link validation restricts the known platform hosts and account paths. Leave unset until the owner has real public business contacts.

Header appearance switching is a device-specific preference; the Account page continues to save the persistent account appearance default. Notifications show current authorized records and announcements, not an unread count or push service. The panel can refresh from the same-origin dashboard endpoint while open, and cancels stale refreshes when closed or identity changes. The customer-facing UI calls genuine creative submissions orders; the database/API route identifiers remain unchanged. Individual orders require a review and explicit confirmation; actual server pricing/balance/idempotency checks remain in force. No external purchase or live vendor integration is triggered.

Do not activate production or reconfigure payment/provider credentials as part of this UI update. Existing secure staging and future real provider acceptance are independent.

## v7 private-navigation and brand refinement (UI-only)

Customer screens no longer contain a visible admin shortcut, including when the owner is browsing as a customer. Administration is entered at the separate `admin.html` URL. Authorized legacy staff bookmarks on the customer entry redirect to the admin entry; ordinary customers still receive the existing server-side authorization denial. Owner/operator permissions remain unchanged, and the admin-only Customer workspace exit is retained. The administration document has a noindex/nofollow/noarchive directive; this is not an access-control mechanism. Keep the existing protected staging authorization and server-side role checks.

Customer pages retain warm porcelain styling. Admin receives a cooler operational palette and denser KPI treatment, with the same identity mark. The approved brand glyph sits beside the mobile menu. The marquee has a plain text label. Favicon SVG and PNG fallback/touch icon are included, using the approved Air mark. Entry HTML references content-hash-versioned assets.

Upgrade existing v6 staging by replacing only `public/index.html`, `public/admin.html`, `public/air.css`, `public/air.js`, `public/favicon.svg`, and `public/favicon.png`. Back up replaced files privately; no SQLite, configuration, PHP API, private layer, or provider modification is required. Keep both files and directory protection intact.

## v8 consolidated private administration (schema v5)

This is a protected sandbox release, not production activation. It builds on the v7 privacy and branding behavior, including separate `admin.html`, staff-role server authorization, and no customer-visible admin shortcut. New modules:

- Accounts directory: owner-only paginated filters, scoped record details, display-name correction, private notes, customer/operator access and session revocation. Existing owner is protected. Current email/password authentication remains; MFA is not configured.
- Operations desk: owner/operator filtered orders, support and tasks; enabled verified staff assignment, internal notes, safe atomic bulk start/close and optimistic concurrency controls. No bulk cancellation/refund or external fulfillment.
- Catalog organization/rates: rename/order the three existing stable category groups, service ordering, confirmed atomic batch rate changes, rate history, private customer rates. No historical order price changes. Customer-specific changes invalidate unsubmitted quotes.
- Finance: owner-only scoped ledger, reconciliation, audit views, safe CSV, fixed payment-reference display labels and append-only, capped, explicitly fictional demo adjustments. Payment labels do not activate actual gateways or change the existing payment gate.
- Business profile and brand: public identity fields, small canonicalized PNG logo/favicon, audience-scoped drafts, preview, start/expiry, explicit publish and archive. No emails or messages are sent. Existing notes are preserved as members-only notices.
- Promotions/referrals: fictional coupon credits and referred-account attribution, unique claims, usage caps, UTC expiration, owner-reviewed sample rewards after completed creative work, no live transfers or payouts. Server refuses these credits outside sandbox.

The additive schema 5 migration preserves existing account, service, order, ledger, ticket and announcement data. It supports schema 1–4 only after backup and rejects unrelated databases. Repeat migration at schema 5 exits without mutation. Existing private config, owner credentials, database and directory protection must remain unchanged.

For the established **air-staging.suavetaps.xyz** installation, fetch the exact verified release-candidate commit with the existing read-only GitHub deploy key, then extract and execute that commit's `release/upgrade-staging.sh` with the 40-character SHA. The script refuses any non-sandbox or wrong-origin config, checks PHP 8.2+ and PDO SQLite, stages/lints exact code, saves an independent private SQLite backup and replaced files, migrates the existing database, integrity-checks it, installs private files (App.php last), then public assets (entry HTML last). It never overwrites config.php, api.php, existing credentials, .htaccess, or production files. Keep the reported private backup directory. If it stops, do not rerun a destructive reinstall: inspect the error and backup first.

Do not switch to production or change merchant/provider credentials while reviewing v8. Real payment adapters, payout processing, provider-specific legitimate fulfillment, MFA, and independent authenticated hosting acceptance remain separate production gates. No artificial-engagement connector was imported from the legacy reference.

## Air v9 (schema 6 / protected staging only)

One combined update replaces v8 or earlier protected Air staging. Ari, the header mascot, and the Porcelain/Harbor design keep the approved Air logo, mobile dock and real order review. High-volume customer and admin record pages use authorized server-side 20/50/100 row windows, literal search, status/date filters and bounded archives. The private management console retains its separate direct entry.

The new Integrations page is owner-only. It reports the existing approved genuine image connector's readiness and includes a fictional sandbox-only creative-work exercise with fixed catalog revisions, separate sample jobs/events, idempotence, sample-credit journal/refunds and reconciliation. It has no live provider endpoint, credential entry, remote order dispatch, or actual wallet/customer-order writes. The earlier offline lab stays available. The supported original-image connector is configured privately as documented earlier and remains disabled by default; the readiness view does not contact it.

Schema version 6 adds only the sandbox exercise tables; the migration runs this optional SQL only in sandbox mode. The core schema is preserved, and no existing balances, orders, customers or provider settings are replaced. Fresh sandbox install applies migration-6.sql before seeding ordinary fictional services. Production never executes the new exercise actions.

Use the pinned release upgrade script on air-staging.suavetaps.xyz with the established read-only deployment key. It refuses any other origin or non-sandbox mode, validates PHP/SQLite, stages/lints source, privately backs up database and replaced files, runs additive migration and integrity checks, and updates public/private assets. It never overwrites config.php, API handler, .htaccess, credentials or production files. Do not reinstall or recreate owner. The script reports its backup folder. Existing v8 or v7 data is retained.

V12: use the reviewed pinned staging-only upgrade script. Migration 7 is additive, preserves existing records, and adds explicit platform categories/service assignments. Existing .htaccess authentication is retained and only the marked Air clean-route block is updated. The private Groq CLI helper is installed outside the web root; sidecar secrets are never packaged. Activate only after confirming staging routes and via the instructions in private/README.md. Do not use a real provider key or funds during QA.

## V13 offline review (schema 8; protected staging only)

The provider card is owner-only and reads local job status. The adapter is
hard-disabled for all real requests in this review release, regardless of
configuration or environment variables. An injected closure is accepted only
for sandbox fixtures, with a fixed fake credential. No real provider API key,
dispatch, refill, cancellation, or payment is enabled. A later separately
reviewed release is required to introduce a live transport.

Use the pinned staging-only upgrade script; it lints source, verifies the
private SQLite snapshot, migrates if required and preserves the current private
configuration and protected routes. Fresh installation applies migration-8.sql
and sets schema 8 in one transaction; the original schema.sql remains the v7
baseline for migration tests. A v8 database is not changed by the v8 migration.
Keep private rollback snapshots intact. For a code-only rollback on a schema-8
staging database, restore the reviewed prior code only during a maintenance
window; do not copy an older database over newly created data. Any DB rollback
requires a verified snapshot, preservation/reconciliation of intervening
records, and the owner's explicit approval.

Review evidence (isolated native PHP 8.4, SQLite, real CGI API boundary and
local HTTPS browser harness; no external provider contact):
- 20 offline adapter assertions.
- 42 installer, migration, backup/restore, actual CGI authentication and CSRF assertions.
- 13 browser assertions on owner Integrations at 390 and 1366px, including hostile fixture labels, no document overflow, no external requests and no script errors.
- Existing integration suite 102/102 and offline provider exercise 34/34.
- Release ZIP build and manifest verification; all PHP files linted, JS and shell syntax checked.
- Live host PHP 8.2/authenticated browser acceptance for this new commit remains separate.

Reproduce with PHP 8.2+ PDO SQLite and PHP CGI:
```sh
php release/tests/smm-adapter.php
AIR_PHP_CLI=php AIR_PHP_CGI=php-cgi python3 release/tests/smm-http-test.py
python3 release/build.py
```
For browser regression use Playwright and Chromium with
`release/tests/smm-ui-test.mjs` in a local test environment, never the live DB.

## V13.1 read-only diagnostic review (not deployed or enabled)

Reference contract: [SMM World API documentation](https://smmworld.org/api).
The documented balance and service-list requests are JSON POST to the exact
HTTPS endpoint. Form encoding, alternate hosts, redirect following, arbitrary
action names, order dispatch, refills and cancellations are not supported by
this diagnostic. Documented API errors may arrive in an HTTP 200 body, so
the error field is rejected independently of HTTP status. Numeric strings
are validated without calculating or recording monetary charges.

This is a separate owner terminal diagnostic, not a web API or catalog import.
The V13 browser provider adapter remains hard-disabled. The diagnostic has
only two possible read-only upstream actions, behind protected staging and
an explicit configuration opt-in. It never accesses or writes SQLite, order
records, wallets, or provider mappings. No provider calls occur while loading
the UI, running migrations, inspecting readiness or using the test suite.
The catalog diagnostic prints only the validated item count; it does not display
or publish unrelated provider services. No real credential is included.

Default settings in config.example.php are disabled. Keep any actual credential
only in the existing private 0600 config.php on the approved host; do not
commit or transmit it through chat. Read-only opt-in and any actual outbound
diagnostic require separate owner review. After an approved installation,
the CLI status operation is local only:
`php smm-readonly-check.php status`. It reports readiness, not a successful
connection. The other operations are deliberately not part of automatic
deployment or the offline acceptance tests.

Review test: `php release/tests/smm-readonly-security.php` (37 assertions,
including exact JSON request payload with a fake key, endpoint rejection,
malformed/oversized responses, HTTP errors/timeouts via fixtures, disabled
and wrong-origin denial, no callable write actions, protected output, and
no credential leakage). Existing hard-disabled adapter tests passed 20/20;
the CLI status/disabled/insecure-file checks and release manifest passed.
Isolated native PHP 8.4 fixture tests run without cURL; an additional
test loaded the cURL extension and validated the transport options without
executing a request. Real upstream behavior and hosting cURL availability
remain unverified.

The owner may explicitly opt into a single terminal diagnostic with
`probe --stdin-key` after reviewing the commit. Supply the credential only
via silent terminal input piped to stdin; never place it in argv, logs, chat,
or a persistent file. The flag enables only that process, and the probe
returns the provider balance/currency and validated catalog count. No database
or config changes occur. The default status/balance/catalog behavior remains
unchanged unless the one-shot flag is supplied. A nonsecret temporary 0600
configuration containing only the verified staging mode/origin can be used
to test before installing anything. No live provider request, staging change,
database migration or payment was made during local QA.

The follow-up regression reran 262 assertions (37 read-only, 20 offline
adapter, 42 real CGI/CLI, 102 integration, 34 offline exercise, 27 browser)
and tested one-shot stdin gates without a cURL transport: missing key and
missing flag rejected, default disabled, private config hash unchanged and
no database created. Packaging, syntax and cURL option setup checks passed.

