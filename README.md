# Air — staging source
Air Precision is the approved responsive frontend baseline for a legitimate creative and marketing services workspace.

## Run the baseline
Open `web/index.html` locally, or view the [GPT Sites staging demo](https://air-precision-demo.luminoustuna8.chatgpt.site).
All orders, balances, tickets, provider-like records, analytics and account settings are simulated. Do not enter real account credentials, payment data, private links, or confidential information.

## Build and check
```sh
python3 scripts/build_static.py
node --test tests/baseline.test.mjs
```
`dist/index.html` is the publishable artifact. The checked-in frontend is intentionally identical to the approved baseline.

## Release process
1. Develop on an isolated branch and commit only reviewed source, fixtures, and documentation.
2. Run regression tests; publish the matching version to GPT Sites staging.
3. Validate on desktop and mobile; record exact test results and unresolved issues.
4. Merge only after review. Perform one final migration to the production host once the release criteria in [docs/release-plan.md](docs/release-plan.md) pass.
5. Do not commit secrets, raw data dumps, dependencies or third-party credentials.

The existing PHP/Twig script is a separate, partially available codebase. No production database or PHP code is present here. Cloudflare Sites supports static pages and JavaScript Workers, not a PHP runtime. See the [source audit](docs/legacy-audit.md).
