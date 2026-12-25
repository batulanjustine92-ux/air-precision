#!/bin/sh
# Only this protected fictional Air staging host, never the live domain.
set -eu
umask 077
D="$HOME/domains/air-staging.suavetaps.xyz"
P="$D/air-private"
W="$D/public_html"
R="$HOME/domains/suavetaps.xyz/air-precision.git"
S="${1:-}"
case "$S" in ''|*[!0123456789abcdef]*) echo "Supply the exact release commit." >&2; exit 1;; esac
test "${#S}" -eq 40
test -d "$R" && test -d "$W" && test -d "$P" && test -f "$P/config.php" && test -f "$P/App.php" && test -f "$W/api.php"
test "$(git --git-dir="$R" rev-parse --verify "$S^{commit}")" = "$S"
PHP_CMD="${PHP_BIN:-php}"
"$PHP_CMD" -r 'if(PHP_VERSION_ID<80200 || !extension_loaded("pdo_sqlite"))exit(1);'
DB=$("$PHP_CMD" -r '$c=require $argv[1];$p=realpath($argv[2]);$db=realpath($c["db"]??"");if(($c["mode"]??"")!=="sandbox"||($c["origin"]??"")!=="https://air-staging.suavetaps.xyz"||!$db||!$p||!str_starts_with($db,$p."/")||!is_file($db))exit(1);echo $db;' "$P/config.php" "$P")
test -n "$DB"
# Preserve existing authentication directives; never replace protected directory configuration.
test -f "$W/.htaccess" && test ! -L "$W/.htaccess" || { echo "Existing protected .htaccess required; stop without changes." >&2; exit 1; }
for path in admin dashboard services new-order bulk-orders compare orders wallet tickets account updates analytics activity rewards assistant reviews support login register forgot-password verify-email reset-password; do
 test ! -e "$W/$path" || { echo "Existing path conflicts with clean routes: $path" >&2; exit 1; }
done
B=$(mktemp -d "$D/air-v13-backup.XXXXXX")
mkdir -m 700 "$B/new-private" "$B/new-public" "$B/old-private" "$B/old-public"
cp -p "$W/.htaccess" "$B/old-public/.htaccess"
git --git-dir="$R" show "$S:release/routing.htaccess" > "$B/new-public/routing.htaccess"
# Strip only our own previous delimited route block; refuse unmatched markers.
awk '
  /^# BEGIN AIR CLEAN ROUTES$/ { if (block) exit 2; block=1; next }
  /^# END AIR CLEAN ROUTES$/ { if (!block) exit 2; block=0; next }
  !block { print }
  END { if (block) exit 2 }
' "$W/.htaccess" > "$B/new-public/base.htaccess"
cat "$B/new-public/routing.htaccess" "$B/new-public/base.htaccess" > "$B/new-public/.htaccess"

private="App.php SmmWorldAdapter.php SmmReadOnlyClient.php smm-readonly-check.php AriGroq.php ari-groq-config.php AirProviderExercise.php AdminAccounts.php AdminOperations.php AdminCatalog.php AdminFinance.php AdminBrand.php AdminRewards.php CreativeRenderer.php schema.sql migration-2.sql migration-3.sql migration-4.sql migration-5.sql migration-6.sql migration-7.sql migration-8.sql migrate.php install.php backup.php"
public="air.css air.js concierge.js admin-plus.js favicon.svg favicon.png index.html admin.html"
for f in $private; do
 git --git-dir="$R" show "$S:release/private/$f" > "$B/new-private/$f"
 if test -f "$P/$f"; then cp -p "$P/$f" "$B/old-private/$f"; fi
 case "$f" in *.php) "$PHP_CMD" -l "$B/new-private/$f" >/dev/null;; esac
done
for f in $public; do
 git --git-dir="$R" show "$S:release/public/$f" > "$B/new-public/$f"
 if test -f "$W/$f"; then cp -p "$W/$f" "$B/old-public/$f"; fi
done
# Independent SQLite backup first. No private config or credentials are copied into the public root.
"$PHP_CMD" "$B/new-private/backup.php" backup "$DB" "$B/air.sqlite"
echo "Verified private snapshot: $B"
# Migrate using the staged script and sibling SQL files; old code remains until migration succeeds.
"$PHP_CMD" "$B/new-private/migrate.php" "$P/config.php"
"$PHP_CMD" -r '$d=new PDO("sqlite:".$argv[1]);if((int)$d->query("PRAGMA user_version")->fetchColumn()!==8||$d->query("PRAGMA integrity_check")->fetchColumn()!=="ok"||$d->query("PRAGMA foreign_key_check")->fetch()!==false)exit(1);' "$DB"
# App.php last among private files, entry HTML last among public files.
for f in $private; do
 test "$f" = App.php || install -m 600 "$B/new-private/$f" "$P/$f"
done
install -m 600 "$B/new-private/App.php" "$P/App.php"
for f in $public; do install -m 644 "$B/new-public/$f" "$W/$f"; done
# Atomic rewrite rules addition without removing existing protection.
H=$(mktemp "$W/.air-route.XXXXXX")
cp -p "$W/.htaccess" "$H"
cat "$B/new-public/.htaccess" > "$H"
mv -f "$H" "$W/.htaccess"
echo "Air V13.1 read-only review files installed on protected staging; browser provider remains offline. Private backup: $B"
