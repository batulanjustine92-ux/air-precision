# Air backend slice 1 — synthetic persistence

This is a clean, isolated persistence layer with no HTTP data-entry API or real sign-in. It supports sample account preferences and support ticket creation, listing, status and timeline, with account ownership enforced by queries. Ticket topics and display options are fixed allowlists. No external integrations, payment operations, social account operations or production data are included.

## Tests and packaging

- `python3 tests/backend_schema_test.py` checks the SQLite schema and isolation constraints using Python's SQLite implementation.
- `node --test tests/baseline.test.mjs` checks the unchanged static UI.
- `python3 scripts/build_backend_check.py` creates a standalone PHP diagnostic ZIP in dist.
- On the isolated Air staging host only, extract the diagnostic into public_html, open the exact HTTPS endpoint once, and check all 13 results. The diagnostic is read-only from the client's perspective, uses fixed synthetic records, writes a randomly named temporary SQLite file outside the webroot, and cleans it up before completion. Remove the diagnostic PHP file after testing.

The PHP runtime test is still pending unless the actual server reports all 13 passed. This is not a release of the existing legacy script, nor an implementation of real authentication or a production API. The next integration must provide trusted account identity from server authentication, CSRF protection for writes, request limits, independent staging access control and user-facing UI tests. Never pass client-supplied account IDs into the repository.
