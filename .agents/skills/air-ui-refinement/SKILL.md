---
name: air-ui-refinement
description: Incrementally refine, repair, and audit Air Precision's customer dashboard, mobile order flow, private admin workspace, brand kit, Ari concierge, and other existing UI without redesigning approved screens. Use for visual criticism, reference fidelity, responsive layout, motion, interaction bugs, accessibility, and page-by-page UI QA.
---

# Air UI refinement

## Purpose

Improve the existing Air Precision UI rather than replacing it. The product owner wants the functional familiarity of the reference dashboard, a premium original Air identity, a responsive interface that feels alive, and verified working controls. Treat an approved screen as the baseline, not a blank canvas. A UI request does not authorize changes to unrelated business logic, provider connections, real payments, production hosting, credentials, data, or security boundaries.

## Start from evidence

1. Determine the latest approved and deployed GitHub baseline from the repository, release docs and user's latest screenshots. The installed baseline as of 2026-12-22 was V12 at commit `d637e7092d93bf05953540b9d9e81919ae985152`; do not assume it remains current. Repo: `batulanjustine92-ux/air-precision`.
2. Inspect existing markup, styles, assets, JS, routes and data contracts before deciding how to change the UI. Read `docs/v12-reference-audit.md` and any newer design/QA evidence; distinguish the user-approved version from experimental branches.
3. For reference fidelity tasks, inspect the relevant actual screen and interaction, not just a public landing page or a generic design search. Primary reference: https://my.smmworld.org/ (signed-in dashboard, read-only). Secondary: https://z-smm.com/ (concierge), https://craftpanel.io/ (feature/layout examples), https://dribbble.com/shots/24820220--Lumen-A-Clean-and-Modern-SMM-Panel-Template-for-PerfectPanel (form hierarchy). Compare the same viewport and state where possible. If authentication or mobile reference is unavailable, use user's screenshots and state exactly what could not be viewed. Never place reference-site orders or enter real credentials in screenshots.
4. Capture before states at actual target widths. Explicitly identify the discrepancy, whether visual or functional, then make the smallest coherent repair. Existing good states stay intact. If a requested design change would replace navigation, hierarchy, visual language, brand, or an established interaction, show a focused alternative first rather than silently redesigning.
5. Preserve server-side routes, form contracts, authoritative calculations, role checks, data persistence, clean paths, and existing configuration. On any legacy Twig work, preserve template blocks, CSRF, form names and backend hooks; do not convert an existing working stack just to change styling.

## Brand and layout rules

- Air's preferred identity: airy, premium, warm porcelain, pale cool-blue borders and restrained cobalt/steel blue, soft shadows; distinct cool operational admin style. Work from existing tokens before adding any. Use Apple-like clarity and selective clay depth only where it creates hierarchy (wallet, selected service, central action, Ari). Avoid purple/indigo mesh gradients, arbitrary glass blur, generic AI SaaS cards, gratuitous pills, decorative sparkles, random icon families, stock illustrations, excessive shadows and text.
- Keep typography readable and compact: clear hierarchy, stable line heights, consistent input/button heights, quiet placeholders, tabular figures for charges and counts, accessible contrast in light and dark. Use typography, whitespace and alignment before adding visual decoration.
- Preserve the recognizable Air mark, favicon and Ari character. Hamburger on the left, logo immediately beside it. No brand refresh or alternate mascot without owner approval.
- Desktop and mobile are deliberately different layouts. Desktop can use a sidebar, wider metrics and two-column form/details; mobile uses sticky condensed header, stacked cards, full-width form and floating bottom dock. Reserve space for header, bottom dock, safe areas and keyboard. Never squeeze a desktop table or oversize SVG into a phone viewport.
- Ensure title, currency/balance, theme, notifications, account and Ari controls are visible, unobtrusive and reachable. Customer navigation must not expose an admin button, even for an owner browsing customer screens. Admin has a separate entry with server-side authorization, not security by obscurity.
- Keep the marquee thin, readable, pausable, with plain text and no placeholder sparkle. No redundant mobile header controls or duplicated admin ticker. Support shortcuts to Telegram, Facebook and Messenger appear only when configured; do not fabricate URLs.
- Treat content as editorial design: shorten unnecessary intros, avoid repeated labels, put important actions first. Don't hide necessary help or validation behind decorative UI.

## New Order: protect the above-fold layout

The primary reference for New Order is its recognizable pre-form hierarchy. Preserve version-appropriate existing features:

- Header and wallet controls.
- Five compact cards: account level/pricing, balance, net committed, total orders, completed orders. Display actual records, never invented discounts or counts.
- Assistance/quick-action banner, active real updates and configured support.
- Standalone service search; horizontally scrollable platform navigation with recognizable glyph styles, selected state, correct scroll progress indicator and real platform/category filtering. Unconfigured categories show a truthful empty state; never make up services.
- Form with appropriate category and service controls, relevant details and fields, quantity, price, review and confirmation. Preserve existing order flow, server-authoritative quote and validation. Separate service details from entry form where available space supports it.
- Use a custom accessible picker or branded bottom sheet rather than a jarring unstyled Android select when the current UI already supports one. Keep native control synchronization, keyboard and screen-reader access; don't replace stable fields with inert decorative elements.
- Keep order, search and batch navigation easy to find and distinct. Review must not be bypassed. Submit should show loading, error or confirmed persisted result, never simulated success.
- Restore a missing reference element before inventing a new design. If a screenshot shows content above the form, do not respond by redesigning the form below it.

## Other screen checks

Customer screens: landing, login/register, services/catalog, new order, batch, orders, wallet/add funds, payment history, tickets, account, notifications, updates, reviews and help. Compare only screens in current scope; on a full audit screen each.

Admin: separate, cooler and denser workspace; preserve nav, role distinction, KPI data, orders/operations, accounts, catalogs/categories/rates, finance/ledger, reports, tickets, branding, promotions, settings, integrations and logs. Audit real data boundaries; no customer-facing Admin shortcut. Use actual aggregates, not results from only the first paginated window; display appropriate details by role.

High-volume lists: server-side bounded pagination (existing 20/50/100 windows where supported), search and filters with consistent heights. Provide useful empty state, clear filters, count, current range and accessible page controls. Don't load or render thousands of rows at once. On mobile use compact cards, optional details, or bounded table scroll without damaging page width.

## Interaction and motion

Motion must communicate a state change, not fill the screen.

- Immediate pressed, selected, hover (pointer), focus-visible and disabled states; visual feedback should appear before asynchronous completion. Typically 100–180 ms for press/hover, 180–280 ms for disclosure and 240–360 ms for a sheet or dialog. Favor opacity/transform and easing `cubic-bezier(.16,1,.3,1)` for movement; use existing tokens and reduced-motion rules. Aim for responsive interactions within a frame (~16 ms on capable hardware); measure if claiming performance, never promise every device.
- Retain form values and focus when changing tabs/filters or returning from a dialog. Provide escape/back, keyboard arrows, enter and meaningful accessible names. Keyboard and touch should not need identical mechanics, but must reach the same outcome.
- Use real pending indicators/skeletons for network data. Keep layout stable; disable repeated submission and show actionable error/retry without blinking the entire panel. Do not introduce reloads for local interaction.
- Ari: preserve cute recognizable mascot; subtle pressed/peek, opening, thinking, response and error/fallback states. Motion should react immediately when tapped, while text appears only when available. Avoid indefinite typing animations, simulated AI output or flashing. Keep suggested actions short and useful; honor existing approved privacy boundaries. No decorative bounce loops, loud effects or invented analytics.
- Respect `prefers-reduced-motion`; animations must not be required to understand state. Ticker pausing and focus management work with keyboard and touch.

## QA protocol

Before finalizing, reproduce the actual defect and run the affected workflow through the real entry point (local isolated application or protected authorized staging). A successful build alone is not QA. Use synthetic or owned test records, no transactions or external fulfillment. For full UI review:
- 320, 390, 430, 768, 1024 and 1440 px; both light and dark. Capture before/after at representative widths. Test font scale, long labels, long IDs, empty and large states, keyboard and safe area.
- Check horizontal overflow (unless explicitly intentional internally), clipped buttons, fixed header/dock overlap, duplicate/redundant controls, inconsistent height/padding, wrapping labels, poor contrast and native modal behavior. Include screenshot-based manual inspection, not just DOM assertions.
- Exercise buttons, dropdowns, notifications, navigation, focus restoration, deep links, refresh, back/forward, pagination, filters, optimistic/pending/error states and persistence. Verify actual resulting state, not only that a click was dispatched.
- Check customer/admin role isolation and that existing data & business contracts are not changed by UI work. Use no private real records in evidence.
- Run relevant repository tests and regressions after code changes. Separate local tests from actual live-host verification; report exactly what is blocked by authentication, provider, browser, or data access.
- Record each issue: page, viewport/theme, reproduction, expected vs actual, severity, fix, before/after evidence and retest. Fix observed defects before moving to unrelated refinements. Avoid reporting guessed issues as confirmed.

## Change control and output

Work on the existing repository in a focused review branch. Do not automatically promote an experimental redesign or touch production. Preserve current screenshots and version-specific docs. If no actual bug is found, do not change the UI merely to show progress.

For ordinary small requests, inspect and repair the specific screen with relevant regression coverage; do not impose a full-app audit. For "one time big time" or full QA, audit every in-scope customer/admin screen systematically and deliver a single evidence report. Summarize the result with commit, changed files, tests, actual limitations and links to relevant previews. Keep chat short; put detailed evidence in a report. End each user-facing update with **Still working**, **Waiting for: ...**, or **Finished: ...**, reflecting the actual state.

The owner's latest explicit direction wins over generic design ideas and old aesthetic preferences.
