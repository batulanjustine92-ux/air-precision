# Air admin extension — schema v2
Date: 2026-12-22. Separate release-candidate branch. No host deployment or live API connection.

## New software
- **Workspace settings:** owner-only public catalog visibility, accepting/pausing new manual requests, maximum item count. Already-saved retries preserve idempotence during pause; status history and support remain available.
- **Manual service management:** manual legitimate creative service name, category, description, rate, availability and quote version; existing service editor supports create/edit. Local cost and gross-margin calculator never changes saved prices.
- **Offline provider lab:** three fixed fictional human creative listings, baseline/changed/unavailable scenarios, reviewed snapshot counts, timestamped review history and audit. Sandbox only; operator can view, owner records reviews. No remote URL, provider key, external catalog mapping, scheduled requests, purchase or fulfillment adapter. Nothing in the lab modifies manual catalog prices, customer orders, balances or payments.
- **Searchable staff queues:** filter up to 200 recent request/support records by visible text.
- **Owner reports:** full-database aggregates for request estimates, payment review, ledger, support, catalog and user roles. CSV export contains grouped counts and totals, no customer email addresses or payment references. Core customer/staff/auth/ticket flows from v1 remain.
- **Schema v2:** private settings and offline review history in separate tables. New install uses v2. An isolated v1 copy was backed up, migrated, migrated again (no-op), backed up and restored. Existing service fixture records were preserved exactly.

## Verification
- 63/63 PHP 8.2.36 integration checks, including 11 additional admin checks.
- 12/12 HTTP gate checks.
- 167/167 final actual browser checks (131 responsive layout checks; 36 actions/security assertions) against the PHP entry + SQLite via local HTTPS test bridge.
- 32 routes, 133 unique screenshots; 320/390/768/1440 widths. No page overflow, duplicate IDs, unlabelled form fields or uncaught JS errors recorded in the checked screens.
- **242 cumulative local checks passed** across the three suites (coverage overlaps). Not actual DirectAdmin hosting acceptance.
- Screen-specific screenshot evidence and individual test results are under release/tests/evidence/.

## Issues observed and fixed
| Finding | Fix |
|---|---|
| Desktop provider table clipped status column in a half-width card | Moved service table to full-width; separated review and latest-review summary. Final screenshot visibly shows all columns. |
| Manual cost calculator crowded the save control | Added separation beneath the editor. |
| Logging out while already at home cleared the server session but old account header remained | Render home immediately when logout completes without a hash change; browser waits for sign-out control to disappear. |
| Earlier test read the home heading before asynchronous logout was complete | Strengthened logout wait and reran the entire browser suite. |

## Deployment boundaries
This is a legitimate human creative-service workspace with an isolated fictional provider lab. It is not an implementation of automated engagement purchasing. Package has only allowlisted public/private source and deployment instructions, no private credentials, actual customer data, QA runtime, external provider or payment calls. Preserve the old staging and main branches. The proposed final identity is air.suavetaps.xyz; Google sign-in remains optional. To use the software on the host, deploy only the public allowlist into the new document root; configure and migrate the private database outside the webroot. Read release/DEPLOY.md. First test the candidate on a protected PHP-capable host. Actual production mail, approved services/terms, eligible payment selection, final domain configuration and final release approval remain unverified.
