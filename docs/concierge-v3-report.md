# Air Concierge and offline catalog mirror — schema v3
Date: 2026-12-22. Released on the separate release-candidate branch only. No hosting changes, live integration or external provider operations.

## Reference review
I opened [Z-SMM's public support chat](https://z-smm.com/) and observed a floating support launcher, a labeled automated assistant, welcome message, eight topic shortcuts, text composer and close control. No message was sent to the reference site, no account accessed and no transaction performed. Air retains the approachable, quick-topic interaction but uses its own restrained clay/sky palette and meaningful contextual functions instead of copying Z-SMM.

## Implemented in this pass
- **Air Concierge:** responsive floating chat on all screens and dedicated Concierge page. Eight quick topics, free-text intent recognition, context-specific replies, route shortcuts, conversation clear, keyboard Enter/Escape, scrollable message history, local privacy notice, light/dark theming and phone-friendly composer.
- **Useful contextual support:** only the open user's recent saved request status, balance, deposit status, ticket records and eligible service catalog are read. Unauthenticated visitors are directed to sign in. Unknown request IDs produce a safe answer. A support draft fills the existing form in the same tab; the customer explicitly reviews/submits it, never automatically. Conversation clears on identity change and reload. No external AI model is connected; this is an honest, local guided assistant with a simple extractive brief summarizer and FAQ. No external HTTP request was made by the tested browser.
- **Offline catalog synchronization simulator:** owner/staff can preview fixed fictional human-led creative-service snapshots with illustrative estimates, old/new differences and paused changes; owner applies to an isolated mirror only, stores revision history, rejects stale preview, and handles repeat digest idempotently. Changes cannot alter real/manual service catalog, pricing, orders, payments or balance. The sandbox supports baseline, revised example and unavailable example, not arbitrary endpoints, keys, order dispatch or external purchases. Outside sandbox the simulator is disabled.
- **Genuine reviews:** one review per completed, owned request. Customers choose whether to allow anonymous public display. The owner moderates only consented reviews, including low ratings; no fabricated testimonials or ratings. Withdrawal takes the review out of the public list and blocks republishing. Review listing and moderation views added.
- **Persistence / security:** schema v3 migration from backed-up v2 rehearsal preserves original services and workspace settings; the mirror/review tables initially empty, repeated migration no-op. Backup and restore passed integrity and foreign keys. Existing application, admin roles, request/wallet/tickets, account and all earlier flows regress-tested.

## Results
- 78/78 actual PHP 8.2.36 / SQLite integration tests; 12/12 HTTP security-gate checks.
- 196/196 Chromium browser tests through actual PHP HTTP handlers and isolated SQLite; 143 measured responsive layout/input checks and 53 actions/guards. 35 routes at 320/390/768/1440 plus extra conversation/review states, 152 unique screenshots.
- **286/286 full-suite local checks passed**, followed by **58/58 focused regression checks** after the final isolated provider-summary correction. Coverage overlaps; counts are kept separate. The focused pass re-ran browser actions and the four affected provider layouts. New backend and browser tests include saved request lookup, real sample wallet balance without added API call, draft hand-off, preview/apply/replay and estimate change, moderation of a genuine low rating, consent withdrawal, account recovery, no uncaught JS errors and no external HTTP requests.
- No automated purchase, live upstream connection, actual checkout or real customer data. This is local software verification, not a production hosting or compliance certification. DirectAdmin acceptance and production mail/eligible merchant configuration remain unverified.

## Defects found and corrected
| Finding | Fix |
|---|---|
| First browser run paused on brief helper because QA navigated to Home before seeking that page's field | Navigate explicitly to Concierge page, rerun. |
| Initial fictional preview lacked visible sample estimates | Added isolated previous/new illustrative estimate to preview and mirror; tested changed estimate. |
| Chat user reply occupied the whole panel width; small-phone launcher could be too wide | Compact right-aligned user bubble and icon-only narrow-phone launcher; final responsive checks. |
| Latest-review summary reset to baseline when reloading the provider page | Restore saved review counts from history and re-test the four affected layouts and browser actions. |
| Previous release had a home-page sign-out visual regression | Prior fix retained and complete customer/owner logout/recovery flows rerun. |

## Next
The package contains an allowlisted public/private split and no live connection setup. Keep private files and SQLite outside public_html; use release/DEPLOY.md and the proposed Air subdomain only for authorized hosting acceptance. Source development branch is not a public deploy directory. Actual production mail, approved legitimate catalog, eligible payment configuration and final host acceptance remain outside this simulation build.
