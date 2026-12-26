AIR V15 | Protected staging security and recovery verification
==============================================================
This is an OWNER-RUN protected-staging audit and backup, not a deployment or
production release. It verifies the exact consolidated V15 runtime (36 source
files), schema 8, private credential/receipt/config/data-directory permissions,
public-root symlinks and suspicious filenames, the marked minute-17 cron line,
its exact pinned checkout, and the last valid provider observation's freshness.
Only counts and timestamps are printed; no provider account identity, key,
endpoint, private order, raw catalog, actual customer identity or balance.

Current independent signed-out HTTPS HEAD checks at 19:03 Manila Dec 26:
root, /admin, /api.php and /air-private/App.php all returned HTTP 401.
This supports the protected staging gate but is not a complete penetration
test or proof of production security.

Host run (private HOME outside web roots):
  bash verify-host-and-backup.sh
The script stops if the exact expected source or protected schema differs.
On a matching source it saves a private source-only backup including existing
staging .htaccess, snapshots SQLite into a NEW private backup location with
the previously tested backup helper, restores into a separate NEW disposable
SQLite file and compares schema objects plus exact logical table rows.
The disposable restore is removed only after successful comparison. The
original database, public source, configuration, review decisions, observer,
pilot receipt and cron remain in place and unchanged. No config secret is
copied. No provider network/API calls or purchases. Do not send the backup,
any config file, raw snapshot or receipt to anyone. Share the redacted terminal
summary only if desired. A permission or cron "review" finding is not repaired
automatically, and a verified backup is not a full off-host disaster plan.

IMPORTANT: keep the specific air-cron.* directory referenced by the hour's
minute-17 cron entry, even during cleanup. Do not target the old pilot state,
observer config or owner review state for deletion. This audit does not
relocate or reset them. Future stable path migration must be separate and
verified across one actual scheduled refresh before deleting the old checkout.

Remaining owner/production gates are genuine permitted service scope and
terms/rights, exact pricing/currencies and fee/settlement rules, merchant
payment and refunds, applicable reviewed legal/privacy/support terms,
production security and off-host recovery, and explicit release approval.
Eight staging checks do not establish any of these. The V15 source archive is
a staging reference, not a production launcher. No automated service import
or customer provider dispatch has been enabled.

Fixture validation on matching PHP 8.2.37: exact runtime drift stops backup;
marked/pinned cron is verified; private source and populated SQLite backup
restore compare passed (48 tables and 25 synthetic rows); a deliberate
logical row mutation was rejected. Original fixture DB, config, observer,
review decisions, pilot receipt and cron checkout unchanged. Actual host
backup and permission results remain pending owner execution.
