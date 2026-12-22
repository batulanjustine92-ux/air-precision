# Private Air staging workspace

The public Air Precision HTML remains unchanged, including its offline demo. The lab entry point loads that same reviewed interface and adds clearly marked server-backed sample account preferences and ticket controls to the existing Account and Tickets pages. The private lab is **only for synthetic records**. It does not implement real user login, real ticket messaging, payment operations, provider delivery, or production API keys.

Build with `python3 scripts/build_lab.py`. Deployment copies only the four resulting air-lab web files into the existing web-only staging-deploy branch, preserving the approved root preview.

Before testing, protect **only** the air-lab subdirectory using DirectAdmin Password Protected Directories; keep your personal credentials in your browser, never in GitHub or chat. The PHP guards require HTTPS, the exact Air staging hostname, and server-verified Basic authentication (AUTH_TYPE and REMOTE_USER). If the server does not expose these, the lab fails closed; do not weaken this check. Never configure Basic credentials in source control. The API uses dedicated secure session cookies, same-origin JSON, CSRF validation, fixed demo values, bounded request frequency and private per-session databases outside the web root. Inactive synthetic databases are eligible for cleanup after 24 hours.

Host test after directory protection: open /air-lab/, navigate to Account, save different sample preferences and reload the page. In Tickets, create one sample ticket, add its fixture response, close it, and reload. The stored ticket status/timeline should return from the backend. The public preview stays offline. Repeat in a new private browsing session; it must not receive the other session's database. Test the unauthenticated URL and API before entering any data; they should fail closed. No production integration until a separate authentication and security review.

## Slice 2: sample creative requests and reporting

The lab now migrates its existing session database additively with the creative_requests table; existing preferences and sample tickets are not deleted. The catalog is limited to human creative, caption and thumbnail feedback. A server-calculated PHP estimate is saved with each request; no actual funds or external work are transferred. The account and identical request key are checked before insertion. Only the owning account can mark the sample request internally reviewed or cancel it. Reporting aggregates actual stored sample request statuses and excludes cancelled estimates from the active total. These amounts are estimates, never revenue.

Test the schema with `python3 tests/creative_requests_schema_test.py`. Actual end-to-end PHP UI verification is pending until deployed: choose New order, save two or three creative items, verify the integer-cent total and history in Orders, mark internally reviewed or cancel, refresh, and check Analytics figures. This is not a payment, provider, fulfillment, customer authentication or production migration.

## Clarified single server-backed flow

Within the protected lab only, the old offline New Order, Services, Orders, Analytics, Tickets and Bulk panels are hidden rather than shown beside database-backed forms. The public demo retains its original offline functionality. The new request form displays the server-returned saved request ID and quote with a link directly to the server-backed order history. The JS asset is fingerprinted in the protected entry point so a deployment does not silently reuse the old cached client. Bulk remains explicitly unavailable until a verified safe backend exists.

## Slice 3: sample credits and receipts

The wallet is strictly fictional PHP credits and never a payment gateway. Each isolated account starts with one synthetic ₱1,250 journal entry, may add fixed sample credits, and may reserve/release a sample creative quote. A cancelled request automatically releases its reservation atomically. The per-account integer-cent ledger is append-only through these actions; idempotent event keys reject duplicate credits/reservations/releases. The header links to the same sample wallet balance, and the wallet view shows persistent receipts linked to request IDs. No actual charges, withdrawals, fulfillment or financial transmission takes place.

A temporary protected `/air-lab/verify.php` tests creative-request and budget reconciliation against a new private SQLite database, not the user's existing lab records. It must be deleted after actual host verification. The new migration is additive and existing synthetic preferences, tickets and requests stay intact.

## Slice 4: application-level demo identity

The outer DirectAdmin password protection remains mandatory. Inside it, the Account settings now offer an optional named demo workspace. Create a synthetic username matching demo-xxx and a unique fictional password (12–72 bytes). The existing guest session retains its own database; signing in switches to a separate identity-owned sample database, and signing out restores the guest workspace. A successful sign-in renews the session ID/CSRF token; named accounts have idle and absolute timeouts. Credential hashes and random DB keys are stored outside public_html; passwords are never returned. Password alteration requires the current password and increments credential_version, invalidating old sessions on their next request. A durable outer-realm attempt window and maximum three demo accounts bound staging access. No emails, personal credentials, reset emails, or real production customer login are supported.

The implementation follows PHP's [password hashing](https://www.php.net/manual/en/function.password-hash.php), [session protection](https://www.php.net/manual/en/features.session.security.management.php), and [OWASP authentication guidance](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html). The 72-byte cap avoids truncation when bcrypt is selected; Argon2id is preferred when available. This is not a complete production authentication architecture or security audit.

A temporary private `verify-identity.php` suite checks hashes, valid/invalid sign-in, credential invalidation, identity persistence, distinct data sets and durable throttling with randomly generated synthetic passwords. It must be removed after testing. Manual checks should use only fictional credentials in the browser: create a demo account, save a preference, sign out (guest values return), sign in again (demo values return), and verify a fresh browser session before any production gate.

## Slice 5: private operator console

The outer DirectAdmin-authenticated owner can sign out of a named demo customer to enter the staging operator view. The server rejects staff actions when a named demo identity is active. The operator account list is scoped to identities registered under that outer hosting credential (maximum three), exposes no credential hashes or DB keys, and requires an explicit account selection. The console shows sample requests, tickets, wallet receipts, recorded operator events and a local CSV summary. It can mark creative requests internally reviewed, cancel with automatic fictional budget release, add a fixture ticket response and close a sample ticket. Named-account workspace locks serialize concurrent actions. Operator activity is idempotently recorded, but this is not a tamper-evident production audit system.

The protected `verify-staff.php` diagnostic tests authorization, scoped accounts, sample request/ticket actions, budget release, event idempotence and persistence in disposable databases. It must be removed after testing. This is separate from production staff RBAC, impersonation, payments or external delivery; no real customer data is involved.

## Navigation regression correction

The approved Air router uses #/staff, #/new-order, #/addfunds, #/tickets and #/massorder, not #/admin, #/order, #/wallet, #/support or #/bulk. Fixes use the canonical routes and normalize the previously used aliases before initial route setup and hash navigation. The Account guest page now links directly to Staff console; named accounts still receive the denial and a link back to Account. The public demo is not changed.

Run `node --test tests/lab-route-contract.test.cjs tests/lab-controls.test.cjs` for route validation and deterministic interaction tests using the actual lab script and simulated server responses. These exercise sign-out, operator navigation, account list and inspection, review/reply/close, the header-to-wallet link, credits, saved request, reservation/release, ticket lifecycle and preference save without touching hosted data. The browser-based Playwright suites are also included but could not execute in the current environment: local Chromium is absent and the official download was denied. The protected host received a verification challenge and could not be controlled by the cloud browser. Do not claim live browser validation for this correction until an authorized browser can run it.

## Slice 6: shared staged catalog and announcement controls

The protected operator can edit sample creative-review prices (PHP 50–1,000), pause each service, and choose a fixed staging notice. Customers see the currently enabled catalog, isolated sample dashboard totals and the selected announcement. A revision check rejects competing catalog edits, new requests confirm the last shown unit price, and previously saved quotes never silently change. Guests/identities share only the staging realm's catalog and announcements; their request and wallet records remain in separate workspaces. All controls are limited to fictional prices and human creative feedback, with no provider or payment transport.

The local catalog schema tests, route contract, and mocked-API button tests cover the new controls. `verify-management.php` is an optional temporary protected runtime suite (13 checks) on disposable storage, to be removed after host testing. The staging deploy branch contains only preview and approved lab web artifacts. No raw legacy dump or credentials are present.

## Consolidated staging beta

Batch form (Mass order route) now represents a limited batch of legitimate human creative feedback requests: one row per enabled creative service, 1–10 items, server-authoritative quote and all-or-nothing save. A batch fingerprint and request keys make retries idempotent. Orders have local search/status filters and request-linked sample support tickets; the server checks ownership before linking. The private notifications route now shows actual recent sample request, ticket and receipt records with persistent visibility preferences and read markers, without sending notifications externally. The saved theme preference applies to the staging skin and the theme control persists it. Currency remains a stored display preference; ledger and estimates are PHP and no live FX is claimed.

Run the one-pass local suite `python3 scripts/verify_local.py`. Build only allowlisted deployable staging files using `python3 scripts/build_staging_bundle.py --verify`. Use the protected consolidated verification endpoint once, then remove it. See docs/beta-release-checklist.md for exact scope and remaining production gates.
