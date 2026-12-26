AIR V15 | Customer-launch readiness (protected staging)
=======================================================
Adds owner-only on-demand "Launch readiness" in Admin > Integrations.
The eight protected staging checks cover schema/integrity/foreign keys,
active verified owner, local catalog structure, disabled external dispatch
and empty provider mapping/dispatch/refill tables, real manual-payment
configuration, sample deposit credits, sample order reservation/cancellation
release, and sample ledger exceptions. Checks read a consistent SQLite
snapshot, use query-only mode and restore the connection mode; no automatic
repairs, credits, orders, refunds, or pricing changes. No customer names,
email, payment references, credentials, provider identity or raw records
are returned. Counts cannot independently prove a real payment or fulfillment.
The card is on demand: check when needed rather than repeatedly scanning DB.

Six production requirements remain NOT VERIFIED even when all eight staging
checks pass: genuine permitted service scope/rights, contracted pricing and
currency/fees, business merchant settlement/refund process, business legal
terms/privacy/support, production security/backup/restore/monitoring, and a
separate owner release decision. No production unlock or provider-mapping
action is supplied. Fixed sample plan examples are original creative work
(caption, creative review, graphic concept), no actual provider service ID,
catalog imports, live rates, payments, automated engagement or dispatch.
The separate fictional customer checkout/wallet/order workflow was tested
through the real HTTP API using a disposable local database with .test
accounts and fictional payment references, only original creative deliverables.
No production data or provider account touched.

Run from private HOME outside every domain:
  bash install-v15-readiness.sh
Installer verifies exact previously installed V14 source, protected staging
and schema 8 before replacing four source files and adding one private class.
The database, config, .htaccess, live provider snapshot, private review
decisions, cron, production and existing order locks are not modified.
A private source backup is created; injected failure rollback was rehearsed.
Open authenticated staging Admin > Integrations > Launch readiness > Run
staging checks. Any "Review" result needs investigation, not automatic repair.
A passing rehearsal does not approve production or authorize real sales.

Verification: 29/29 new readiness and fictional journey assertions on both
PHP 8.2.37 and 8.4.28; 11/11 new UI rendering checks; 106/106 real CGI HTTP
and CLI boundaries including the full synthetic customer/payment/order
journey on PHP 8.4; previous 102/102 integration, 34/34 fictional exercise,
28/28 observer, 33/33 review queue, 20/20 adapter, 17/17 review UI and 8/8
observer UI checks passed on the prior test runtimes. Total 388 suite
checks (repeat runtime checks not double-counted), plus installer fixture
baseline, injected rollback, exact files, idempotence and preservation
tests. No live provider network calls or real transactions. Actual staging
readiness result remains to be verified by owner; legal/service/payment
requirements are explicitly unverified.
