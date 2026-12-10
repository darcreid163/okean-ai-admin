# Security Policy

## Current release candidate and qualification status — 30 November 2026

- Canonical repository: `darcreid163/okean-ai-admin`, currently **PUBLIC**. Treat all commits, branches, PRs, workflow logs and artifacts as publicly disclosed; never commit secrets, customer data or production backups.
- Candidate: Native **2.1.18** (DB schema 25) and Cloud Core **0.3.13-dev** (Gateway schema 4).
- Integration PR: [#253](https://github.com/darcreid163/okean-ai-admin/pull/253), branch `codex/robokassa-paid-entitlements-reconciled`; OPEN, Draft, unmerged.
- Latest executable/test candidate: `59229a7d6454a01bbf2f51ef8c523a16a82ad86e`. Exact-head Native, Cloud Core and Secret History Scan results have not been returned for this SHA.
- Last fully qualified executable baseline: `1681bedf19194a01936a806350306b1b1464ea1b` — Native [46377171704](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171704), Cloud [46377171679](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171679) and Secret History Scan [46377171699](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171699) passed. Documentation-only HEAD `a00d3f6fc949e888f64aabde72574924d0bb10e6` separately passed Native [46377958036](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377958036), Cloud [46377958758](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377958758) and Secret History Scan [46377958104](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377958104).
- The newer candidate adds Local Owner Free 50/day enforcement and a disposable WordPress/MySQL 50/51 quota test. Current PR HEAD `a3f813fc9011a96502591abeeab2e49e61f3c5ba` has Native run [46418793500](https://github.com/darcreid163/okean-ai-admin/actions/runs/46418793500) queued, Cloud run [46418793521](https://github.com/darcreid163/okean-ai-admin/actions/runs/46418793521) pending and Secret History Scan [46418793533](https://github.com/darcreid163/okean-ai-admin/actions/runs/46418793533) queued. Earlier CI does not qualify these later changes.
- Branch reconciliation: the six documentation-only `main` commits were integrated into the candidate branch by merge commit `0c7884777c1149f8eb35055ab7f90b2383c3f791`; compare reports 0 behind and `mergeable:true`. PR #253 remains Draft/open/unmerged. No force-push or merge of the PR into `main` was performed.
- Real Robokassa Test Mode checkout/callback/email/activation/refund E2E, actual ChatGPT token expiry/reconnect, independent security review and owner/legal publication approval remain open. No production release or payment enablement is approved.

The candidate is not an approved production release. The [30 November Release Audit](docs/RELEASE-AUDIT-2026-11-30.md) and [Issue #40](https://github.com/darcreid163/okean-ai-admin/issues/40) are the current release-status sources. PR #232 and older CI evidence are historical only.

## Reporting a vulnerability

Do not publish credentials, OAuth codes, access/refresh tokens, paired site secrets, PKCE verifiers, private keys, full callback query strings, production database dumps, customer data or reproducible exploit details in a public issue.

Report a suspected vulnerability privately to the project owner/maintainer through the designated private support channel. Include:
- affected version/build;
- component and endpoint/tool;
- minimal reproduction steps;
- expected vs actual behavior;
- impact;
- sanitized logs/evidence;
- whether production data or credentials may have been exposed.

## Security model

WP AI Admin uses a fail-closed lifecycle:

READ → PLAN → SANDBOX → APPROVAL → APPLY → VERIFY → RECEIPT/PROOF → ROLLBACK

Production defaults:
- direct live writes disabled;
- human approval required;
- AI Lifecycle Control disabled unless an administrator explicitly enables it;
- Test Automation disabled unless an administrator explicitly enables a bounded session;
- site and installation identity preserved across normal upgrades;
- plugin deactivation disables automation modes;
- OAuth uses Authorization Code + PKCE S256 with explicit per-site selection; access tokens expire after 3600 seconds; refresh tokens are not issued, and the `refresh_token` grant plus `offline_access` scope are rejected;
- access is tenant/site/scope bound;
- site credentials and OAuth credentials are distinct;
- secrets are stored hashed or sealed where applicable;
- failed operations do not consume successful-action quota;
- create operations use a single-winner admission claim and are never retried blindly on an uncertain outcome.

## Sensitive information handling

Never log or intentionally expose:
- WordPress passwords or Application Passwords;
- raw MCP/site pairing credentials;
- OAuth access tokens (the current contract does not issue refresh tokens);
- authorization codes;
- PKCE verifiers;
- private keys;
- full OAuth callback URLs containing query parameters;
- database credentials;
- model-provider API keys;
- customer or order data outside the authorized tool response.

Sanitized error codes, hashes, operation IDs and timing information may be retained for audit and reconciliation.

## Security release gate

A public release must not be marked ready solely from unit tests. Required evidence includes:
- multi-tenant isolation;
- OAuth/replay/revoke boundaries, including behavior after real access-token expiry;
- release artifact provenance and SHA-256 correspondence;
- secret scanning of repository and artifacts;
- destructive-operation conflict protection, Verify and rollback;
- fresh install, upgrade, reactivation and paired restore;
- public onboarding checks;
- a final live acceptance against a disposable WordPress site.

CI infrastructure failures are treated separately from product test failures and both must be resolved before closing the release gate.

## Repository visibility and boundaries

`darcreid163/okean-ai-admin` is currently PUBLIC and is being used as the development CI repository for both Native and Cloud Core source. Treat every branch, PR, commit, Actions log and artifact as publicly disclosed. Never commit production credentials, server key material, OAuth secrets, payment credentials, customer information, private WordPress backups or database exports. A future visibility change does not retract downloaded copies, public forks or local clones. See `AGENTS.md` and `docs/REPOSITORY-BOUNDARIES.md`.
