# WP AI Admin — consolidated Beta release audit

**Audit date:** 30 November 2026  
**Status:** GREEN COMPONENT CI / INTEGRATED BETA ACCEPTANCE NOT COMPLETE  
**Canonical development repository:** `darcreid163/okean-ai-admin`  
**Canonical integration candidate:** PR [#253](https://github.com/darcreid163/okean-ai-admin/pull/253)  
**Candidate branch:** `codex/robokassa-paid-entitlements-reconciled`  
**Candidate HEAD at audit:** `ea7d9c89d308694e025a3419c66d62c334419c39`  
**Main base:** `32fa28ca2edb3e66dbdc2c24fde09fe36e49237f`

> This is the current consolidated audit snapshot. It supersedes the release-status conclusions in earlier dated snapshots, but does not erase their historical evidence. Re-run checks before treating any SHA or CI result as current after the candidate changes.

## 1. Executive decision

WP AI Admin is a technically substantial Beta candidate. Native 2.1.18 and Cloud Core 0.3.13-dev are installed on the two registered live WordPress sites, the Cloud Gateway currently returns a 128-tool catalog for each, and read-only Native calls succeed. The integration candidate and the separate security follow-up commits have green component CI.

**The project is not yet approved for public release or paid self-service.** The remaining blockers are integrated exact-head qualification and real external acceptance: Robokassa checkout-to-entitlement, two-owner tenant isolation, ChatGPT token expiry/reconnect, full staging operation/restore lifecycle, final artifact freeze, and legal/product release review.

No merge, tag, publication, production deployment, payment enablement, tariff migration, licence mutation or customer-data operation is authorized by this audit.

## 2. Source-of-truth and repository boundaries

- `darcreid163/okean-ai-admin` is the only active development source for Native + Cloud Core.
- The repository is **PUBLIC** at the time of this audit. Treat every branch, commit, PR, Actions log and artifact as publicly disclosed. Never place production secrets, customer data, database dumps, private backups or merchant credentials in it.
- `darcreid163/wp-ai-admin` is a historical Native publication snapshot, not the development source.
- `darcreid163/wp-ai-admin-cloud-core` is a historical Cloud snapshot, not the development source.
- `WP-AI-ADMIN-TEST` is test-artifact storage only. Other independent repositories are outside this release.
- Do not copy older split-repository snapshots over the canonical monorepo. Do not mass-delete branches or historical evidence.
- The project must use its own Native plugin, Cloud Core and MCP Gateway. No third-party competitor integration is part of this product or release workflow.

### Candidate reconciliation

GitHub comparison at audit time reports PR #253 as **38 commits ahead / 0 behind** its `main` base. The candidate contains 39 changed files (2,299 additions / 254 deletions) according to its current PR description. PR #253 is OPEN, Draft and unmerged.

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

This was a bounded read-only connectivity check, not the previously requested seven-point functional smoke test or full acceptance. It did not run theme listing, sample-page inspection, Gutenberg block structure, Elementor page structure or WooCommerce product search; it did not execute all 128 tools, change site content, run approval/apply/rollback, validate the external ChatGPT OAuth lifecycle, or test a real Robokassa callback. Those remain explicit test tasks. No claim is made that every live plugin file matches the candidate source.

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

## 5. Open integration and security PRs

The following eight PRs were OPEN at the time of the audit:

| PR | Scope | Observed CI / disposition |
|---|---|---|
| [#253](https://github.com/darcreid163/okean-ai-admin/pull/253) | Main Native + Cloud, tariffs, Robokassa and licence delivery integration | Draft; exact HEAD `ea7d9c89...`: Native PASS, Cloud PASS, Secret Scan PASS |
| [#254](https://github.com/darcreid163/okean-ai-admin/pull/254) | SECURITY.md candidate-reference correction | Draft; its content is incorporated and expanded in #258; close as superseded only after #258 merges |
| [#258](https://github.com/darcreid163/okean-ai-admin/pull/258) | Consolidated audit, documentation index and security policy reconciliation | Draft; docs-only, CI pending on latest documentation head |
| [#255](https://github.com/darcreid163/okean-ai-admin/pull/255) | OAuth discovery metadata aligned with no refresh grants / no `offline_access` | Draft; exact code SHA `4eb1a00e...`: Native PASS, Cloud PASS, Secret Scan PASS |
| [#256](https://github.com/darcreid163/okean-ai-admin/pull/256) | Nested secret redaction for Native reads and operation evidence | Draft; exact code SHA `8457e1fb...`: Native PASS, Cloud PASS, Secret Scan PASS |
| [#257](https://github.com/darcreid163/okean-ai-admin/pull/257) | Prevent licence email dispatch racing a full refund | Draft; exact code SHA `741f8e52...`: Native PASS, Cloud PASS, Secret Scan PASS |
| [#259](https://github.com/darcreid163/okean-ai-admin/pull/259) | Keep the unused one-time licence reveal available after a partial refund | Draft; exact code SHA: Native PASS, Cloud PASS; final combined secret scan still required |
| [#260](https://github.com/darcreid163/okean-ai-admin/pull/260) | Add PHP 8.5 contract, WordPress smoke, package install and upgrade/restore qualification | Draft; Native and Cloud full CI PASS incl. PHP 8.5 contracts, latest-WP smoke, artifact install and upgrade/restore |

Workflow evidence:

Exact code/documentation heads reviewed:
- PR #253 integration: `ea7d9c89d308694e025a3419c66d62c334419c39`.
- PR #255 OAuth discovery: `4eb1a00e583baa0aefc553ef5610d0ee5498578c`.
- PR #256 Native redaction: `8457e1fbbb3cac38e36d8c05144056a061e48823`.
- PR #257 refund/email race: `741f8e52e7a1981ad20abb31972247c3ee0d091d`.
- PR #258 documentation branch: Draft and updated as this audit is reconciled; use the live PR head SHA at merge time.
- PR #259 partial-refund reveal: `92dbc6ac706d19a2fa4fe3674904c2c7e3559779`.
- PR #260 PHP 8.5 matrix: `8661ad02b08a1b5ac9a42cd346e8443b9d22e262`.

- PR #253 exact HEAD: [Native 45593426866](https://github.com/darcreid163/okean-ai-admin/actions/runs/45593426866), [Cloud 45593426801](https://github.com/darcreid163/okean-ai-admin/actions/runs/45593426801), [Secret Scan 45593426752](https://github.com/darcreid163/okean-ai-admin/actions/runs/45593426752).
- PR #255 code SHA: [Native 45597099300](https://github.com/darcreid163/okean-ai-admin/actions/runs/45597099300), [Cloud 45597099407](https://github.com/darcreid163/okean-ai-admin/actions/runs/45597099407), [Secret Scan 45597065460](https://github.com/darcreid163/okean-ai-admin/actions/runs/45597065460).
- PR #256 code SHA: [Native 45600151410](https://github.com/darcreid163/okean-ai-admin/actions/runs/45600151410), [Cloud 45600151179](https://github.com/darcreid163/okean-ai-admin/actions/runs/45600151179), [Secret Scan 45600142568](https://github.com/darcreid163/okean-ai-admin/actions/runs/45600142568).
- PR #257 code SHA: [Native 45600640144](https://github.com/darcreid163/okean-ai-admin/actions/runs/45600640144), [Cloud 45600640132](https://github.com/darcreid163/okean-ai-admin/actions/runs/45600640132), [Secret Scan 45600577859](https://github.com/darcreid163/okean-ai-admin/actions/runs/45600577859).
- PR #259 code SHA: [Native 46360709582](https://github.com/darcreid163/okean-ai-admin/actions/runs/46360709582), [Cloud 46360709573](https://github.com/darcreid163/okean-ai-admin/actions/runs/46360709573). A separate Secret History Scan is still required on the final integrated SHA.
- PR #260 code SHA: [Cloud Core 46361055739](https://github.com/darcreid163/okean-ai-admin/actions/runs/46361055739) **SUCCESS**, including PHP 8.5 contract and WordPress upgrade/restore. [Native 46361055758](https://github.com/darcreid163/okean-ai-admin/actions/runs/46361055758) has passed PHP 8.2/8.3/8.4/8.5 lint/contracts and all WordPress smoke profiles, including PHP 8.5 latest-WordPress. Native artifact build and exact artifact install/boot on latest WordPress + PHP 8.5 have passed. All other package-install combinations also passed.

**Review status:** GitHub currently shows no submitted review approvals or review threads on PRs #253 and #255–#260. Passing CI is not a substitute for independent code review. Request and record review for the payment, OAuth, secret-redaction and refund-race changes before merging.

**Important integration rule:** green checks on separate PR heads do not qualify their combined result. Integrate/rebase the approved code in dependency order, then run Native, Cloud and secret-history workflows on one exact final integration SHA. Keep all PRs Draft until that combined result and review pass. Do not merge as part of this audit.

## 6. Release blockers and acceptance evidence

A gate is closed only when its evidence is attached to the canonical tracker and identifies the exact tested commit, environment and outcome.

| ID | Priority | Gate | PASS criteria | Current state |
|---|---|---|---|---|
| BETA-01 | P0 | Integrate #253, #255, #256, #257, #259 and #260 | Reviewed dependency order; one exact integrated SHA; Native + Cloud + Secret Scan all green on that SHA | OPEN |
| BETA-02 | P0 paid / P1 closed beta | Robokassa checkout-to-licence E2E ([#203](https://github.com/darcreid163/okean-ai-admin/issues/203)) | Disposable WooCommerce HPOS shop, Test Mode checkout, valid signed ResultURL, invalid signature/amount rejection, duplicate/delayed callback idempotency, one-time reveal/replay denial, registered email, retry, Native activation, full/partial refunds and concurrency | OPEN; CI uses test doubles, not real gateway/browser/email |
| BETA-03 | P0 | Two-owner tenant/site isolation | Two independently owned accounts; negative cross-owner/site access, forged IDs, selected-site enforcement, revoke/replay denial and no cross-tenant quota/side effects | OPEN |
| BETA-04 | P0 | External OAuth expiry/reconnect ([#92](https://github.com/darcreid163/okean-ai-admin/issues/92)) | Clean external ChatGPT client; wait for actual access-token expiry; prove safe reconnect/renewal behavior, unchanged scopes/site selection, revocation and replay denial; no token values in evidence | OPEN |
| BETA-05 | P0 | Staging operation lifecycle and restore | Disposable staging backup; Read → Sandbox → Diff → Approval → Apply → Verify → Receipt/Proof → Rollback → Verify; restore backup and verify site identity, grants, operation ledger and quota. Test default human approval and explicitly enabled automatic/Test Automation approval: setting must reach approve/apply, remain session/site scoped, and reject invalid, expired or replayed approval | OPEN |
| BETA-06 | P0 | Final release artifacts | Exact approved SHA; Native-only ZIP and separate Cloud package; checksums/provenance; secret scan; dependency/license notices; clean install, upgrade and boot of exact artifacts | OPEN |
| BETA-07 | P0 | Product/legal release review | Terms, Privacy, data retention/deletion, hosting/subprocessor disclosure, refund policy, support/security contact, IP ownership, third-party notices, WordPress.org contributor identity/readme validation if submitting there | OPEN |
| BETA-08 | P1 | PHP 8.5 compatibility | Native and Cloud test matrix on PHP 8.5 matching observed live hosts; no warnings/fatals; install/upgrade and critical lifecycle smoke | PASS on PR #260 exact HEAD; repeat in final integrated CI |
| BETA-09 | Conditional | Windows file replacement ([#233](https://github.com/darcreid163/okean-ai-admin/issues/233)) | Dedicated Windows replacement/failure tests only if Windows hosting is included in the supported deployment promise | DEFERRED; fail-closed behavior remains required |

### Additional code-review finding — partial-refund key reveal

The candidate's refund ledger changes a payment status to `partially_refunded` while preserving the entitlement, but the one-time reveal endpoint originally accepted only `settled`. This could block an unused key reveal after a partial refund. Targeted fix and status-contract test are in Draft PR [#259](https://github.com/darcreid163/okean-ai-admin/pull/259). It is not accepted until exact-head Native, Cloud and Secret Scan pass, review is complete, and the fix is included in the final integrated SHA.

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

1. **Documentation and PR reconciliation:** make this file the current audit authority; fix stale README/index and SECURITY references; reconcile #254; update stale #257 CI text.
2. **Integrated code candidate:** review and integrate #253/#255/#256/#257 in dependency order on a release branch; preserve PR history; run all three CI workflows on one exact SHA.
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

Until then the correct status is **GREEN COMPONENT CI / BETA ACCEPTANCE INCOMPLETE**.
