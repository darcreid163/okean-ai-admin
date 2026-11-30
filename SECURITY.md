# Security Policy

## Supported release line

Security fixes are prepared against the current public-beta candidate and the latest published commercial-beta baseline when practical. Historical development branches and superseded test artifacts are not security-supported release channels.

Current candidate (unreleased):
- WP AI Admin native: **2.1.18** (DB schema 25; build `2.1.18-native-rate-limit-hpos-v1-20261117`)
- WP AI Admin Cloud Core: **0.3.13-dev** (Gateway schema 4, derived from the recovered 0.3.11 baseline)

This candidate is not an approved production release. The active Draft integration is PR [#253](https://github.com/darcreid163/okean-ai-admin/pull/253), branch `codex/robokassa-paid-entitlements-reconciled`, based on `main`. The last fully qualified executable-code SHA is `1681bedf19194a01936a806350306b1b1464ea1b`. The latest separately requalified documentation-only HEAD at the time of this audit was `a00d3f6fc949e888f64aabde72574924d0bb10e6`; subsequent publication-documentation commits do not change executable source and are being requalified. PR #232 and its CI evidence are historical, not current release authority.

The active PR consolidates the approved daily tariff catalogue, Robokassa settlement and refund lifecycle, licence issuance/delivery, reconciliation, HPOS compatibility, OAuth refresh-grant restrictions and deterministic Native packaging. The implementation is present, but the real disposable-shop payment/email/activation E2E and other manual release gates below remain outstanding. Automated test doubles do not establish live gateway qualification.

Exact-HEAD CI for the earlier base candidate `ea7d9c89d308694e025a3419c66d62c334419c39` completed successfully on 25 November 2026:
- Native validation [45593426866](https://github.com/darcreid163/okean-ai-admin/actions/runs/45593426866): **SUCCESS**.
- Cloud Core validation [45593426801](https://github.com/darcreid163/okean-ai-admin/actions/runs/45593426801): **SUCCESS**.
- Secret history scan [45593426752](https://github.com/darcreid163/okean-ai-admin/actions/runs/45593426752): **SUCCESS**.

These runs qualify only the earlier base SHA for the configured CI suites. They do not qualify the current integrated candidate and do not constitute a completed penetration test, independent security review, real Robokassa/email-provider E2E, production approval or public release. PR #253 remains Draft/open/unmerged. The former PR #232 reference and its earlier CI run IDs are retained only in Git history, not as current candidate evidence.

Security and payment follow-ups [#255](https://github.com/darcreid163/okean-ai-admin/pull/255) (OAuth discovery), [#256](https://github.com/darcreid163/okean-ai-admin/pull/256) (read-response secret redaction), [#257](https://github.com/darcreid163/okean-ai-admin/pull/257) (refund/email race), [#259](https://github.com/darcreid163/okean-ai-admin/pull/259) (one-time key reveal after partial refund) and [#260](https://github.com/darcreid163/okean-ai-admin/pull/260) (PHP 8.5 qualification), plus consolidated audit #258, have been squash-merged into the PR #253 integration branch. PR #254 is superseded by #258. Exact executable-code qualification on `1681bedf19194a01936a806350306b1b1464ea1b` passed Native validation [46377171704](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171704), Cloud Core validation [46377171679](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171679) and Secret History Scan [46377171699](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171699). The following docs-only HEAD `a00d3f6fc949e888f64aabde72574924d0bb10e6` also passed Native [46377958036](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377958036), Cloud Core [46377958758](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377958758) and Secret History Scan [46377958104](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377958104). These runs do not complete manual Beta acceptance. Later documentation-only publication-pack changes are pending their own CI confirmation. The consolidated status and remaining acceptance gates are in [the 30 November Beta Release Audit](docs/RELEASE-AUDIT-2026-11-30.md).

The previous release-control documents [#40](https://github.com/darcreid163/okean-ai-admin/issues/40), [the 18 November release control](docs/RELEASE-CONTROL-2026-11-18.md) and [the documentation index](docs/README.md) are supporting/historical records; where their candidate or CI details differ, the current audit and exact-HEAD workflow runs above are authoritative.

Quota and per-object Batch accounting are implemented in Cloud Core, but production activation/account migration is a separate gate. Automatic money debits and auto-renewal remain disabled. Do not represent this candidate as a self-service paid service until the real Robokassa checkout-to-license acceptance passes.

Current repository visibility and scan limitations are recorded in [the 18 November repository security audit](docs/REPOSITORY-SECURITY-AUDIT-2026-11-18.md). Use the [documentation index](docs/README.md) to distinguish current release authority from historical snapshots.

## Current candidate and qualification status — 30 November 2026

- Canonical development repository: `darcreid163/okean-ai-admin`. The repository is **PUBLIC**; all branches, commits, PRs, workflow logs and artifacts must be treated as publicly disclosed.
- Native candidate: **2.1.18**, DB schema 25. Cloud Core candidate: **0.3.13-dev**, Gateway schema 4.
- Active integration: [PR #253](https://github.com/darcreid163/okean-ai-admin/pull/253), branch `codex/robokassa-paid-entitlements-reconciled`; OPEN, Draft and unmerged.
- Latest executable/test candidate: `59229a7d6454a01bbf2f51ef8c523a16a82ad86e`. The later audit-only branch head recorded in the PR description is `f1465deb2eeeb4b327a55eea297ae6b238210b85`.
- Last fully qualified executable-code baseline: `1681bedf19194a01936a806350306b1b1464ea1b`, with Native [46377171704](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171704), Cloud [46377171679](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171679) and Secret History Scan [46377171699](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171699) all successful. The documentation-only HEAD `a00d3f6fc949e888f64aabde72574924d0bb10e6` also passed Native [46377958036](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377958036), Cloud [46377958758](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377958758) and Secret History Scan [46377958104](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377958104).
- The newer executable candidate adds Local Owner Free 50/day enforcement and a disposable WordPress/MySQL 50/51 quota test. Exact-head CI for SHA `59229a7d6454a01bbf2f51ef8c523a16a82ad86e` has not been observed; earlier passing runs do not qualify it.
- Branch reconciliation is incomplete: 157 commits ahead / 6 behind `main`, GitHub reports `mergeable:false`; the six commits on `main` after the merge base are documentation-only, but overlapping README/publication documents differ. No force-push or merge into `main` was performed.
- Real Robokassa Test Mode checkout/callback/email/activation/refund E2E, external ChatGPT token expiry/reconnect, independent security review and owner/legal publication approval remain open. No production release or payment enablement is approved.

This candidate is not an approved production release. The release audit `docs/RELEASE-AUDIT-2026-11-30.md` and [Issue #40](https://github.com/darcreid163/okean-ai-admin/issues/40) are the current release-status sources. PR #232 and older CI evidence are historical only.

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
