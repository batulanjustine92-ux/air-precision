# Air Precision V12 — staging acceptance & release handoff

**2026-12-22 21:57 PHT** · deployed code reported by owner: `d637e7092d93bf05953540b9d9e81919ae985152` · schema v7.

This document records the current state without changing the approved interface, app code, deployment branch, database or credentials.

## Verified

- The owner’s terminal confirmed the pinned V12 upgrade completed on protected staging and existing records were retained. The installation reported a private rollback backup.
- Groq CLI configuration reported enabled, valid key format, allowed host, cURL available, ready, private-sidecar storage. It explicitly reported `network_tested: false`. No key was disclosed.
- Independent unauthenticated HTTPS checks returned **401** at `/`, `/new-order`, `/orders`, `/admin`, `/admin/integrations` and `/api.php`. TLS verification completed successfully; the origin presents Basic authentication. The old archive and private configuration/sidecar URLs also returned 401; `/.git/config` returned 403. This confirms the observed external access gate, not the existence or absence of any protected files.
- Plain HTTP returned an edge challenge rather than an observable redirect. HTTPS-only enforcement must still be confirmed from the hosting settings.
- The exact candidate’s recorded local QA includes 560 backend/HTTP checks, 99 action regression checks, 33 record-scale checks, 286 light and 194 dark app checks, and 50 final responsive platform workflow checks. See [combined evidence](../release/tests/evidence/v12-combined-evidence.json) and [reference audit](v12-reference-audit.md). Those are local protected test results, not claims of authenticated live-host behavior.

## Current review links

- [Customer workspace](https://air-staging.suavetaps.xyz/)
- [New order](https://air-staging.suavetaps.xyz/new-order)
- [Orders](https://air-staging.suavetaps.xyz/orders)
- [Private administration](https://air-staging.suavetaps.xyz/admin)
- [Owner integrations](https://air-staging.suavetaps.xyz/admin/integrations)

These require the owner’s existing staging access. No owner passwords, provider credentials, or real payment records are needed for an outside developer’s source review.

## Outstanding acceptance / launch gates

| Area | Status / acceptance criteria |
|---|---|
| Actual mobile/customer/admin UI | Authenticated live review not possible from the unauthenticated session. Verify clean-route refresh, browser back/forward, role separation, dark/light, navigation, and pagination against the approved V12 layout. |
| Ari | Configured, no live network result yet. On staging choose Ari → Optional AI guidance → Getting started; verify a live answer or clear safe fallback. Only approved generic prompts may leave the app. |
| Staging security | Confirm HTTP redirects to HTTPS and secure cookies/headers; check protected-file permissions and repeat authenticated role/route acceptance. Keep Basic authentication enabled. |
| Catalog and operations | Existing manual creative services and catalog-management functionality verified locally. Owner supplies actual approved categories, service definitions, contacts and business terms. |
| Provider | New provider integration intentionally not included. Existing dedicated original-image renderer requires a separate, approved provider configuration and acceptance. No real purchase or provider dispatch has been tested. |
| Payments | Manual sample reference review exists. Real merchant checkout, webhooks, refunds, withdrawals and settlement require a legitimate payment integration, reconciliation and separate live-mode acceptance. |
| Identity and email | Verify real mail delivery, password recovery, owner security/MFA and any optionally chosen Google identity integration before launch. |
| Business policy and go-live | Approve terms/privacy/refund policies and service descriptions; create a separate production database and owner, rehearse backup/restore, confirm launch host and authorization. Never promote sandbox users, credits, or test data. |

## Change-control rule

Base all further work on the verified V12 commit and preserve the customer/admin designs and clean route contracts. Make focused changes on separate review branches; keep the pinned deployment candidate and existing staging database stable. Use only isolated synthetic accounts and approved legitimate-service fixtures for QA. Do not put credentials or customer data in commits or screenshots. A production launch is not approved by this staging acceptance.

See [deployment history and safeguards](../release/DEPLOY.md) for fuller operational details.
