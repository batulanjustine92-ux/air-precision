#!/usr/bin/env bash
set +x
set -euo pipefail
umask 077
[[ -t 0 ]] || { echo "Private interactive terminal required."; exit 2; }
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
echo "Read-only observer setup. Stores credentials locally in a private 0600 file."
echo "No schedule, no HTTP during setup, no order. Use the SAME dummy account."
read -r -p "Type STORE READ ONLY to create private configuration: " confirm
[[ "$confirm" == "STORE READ ONLY" ]] || { echo "Aborted."; exit 2; }
trap 'unset endpoint key' EXIT
read -r -s -p "Same private HTTPS endpoint (hidden): " endpoint; printf '\n'
read -r -s -p "Same private API key (hidden): " key; printf '\n'
printf '%s\n' "$endpoint" "$key" | "${PHP_BIN:-php}" -d display_errors=0 -d log_errors=0 "$ROOT/preflight.php" setup
