# Air Precision — consolidated release-candidate report
**2026-12-22 • One-session implementation and QA • Candidate, not live production**

## Executive result
The approved public Air Precision demo and the protected hosted beta were preserved. A separate production-capable PHP/SQLite candidate was implemented for human-led legitimate creative services, with a fresh database, actual customer/staff identity boundaries, real persistent workflows, and a disabled-by-default production configuration. It preserves the light earth/sky palette, restrained clay depth, compact balance bar, global notes strip, consistent inputs and responsive dock, but is a reimplementation rather than a claim of pixel-for-pixel or feature-for-feature SMM World/CraftPanel parity.

**No production migration, live payment, actual customer data, third-party engagement delivery, existing database changes, or changes to the Suave project occurred.** The candidate was not published on the host or substituted into GPT Sites.

## Test evidence
- **52/52** PHP 8.2.36/PDO SQLite integration checks passed in a disposable database.
- **12/12** direct HTTP gate checks passed in PHP 8.2.36 (the non-HTTPS case explicitly controls the server variable in the local harness).
- **147/147** Chromium browser checks passed against the actual PHP HTTP entry and SQLite, including 119 responsive layout/label checks and 28 actions/guards. Browser ran via an isolated loopback HTTPS bridge with test-only Basic authentication, no production credentials.
- **121 unique screenshots** across 29 routes at 320, 390, 768 and 1440 px; additional mobile menu, access denial, dark theme and password recovery states. All measured routes stayed within their viewport with no duplicate IDs or unlabelled visible input/select/textarea controls. No uncaught browser JS errors were observed.
- **Backup and recovery**: new sample database installed, consistent snapshot created, restore rehearsal passed SQLite integrity/foreign-key/schema checks, restored catalog records exactly matched the source. No existing database was overwritten.
- Earlier hosted beta: 85 cumulative passing server tests across five suites and 35 local checks; these are separate from the new candidate and may overlap in coverage.

## Implementation
Public landing with published catalog; account signup/login/verification/recovery, password rotation, session expiry, secure cookie and CSRF validation; separate customer/operator/owner roles; human-deliverable catalog and quote versions; single and atomic batch requests, replay-safe reservation, cancellation release, text delivery, revisions and acceptance; payment-reference submission, owner-only manual review and append-only ledger entries; support intake/conversations and closure; theme/profile preferences; service compare, budget preflight, analytics, activity, announcements and local extractive brief helper. Administrative views include queues, catalog, manual payment reference review, scoped access management and audit.

## Screen-by-screen acceptance
Every standard route was exercised at 320/390/768/1440 px. Evidence is for the exact candidate frontend and local PHP/SQLite test fixture, not a claim it runs on the final hosting domain. Some route-specific behavior was exercised by the integration suite rather than by every individual screen control.

| Route | Panel | Verified layout / functional coverage |
|---|---|---|
| `home` | Public landing | 4 widths PASS — Published approved creative services, public access and calls to action. |
| `login` | Sign in | 4 widths PASS — Real password hash, session regeneration and account access. |
| `register` | Registration | 4 widths PASS — Separate customer record; sandbox fictional addresses; production terms consent. |
| `forgot` | Password recovery | 4 widths PASS — Request form; secure token flow tested, actual mail delivery pending. |
| `resend` | Verification resend | 4 widths PASS — Generic response; production email delivery pending. |
| `help` | Help and brief helper | 4 widths PASS — Guidance, policy placeholders, local three-sentence helper; no AI calls. |
| `overview` | Customer overview | 4 widths PASS — Balance, request and support summaries from persisted records. |
| `catalog` | Service library | 4 widths PASS — Category/search filter, published prices and service selection. |
| `new-request` | New request | 4 widths PASS — Quote, validated quantity and brief, server reservation, reload persistence. |
| `batch` | Batch requests | 4 widths PASS — Three distinct items, preflight, atomic server writes and retry safety. |
| `compare` | Service comparison | 4 widths PASS — Equal quantity and two service estimates. |
| `orders` | Request history | 4 widths PASS — Equal-height search/status tools, mobile stacked records. |
| `request/1` | Request detail | 4 widths PASS — Saved quote, timeline, approved state transitions and delivery. |
| `wallet` | Wallet and receipts | 4 widths PASS — Fictional reference, owner review, credited balance and ledger. |
| `tickets` | Support intake | 4 widths PASS — Request selector, subject and message, ownership restriction. |
| `ticket/1` | Support conversation | 4 widths PASS — Saved agent reply and closure, closed reply denied. |
| `updates` | Announcements | 4 widths PASS — Published owner note; shared header updates. |
| `analytics` | Analytics | 4 widths PASS — Server totals grouped by request status, no invented stats. |
| `activity` | Recent activity | 4 widths PASS — Own notices based on persisted requests, tickets and ledger. |
| `account` | Account and security | 4 widths PASS — Profile theme, password change, dark theme persisted; account version revocation tested. |
| `staff` | Operations overview | 4 widths PASS — Role-scoped queues and owner shortcuts; customer denied. |
| `staff-requests` | Staff request queue | 4 widths PASS — Saved requests and detail entry point. |
| `staff-request/1` | Staff request detail | 4 widths PASS — Progress, human text delivery, revision and acceptance. |
| `staff-tickets` | Staff support queue | 4 widths PASS — Scoped support list and conversation. |
| `staff-ticket/1` | Staff ticket detail | 4 widths PASS — Staff reply and close controls. |
| `staff-catalog` | Catalog administration | 4 widths PASS — Owner edits rates and publishes notices; old quote unchanged. |
| `staff-payments` | Payment review | 4 widths PASS — Owner approves/rejects pending reference; repeats denied. |
| `staff-users` | Access management | 4 widths PASS — Owner protected, role assignment/revocation, sessions invalidated. |
| `staff-audit` | Audit log | 4 widths PASS — Persisted significant actor/action/entity records. |

### Additional screen states
- Mobile menu expanded, staff access denied, account dark theme on phone and desktop, and password recovery form captured. The captured recovery screen retained a harmless previous success toast; it does not affect the workflow.
- The screenshot atlas includes full-length images; fixed bottom navigation appears at the captured viewport boundary rather than at the end of the full-page image.

## Defect / blocker log
| Finding | Cause / fix | Outcome |
|---|---|---|
| No PHP CLI or browser binary initially | Obtained pinned isolated PHP WASM and local Chromium QA dependencies; kept them out of deployment. | PHP 8.2.36 and Chromium ran. |
| CUA local preview connection refused | Local QA browser and loopback HTTPS bridge used instead. | Browser results recorded. |
| Runtime initialization error | QA PHP runtime required process ID and file-lock manager. | Fixed test harness. |
| Session API rejected origin during initial test | Packaged headless Chromium default disabled web security, suppressing browser Origin; removed security-disabling and site-isolation flags. | Real HTTP Origin/CSRF guards passed. |
| Ticket selector test timeout | Test grabbed request ID before asynchronous hash navigation finished because quote had same heading; wait for the persisted request route before reading ID. | Linked ticket and reload tests passed. |
| Mobile header cramped, balance and sign-out wrapped | Shortened balance caption on phone and made sign-out nowrap; compact 320px spacing. | Inspected corrected screenshots. |
| Mobile order rows clipped horizontally | Replaced narrow table layout with labelled stacked records; consistent search/filter sizes and compact dock. | 320/390/768/1440 layout checks passed. |
| Staff controls below fold | Prioritized operations navigation on staff routes, scroll-contained desktop navigation and owner shortcuts. | Reviewed final staff screenshots. |
| Repeated field IDs on staff access forms found in review | Unique per-account IDs and form conversion. | No duplicate IDs across final checked screens. |
| Non-HTTPS test initially returned 200 | WASM HTTP emulation forced HTTPS on; verified exact guard by setting server HTTPS off in test wrapper, without altering app guard. | Non-HTTPS denied; 12/12 gate checks. |
| Missing production prerequisites | Merchant, actual email transport and final domain are not configured; production mode intentionally fails closed. | Remains open, no live charges or publication. |

## What remains before publication and use
This is a tested release candidate, **not a launch-ready live system**. Do not migrate or promote test data.
- **Business services:** confirm legitimate human-led deliverables, actual rates and scope, cancellation/revision/refund rules, fulfillment personnel and approved public content. No automated fake engagement or provider delivery. Text delivery is implemented; attachment/file hosting needs an approved secure storage design.
- **Identity:** production email verification/recovery is implemented but real mail sender and delivery need setup and end-to-end verification. Google OAuth and MFA are not implemented/configured. Independently provision owner and staff; verify actual session settings.
- **Payments:** manual reference reconciliation exists; test credits were fictional. Confirm merchant/payment method, actual confirmation and refund/chargeback policies. Real checkout gateway, signed webhooks and external reconciliation have not been implemented; no live payment credentials in Git.
- **Production storage and operations:** dedicated private database and config, new owner, restrictive permissions, private directories, backups/restore, retention/privacy controls, incident response, approved terms/privacy URLs, HTTPS, host runtime, actual hosting test. Existing five MySQL slots were occupied; no deletion or reuse.
- **Browser/quality scope:** automated checks do not equal independent security audit, full accessibility conformance, all-device validation, real-email delivery or load testing. A real hosting acceptance run and independent production configuration review are still necessary.
- **Original feature gap:** the earlier static preview contains simulated reseller tools, affiliates, child panels, API docs, chatbot/music/reviews and broader appearance/currency controls. These are not production implementations in this candidate. Real marketing tools should be scoped and approved separately; no fabricated reviews, fake testimonials, automatic engagement or live providers. The brief helper is extractive and local, not an AI model; ledger currency is PHP.
- **Final migration:** approve exact production hostname and release commit after the gates pass, use allowlisted package, configure outside public_html, do one controlled cutover and smoke-test, retain rollback. Do not deploy the source branch directly to public_html.

## Exact machine-readable results
### PHP integration checks
- PASS — public session no identity
- PASS — no customer without login
- PASS — real email rejected in sandbox
- PASS — register customer
- PASS — unique account
- PASS — hashed password
- PASS — invalid password denied
- PASS — login valid
- PASS — customer denied staff
- PASS — profile persists
- PASS — owner catalog create
- PASS — insufficient balance
- PASS — deposit pending no credit
- PASS — duplicate deposit denied
- PASS — customer cannot credit
- PASS — owner approval credits once
- PASS — repeated review denied
- PASS — server authoritative reservation
- PASS — request retry idempotent
- PASS — conflicting key denied
- PASS — customer cannot deliver
- PASS — second identity no balance or requests
- PASS — cross account request denied
- PASS — cross account ticket link denied
- PASS — linked ticket created
- PASS — cross account ticket denied
- PASS — owner assigns operator
- PASS — owner is protected
- PASS — operator cannot approve payment
- PASS — operator processes request
- PASS — operator delivers request
- PASS — operator replies
- PASS — customer requests revision
- PASS — operator redelivers
- PASS — customer accepts delivery
- PASS — completion no extra debit
- PASS — ticket close
- PASS — closed ticket no reply
- PASS — new request cancel release
- PASS — catalog change preserves old quote
- PASS — stale quote denied
- PASS — invalid batch rollback
- PASS — duplicate batch rollback
- PASS — valid batch reservation
- PASS — batch retry idempotent
- PASS — batch cancellation releases each once
- PASS — single use recovery token
- PASS — owner announcement
- PASS — owner revokes session
- PASS — persisted after reopen
- PASS — audit events persist
- PASS — temporary db removed

### HTTP guard checks
- PASS — missing private configuration blocked (503)
- PASS — disabled mode blocked (503)
- PASS — non-HTTPS blocked (503)
- PASS — wrong host denied (403)
- PASS — missing outer sandbox auth denied (403)
- PASS — production gates incomplete blocked (503)
- PASS — missing database blocked (503)
- PASS — wrong origin denied (403)
- PASS — wrong content type denied (403)
- PASS — GET denied (405)
- PASS — missing CSRF denied (403)
- PASS — protected sandbox session allowed (200)

### Browser actions and guards
- PASS — HTTP wrong origin fails closed
- PASS — HTTP missing CSRF fails closed
- PASS — HTTP GET rejected
- PASS — local brief helper extracts three sentences
- PASS — register route returns to login
- PASS — customer login actual PHP
- PASS — deposit pending, no credit
- PASS — owner approves reviewed reference
- PASS — credited balance persisted
- PASS — request saved through UI
- PASS — request persists on browser reload
- PASS — ticket linked to request
- PASS — comparison uses equal quantities
- PASS — batch saved through UI
- PASS — catalog search filters results
- PASS — orders filter hides unmatched rows
- PASS — mobile menu expands
- PASS — customer denied staff screen
- PASS — catalog edit form loads selected record
- PASS — owner edits service price
- PASS — announcement appears globally
- PASS — staff delivers real saved request
- PASS — staff reply saved
- PASS — customer accepts delivery
- PASS — dark theme persists
- PASS — ticket closure saved and reply removed
- PASS — recovery token changes password through browser
- PASS — no uncaught browser Javascript errors

The JSON evidence includes every individual viewport check. Screenshot file hashes are saved in the screenshot archive manifest. All records in screenshots are fictional.
