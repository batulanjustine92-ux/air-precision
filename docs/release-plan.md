# Air: staging → release gates

## Phase 0 — source baseline
- Preserve Air Precision UI and create source-controlled builds.
- Keep GitHub private, separate from Suave.
- Keep public GPT Sites demonstration isolated; synthetic data only.
- Recover and review existing source, license, dependency lock and schema before copying legacy code.

## Phase 1 — frontend integration contract
- Inventory customer pages, forms, navigation and admin sections.
- Extract visual tokens and component behavior without changing business rules.
- Match actual Twig markup, native field names, routes, CSRF and server contracts, not assumed PerfectPanel examples.
- Verify the exact visual baseline at 320, 390, 768 and desktop, keyboard navigation and reduced motion.

## Phase 2 — validated sandbox data and access
- Design a portable, documented interface for legitimate creative-service catalog, customer accounts, quotes, local order records, wallet simulation and linked support.
- Use isolated test identities and synthetic fixtures. A public demo must never expose staff or customer records.
- Keep rates, amounts and state validation server-authoritative; enforce idempotency and authorization.
- On GPT Sites, test a JavaScript Worker/fixture adapter only if needed; retain portable API contracts. A native PHP + database parity run requires a PHP-capable test runtime. Do not confuse a mock with a validated live system.

## Phase 3 — business operations
- Integrate account, catalog, legitimate creative service delivery records, ledger, support and audit into a common data model.
- Verify that user and staff views agree; test status changes, duplicate prevention, permission boundaries, error states, refunds in simulation and reconciliation.
- Keep external payment and messaging integrations off until explicit approved sandbox credentials and appropriate testing are available.

## Phase 4 — final verification
- Check all 24 customer and workspace destinations; customer and admin cross-view consistency, accessibility, responsiveness, failure handling and restoration.
- Validate dependency compatibility, secrets handling, security and privacy. Keep private data outside Git.
- Document outstanding limitations and review acceptance with the user.

## Phase 5 — final migration (last only)
- Confirm target host runtime, database, domain, backup and rollback plan before copying any files or changing DNS.
- Release the reviewed Git commit; migrate only permitted necessary data; run final smoke tests.
- Do not migrate any existing customer data, switch DNS or charge money during development or staging. Final cutover requires explicit approval.
