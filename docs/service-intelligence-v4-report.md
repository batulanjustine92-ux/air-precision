# Air Enterprise v4 — service intelligence and concierge
22 December 2026. Release-candidate only. Not deployed to the hosting account.

## Reseller structure
The existing independent catalog, customer prices, request/order history, private balances, account roles, support, analytics and owner controls remain intact. The selected authentic social marketing provider has not yet been identified. The optional original-image rendering module is separate and can stay disabled; it is not the chosen social marketing supplier. Offline mirror remains fictional and isolated. A genuine marketing supplier's documented supported services and API contract are required before adding its live adapter.

## Implementation
- Delivery intelligence uses first completed delivery timestamps over the preceding 30 days. Enabled catalog only. At least 3 completed requests AND 3 distinct customers before showing measured median delivery time. Missing or insufficient data is explicitly marked; no guaranteed delivery or fabricated performance. Staff reporting, catalog recommendations and visible-chat refresh with 120-second cadence, abort on close, visibility change or identity change, and stale-response protection. Synthetic sandbox data labeled as such.
- Air Concierge automatically responds to local intent/approved FAQ entries, own saved request and wallet context, and current eligible service recommendations. Owner manages drafts and publication. A support draft is prepared for review but not submitted automatically. No external AI model or outbound messaging.
- Optional real **Creatomate original-image rendering** connector, disabled by default and never contacted during this pass. Strict fixed provider endpoints, TLS, bounded response and timeouts, no arbitrary URLs. Owner-only exact approved template, nonconfidential text, individual image request and explicit credit consent, daily limit, immutable dispatch intent, ambiguous status preserved without automatic retry. Explicit reviewed release of a validated output to the owned request; no automatic purchasing or account debit. No live credentials configured.
- Schema 4 upgrade, private FAQ entries and rendering job/provider state. Rehearsal on copy of schema 3 preserved original service data; repeat upgrade no-op and backup/restore passed. Existing host data unchanged.

## Verification
- 102/102 PHP 8.2.36 / SQLite integration checks; 12/12 HTTP gate checks; 49/49 connector checks using injected mock transport, not live vendor.
- 214/214 Chromium browser checks with actual local PHP HTTP handlers; 38 routes and 155 responsive layout checks (320, 390, 768, 1440 px); 167 unique screenshots. No uncaught browser errors or live provider requests.
- **377/377 counted checks passed.** Separate Concierge JS checks passed: ranking, freshness, FAQ, no automatic send, visibility, abort and identity reset. Evidence JSON and full screenshot manifest in release/tests/evidence. Screenshot archive contains selected new view/state evidence.
- QA found the fixture-history approval locator matched multiple records; scoped it to its exact request. Compact FAQ and adaptive recommendation layout corrected; final browser suite rerun. No live charges, payment or actual personal data.

## Provider evaluation
- [Vendasta white-label social media](https://www.vendasta.com/partners/marketplace/social-media/) is a candidate, not a selected provider. [Ordering documentation](https://developers.vendasta.com/guides/sales/overview/) notes services requiring order forms cannot be activated through the API; verify intended SKUs.
- [DashClicks social posts](https://www.dashclicks.com/fulfillment/social-posts) is another genuine fulfillment candidate; live ordering API not verified.
- Optional image connector reference: [render](https://creatomate.com/docs/api/reference/create-a-render), [status](https://creatomate.com/docs/api/reference/get-the-status-of-a-render), [templates](https://creatomate.com/docs/api/reference/get-all-templates-in-a-project).

## Remaining publication gates
Identify chosen legitimate marketing provider and supported contract; confirm protected host acceptance, production mail and eligible payment setup, approved real services/terms and final cutover. Keep SQLite and private configuration outside public_html. Deploy the allowlisted package, not the source branch. These checks are local software verification, not a production certification.
