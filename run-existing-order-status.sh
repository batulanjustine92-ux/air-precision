#!/usr/bin/env bash
set +x
set -euo pipefail
umask 077
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
PHP_BIN=${PHP_BIN:-php}
trap 'unset endpoint key' EXIT
if [[ ! -t 0 ]]; then echo "Run from your private interactive terminal."; exit 2; fi
echo "AIR: read-only status + balance for your saved pilot receipt. No new order."
read -r -s -p "Same private HTTPS API endpoint (hidden): " endpoint; printf '\n'
read -r -s -p "Same dummy account API key (hidden): " key; printf '\n'
printf '%s\n' "$endpoint" "$key" | "$PHP_BIN" -d display_errors=0 -d log_errors=0 "$ROOT/order-status.php"
