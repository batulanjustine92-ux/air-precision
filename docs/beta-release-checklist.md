# Air protected staging beta — release checklist

## Scope and status

- Approved public Air Precision stays a static offline simulation. The protected `/air-lab/` is a separate PHP 8.2 / SQLite test workspace for legitimate human creative feedback only.
- GitHub private development branch and read-only DirectAdmin deployment are established. The web-only deploy branch excludes original legacy PHP, raw SQL dumps, logs, credentials, test source, source control internals and test data.
- **Previously verified on the actual host:** 13 account and ticket persistence checks; 16 creative request and fictional ledger checks; 11 demo identity checks; 12 scoped operator checks (52 total). The owner also confirmed account preferences, ticket history, request IDs, sample wallet receipts and named login preferences persisted across browser reload or re-login.
- **Included in this consolidated beta:** operator-managed sample creative pricing/availability; safe announcements; atomic batch requests limited to 1–3 distinct human creative services, each 1–10 items; server-revalidated prices and replay-safe request keys; quote-linked support tickets with ownership checks; internal recent activity/read markers/preferences; request status/search filters; sample budget warnings; saved theme application; canonical links and operator console; existing sample credits, sign-in, support and reporting. No automated social engagement or external work is fulfilled.
- All 35 local regression checks pass, plus syntax validation. These include SQL constraint tests, route tests and deterministic mocked-API UI handlers. The full browser automation runner could not be installed in the current environment, and the protected host cannot be independently controlled by the cloud browser. The latest changes require one protected PHP runtime check and a final browser pass before broader claims.
- A single protected `/air-lab/verify-release.php` diagnostic checks 33 cross-feature conditions using disposable databases, so it can be run without entering data or testing individual buttons. It must be removed from the deployment branch after verification.

## Reproducible staging

1. Run `python3 scripts/verify_local.py`. Add `--browser` only in a computer with Playwright/Chromium installed.
2. Run `python3 scripts/build_staging_bundle.py --verify` for the protected staging test package, or omit --verify for a diagnostic-free staging package. The script allowlists web files, validates ZIP integrity and writes a SHA-256 manifest outside the webroot.
3. Deploy the corresponding web-only commit using DirectAdmin Fetch/Deploy into the Air subdomain only; keep Directory Protection for air-lab. Never deploy the development branch or legacy archive directly.
4. Run the single protected release diagnostic. Check original named/guest sample records still present and UI navigation under the existing login. Confirm unauthorized access fails closed. Do not enter real records, credit card information or real passwords.
5. Remove the diagnostic after passing. Keep previous deployment commit for rollback. This bundle is **staging-only**: the guard intentionally matches the Air staging hostname and Basic authentication.

## Before a real production release

- Choose legitimate customer-facing service offerings and actual delivery processes; verify licensing and source ownership before reuse. Never import administrative seed data or unknown legacy provider/payment code.
- Design production customer authentication, email verification/recovery and optional MFA; production staff role provisioning and access revocation must be independent of staging's outer operator password.
- Establish production database and backup/restore process (old five occupied database slots must not be modified), schema migrations, logging/redaction, rate limits, privacy/retention controls, security/accessibility and browser tests, and rollback.
- Any real checkout/payment integration requires separately authorized merchant accounts and secure configuration, sandbox webhook/signature/reconciliation verification, no real payment or live API credentials in Git, and explicit go-live approval. The sample ledger is fictional and is not merchant payment accounting.
- Public support policies, authentic testimonials, legal terms, domain/hosting and production release must be reviewed before going live. Do not represent synthesized demo records as genuine customer activity.
- Only after the agreed production gates pass, publish/migrate once to the approved destination. No production changes to Suave or its databases are authorized by this staging work.
