AIR | Owner provider observation review (protected staging only)

Adds one card to Admin > Integrations. Reads the existing private hourly
observer's catalog and pilot summaries from disk; never contacts a provider.
Displays exact last successful UTC check, age, last attempt, consecutive
failures, observed service count, classified Default rate basis, unverified
nonstandard count, observed dummy-account USD balance and latest nonempty
delta. A warning appears after two missed windows or any failed read.
A baseline is not a service import; the latest nonempty delta is not full
history. A fresh snapshot is not proof crontab still exists or that a provider
has independently verified prices. A completed pilot report is not
independent delivery or final settlement. No provider raw rows, identity,
endpoint, key, destination, order ID, customer pricing or dispatch exposed.
Owner only, exact protected staging sandbox, existing CSRF/origin/session
and owner permission gates. Guest/customer/operator denied. Production
disabled, no migrations, no customer catalog/ledger/order changes.

Host installation: keep current working minute-17 cron intact.
Do NOT delete the randomly named private air-cron.* checkout referenced by
your current crontab. Keep the separate ~/.air-readonly-observer-v1 state
directory private. This patch never touches either, and never edits crontab.

Upload into private HOME (not public_html), unpack, verify checksums, run:
  bash install-owner-review.sh
The narrow installer checks protected staging and exact baseline hashes,
creates a private backup of only changed source files, and replaces only
AirOwnerObserver.php, App.php, admin-plus.js and admin.html. It does NOT
modify config, secrets, .htaccess, database, schema, production, cron or
customer behavior. A mismatched baseline stops without modifications.
Then open the existing staging admin in your authenticated owner session,
choose Integrations, and inspect the observation card. If snapshot is stale,
verify the existing cron and checkout before changing any schedule.
Live owner UI and freshness must be verified on the actual hosting account.
A separate, approved rollout would be needed before any legitimate customer
integration goes live. No transport or order dispatch is supplied here.

Offline verification: 28/28 private observer and access-control assertions on
both PHP 8.2.37 and 8.4.28; 8/8 UI-rendering assertions; 50/50 CGI HTTP/CLI
boundary and installation assertions on PHP 8.4; 102/102 prior application
integration, 34/34 fictional provider exercise and 20/20 adapter regression
checks on PHP 8.2. Installer fixture verified exact baseline rejection,
source replacement, backups, idempotence and no changes to the DB, private
config, .htaccess, observer state or referenced cron checkout. No provider
network used; actual authenticated hosting UI is not yet verified.
