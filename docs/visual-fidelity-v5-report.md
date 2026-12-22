# Air Precision v5 — approved visual identity restoration
22 December 2026. Release candidate; existing staging server not modified by this pass.

## Cause and reference
The previous v4 functional release introduced a different dashboard shell rather than integrating into the approved interface. The canonical visual reference is repository `main:web/index.html` (the approved Air frontend), not an arbitrary new template. Original baseline screenshots were captured locally; revised screens use actual local PHP 8.2 and SQLite with fictional records.

## Visual and interaction restoration
- Reused the exact approved Manrope/Outfit font assets and OFL notice, neutral SVG icons, original embedded optional landing audio, and the matte Porcelain Clay palette, lighting and inset controls. Audio defaults off, is opt-in, and stops away from landing or when hidden. No external requests.
- Restored the compact sticky phone header, page name, balance tile, profile affordance, navigation drawer/scrim, prominent raised central + dock, pausable announcements, and icon-only phone concierge. Desktop rail and forms use corresponding visual language. Changed sign-in destination to original-style new-request workbench.
- Restored the two-column desktop order workbench, stacked mobile metric lane, volume card, request/service/batch tabs, live catalog search and category filter, selected-service order slip, live estimate and support card. Search and totals read actual authorized local service records; no invented data. Discount/level labels without server support are replaced by the real account role and actual committed records.
- Restored public hero structure, typography, product card, quick links, soundtrack and request-process entry. Actual published service data replaces the prototype's fictional values. Account header displays own real sandbox identity, with existing profile/security forms.
- Existing customer and staff pages share clay material, consistent controls, status treatments, mobile readable data rows and original icons. New and genuine backend features remain accessible, not merely visual placeholders.
- The current application is based on the old **visual system and layout patterns**, not a pixel-identical copy of the old simulated HTML. Some wording and controls differ to accurately represent live server-backed records and the legitimate creative workflow.

## Backend integrity and safety
All private PHP/schema files, public API handler and Concierge JavaScript are SHA-identical to the v4 candidate. No schema migration; no fresh database required. No live provider calls, payments or production hosting setup. All test data is fictional. Credentials remain user-controlled.

## QA results
- 102/102 PHP integration; 49/49 optional connector mocked checks; 12/12 HTTP security gates.
- 227/227 Chromium browser checks with actual PHP 8.2/SQLite through private local HTTPS. 38 distinct route layouts at 320, 390, 768 and 1440 (with denied-route exception), 167 captured screens. Separate Concierge JS regression suite passed. **390/390 counted checks passed.**
- Added tests for click-to-play/stop audio, loaded baseline fonts, drawer and scrim, pause/resume ticker, central + action, no matching services, category and service search. Existing account, requests, credits, tickets, admin, persistence, review, permission and recovery flows rerun. No uncaught JS errors or external web requests.
- Earlier iterations found the old mobile logout accessible name failed and leaked text past header; corrected explicit label and icon. Menu test needed new accessible label and outside-tap behavior. Responsive final suite confirms document width, unique IDs, labeled inputs. At 320 px the ticker may extend within its clipped window; page does not overflow.
- Route-by-route machine results and SHA-256 screenshot manifest are in `release/tests/evidence/visual-v5-*`. Visual atlas shows first view of each route, with before/after pairs and selected detailed views.

## Update existing staging
UI-only archive `Air-UI-Restoration-v5.zip` contains only index.html, air.css, air.js and manifest. SHA-256: `71b2cd1f2140daaaf4cb54a7175b17629fbcea70a224813d559b03ebf6ba7983`. Back up those three existing public files outside the webroot, extract the verified archive privately, then replace only those files on air-staging. Preserve `.htaccess`, private configuration, SQLite database, existing credentials, API and Concierge code. No DNS, SSL or database reinstallation. Alternatively fetch the verified candidate commit using the existing authorized read-only Git deploy key and install only those three public files.
Protected host acceptance and actual selected legitimate provider API remain separate. User reviews design and usability; no manual regression testing requested.
