#!/usr/bin/env bash
# Checks and backup are restricted to owner-operated protected AIR staging.
# Does not deploy, repair, chmod live paths, update cron or contact provider.
set -euo pipefail
set +x
umask 077
export LC_ALL=C
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
cd "$ROOT"
sha256sum -c AUDIT-SHA256SUMS
H="$(cd "$HOME" && pwd -P)"
D="$H/domains/air-staging.suavetaps.xyz"; P="$D/air-private"; W="$D/public_html"
for x in "$D" "$P" "$W"; do [[ -d "$x" && ! -L "$x" && "$(realpath "$x")" == "$x" ]] || { echo "Protected staging layout unverified; stopped."; exit 1; }; done
[[ -f "$P/config.php" && ! -L "$P/config.php" && -f "$W/.htaccess" && ! -L "$W/.htaccess" ]] || exit 1
PHP_BIN="${PHP_BIN:-php}"
DB=$("$PHP_BIN" -d display_errors=0 -d log_errors=0 -r '
 try{$c=require $argv[1];$raw=$c["db"]??"";$db=realpath($raw);
 if(($c["mode"]??"")!=="sandbox"||($c["origin"]??"")!=="https://air-staging.suavetaps.xyz"||!$db||is_link($raw)||!str_starts_with($db,$argv[2]."/")||!is_file($db))exit(1);
 $d=new PDO("sqlite:".$db);$d->exec("PRAGMA query_only=ON");if((int)$d->query("PRAGMA user_version")->fetchColumn()!==8)exit(1);echo $db;
 }catch(Throwable){exit(1);}
' "$P/config.php" "$P")
[[ -n "$DB" ]] || exit 1
echo "Protected staging schema 8 confirmed."
# Exact known runtime baseline, not config, auth files or actual provider secrets.
(cd "$D" && sha256sum -c "$ROOT/STAGING-RUNTIME-SHA256SUMS") || { echo "Source drift; no backup made. Review reported filenames first."; exit 1; }
echo "Runtime baseline matches consolidated V15."
# Report permissions and web-root indicators; never modify or display secret files.
private_mode_ok() {
 local x="$1" expected="$2"
 [[ -e "$x" && ! -L "$x" && "$(stat -c %a "$x")" == "$expected" ]]
}
perm_issues=0
for f in "$P/config.php" "$DB" "$H/.air-readonly-observer-v1/config.json" "$H/.air-owner-one-order-pilot-v1/pilot.sqlite"; do
 if ! private_mode_ok "$f" 600; then perm_issues=$((perm_issues+1)); fi
done
for f in "$P" "$H/.air-readonly-observer-v1" "$H/.air-owner-one-order-pilot-v1"; do
 if ! private_mode_ok "$f" 700; then perm_issues=$((perm_issues+1)); fi
done
if [[ -e "$H/.air-owner-catalog-review-v1" ]]; then
 private_mode_ok "$H/.air-owner-catalog-review-v1" 700 || perm_issues=$((perm_issues+1))
 if [[ -e "$H/.air-owner-catalog-review-v1/decisions.json" ]]; then
   private_mode_ok "$H/.air-owner-catalog-review-v1/decisions.json" 600 || perm_issues=$((perm_issues+1))
 fi
fi
web_links=$(find "$W" -type l -print | wc -l)
web_sensitive=$(find "$W" -type f \( -iname '*.sqlite' -o -iname '*.sqlite3' -o -iname '*.db' -o -iname '*.sql' -o -iname '*.bak' -o -iname '*.pem' -o -iname '*.key' -o -iname '.env*' -o -iname 'config.php' \) -print | wc -l)
web_git=$(find "$W" -type d -name .git -print | wc -l)
echo "Private-path permission issues: $perm_issues; public symlinks: $web_links; suspicious public files: $web_sensitive; public Git directories: $web_git."
# Check only the marked cron, no output of unrelated jobs or saved credentials.
cron_state=review
if cronline=$(/usr/bin/crontab -l 2>/dev/null | grep -F '# AIR_READONLY_CATALOG_V1'); then
 if [[ $(printf '%s\n' "$cronline" | wc -l) == 1 ]]; then
   prefix="17 * * * * umask 077; HOME=$H /usr/local/php82/bin/php -d display_errors=0 -d log_errors=0 "
   suffix="/preflight.php catalog > $H/.air-readonly-observer-v1/last-cron-run.json 2>&1 # AIR_READONLY_CATALOG_V1"
   if [[ "$cronline" == "$prefix"*"$suffix" ]]; then
     cpath=${cronline#"$prefix"}; cpath=${cpath%"$suffix"}
     case "$cpath" in
       "$H"/air-cron.*/cron-preflight)
         if [[ -d "$cpath" && ! -L "$cpath" && "$(realpath "$cpath")" == "$cpath" ]] &&
            [[ "$(git -C "$cpath" rev-parse HEAD 2>/dev/null)" == 14d93665442ceaa194a15d097534ce05e32e1678 ]] &&
            git -C "$cpath" diff --quiet HEAD -- . &&
            (cd "$cpath" && sha256sum -c PREFLIGHT-SHA256SUMS >/dev/null 2>&1); then cron_state=verified; fi;;
     esac
   fi
 fi
fi
echo "Hourly read-only cron and pinned checkout: $cron_state (never removed or changed)."
"$PHP_BIN" -d display_errors=0 -d log_errors=0 -r '
 require $argv[1];$r=AirOwnerObserver::summary($argv[2],time());
 echo json_encode(["observer_state"=>$r["state"],"last_success_utc"=>$r["catalog"]["last_success_utc"]??null,
 "service_count"=>$r["catalog"]["service_count"]??null,"consecutive_failures"=>$r["catalog"]["consecutive_failures"]??null],JSON_PRETTY_PRINT).PHP_EOL;
' "$P/AirOwnerObserver.php" "$H/.air-readonly-observer-v1"
# New private directory and consistent SQLite copy; never overwrite live DB.
B="$(mktemp -d "$H/air-v15-recovery.XXXXXX")"
mkdir -m 700 "$B/source"
while read -r hex relative; do
 case "$relative" in air-private/*|public_html/*) ;; *) exit 1;; esac
 [[ "$relative" =~ ^[A-Za-z0-9_./-]+$ && ! "$relative" =~ (^|/)\.\.(/|$) && -f "$D/$relative" && ! -L "$D/$relative" ]] || exit 1
 mkdir -p "$B/source/$(dirname "$relative")"
 install -m 600 "$D/$relative" "$B/source/$relative"
done < "$ROOT/STAGING-RUNTIME-SHA256SUMS"
(cd "$B/source" && sha256sum -c "$ROOT/STAGING-RUNTIME-SHA256SUMS" >/dev/null)
install -m 600 "$W/.htaccess" "$B/source/staging.htaccess"
"$PHP_BIN" "$P/backup.php" backup "$DB" "$B/staging-backup.sqlite"
"$PHP_BIN" "$P/backup.php" restore-check "$B/staging-backup.sqlite" "$B/disposable-restore.sqlite"
"$PHP_BIN" "$ROOT/verify-restore.php" "$B/staging-backup.sqlite" "$B/disposable-restore.sqlite"
# Remove only the just-created rehearsal copy after successful verification.
rm -f "$B/disposable-restore.sqlite"
(cd "$B" && sha256sum staging-backup.sqlite > BACKUP-SHA256SUMS && sha256sum -c BACKUP-SHA256SUMS)
echo "STAGING BACKUP + ISOLATED RESTORE VERIFIED."
echo "Private source and DB backup: $B"
echo "No config secrets copied. Observer, review decisions, pilot receipt, cron and live database preserved in place."
echo "Production security, merchant, lawful catalog and launch remain unverified."
