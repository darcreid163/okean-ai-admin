# Documentation index

This directory contains current operating documents and dated historical evidence. Dated snapshots remain available for traceability, but only the current release audit and canonical GitHub tracker define the latest Beta status.

## Tariff catalogue policy

- [Active tariff catalogue and historical-record policy](TARIFF-CATALOGUE-POLICY.md) — the only active five-tier catalogue, retired aliases, historical entitlement compatibility and data-preservation rules.
- `tests/current-tariff-catalogue.php` is executed by Cloud CI to prevent stale active tariff definitions from returning.

## Current release authority

1. [Consolidated Beta Release Audit — 30 November 2026](RELEASE-AUDIT-2026-11-30.md) — current candidate and branch comparison, live read-only observations, exact-SHA CI evidence, release blockers, acceptance criteria and execution order.
2. [Issue #40](https://github.com/darcreid163/okean-ai-admin/issues/40) — canonical GitHub release tracker; reconcile it with the current audit before changing release status.
3. [Issue #212](https://github.com/darcreid163/okean-ai-admin/issues/212) — release freeze and mandatory acceptance contract.
4. [Issue #203](https://github.com/darcreid163/okean-ai-admin/issues/203) — Robokassa checkout-to-licence end-to-end acceptance.
5. [Issue #92](https://github.com/darcreid163/okean-ai-admin/issues/92) — real ChatGPT token expiry/reconnect qualification.
6. [Issue #233](https://github.com/darcreid163/okean-ai-admin/issues/233) — Windows file replacement qualification, conditional on Windows being a supported deployment target.
7. [Issue #261](https://github.com/darcreid163/okean-ai-admin/issues/261) — Native Local Owner fallback and dashboard quota reconciliation; implementation is in [PR #269](https://github.com/darcreid163/okean-ai-admin/pull/269), with deployment and live paired-site acceptance still separate.

## Current integration PRs

- [PR #269](https://github.com/darcreid163/okean-ai-admin/pull/269) — make Cloud the sole Native tariff, licence and quota authority; CI and live pairing acceptance are in progress.
- [PR #253](https://github.com/darcreid163/okean-ai-admin/pull/253) — Native + Cloud Core, tariffs, Robokassa and licence-delivery integration; merged into `main`.
- [PR #254](https://github.com/darcreid163/okean-ai-admin/pull/254) — earlier SECURITY.md-only reconciliation; its content is incorporated and expanded in #258; superseded by the merged #258.
- [PR #255](https://github.com/darcreid163/okean-ai-admin/pull/255) — OAuth discovery metadata aligned with the no-refresh-token / no-`offline_access` policy.
- [PR #256](https://github.com/darcreid163/okean-ai-admin/pull/256) — Native secret redaction for read responses and operation evidence.
- [PR #257](https://github.com/darcreid163/okean-ai-admin/pull/257) — refund/email-dispatch race protection.
- [PR #258](https://github.com/darcreid163/okean-ai-admin/pull/258) — consolidated Beta audit and documentation reconciliation.
- [PR #259](https://github.com/darcreid163/okean-ai-admin/pull/259) — preserve one-time licence reveal after a partial refund.
- [PR #260](https://github.com/darcreid163/okean-ai-admin/pull/260) — add PHP 8.5 compatibility qualification.
- [PR #264](https://github.com/darcreid163/okean-ai-admin/pull/264) — closed as superseded by #253; do not merge independently.

PRs #255, #256, #257, #258, #259 and #260 have been squash-merged into the PR #253 integration branch. PR #254 is superseded by merged #258. Older PR #264 (paired Cloud quota authority) has been closed as superseded; its newer signed-projection implementation and regression coverage are in #253. PR #253 remains Draft/open/unmerged; the candidate branch is 228 commits ahead and 0 behind `main`, and GitHub reports `mergeable:true`. The latest executable candidate SHA is `6c7c2c3e0efb86512faec84b6e551eef2a9f9417`. On this exact SHA, Native PHP 8.2–8.5, all four WordPress Smoke profiles, deterministic Native ZIP build, provenance verification and all three clean package install/boot profiles passed in Native run [46585293223](https://github.com/darcreid163/okean-ai-admin/actions/runs/46585293223); Cloud PHP 8.2–8.5 contracts, browser contracts and three WordPress upgrade/restore profiles passed in [46585293221](https://github.com/darcreid163/okean-ai-admin/actions/runs/46585293221); Secret History Scan passed in [46585293290](https://github.com/darcreid163/okean-ai-admin/actions/runs/46585293290). Native 2.1.18 and Cloud 0.3.13-dev candidate packages were downloaded and their embedded ZIP hashes and every provenance-manifest file hash independently verified. Three commits after the executable SHA modify documentation only; the final release audit records the exact evidence and artifact digests. The 16 November Beta readiness document is archived/superseded. External Robokassa Test Mode checkout-to-licence E2E, actual ChatGPT OAuth expiry/reconnect/revoke, independent security review and owner/legal publication remain open. The public Privacy Policy and Refund Policy pages are draft/sample templates and no published Terms of Service page was found in the read-only 30 Nov review; owner/legal review and publication are launch blockers. See the current audit for exact artifact hashes and remaining evidence.

## WordPress.org publication and legal documentation

- [WordPress.org publication plan](WORDPRESS-ORG-PUBLICATION-PLAN.md) — Native-only package boundaries, directory requirements, review risks and submission sequence.
- [WordPress.org readme draft](WORDPRESS-ORG-README-DRAFT.txt) — candidate 2.1.18 listing copy and external-service/data disclosures; placeholders must be completed.
- [Russian user guide — initial draft](USER-DOCUMENTATION-DRAFT-RU.md) — restored from `main`; review against the final UI before publication.
- [Privacy and data disclosure map](PRIVACY-AND-DATA-DISCLOSURE-DRAFT.md) — restored technical/legal inventory; not a published policy.
- [Legal compliance and licensing checklist](LEGAL-COMPLIANCE-CHECKLIST.md) — restored submission checklist; owner/legal evidence remains required.
- [English user guide draft](USER-GUIDE-EN-DRAFT.md) — install, site pairing, OAuth, safe operations, troubleshooting and deletion limitations.
- [Russian user guide draft](USER-GUIDE-RU-DRAFT.md) — русскоязычная инструкция по установке, подключению, безопасным операциям и удалению данных.
- [Privacy Policy draft](PRIVACY-POLICY-DRAFT-EN.md) — technical data flows, sealed idempotency responses, recipients, retention and legal placeholders.
- [Черновик политики конфиденциальности на русском](PRIVACY-POLICY-DRAFT-RU.md) — категории данных, передача в Cloud, хранение и удаление.
- [Terms of Service draft](TERMS-OF-SERVICE-DRAFT-EN.md) — hosted service terms, quotas, payments, refunds and consumer-law placeholders.
- [Черновик условий Cloud на русском](TERMS-OF-SERVICE-DRAFT-RU.md) — тарифы, квоты, оплата, возвраты и правовые условия.
- [Legal and licensing review](LEGAL-AND-LICENSING-REVIEW.md) — GPL inventory, WordPress.org policy, privacy, payments, security and support checklist.

**Publication warning:** these are internal drafts. Do not publish or submit them while placeholders remain or before owner/legal approval. The WordPress.org readme must be finalized from the exact Native release ZIP and validated with the official validator.

## Historical evidence

- This index was reconciled on 1 December 2026 against PR #253. The six documentation commits on `main` were reviewed file-by-file. Three missing drafts (Russian user guide, privacy/data-disclosure map and legal/licensing checklist) have been restored to the candidate branch. The overlapping publication plan and readme draft were compared; the candidate versions were retained because they contain newer product/release details, with remaining main-only publication-target guidance to be preserved in the plan. Root README differences are intentionally candidate-specific. The six documentation commits are now in the candidate branch ancestry via merge commit `0c7884777c1149f8eb35055ab7f90b2383c3f791`; compare reports 0 behind and `mergeable:true`. PR #253 remains Draft/open/unmerged.

- [Release Control — 18 November 2026](RELEASE-CONTROL-2026-11-18.md) — historical snapshot for PR #232; superseded by the 30 November audit.
- [Release Integration Status — 25 November 2026](RELEASE-INTEGRATION-STATUS-2026-11-25.md) — historical snapshot for the earlier PR #253 head; refresh exact SHAs and CI before relying on it.
- [ChatGPT connection contract addendum](CHATGPT-CONNECTION-CONTRACT-ADDENDUM-2026-11-18.md) — versioned protocol and OAuth contract history.
- [Repository security audit — 18 November 2026](REPOSITORY-SECURITY-AUDIT-2026-11-18.md) — historical visibility and secret-scan evidence.
- [Data flow](DATA-FLOW.md) and [data retention](DATA-RETENTION.md) — data boundaries, retention and uninstall behavior.
- [Public release readiness](PUBLIC-RELEASE-READINESS.md) — background gate reference; current status is governed by the 30 November audit.

## Documentation maintenance rules

- Update the consolidated audit and issue #40 whenever candidate HEAD, CI, artifact, release gate or live acceptance state changes.
- Keep historical dated evidence; add a prominent superseded notice rather than silently rewriting old test results.
- Keep protocol/security invariants in versioned contracts and ensure discovery metadata matches implementation.
- Never store tokens, passwords, private keys, production database dumps, customer data, payment credentials, licence keys or unredacted OAuth callback data in documentation or issues.
- Candidate-branch documents are proposals until their PR is reviewed and merged. No merge, tag, publication or deployment is implied by a green CI result.
- Use only the project's own Native plugin, Cloud Core and MCP Gateway for product operations and qualification. Do not route work through third-party competitor integrations.
