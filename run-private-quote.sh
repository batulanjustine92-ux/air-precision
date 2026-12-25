#!/usr/bin/env bash
# Owner terminal only. Never deploy this folder into a web root.
set +x
set -euo pipefail
umask 077
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
PHP_BIN=${PHP_BIN:-php}
trap 'unset endpoint key service quantity cap' EXIT
if [[ ! -t 0 ]]; then echo "Run from your private interactive terminal."; exit 2; fi
echo 'AIR read-only quote preview: USD per 1,000. No order, no purchase, no database.'
read -r -s -p 'Private HTTPS API endpoint (hidden): ' endpoint; printf '\n'
read -r -s -p 'API key (hidden): ' key; printf '\n'
read -r -p 'Approved legitimate standard service ID: ' service
read -r -p 'Preview quantity (0 = service minimum): ' quantity
read -r -p 'Maximum intended USD spend for future pilot (e.g. 0.05): ' cap
printf '%s\n' "$endpoint" "$key" "$service" "$quantity" "$cap" | "$PHP_BIN" -d display_errors=0 -d log_errors=0 "$ROOT/quote.php"
