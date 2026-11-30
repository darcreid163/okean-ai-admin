# WP AI Admin — consolidated Beta release audit

**Audit date:** 30 November 2026  
**Status:** INTEGRATED EXECUTABLE-CODE CI PASS / AUTOMATED TENANT, HPOS, RATE-LIMIT, UNINSTALL AND ARTIFACT GATES PASS / EXTERNAL ACCEPTANCE PENDING  
**Canonical development repository:** `darcreid163/okean-ai-admin`  
**Canonical integration candidate:** PR [#253](https://github.com/darcreid163/okean-ai-admin/pull/253)  
**Candidate branch:** `codex/robokassa-paid-entitlements-reconciled`  
**Current PR #253 branch HEAD:** `f66ece837fedb2143576a1b64efab1e7bdb5f9e3` (documentation-only commits after the last fully completed Native + Cloud executable-code qualification SHA `b39eea758de3c87bc330325d011e3d0713563df1`).  
**Main base:** `32fa28ca2edb3e66dbdc2c24fde09fe36e49237f`

> This is the current consolidated audit snapshot. It supersedes the release-status conclusions in earlier dated snapshots, but does not erase their historical evidence. Re-run checks before treating any SHA or CI result as current after the candidate changes.

## 1. Executive decision

WP AI Admin is a technically substantial Beta candidate. Native 2.1.18 and Cloud Core 0.3.13-dev are installed on the two registered live WordPress sites, the Cloud Gateway returns a 128-tool catalog for each, and read-only Native calls succeed. No live production writes were performed. The last fully completed Native + Cloud + Secret History Scan qualification for executable code is SHA `b39eea758de3c87bc330325d011e3d0713563df1`; subsequent branch commits are documentation-only.

**The project is not yet approved for public release or paid self-service.** The remaining blockers are integrated exact-head qualification and real external acceptance: Robokassa checkout-to-entitlement, two-owner tenant isolation, ChatGPT token expiry/reconnect, full staging operation/restore lifecycle, final artifact freeze, and legal/product release review.

No merge into main, tag, publication, production deployment, payment enablement, tariff migration, licence mutation or customer-data operation is authorized by this audit.

## 2. Source-of-truth and repository boundaries

- `darcreid163/okean-ai-admin` is the only active development source for Native + Cloud Core.
- The repository is **PUBLIC** at the time of this audit. Treat every branch, commit, PR, Actions log and artifact as publicly disclosed. Never place production secrets, customer data, database dumps, private backups or merchant credentials in it.
- `darcreid163/wp-ai-admin` is a historical Native publication snapshot, not the development source.
- `darcreid163/wp-ai-admin-cloud-core` is a historical Cloud snapshot, not the development source.
- `WP-AI-ADMIN-TEST` is test-artifact storage only. Other independent repositories are outside this release.
- Do not copy older split-repository snapshots over the canonical monorepo. Do not mass-delete branches or historical evidence.
- The project must use its own Native plugin, Cloud Core and MCP Gateway. No third-party competitor integration is part of this product or release workflow.

### Candidate reconciliation

At the code-integration point, PR #253 was **44 commits ahead / 0 behind** `main`. The follow-up PRs were squash-merged into this branch; `main` was not changed. Subsequent commits update this audit, the documentation index and SECURITY.md only. PR #253 remains OPEN and Draft.

The current candidate is not the same as the installed production files merely because the version strings match. Installed file hashes have not been compared with the candidate artifacts.

## 3. Live Native / Cloud observations — 30 November 2026

Read-only checks were made through the project's own Cloud Core and Native tools. No writes were performed.

| Observation | `wpaiadmin.ru` | `okean.market` |
|---|---|---|
| Cloud site registration | Active | Active |
| Native tool catalog | 128 tools | 128 tools |
| `wp.get_site` | PASS | PASS |
| `wp.list_plugins` | PASS | PASS |
| `wp.execution_readiness` | PASS | PASS |
| WordPress | 7.1.5 | 7.1.5 |
| PHP | 8.5.13 | 8.5.13 |
| Native plugin | 2.1.18 active | 2.1.18 active |
| Cloud Core | 0.3.13-dev active | 0.3.13-dev active |
| WooCommerce | 11.3.1 active | 11.3.1 active |
| Elementor | 4.4.1 active | 4.4.2 active |
| Robokassa gateway | 1.9.2 active | Not installed in observed plugin list |

Execution-readiness checks returned 44 registered commands, 36 handlers, no missing handlers, direct live writes disabled, and `approval_required=true` on both sites. The Native report says planned write commands require the sandbox lifecycle. This confirms the live default remains approval-gated; it does not prove that the optional automatic-approval setting is propagated correctly through `operation.approve` and `operation.apply`.

Cloud catalog checks confirmed the required tools `wp.get_site`, `wp.list_plugins`, `wp.list_themes`, `elementor.get_structure`, `woocommerce.search_products`, `operation.approve` and `operation.apply` are present on both sites.

The earlier `secret_binding_failed` incident did not reproduce during this audit. Both catalog requests and the read-only site/plugin calls succeeded.

### Current account quota observation

Cloud usage returned plan `businesspro` / PRO++, `tariffs_v3`, limit 10,000 actions for the UTC day, 17 used, 9,983 remaining, 0 reserved. The seventeen charged units are the two `wp.get_site`, two `wp.list_plugins`, two `wp.execution_readiness`, and eleven additional read-only theme/product/page/Gutenberg/layout/QA inspections on `wpaiadmin.ru`. This is an observation of the current account, not proof of all plan entitlements or payment settlement.

### Additional seven-point Native smoke — `wpaiadmin.ru`

The previously requested read-only smoke was advanced on the live site:

| Check | Result |
|---|---|
| Site info | PASS |
| Installed plugins | PASS |
| Installed themes | PASS — Woodmart Child 1.0.0 active; Woodmart 8.6.7 parent; Twenty Twenty-Five inactive |
| Public home page inspection | PASS — page ID 453; 41 headings, 74 links, 34 landmarks, 3 forms |
| Gutenberg structure | PASS — one freeform HTML block; no native Gutenberg blocks |
| Elementor page layout | PASS — template `elementor_canvas` |
| Elementor widget structure | NOT APPLICABLE on pages 453 and 431 — both have no `_elementor_data`; the structure tool correctly rejected missing/invalid Elementor data. A real Elementor-authored page is still needed to qualify widget-tree inspection |
| WooCommerce product search | PASS — 9 published/in-stock WP AI Admin products; all IDs, SKUs and prices match the PR #253 candidate catalogue |

The homepage and Features page use the Elementor Canvas template but store their page content as raw HTML, not Elementor widget data. This is a content-authoring choice, not a connection failure. Do not claim that the Elementor widget-tree adapter was proven by these two pages.

A static page QA run on homepage ID 453 returned **WARN**: one heading jump (H2 → H4) and one duplicate SVG ID (`lg`). It found no missing image alt text, unnamed controls, empty links, unsafe links or broken fragments. Browser viewport QA remains pending; the signed probe URL/token was not copied into logs or documentation. These marketing-page polish findings are not Native/Cloud P0 release blockers.

### Limits of the live check

This was a bounded read-only connectivity and seven-point smoke check, not full acceptance. It did not execute all 128 tools, change site content, run approval/apply/rollback, validate the external ChatGPT OAuth lifecycle, or test a real Robokassa callback. Those remain explicit test tasks. No claim is made that every live plugin file matches the candidate source.

## 4. Candidate versions, tariffs and commerce contract

### Candidate versions

| Component | Candidate | Qualification state |
|---|---|---|
| Native | 2.1.18 / DB schema 25 | Candidate; integration PR not merged |
| Cloud Core | 0.3.13-dev / Gateway Store schema 4 | Candidate; not a production release |

### Approved plan catalogue in PR #253

| Plan | Actions / UTC day | Monthly RUB | Annual RUB | Site limit |
|---|---:|---:|---:|---:|
| Free | 50 | 0 | — | 1 |
| Daily | 500 | 899 | 9,999 | 1 |
| Pro | 2,000 | 1,499 | 16,999 | 1 |
| PRO+ | 5,000 | 3,999 | 46,999 | 5 |
| PRO++ | 10,000 | 8,999 | 105,999 | 50 |

The PR #253 candidate's `wp-ai-admin-cloud/config/plans.json` declares these prices and quotas, UTC daily accounting, Robokassa, and automatic renewal/debits disabled. Its product map includes the WooCommerce product IDs and SKUs. These are source-candidate facts; live product mapping and checkout behavior must still be rechecked in the disposable test shop.

### Robokassa adapter source compatibility check

The official Robokassa WooCommerce 1.9.2 source was checked read-only in `robokassa/cms-wordpress`. Its `wp_robokassa.php` defines the exact helper functions used by the candidate preflight: `robokassa_payment_get_callback_password()`, `robokassa_payment_is_valid_callback_signature()` and `robokassa_payment_is_result_url2_request()`. The official handler registers `parse_request` and processes classic ResultURL through `ClassicResultNotification`; its successful path calls WooCommerce `payment_complete()`. The candidate preflight uses Password #2, skips ResultUrl2 JSON/JWS requests, verifies the official callback signature and compares signed `OutSum` with the immutable order total before the official handler runs.

References: [official Robokassa plugin source](https://github.com/robokassa/cms-wordpress/blob/master/wp_robokassa.php), [official plugin README](https://github.com/robokassa/cms-wordpress/blob/master/README.md), [Robokassa ResultURL documentation](https://docs.robokassa.ru/ru/notifications-and-redirects). This source-level compatibility check reduces uncertainty but does not replace the real Test Mode callback E2E in BETA-02.

### Candidate WooCommerce product map

| Plan / term | Product ID | SKU | Price RUB | Site limit |
|---|---:|---|---:|---:|
| Free lifetime | 62 | `WPAI-FREE-LIFETIME` | 0 | 1 |
| Daily / 1 month | 522 | `WPAI-DAILY-1M` | 899 | 1 |
| Daily / 1 year | 523 | `WPAI-DAILY-1Y` | 9,999 | 1 |
| Pro / 1 month | 296 | `WPAI-PRO-1M` | 1,499 | 1 |
| Pro / 1 year | 524 | `WPAI-PRO-1Y` | 16,999 | 1 |
| PRO+ / 1 month | 165 | `WPAI-PROPLUS-1M` | 3,999 | 5 |
| PRO+ / 1 year | 525 | `WPAI-PROPLUS-1Y` | 46,999 | 5 |
| PRO++ / 1 month | 166 | `WPAI-PROPLUSPLUS-1M` | 8,999 | 50 |
| PRO++ / 1 year | 526 | `WPAI-PROPLUSPLUS-1Y` | 105,999 | 50 |

The live `wpaiadmin.ru` product search returned all 9 candidate IDs/SKUs/prices exactly as configured; each was published and in stock at audit time. The candidate contract requires exactly one recognized line item, quantity one, exact configured SKU/price, RUB currency and a registered customer. Shipping, fees, discounts and mixed carts are rejected. Recheck the same mapping in the disposable HPOS test shop before enabling paid checkout.

**Do not use the older Daily 800 proposal or older tariff tables as current policy.** Do not silently reprice or migrate historical accounts.

## 5. Integrated follow-up PRs and review status

The following approved follow-ups have been squash-merged into the PR #253 candidate branch. These merges changed only `codex/robokassa-paid-entitlements-reconciled`; they did not merge #253 into `main`.

| PR | Scope | Integration result |
|---|---|---|
| [#255](https://github.com/darcreid163/okean-ai-admin/pull/255) | OAuth discovery metadata: no refresh-token grant and no `offline_access` | Merged; merge commit `30e5369d94dcc795653d5a9f3e37cb35bca6b980` |
| [#256](https://github.com/darcreid163/okean-ai-admin/pull/256) | Nested Native secret redaction for CLI, Elementor and public operation evidence | Merged; merge commit `49b6171574435e0fbbd3c039a7480200541e0673` |
| [#257](https://github.com/darcreid163/okean-ai-admin/pull/257) | Prevent licence email dispatch racing a full refund | Merged; merge commit `edd981536488d6404a8eb7d238cae3a730f486aa` |
| [#259](https://github.com/darcreid163/okean-ai-admin/pull/259) | Keep unused one-time reveal available after partial refund | Merged; merge commit `f62054e8f79fcf8db2cb49780d27f6fb80756ec2` |
| [#260](https://github.com/darcreid163/okean-ai-admin/pull/260) | PHP 8.5 CI, latest-WordPress smoke, artifact install and upgrade/restore | Merged; merge commit `13000cc38f10fe746d16442612402eceab5420cc` |
| [#258](https://github.com/darcreid163/okean-ai-admin/pull/258) | Consolidated release audit, documentation index and SECURITY.md reconciliation | Merged; merge commit `86cb8c10397b9f255c5b29a010f1cdddb5224551` |

PR [#254](https://github.com/darcreid163/okean-ai-admin/pull/254) contains only the SECURITY.md reconciliation now incorporated and expanded by #258. It is superseded and should be closed as such; it must not be merged separately.

### Exact component CI evidence retained

- PR #255 OAuth discovery: Native [45597099300](https://github.com/darcreid163/okean-ai-admin/actions/runs/45597099300), Cloud [45597099407](https://github.com/darcreid163/okean-ai-admin/actions/runs/45597099407), Secret Scan [45597065460](https://github.com/darcreid163/okean-ai-admin/actions/runs/45597065460) — PASS.
- PR #256 Native redaction: Native [45600151410](https://github.com/darcreid163/okean-ai-admin/actions/runs/45600151410), Cloud [45600151179](https://github.com/darcreid163/okean-ai-admin/actions/runs/45600151179), Secret Scan [45600142568](https://github.com/darcreid163/okean-ai-admin/actions/runs/45600142568) — PASS.
- PR #257 refund/email race: Native [45600640144](https://github.com/darcreid163/okean-ai-admin/actions/runs/45600640144), Cloud [45600640132](https://github.com/darcreid163/okean-ai-admin/actions/runs/45600640132), Secret Scan [45600577859](https://github.com/darcreid163/okean-ai-admin/actions/runs/45600577859) — PASS.
- PR #259 partial-refund reveal: Native [46360709582](https://github.com/darcreid163/okean-ai-admin/actions/runs/46360709582), Cloud [46360709573](https://github.com/darcreid163/okean-ai-admin/actions/runs/46360709573) — PASS. Final combined Secret History Scan remains mandatory.
- PR #260 PHP 8.5: Cloud [46361055739](https://github.com/darcreid163/okean-ai-admin/actions/runs/46361055739), Native [46361055758](https://github.com/darcreid163/okean-ai-admin/actions/runs/46361055758) — PASS, including PHP 8.5 latest-WordPress smoke, package install/boot and upgrade/restore.
- PR #258 docs-only checks must be superseded by combined CI on the current integrated candidate SHA.

### Review status and integration qualification

No independent GitHub review approvals or inline review threads were recorded on PRs #255–#260 before integration. The repository owner explicitly authorized integration into the candidate branch. This authorization is not represented as an independent security review.

**Integrated code qualification — PASS on one SHA (followed only by documentation commits):**
- Native validation [46371089193](https://github.com/darcreid163/okean-ai-admin/actions/runs/46371089193): SUCCESS. PHP 8.2/8.3/8.4/8.5, pinned/latest WordPress smoke, HPOS 11.3 smoke, artifact build and install on PHP 8.5 all passed. Release publication was skipped by PR policy.
- Cloud Core validation [46371089200](https://github.com/darcreid163/okean-ai-admin/actions/runs/46371089200): SUCCESS. Contracts on PHP 8.2/8.3/8.4/8.5, browser contracts, Cloud artifact and WordPress upgrade/restore on PHP 8.3/8.5 passed.
- Secret History Scan [46371089182](https://github.com/darcreid163/okean-ai-admin/actions/runs/46371089182): SUCCESS. Full fetched Git refs/history and working tree scanned.

All three completed runs target exact code SHA `b39eea758de3c87bc330325d011e3d0713563df1`. Subsequent branch commits `7cac93c1cebaddfa22a9607fd7fe3257a9012786`, `35c596dc1bb09e59d9bbd39c9baa231fb9725894` and current `4206bfef7910d2230d536abc9654cdbf9efd4f97` changed only release audit/index prose; they did not change executable code, tests, workflows or packaged source. Secret History Scan passed on documentation head `4206bfef7910d2230d536abc9654cdbf9efd4f97` (run 46373857571). For current branch HEAD `f66ece837fedb2143576a1b64efab1e7bdb5f9e3`, Secret History Scan [46373973944](https://github.com/darcreid163/okean-ai-admin/actions/runs/46373973944) is SUCCESS; Native [46373973951](https://github.com/darcreid163/okean-ai-admin/actions/runs/46373973951) and Cloud [46373973913](https://github.com/darcreid163/okean-ai-admin/actions/runs/46373973913) are running. Do not mark the current head fully qualified until both finish successfully. This closes BETA-01 and the integrated PHP 8.5 gate BETA-08. The same SHA also includes a new MCP dispatcher regression proving the configured AI Lifecycle Control setting reaches both `operation.approve` and `operation.apply`; the test checks persisted approved/applied states and cleanup of the temporary authorization context. This is code-level regression evidence, not a live staging acceptance. Keep PR #253 Draft and do not merge it into `main` until remaining external acceptance and independent review are complete.

## 6. Release blockers and acceptance evidence

A gate is closed only when its evidence is attached to the canonical tracker and identifies the exact tested commit, environment and outcome.

| ID | Priority | Gate | PASS criteria | Current state |
|---|---|---|---|---|
| BETA-01 | P0 | Final integrated code qualification | Follow-ups #255, #256, #257, #259, #260 and audit #258 integrated; Native + Cloud + Secret Scan pass on one exact executable-code SHA; later commits are documentation-only | PASS — code SHA `b39eea758de3c87bc330325d011e3d0713563df1`; runs 46371089193 / 46371089200 / 46371089182. Current branch head `4206bfef7910d2230d536abc9654cdbf9efd4f97` Secret Scan PASS 46373857571; Native/Cloud were not both rerun on this documentation-only head |
| BETA-02 | P0 paid / P1 closed beta | Robokassa checkout-to-licence E2E ([#203](https://github.com/darcreid163/okean-ai-admin/issues/203)) | Disposable WooCommerce HPOS shop, Test Mode checkout, valid signed ResultURL, invalid signature/amount rejection, duplicate/delayed callback idempotency, one-time reveal/replay denial, registered email, retry, Native activation, full/partial refunds and concurrency | OPEN; CI uses test doubles, not real gateway/browser/email |
| BETA-03 | P0 | Two-owner tenant/site isolation | Two independently owned accounts; negative cross-owner/site access, forged IDs, selected-site enforcement, revoke/replay denial and no cross-tenant quota/side effects | PASS — 32 cross-account isolation assertions on SQLite and MySQL in Cloud code-qualification workflow 46371089200 (SHA `b39eea758de3c87bc330325d011e3d0713563df1`); independent alpha/beta/gamma owners, site/token scopes, gateway denial before upstream call, idempotency, quota/ledger isolation, revocation and disconnect |
| BETA-04 | P0 | External OAuth expiry/reconnect ([#92](https://github.com/darcreid163/okean-ai-admin/issues/92)) | Clean external ChatGPT client; wait for actual access-token expiry; prove safe reconnect/renewal behavior, unchanged scopes/site selection, revocation and replay denial; no token values in evidence | OPEN |
| BETA-05 | P0 | Staging operation lifecycle and restore | Disposable staging backup; Read → Sandbox → Diff → Approval → Apply → Verify → Receipt/Proof → Rollback → Verify; restore backup and verify site identity, grants, operation ledger and quota. Test default human approval and explicitly enabled automatic/Test Automation approval: setting must reach approve/apply, remain session/site scoped, and reject invalid, expired or replayed approval | OPEN |
| BETA-06 | P0 | Final release artifacts | Exact approved SHA; Native-only ZIP and separate Cloud package; checksums/provenance; secret scan; dependency/license notices; clean install, upgrade and boot of exact artifacts | PASS — code SHA `b39eea758de3c87bc330325d011e3d0713563df1`; Native ZIP artifact 15353998549 (SHA-256 `9beef4473739bcbf1b45d19f13d71366007000ef2eba204aba9db492aa492715`), Cloud ZIP artifact 15354686153 (SHA-256 `3ba0cc7c86ccd104952f8c6d4ec74923499ebde1076950d2d4db5d2dd36ee68e`); internal package checksums/ZIP integrity passed, Native exact-package install/boot on WP 7.0.6/latest + PHP 8.3/8.5 passed, Cloud artifact source-file hashes + checksum + ZIP integrity passed, upgrade/restore passed |
| BETA-07 | P0 | Product/legal release review | Terms, Privacy, data retention/deletion, hosting/subprocessor disclosure, refund policy, support/security contact, IP ownership, third-party notices, WordPress.org contributor identity/readme validation if submitting there | OPEN — read-only wpaiadmin.ru review on 2026-11-30 found Privacy Policy page #3 and Refund Policy page #17 are DRAFT sample/template pages; Privacy contains proposed-text markers and an http URL, Refund contains generic physical-goods copy and placeholders ({email}, {physical address}); no published Terms of Service page was present in the 59-page listing. Checkout page #15 is published. Owner/legal review and publication required; no production edits were made. Support contact and data-flow/subprocessor disclosures require owner confirmation. |
| BETA-08 | P1 | PHP 8.5 compatibility | Native and Cloud test matrix on PHP 8.5 matching observed live hosts; no warnings/fatals; install/upgrade and critical lifecycle smoke | PASS — executable-code SHA `b39eea758de3c87bc330325d011e3d0713563df1`; Native and Cloud runs 46371089193 / 46371089200 |
| BETA-09 | Conditional | Windows file replacement ([#233](https://github.com/darcreid163/okean-ai-admin/issues/233)) | Dedicated Windows replacement/failure tests only if Windows hosting is included in the supported deployment promise | DEFERRED; fail-closed behavior remains required |

### Additional code-review finding — partial-refund key reveal

The candidate's refund ledger changes a payment status to `partially_refunded` while preserving the entitlement, but the one-time reveal endpoint originally accepted only `settled`. This could block an unused key reveal after a partial refund. Targeted fix and status-contract test from [#259](https://github.com/darcreid163/okean-ai-admin/pull/259) are integrated into the #253 candidate and covered by the passing integrated Cloud and Native validation. Real Robokassa Test Mode refund/reveal E2E remains part of BETA-02.

### Required operation families

The staging acceptance must not stop after one happy-path edit. Explicitly verify that manual approval remains the default; when the administrator enables the approved automation setting, its value reaches both `operation.approve` and `operation.apply`, and the bypass is limited to the configured site/session/test scope. An enabled setting must never authorize arbitrary cross-tenant operations or untagged production writes. Cover the currently supported write families: WordPress content/options/files, Gutenberg, Elementor, WooCommerce products, media, menus and other advertised sandbox adapters. For each family, include stale snapshot/conflict, invalid or replayed approval, permission failure, duplicate idempotency, timeout/uncertain result, Verify, receipt/proof and rollback evidence. Do not test by mutating production business data.

## 7. Compatibility and coexistence observations

Both observed live sites run PHP 8.5.13. Draft PR [#260](https://github.com/darcreid163/okean-ai-admin/pull/260) extended Native and Cloud Core contracts to PHP 8.5 and added PHP 8.5 latest-WordPress smoke, package install and upgrade/restore jobs. Native and Cloud exact-head workflows both passed, including PHP 8.5 package install and upgrade/restore. The PHP 8.5 gate is PASS on PR #260's head; repeat it on the final integrated SHA.

The live sites also have other MCP-related plugins active (including a generic MCP adapter and a WoodMart MCP adapter). They were not used for this audit. Before release, test the supported configuration with WP AI Admin's own Native/Cloud stack and document whether those additional adapters can coexist or should be disabled. Never route tests or production operations through a competing integration.

## 8. Beta release modes

Two release modes remain possible; do not silently choose one:

1. **Closed/free Beta:** may proceed with manual owner-controlled licence provisioning only after BETA-01 and the mandatory security, tenant, OAuth and staging gates pass. No automatic payment fulfilment claim.
2. **Paid self-service Beta:** additionally requires BETA-02 Robokassa end-to-end acceptance, verified product/SKU mapping, email/reveal/retry/refund acceptance and live tariff verification. Keep public payments disabled until then.

Automatic money debits and automatic renewal remain disabled in the candidate. A WooCommerce test payment being successful does not, by itself, close the checkout-to-entitlement gate.

## 9. Scope freeze

Until Beta acceptance:

- No new major features, builder adapters, broad integrations or speculative refactors.
- Fix only reproducible release defects, security issues, compatibility blockers and required test/documentation gaps.
- Keep the existing sandbox → approval → apply → verify → receipt/proof → rollback safety model.
- No direct live writes, real charges, production licence mutation, tariff migration, customer-data mutation, merge, tag, publication or deployment without separate explicit approval.
- Never put secrets, licence keys, payment credentials, customer PII or raw OAuth callback data in issues, logs or docs.

## 10. Deferred scope — not Beta blockers unless advertised

- WooCommerce shipping zones and tax settings ([#168](https://github.com/darcreid163/okean-ai-admin/issues/168), [#169](https://github.com/darcreid163/okean-ai-admin/issues/169)): defer until after Beta unless the product is explicitly sold as a complete WooCommerce store-settings suite.
- First-party Application Password provisioning ([#200](https://github.com/darcreid163/okean-ai-admin/issues/200)): defer unless the release promises Native-managed credential creation; current external pairing flow remains the supported path.
- Additional page-builder adapters, expanded Skills catalogue and broad integrations: post-Beta.
- Windows atomic file replacement/power-loss guarantees ([#233](https://github.com/darcreid163/okean-ai-admin/issues/233)): conditional on Windows being an advertised supported host; fail-closed file behavior remains mandatory.

Do not reopen deferred scope during release freeze without a reproducible Beta blocker and an explicit acceptance test.

## 11. Execution order

1. **Documentation and PR reconciliation:** DONE — #258 is integrated; #254 is closed as superseded; this audit is the current release authority.
2. **Integrated code candidate:** DONE — #255, #256, #257, #259 and #260 are integrated into #253; executable-code SHA `b39eea758de3c87bc330325d011e3d0713563df1` passed Native, Cloud and Secret History Scan. Current documentation-only HEAD `f66ece837fedb2143576a1b64efab1e7bdb5f9e3` is awaiting Native/Cloud completion.
3. **Manual security acceptance:** two-owner tenant isolation and external OAuth expiry/reconnect.
4. **Staging acceptance:** complete supported write-family lifecycle, backup/restore and quota/ledger checks.
5. **Robokassa acceptance:** complete disposable-shop Test Mode E2E before paid self-service.
6. **Compatibility and release review:** PHP 8.5 evidence, legal/privacy/support and exact package provenance.
7. **Beta freeze:** owner chooses closed/free or paid self-service Beta; only then prepare separate merge, tag, publication and deployment approvals.

## 12. Final release decision rule

WP AI Admin may be marked **Beta Ready** only when:

- all applicable P0 gates are PASS on the exact final integrated source;
- no unresolved critical/high security or data-integrity defect remains;
- no cross-tenant/site access is possible;
- all advertised write families have verified apply and rollback evidence;
- quota, ledger and payment/licence outcomes are idempotent and consistent;
- clean install, upgrade and restore work with the exact release artifacts;
- legal/product documentation matches the shipped functionality;
- the owner has explicitly approved the release mode.

Until then the correct status is **GREEN EXECUTABLE-CODE CI / AUTOMATED SECURITY AND ARTIFACT GATES PASS / EXTERNAL BETA ACCEPTANCE INCOMPLETE**.
