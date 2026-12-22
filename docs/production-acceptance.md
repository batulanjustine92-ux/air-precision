# Air production release acceptance

**Goal:** one functional production release, not another demo. Keep the current approved public frontend and private host beta available while working on the release candidate. Do not modify Suave or any existing database.

## Integrated production build (before final migration)

| Area | Required acceptance |
|---|---|
| Customer access | Public landing; real registration/login with server-managed sessions, verified identity, recovery, secure logout and throttling; independently scoped staff roles. |
| Catalog and requests | Real, approved legitimate creative and marketing services, validated pricing, request intake, delivery/revision workflow, order history, cancellation/refund rules and status. |
| Account and support | Saved profile/preferences, request-linked support, real internal notifications and customer-visible history, authorized staff access. |
| Wallet and payments | Sandbox gateway or owner-approved manual reconciliation flow; immutable server-side accounting, no duplicate credits, authenticated webhook if applicable, failed payments and refund reconciliation. |
| Business administration | Catalog, pricing, accounts, request queues, support, reports, audit, least privilege and explicit staff onboarding. |
| Public site | Approved responsive visual design including customer navigation, public information, real policies, no invented reviews or promotional statistics. |
| Data and operations | Versioned schema migrations, private database/configuration, backups and tested restore, privacy and retention, logging without credentials, secrets outside Git, health and rollback procedures. |
| Acceptance | Run combined browser/HTTP and database regression tests against production-like staging, including mobile/desktop, keyboard/navigation, access controls, refresh/persistence, failures and recovery. No mock test can substitute for production-like tests. |

## Owner decisions required before enabling live transactions

- Actual initial service catalog and human-deliverable fulfillment process; approved prices, customer policies and cancellation/revision terms.
- Payment method / merchant provider and authorized sandbox setup, if taking online payments. No live credentials in chat or Git.
- Final domain, production database provisioning and release approval. Existing database slots are occupied; no unrelated databases may be altered.
- Production identity provider (if using Google sign-in, a separate Air OAuth configuration with approved redirect URI). Never reuse the staging directory password for customer or staff identity.

## Release sequence

1. Create and test production-capable candidate separately from synthetic staging lab. Keep real checkout and external fulfillment disabled by default.
2. Complete all acceptance lines and record reproducible results, with known limitations explicitly marked.
3. Provide one consolidated acceptance build rather than a sequence of individual feature uploads.
4. Review release candidate and target, securely configure production runtime, take and verify backups, then migrate once with rollback. No main-branch deployment or live payment processing before approval.

Verified foundation: [protected beta verification](beta-verification.md). 33/33 combined server checks and 35/35 local checks passed; browser acceptance remains pending. The diagnostic retirement is prepared on staging-deploy only. This document defines release gates; it does not imply that production features are implemented.
