# Air v7 — privacy and brand refinement

22 December 2026. UI-only source update. Existing staging/production data not modified.

- Customer pages never render the admin switch, admin rail or admin links, even for a signed-in owner viewing the customer workspace. Authorized owner/operator enters direct admin.html; admin retains the customer exit only. Old authorized staff route bookmarks redirect to the private entry. Direct customer access remains server-role-denied; protected admin login includes noindex/nofollow/noarchive. URL privacy is not an authorization mechanism and role gates remain the security boundary.
- Same Air identity mark now sits next to the mobile hamburger; admin uses slightly cooler operational slate palette and restrained KPI accents, while the original warm porcelain customer palette is preserved. Plain AIR NOTES marquee, no decorative sparkle; ratings remain accessible numerical values.
- Approved geometric mark SVG favicon and matching PNG fallback/touch icon. Both entry documents and all static references are content-hash versioned.
- No PHP, API handler, database, schema, support-link settings or Concierge changes. Previous v6 support contacts, order flows and permissions remain intact.
- Uploaded API Documentation.mht was inspected as data only. It identifies Z-SMM and examples involving followers/custom comments, not a verified genuine marketing service catalog. No API connection, credential entry, funds or third-party transaction was performed. The vendor-specific legitimate connector remains pending an appropriate provider.

## QA
- Actual local PHP 8.2 + SQLite browser regression: **253/253** normal browser checks, **177/177** dark regression. 38 customer and admin route layouts, 174 normal and 96 distinct dark-run screenshots.
- Added explicit assertions for no rendered admin links on customer and owner customer-mode views, authorized legacy-route redirect, direct admin login and role denial, noindex meta, mobile logo position, plain marquee and explicit favicon. Existing order/notifications/contacts/owner and operator action flows rerun.
- Browser tests cover document width, duplicate IDs, input labels and core text/accent contrast. No uncaught JS errors and no external HTTP requests. Initial parallel Chromium launch lock was an environment issue; retry completed. Private backend byte-for-byte preserved.
- Evidence JSON and screenshot manifests under release/tests/evidence/privacy-v7-*.

## Upgrade
Air-v7-UI-Privacy.zip SHA-256: b862c5d753d93af178e0114f9a2ab5f5b62ed3c970eced3d563386a5b842f44a. Replace six public assets only: index.html, admin.html, air.css, air.js, favicon.svg, favicon.png. Existing private database and configuration are untouched. Preserve directory authorization. Customer: index.html; private administration: admin.html. An old administrative template can be used for further visual reference once supplied without credentials or database data.
