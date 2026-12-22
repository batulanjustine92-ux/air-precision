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
