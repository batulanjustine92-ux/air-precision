#!/usr/bin/env bash
# Protected staging owner workflow only. No real provider request or cron change.
set -euo pipefail
umask 077
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
cd "$ROOT"
sha256sum -c V14-SHA256SUMS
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
for f in "$P/App.php" "$P/AirOwnerObserver.php" "$W/admin-plus.js" "$W/admin.html"; do [[ -f "$f" && ! -L "$f" ]] || exit 1; done
if [[ -f "$P/AirOwnerReviewQueue.php" && ! -L "$P/AirOwnerReviewQueue.php" && -f "$W/owner-review.css" && ! -L "$W/owner-review.css" ]] &&
 cmp -s App.php "$P/App.php" && cmp -s AirOwnerObserver.php "$P/AirOwnerObserver.php" && cmp -s AirOwnerReviewQueue.php "$P/AirOwnerReviewQueue.php" &&
 cmp -s admin-plus.js "$W/admin-plus.js" && cmp -s admin.html "$W/admin.html" && cmp -s owner-review.css "$W/owner-review.css"; then
 echo "V14 owner workflow already installed; no changes."; exit 0
fi
[[ ! -e "$P/AirOwnerReviewQueue.php" && ! -L "$P/AirOwnerReviewQueue.php" && ! -e "$W/owner-review.css" && ! -L "$W/owner-review.css" ]] || { echo "Unexpected V14 files already exist; stopped."; exit 1; }
(cd "$D" && sha256sum -c "$ROOT/BASE-SHA256SUMS") || { echo "Installed owner-review baseline differs. No changes."; exit 1; }
for f in App.php AirOwnerObserver.php AirOwnerReviewQueue.php; do "$PHP_BIN" -l "$f" >/dev/null; done
# Verify candidate parser against real stored evidence ONLY, without exposing rows or credentials.
"$PHP_BIN" -d display_errors=0 -d log_errors=0 -r '
 class AirError extends RuntimeException {public function __construct(string $m,public int $status=400){parent::__construct($m);}}
 try{require $argv[1];require $argv[2];$r=(new AirOwnerReviewQueue($argv[3]))->page([]);
 echo json_encode(["catalog_snapshot"=>$r["snapshot_freshness"],"last_success_utc"=>$r["last_success_utc"],"rows_available"=>$r["total"],
 "review_counts"=>$r["review_counts"],"customer_import_enabled"=>false,"customer_dispatch_enabled"=>false],JSON_PRETTY_PRINT).PHP_EOL;
 }catch(Throwable){echo "Private catalog preflight unavailable. No files installed.\n";exit(1);}
' "$ROOT/AirOwnerObserver.php" "$ROOT/AirOwnerReviewQueue.php" "$H"
B="$(mktemp -d "$H/air-v14-admin-backup.XXXXXX")"
cp -p "$P/App.php" "$P/AirOwnerObserver.php" "$W/admin-plus.js" "$W/admin.html" "$B/"
atomic_install() {
 local src="$1" dst="$2" mode="$3" t
 t="$(mktemp "$(dirname "$dst")/.air-v14-install.XXXXXX")"
 if ! install -m "$mode" "$src" "$t" || ! mv -f "$t" "$dst"; then rm -f "$t"; return 1; fi
}
done_install=0
rollback() {
 if [[ "$done_install" == 0 ]]; then
   echo "Patch interrupted; restoring original source files." >&2
   if atomic_install "$B/admin.html" "$W/admin.html" 644; then
     if [[ -f "$W/owner-review.css" && ! -L "$W/owner-review.css" ]] && cmp -s "$ROOT/owner-review.css" "$W/owner-review.css"; then rm -f "$W/owner-review.css"; fi
   else echo "Restore admin.html from backup; CSS retained." >&2; fi
   atomic_install "$B/admin-plus.js" "$W/admin-plus.js" 644 || echo "Restore admin-plus.js from backup." >&2
   if atomic_install "$B/App.php" "$P/App.php" 600; then
     if [[ -f "$P/AirOwnerReviewQueue.php" && ! -L "$P/AirOwnerReviewQueue.php" ]] && cmp -s "$ROOT/AirOwnerReviewQueue.php" "$P/AirOwnerReviewQueue.php"; then rm -f "$P/AirOwnerReviewQueue.php"; fi
   else echo "Restore App.php from backup; new class retained." >&2; fi
   atomic_install "$B/AirOwnerObserver.php" "$P/AirOwnerObserver.php" 600 || echo "Restore AirOwnerObserver.php from backup." >&2
 fi
}
trap rollback EXIT
atomic_install AirOwnerObserver.php "$P/AirOwnerObserver.php" 600
atomic_install AirOwnerReviewQueue.php "$P/AirOwnerReviewQueue.php" 600
atomic_install App.php "$P/App.php" 600
atomic_install owner-review.css "$W/owner-review.css" 644
atomic_install admin-plus.js "$W/admin-plus.js" 644
atomic_install admin.html "$W/admin.html" 644
for f in AirOwnerObserver.php AirOwnerReviewQueue.php App.php; do cmp -s "$f" "$P/$f"; done
for f in owner-review.css admin-plus.js admin.html; do cmp -s "$f" "$W/$f"; done
done_install=1
echo "AIR V14 owner workflow installed on protected staging. Backup: $B"
echo "Existing cron, private provider snapshot, configuration and database unchanged. Customer imports and live ordering remain disabled."
