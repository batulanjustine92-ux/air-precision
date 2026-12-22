# Air v8 — consolidated admin functionality release

Source baseline: Air v7 release-candidate, c2773e4ad81a78a284de0b83253f2d6c34d63205. Reference: user-supplied 44 unique legacy PHP controllers and settings; inspected as data, not executed or copied. All new functionality is separate Air PHP 8.2/SQLite code for legitimate creative services.

| Area | Added capability | Access |
|---|---|---|
| Accounts | Search, filter, bounded pages, account details/history, private internal notes, correction of display name, role/active status/session revoke | Owner |
| Operations | Orders, tickets, assignments, private notes, atomic eligible bulk start/close, task queue with due dates and concurrency checks | Owner/operator; finance/customer details excluded from operator queue |
| Catalog | Existing 3 category display labels/order, service sort, atomic reviewed batch rate changes, price history, private per-customer effective rates | Owner |
| Finance | Payment/ledger/audit filters, reconciliation and rollforward, spreadsheet-safe bounded exports, payment reference display labels, sandbox-only capped adjustments | Owner |
| Brand | Public business profile, bounded canonical raster logo/favicon, scheduled/expiring audience-filtered notifications, drafts, preview, publish/archive | Owner |
| Promotions | Draft/enable/pause coupon, expiry and claim limit, one redemption/account, referral attribution before first order, reviewed sample credit after fulfilled work | Owner / fictional customer own rewards |

Schema v5 is additive, the v7 customer UI remains recognizable and no owner/staff route links are rendered in customer navigation. Admin data remains role-gated on the server; owner-only routes reject operators, all staff endpoints reject customers. Public brand fields and eligible notices are explicitly filtered before data leaves the server. No provider, payment gateway, actual fund movement, output publishing or external message calls from the new modules. The original optional narrowly scoped artwork connector is unchanged and disabled by default.

Constraints: existing three canonical service types retain integrity; new arbitrary category types, granular staff permission roles beyond owner/operator, TOTP/MFA, live merchant credentials or real settlement, payouts, independent multi-tenant reseller provisioning and specific legitimate external provider integration are not production-ready in this release. Sample rewards and adjustments deliberately hard fail outside sandbox. Do not mistake sandbox ledger balances for real money.

## Migration and deploy

One combined staging update: see release/DEPLOY.md and release/upgrade-staging.sh. Repeat migration returns Already version 5. Rehearsal against isolated schema 4 fixture confirmed users, services, requests, ledger and original announcements rows identical before/after, copied members-only notice, SQLite integrity ok, no FK errors. No existing host database was read or changed.

## QA

See versioned evidence files under release/tests/evidence. Full local PHP/SQLite and Chromium suites use only fictional fixtures, outer Basic Auth, same-origin API, no real provider or payment call. Hosting acceptance requires user's existing private credentials and staging install.

### Completed verification and visual corrections
- 197/197 existing PHP/HTTP guard tests and 185/185 integrated new-module PHP tests (382 total). All executed with PHP 8.2.36 and isolated SQLite.
- 281/281 complete light candidate checks (202 screenshot entries), 191/191 complete dark regression checks (112 screenshot entries). Final scope of visual-only adjustments was limited to catalog table controls/checkbox sizing and finance report tab wrapping.
- Initial final-module layout/action run: 31/32, all 24 four-width module layout checks passed, with a late login navigation wait timeout. Retest on actual final business scripts: 21/21 actions; coupon replay, owner-only route denial, persisted branding/labels, notes privacy and role boundaries. No uncaught JS or external requests.
- After screenshot inspection identified clipped catalog inputs and horizontal finance tab scroll, CSS was corrected and retested on final assets: 29/29 responsive/visual checks across six modules, including compact checkboxes, desktop control fit, all finance tabs visible, light/dark screenshots and no uncaught JS/external requests.
- Thus 904/904 checks across the completed regression and targeted suites, excluding the separate initial timeout run and independent component checks; evidence preserves both initial and corrective results. This is not 904 unique features and not a production certification. Pinned upgrade rehearsal succeeded on disposable schema-4 staging fixture, preserved config/API/authorization and one historical order.
