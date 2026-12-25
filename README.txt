AIR — Private USD Pilot Quote Preview
25 December 2026

Owner confirmed provider base currency USD and rates per 1,000 units; displayed/alternate currencies are separate. This standalone owner-terminal preview reads services and balance ONLY. No add/order/status/refill/cancel action is implemented, and V13.4 live order transport stays disabled. No database, catalog import, app configuration, deployment or payment. No identity/API key is stored or sent to Dot; the owner enters the private HTTPS endpoint and API key locally using concealed prompts. The script sends the key only to the owner-selected, TLS-validated HTTPS endpoint with exact hostname and public IPv4 pin. No redirects, no proxies, no retry.

The quote reports numbers only: USD per 1,000, minimum/maximum, preview quantity (0 = the selected service minimum), estimated USD debit, intended maximum spend, and whether provider balance covers the estimate and total available balance is within the cap. No available balance amount, provider name/endpoint, service ID, key or destination is reported. The total balance cap is still not a provider-enforced price lock: no-overdraft/non-credit funding must be verified privately before any actual purchase.

Run from an owner-only private terminal/folder, never public_html:
  bash run-private-quote.sh
PHP 8.2 or 8.4 64-bit CLI and cURL are required for live read-only mode.
Provide the selected legitimate standard service ID as shown in your provider account, and intended quantity (0 previews the minimum; this does NOT place an order). Select an intended USD maximum spend for review. The script accepts only standard Default services and USD; any unsupported or ambiguous contract fails closed. Paste only the resulting JSON summary if desired.

Validated on PHP 8.2.37 and 8.4.28: 22/22 offline fixture tests on each, including exact ceiling calculation, minimum/maximum, cap, non-USD rejection, invalid/duplicate service, credential echo, malformed/error/oversized response, timeout, redirect, and no write actions. Actual provider HTTP was NOT run by Dot; this code has no write action and no ability to order. Test with php test-quote.php (no network). No host changes, no real orders, no funds charged.

The earlier V13.4 pilot remains hard locked. A future real order requires private activation review and exact authorized service/destination/quantity/amount. This file does not grant that approval.
