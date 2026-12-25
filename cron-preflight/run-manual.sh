#!/usr/bin/env bash
set +x
set -euo pipefail
umask 077
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
[[ $# == 1 && ( "$1" == status || "$1" == catalog ) ]] || { echo "Use: bash run-manual.sh status|catalog"; exit 2; }
exec "${PHP_BIN:-php}" -d display_errors=0 -d log_errors=0 "$ROOT/preflight.php" "$1"
