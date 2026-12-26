#!/usr/bin/env bash
# Owner staging readiness patch, no provider or payment actions.
set -euo pipefail
umask 077
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
cd "$ROOT"
sha256sum -c V15-SHA256SUMS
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
for f in "$P/App.php" "$P/AirOwnerObserver.php" "$P/AirOwnerReviewQueue.php" "$W/admin-plus.js" "$W/admin.html" "$W/owner-review.css"; do [[ -f "$f" && ! -L "$f" ]] || exit 1; done
if [[ -f "$P/AirLaunchReadiness.php" && ! -L "$P/AirLaunchReadiness.php" ]] &&
 cmp -s App.php "$P/App.php" && cmp -s AirLaunchReadiness.php "$P/AirLaunchReadiness.php" &&
 cmp -s admin-plus.js "$W/admin-plus.js" && cmp -s admin.html "$W/admin.html" && cmp -s owner-review.css "$W/owner-review.css"; then
 echo "V15 readiness already installed; no changes."; exit 0
fi
[[ ! -e "$P/AirLaunchReadiness.php" && ! -L "$P/AirLaunchReadiness.php" ]] || { echo "Unexpected V15 source already exists; stopped."; exit 1; }
(cd "$D" && sha256sum -c "$ROOT/BASE-SHA256SUMS") || { echo "Installed V14 baseline differs. No changes."; exit 1; }
for f in App.php AirLaunchReadiness.php; do "$PHP_BIN" -l "$f" >/dev/null; done
B="$(mktemp -d "$H/air-v15-admin-backup.XXXXXX")"
cp -p "$P/App.php" "$W/admin-plus.js" "$W/admin.html" "$W/owner-review.css" "$B/"
atomic_install() {
 local src="$1" dst="$2" mode="$3" t
 t="$(mktemp "$(dirname "$dst")/.air-v15-install.XXXXXX")"
 if ! install -m "$mode" "$src" "$t" || ! mv -f "$t" "$dst"; then rm -f "$t"; return 1; fi
}
done_install=0
rollback() {
 if [[ "$done_install" == 0 ]]; then
   echo "Patch interrupted; restoring original source files." >&2
   atomic_install "$B/admin.html" "$W/admin.html" 644 || echo "Restore admin.html from backup." >&2
   atomic_install "$B/admin-plus.js" "$W/admin-plus.js" 644 || echo "Restore admin-plus.js from backup." >&2
   atomic_install "$B/owner-review.css" "$W/owner-review.css" 644 || echo "Restore owner-review.css from backup." >&2
   if atomic_install "$B/App.php" "$P/App.php" 600; then
     if [[ -f "$P/AirLaunchReadiness.php" && ! -L "$P/AirLaunchReadiness.php" ]] && cmp -s "$ROOT/AirLaunchReadiness.php" "$P/AirLaunchReadiness.php"; then rm -f "$P/AirLaunchReadiness.php"; fi
   else echo "Restore App.php from backup; new class retained." >&2; fi
 fi
}
trap rollback EXIT
atomic_install AirLaunchReadiness.php "$P/AirLaunchReadiness.php" 600
atomic_install App.php "$P/App.php" 600
atomic_install owner-review.css "$W/owner-review.css" 644
atomic_install admin-plus.js "$W/admin-plus.js" 644
atomic_install admin.html "$W/admin.html" 644
for f in AirLaunchReadiness.php App.php; do cmp -s "$f" "$P/$f"; done
for f in owner-review.css admin-plus.js admin.html; do cmp -s "$f" "$W/$f"; done
done_install=1
echo "AIR V15 launch-readiness review installed on protected staging. Backup: $B"
echo "Run the owner-only on-demand checks inside Admin > Integrations."
echo "No changes to cron, private review data, catalog, real payments, database or customer provider dispatch."
