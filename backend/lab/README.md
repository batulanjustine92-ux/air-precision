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
