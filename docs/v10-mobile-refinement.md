# Air v10 mobile refinement

The Android screenshot showed native select UI; the new-order service control is now a theme-matched listbox with prices and selected state. Native form value and server quote/validation stay intact. Touch, keyboard arrows/Home/End/Enter/Escape, filtering and empty states are covered. Reintroduced compact total/active/completed activity strip without long introductory copy; selected service detail and item rate appear before the brief. No backend or schema changes.

Mobile customer bar uses one row with logo beside menu, compact wallet, theme, notifications and Ari; account remains in dock, sign-out in menu. Admin remains private and visually distinct. Public guest notification control hidden on narrow screens. Dock reduced in height, order action remains prominent.

Ari adds touch/flinch, greeting, thinking, answer reactions and accessible reply indicator. Existing deterministic local responses and verified analytics remain, with no external calls or new AI key. Reduced motion and cancellation preserved.

AI option: Groq free plan offers usage-limited language inference (official documentation: https://console.groq.com/docs/rate-limits). An optional future Ari-only API would need server-side private key, strict quota, public/aggregate-only facts, customer-data minimization, fallback to local FAQ, and no access to orders/payment tools. Nothing has been connected.

QA using PHP 8.2/SQLite protected local HTTPS fixtures, not actual Android hardware. The 98-check browser action retest passed (including a funded synthetic order review and save), and targeted UI tests exercised 320–1440 px. Previous targeted failures were test setup: fixture lacked balance for review, and repeated navigation preserved units. The funded full regression tested the review; focused no-balance check validates guard. The final test resets fields before each viewport. Manual screenshot inspection included open/closed service picker, mobile dock/header, notification panel and Ari. No external requests. Actual staging remains to be installed.
