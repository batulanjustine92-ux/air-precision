#!/usr/bin/env bash
# One narrow protected staging patch; no provider requests or cron modification.
set -euo pipefail
umask 077
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
cd "$ROOT"
sha256sum -c PATCH-SHA256SUMS
H="$(cd "$HOME" && pwd -P)"
D="$H/domains/air-staging.suavetaps.xyz"; P="$D/air-private"; W="$D/public_html"
for x in "$D" "$P" "$W"; do [[ -d "$x" && ! -L "$x" && "$(realpath "$x")" == "$x" ]] || { echo "Protected staging layout not verified; stopped."; exit 1; }; done
[[ -f "$P/config.php" && ! -L "$P/config.php" && -f "$W/.htaccess" && ! -L "$W/.htaccess" ]] || { echo "Protected staging config required; stopped."; exit 1; }
PHP_BIN="${PHP_BIN:-php}"
"$PHP_BIN" -d display_errors=0 -d log_errors=0 -r '
 try{$c=require $argv[1];$db=realpath($c["db"]??"");
 if(($c["mode"]??"")!=="sandbox"||($c["origin"]??"")!=="https://air-staging.suavetaps.xyz"||!$db||!str_starts_with($db,$argv[2]."/")||!is_file($db))exit(1);
 $d=new PDO("sqlite:".$db);$d->exec("PRAGMA query_only=ON");if((int)$d->query("PRAGMA user_version")->fetchColumn()!==8)exit(1);
 echo "Protected staging schema 8 verified (read only).\n";
 }catch(Throwable){exit(1);}
' "$P/config.php" "$P"
for f in "$P/App.php" "$W/admin-plus.js" "$W/admin.html"; do [[ -f "$f" && ! -L "$f" ]] || exit 1; done
# A successful prior installation is idempotent; never overwrite an unknown variant.
if [[ -f "$P/AirOwnerObserver.php" && ! -L "$P/AirOwnerObserver.php" ]] &&
 cmp -s App.php "$P/App.php" && cmp -s AirOwnerObserver.php "$P/AirOwnerObserver.php" &&
 cmp -s admin-plus.js "$W/admin-plus.js" && cmp -s admin.html "$W/admin.html"; then
 echo "Owner review patch already installed; no changes."; exit 0
fi
[[ ! -e "$P/AirOwnerObserver.php" && ! -L "$P/AirOwnerObserver.php" ]] || { echo "Existing observer source differs; stopped."; exit 1; }
(cd "$D" && sha256sum -c "$ROOT/BASE-SHA256SUMS") || { echo "Installed baseline differs. Nothing changed."; exit 1; }
"$PHP_BIN" -l AirOwnerObserver.php >/dev/null
"$PHP_BIN" -l App.php >/dev/null
"$PHP_BIN" -d display_errors=0 -d log_errors=0 -r '
 require $argv[1];$r=AirOwnerObserver::summary($argv[2],time());
 echo json_encode(["observer_state"=>$r["state"],"service_count"=>$r["catalog"]["service_count"]??null,"last_success_utc"=>$r["catalog"]["last_success_utc"]??null,
 "customer_dispatch_enabled"=>false,"customer_import_enabled"=>false],JSON_PRETTY_PRINT).PHP_EOL;
' "$ROOT/AirOwnerObserver.php" "$H/.air-readonly-observer-v1"
# Backup only the three changed original source files. No database/config/credential copy.
B="$(mktemp -d "$H/air-owner-review-backup.XXXXXX")"
cp -p "$P/App.php" "$B/App.php"
cp -p "$W/admin-plus.js" "$B/admin-plus.js"
cp -p "$W/admin.html" "$B/admin.html"
atomic_install() {
 local src="$1" dst="$2" mode="$3" t
 t="$(mktemp "$(dirname "$dst")/.air-observer-install.XXXXXX")"
 if ! install -m "$mode" "$src" "$t" || ! mv -f "$t" "$dst"; then rm -f "$t"; return 1; fi
}
done_install=0
rollback() {
 if [[ "$done_install" == 0 ]]; then
   echo "Patch incomplete; restoring original source files." >&2
   atomic_install "$B/admin.html" "$W/admin.html" 644 || echo "Restore admin.html manually from backup." >&2
   atomic_install "$B/admin-plus.js" "$W/admin-plus.js" 644 || echo "Restore admin-plus.js manually from backup." >&2
   # Remove the new class only after the original App.php was restored.
   if atomic_install "$B/App.php" "$P/App.php" 600; then
     if [[ -f "$P/AirOwnerObserver.php" && ! -L "$P/AirOwnerObserver.php" ]] && cmp -s "$ROOT/AirOwnerObserver.php" "$P/AirOwnerObserver.php"; then rm -f "$P/AirOwnerObserver.php"; fi
   else echo "Restore App.php manually from backup; new class retained." >&2; fi
 fi
}
trap rollback EXIT
# Class first, then dispatch, then frontend script/HTML. No database migrations.
atomic_install AirOwnerObserver.php "$P/AirOwnerObserver.php" 600
atomic_install App.php "$P/App.php" 600
atomic_install admin-plus.js "$W/admin-plus.js" 644
atomic_install admin.html "$W/admin.html" 644
cmp -s AirOwnerObserver.php "$P/AirOwnerObserver.php"
cmp -s App.php "$P/App.php"
cmp -s admin-plus.js "$W/admin-plus.js"
cmp -s admin.html "$W/admin.html"
done_install=1
echo "Owner review patch installed on protected staging. Backup: $B"
echo "Existing cron and observer directory unchanged. No live customer orders enabled."
