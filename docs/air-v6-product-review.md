# Air Precision v6 — product-wide design and QA review

22 December 2026. Candidate verified locally; no deployment, funds, contact messages or live provider requests.

## Requested improvements and result
1. **Separate administration:** direct `admin.html` with staff-specific sign-in, role-aware navigation, accountable management tools and management-only bottom dock. Owner and operator enter the admin workspace; customer denied from direct admin URL. Owner-only actions remain server-gated. The owner can switch back to the customer workspace without a duplicated database.
2. **Quick controls:** visible customer shortcuts for New order, Services, Add funds and Support across customer pages; floating + button and New order shortcut focus the existing order workbench when already on the page. Distinct admin shortcuts and quick KPI tools. No fake data in metrics.
3. **Appearance and notifications:** immediate header light/dark toggle with device-local preference, and saved account appearance setting retained. Top bar notification panel shows the signed-in user's real order, ticket and payment statuses and workspace announcements; category filters, keyboard Escape, close/outside, focus return. Auto-refresh once a minute while visibly open and manual Refresh use only the same-origin dashboard, aborting on close/identity change. No fake unread badge, email or push delivery.
4. **Fast support:** Telegram, Facebook, Messenger and Air ticket buttons. Owner supplies official public account URLs in Admin → Workspace settings. Unset channels are visibly disabled. Strict platform host/path validation, owner-only atomic save; links open only on user click in separate tab; no external call or message sent by the app.
5. **Order terminology and flow:** visible creative work labels use New order, Bulk orders, Order history, Order queue. API/database route identifiers stay unchanged. Order review shows quantity, current local estimate, available balance, remaining balance; customer explicitly confirms, server still checks rate, quantity, wallet and idempotency. Back preserves draft.
6. **Motion and loading:** responsive tactile press/hover/focus and subtle transitions across the common UI, real busy indicators, actual asynchronous route skeletons, control busy state. Reduced motion avoids unnecessary animation. Marquee measured full-note travel, pause and resume, manual scroll and system reduction; source is approved workspace notes or clear fallback.
7. **Visual identity:** original Porcelain Clay, exact baseline fonts/icons and optional local audio are preserved. The earlier mobile header cache issue is prevented by asset-specific SHA-based query versions on both entry pages. Existing customer/account/admin/Concierge flows remain.

## QA
- 197 PHP checks (102 integration, 49 specific creative connector mocked, 34 support links, 12 HTTP security): all passed. Existing Concierge JavaScript unit suite also passed.
- Normal browser suite **246/247**, actual local PHP 8.2 and SQLite, four widths 320/390/768/1440; 38 distinct routes, 174 screenshots. One immediate drawer-visibility assertion raced the opening animation; its same-run screenshot shows it open. Corrected the test to wait for visible nav, then reran all business actions and focused overview layouts: **96/96 passed**. No runtime change after this assertion.
- Separate dark-theme regression **171/171**, same actual application and role flow, every route at 390 and 1440 where applicable, 96 screenshots. Counts overlap by design and must not be represented as all unique tests.
- All measured core foreground/background token contrasts at least 4.5:1 (minimum measured 4.88:1); document width fits, no duplicate IDs, labeled inputs. No blanket WCAG certification. No browser uncaught JS errors or external requests in either suite. Tests include actual delayed order-read API loading/clear, role denial, verified order review/cancel/confirmation, notification refresh, color mode, saved records, contact config, and all prior regression flows. Machine-check results and screen hashes in repository.
- Separate initial focused checks: admin mock DOM 18/18; motion browser 13/13; support browser 19/19; header controls, identity privacy and five viewport checks passed. These overlap and are not added to the main counts.

## Defect log and scope
- Corrected an integration syntax error in the dedicated admin login before final validation. Corrected contact-save test expectation for 'Support shortcuts saved.' and a drawer assertion that sampled visibility before the animation finished. The focused action rerun waits for the actual visible state.
- Avoided unnecessary two-row admin header on small phones, exposed quick-order jump, increased primary gradient contrast, and implemented actual refresh/abort of notification records.
- Versioned assets by content hash following the user's prior screenshot showing mixed cached v4/v5 files.
- Support contacts optional schema-v4 extension only creates a table on a valid owner save; no reinstall/migration command. Private App.php/schema.sql and five public frontend files change. Existing API credentials, database, account passwords, provider integration, live payments and mail remain unconfigured/unmodified.
- Notification preview is in-app, not email/push, and does not claim unread state. Legitimate marketing provider contract selection and host acceptance remain separately pending. No feature for purchased artificial engagement is enabled.

## Upgrade
Air-v6-Upgrade.zip SHA-256: fb126398b36d92f4100c499572a4e8d177bb9d0f2c53f999747a72a1b878d028
Back up SQLite and replaced files outside the protected webroot. Update five public files (index.html, admin.html, air.css, air.js, concierge.js) and private App.php/schema.sql. Preserve PHP API, private config, existing database and directory protection. Do not run fresh install or deploy source folder as public webroot.

## Reference audit
See [air-v6-reference-audit.md](air-v6-reference-audit.md) for original baseline, public visual examples, official Apple/W3C/MDN behavior references, Telegram/Meta contact URL references, reviewed versus previously known/unavailable links and scope boundaries.
