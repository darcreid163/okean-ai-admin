# WP AI Admin — migration and runtime status

**PUBLICATION BLOCKED — NOT PUBLISHED.** Актуальность: 3 декабря 2026. Этот документ заменяет противоречивые исторические статусы в нижних разделах прежней версии. Старые отчёты и SHA сохранены в Git history и датированных документах; их старые тарифы, версии и результаты CI не являются текущей инструкцией.

## 1. Рабочий production baseline — read-only observation

- Site: https://wpaiadmin.ru/
- Native: **2.1.18**
- Cloud Core: **0.3.13-dev**
- WordPress: **7.1.5**
- PHP: **8.5.13**
- WooCommerce: **11.3.1**
- Elementor: **4.4.2**
- Theme: Woodmart Child 1.0.0
- Gateway: enabled
- Cloud Gateway DB schema: **4**
- Active server entitlement: **PRO++ / businesspro**, scheme **tariffs_v3**, **10,000 actions per UTC day**
- Runtime health: DB, REST, HTTPS, uploads, WooCommerce, Elementor and plugin diagnostics reported OK.
- Native runtime reports 44 registered commands, 36 handlers, no missing handlers; direct live-write execution is false and human approval is required.

This is the compatibility baseline. The read-only audit did not deploy files, change options, mutate licences, reset quotas or run database migrations. Installed PHP file hashes are not verified; the remote file interface does not expose plugin source directories.

## 2. Current GitHub integration candidate

- Canonical repository: darcreid163/okean-ai-admin (PUBLIC).
- Default branch: main; current baseline commit observed: 5b2f0508c5eb68846009e17d5d18455a5aa10097.
- Current integration PR: [#282](https://github.com/darcreid163/okean-ai-admin/pull/282).
- Branch: integration/cloud-free-native-diagnostics-20261203.
- Native candidate: **2.1.19**, DB schema 25.
- Cloud Core candidate: **0.3.13-dev**, Gateway schema 4.
- PR #282 remains Draft/open and has not been merged or deployed.
- The candidate includes Cloud FREE entitlement provisioning, safe diagnostics, admin-only operator bootstrap, Native Cloud-only entitlement/quota enforcement, external REST read-only restrictions, Agent write restrictions, Cloud Gateway dispatch authorization, fresh WooCommerce rollback snapshots and migration compatibility tests.
- Exact-head CI on qualified source/package SHA `471d744f46724ab3e955fde3f445ca6a579b19f9` passed: Native validation, Cloud Core validation and Secret History Scan. Native ZIP build/provenance and installation matrix on WordPress 7.0.6/PHP 8.3, latest/PHP 8.3 and latest/PHP 8.5 also passed. Native Build ID: `2.1.19-cloud-authority-v3-20261203`. Subsequent branch commits contain documentation-only updates and do not alter the qualified Native/Cloud source or package.

PR #253 and #268 are merged into main. PR #279, #267, #269, #270, #271, #280 and #281 are closed unmerged; accepted changes are consolidated or intentionally superseded in #282. #269 Cloud-only Native hardening and #280 rollback freshness fix are integrated. Role-based revocation from #280 is intentionally excluded because every registered user must retain FREE independent of WordPress role; explicit revocation marker is honoured. PR #266 remains a separate optional i18n effort.

## 3. Canonical tariff and entitlement rules

The only active Cloud catalogue is tariffs-v5-20261123, scheme tariffs_v3:

| Plan | Stable slug | Actions / UTC day | Monthly | Annual | Sites |
|---|---|---:|---:|---:|---:|
| Free | free | 50 | 0 ₽ | — | 1 |
| Daily | daily | 500 | 899 ₽ | 9,999 ₽ | 1 |
| Pro | pro | 2,000 | 1,499 ₽ | 16,999 ₽ | 1 |
| PRO+ | business | 5,000 | 3,999 ₽ | 46,999 ₽ | 5 |
| PRO++ | businesspro | 10,000 | 8,999 ₽ | 105,999 ₽ | 50 |

Rules:
- Cloud Core is the only authority for plan, licence, quota, balance and paid entitlement.
- Every newly registered WordPress user receives a server-issued, lifetime FREE licence with 50 actions/day immediately; no beta allowlist or manual beta approval is required.
- Paid licences are issued only after verified payment settlement or explicit owner/admin issuance.
- Repeated FREE provisioning must preserve a valid active paid licence.
- Native has no local plan catalogue, Local Owner licence or local quota fallback. No fresh signed Cloud entitlement means unknown and fail-closed for billable actions.
- Historical payment, licence, activation, quota ledger and audit evidence must be preserved.
- tariffs_v3 production accounts/licences must not be rewritten by retired-scheme cutover. The regression test in PR #282 explicitly models an active PRO++ tariffs_v3 account and linked licence.
- wpai_gateway_quota_cutover_v1 was absent in the observed production options. Do not trigger this migration automatically or assume it has run.

Canonical policy: wp-ai-admin-cloud/config/plans.json. Read [TARIFF-CATALOGUE-POLICY.md](docs/TARIFF-CATALOGUE-POLICY.md) before changing any plan or migration.

## 4. Migration and recovery rules

1. Never create a second WordPress installation or database for the user's existing lab; use the existing disposable environment when available.
2. Never deploy from a branch or stale ZIP. Build from the exact reviewed commit and verify provenance + SHA-256.
3. Before any database migration, capture a verified backup and test restore in a disposable copy.
4. Only migrate known retired schemes/aliases under an explicit, idempotent and audited rule. Unknown slugs fail closed and require operator reconciliation.
5. Preserve site registration IDs, installation IDs, pairing identity, sealed tokens, OAuth clients/grants, wrapped Cloud keys, signing identity, licence keys/hashes, activation history, payment references and historical balances.
6. Never rotate or regenerate existing Cloud vault/signing keys during routine bootstrap or upgrade.
7. Do not overwrite an active paid licence with a FREE baseline.
8. Do not reset or rewrite a current tariffs_v3 PRO++ account or licence as part of legacy migration.
9. Do not perform production actions without separate explicit approval.

## 5. Remaining acceptance gates

- Exact-head Native + Cloud Core + Secret History Scan are green on `471d744f46724ab3e955fde3f445ca6a579b19f9`; Native ZIP provenance and install matrix also passed.
- Disposable WordPress package install, activation, upgrade and backup-restore tests on the exact candidate ZIP.
- Two-account FREE onboarding and tenant isolation.
- Existing PRO++ account pairing, signed projection, quota, tool catalog and no-local-fallback acceptance.
- OAuth PKCE, expired access token, reconnect and revocation; no refresh-token grant and no offline_access.
- Cloud MCP write dispatch through sandbox → human approval → apply → verify → receipt/rollback; direct external REST and Agent writes blocked.
- Robokassa Test Mode checkout, signed callback, payment ledger, licence issuance, one-time reveal, email retry, partial/full refunds and duplicate/out-of-order callbacks.
- Elementor/Gutenberg/WooCommerce/Media/Menu operations, rollback conflict protection and HPOS acceptance.
- Independent security review, legal/privacy review, final support/refund/retention/subprocessor disclosures.
- WordPress.org readme validator and final Native-only package review.

## 6. Operational boundaries

- Production wpaiadmin.ru and okean.market are not disposable QA environments.
- Do not merge PR #282, publish tags/releases, deploy packages, enable live payment acceptance, or mutate production accounts/quotas without separate approval. PR #282 remains Draft pending manual staging/live acceptance.
- Keep major feature work frozen until QA and release gates are complete.
- The full dated evidence archive remains in docs; use [docs/README.md](docs/README.md) for navigation and [Release Audit 2026-12-03](docs/RELEASE-AUDIT-2026-12-03.md) for the current consolidated assessment.
