#!/usr/bin/env bash
set -euo pipefail
umask 077
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
PHP_BIN=${PHP_BIN:-php}
PHP_BIN="$(command -v "$PHP_BIN")"
export PHP_BIN
"$PHP_BIN" -r '
if (PHP_SAPI !== "cli" || PHP_MAJOR_VERSION!==8 || PHP_MINOR_VERSION!==2 ||
    !extension_loaded("pdo_sqlite") || !extension_loaded("ctype") ||
    !function_exists("proc_open") || !function_exists("exec")) {
  fwrite(STDERR,"Need PHP 8.2 CLI, PDO SQLite, ctype, proc_open and exec. No tests ran.\n"); exit(2);
}
echo PHP_VERSION," | SQLite ",(new PDO("sqlite::memory:"))->query("select sqlite_version()")->fetchColumn(),PHP_EOL;
'
WORK="$(mktemp -d "$HOME/air-v132-host-test.XXXXXXXX")"
cat "$ROOT"/payload/part-*.b64 | base64 -d > "$WORK/fixture-only.zip"
(cd "$WORK" && sha256sum -c "$ROOT/SHA256SUMS")
unzip -q "$WORK/fixture-only.zip" -d "$WORK"
(cd "$WORK" && sha256sum -c "$ROOT/MANIFEST.txt")
(cd "$WORK" && bash run-offline-tests.sh) 2>&1 | tee "$WORK/host-results.txt"
printf '\nPASS: all offline suites finished. Private results: %s\n' "$WORK/host-results.txt"
