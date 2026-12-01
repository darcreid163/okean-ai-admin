# WP AI Admin — consolidated Beta release audit

**Audit date:** 1 December 2026  
**Status:** EXECUTABLE CANDIDATE QUALIFIED; NATIVE/CLOUD PACKAGES BUILT AND VERIFIED; FINAL DOCUMENTATION-HEAD CI RE-RUN REQUIRED; EXTERNAL ACCEPTANCE AND LEGAL/SECURITY GATES OPEN  
**Canonical development repository:** `darcreid163/okean-ai-admin`  
**Canonical integration candidate:** PR [#253](https://github.com/darcreid163/okean-ai-admin/pull/253)  
**Candidate branch:** `codex/robokassa-paid-entitlements-reconciled`  
**Current documentation HEAD before this audit update:** `78ac646f5a0f1dbf32ce5d5928a65b557518fc00`  
**Latest executable candidate SHA:** `6c7c2c3e0efb86512faec84b6e551eef2a9f9417`. Two subsequent commits (`cfb8c693`, `78ac646f`) change documentation only; they do not change the Native or Cloud source tree.  
**Main HEAD / merge base:** `a06c68e52ad17f52bb16902e2f75211500a30163`. Candidate branch is 225 commits ahead and 0 behind.  
**PR state:** OPEN, Draft, unmerged. No release, tag, deployment, payment enablement, account migration, licence mutation, or production data write was performed.

> **Current qualification snapshot.** The complete Native, Cloud Core, and Secret History Scan workflows passed on the same executable candidate SHA `6c7c2c3e0efb86512faec84b6e551eef2a9f9417`. The two documentation-only commits after that tested tree require a final documentation-head workflow rerun before merge. Older run IDs and SHA references in the historical sections below are retained as evidence, not as current status.

## 1. Executive decision

The current executable candidate has passed the full automated Native and Cloud qualification on exact executable SHA `6c7c2c3e0efb86512faec84b6e551eef2a9f9417`:

| Gate | Workflow / evidence | Result |
|---|---|---|
| Native PHP matrix | [46585293223](https://github.com/darcreid163/okean-ai-admin/actions/runs/46585293223), PHP 8.2–8.5 | PASS |
| Native WordPress Smoke | Same run, 4 profiles: pinned compatibility, latest compatibility, PHP 8.5 latest, WooCommerce HPOS 11.3 | PASS — all 4 |
| Native ZIP build | Same run, build-artifact job | PASS |
| Native package provenance + install/boot | Same run, WP 7.0.6/PHP 8.3, latest/PHP 8.3, latest/PHP 8.5 | PASS — all 3 |
| Cloud Core contracts | [46585293221](https://github.com/darcreid163/okean-ai-admin/actions/runs/46585293221), PHP 8.2–8.5 | PASS |
| Cloud WordPress upgrade/restore | Same run, WP 7.0.6/latest and PHP 8.3/8.5 | PASS |
| Cloud browser contracts | Same run | PASS |
| Secret History Scan | [46585293290](https://github.com/darcreid163/okean-ai-admin/actions/runs/46585293290) | PASS |

### Built artifacts and package inspection

- Native Actions artifact: `wp-ai-admin-2.1.18`, artifact ID `15456992005`, outer artifact SHA-256 `45f3e9889ed09e58f3ff8b02603d87c79e2aa52ea4f8ebc1d2da461dee847aa5`. Its deterministic inner Native ZIP SHA-256 is `aaf95f57144d990e8f6a3a1c50fa5c536403fa1dc843d02765a5cce0a723900c`.
- Native inner ZIP contains 92 files under one `okean-ai-admin/` root. Manual archive inspection found no Cloud Core, tests, GitHub workflow, vendor, node_modules, environment, or credential paths. The plugin entry file reports version 2.1.18, DB schema 25, PHP minimum 8.2, and WooCommerce HPOS compatibility.
- Cloud Actions artifact: `wp-ai-admin-cloud-0.3.13-dev-candidate`, artifact ID `15456034931`, outer SHA-256 `4ebed10fadd02c6d2d9f9357875a17e57d91d8957942dc86d8227bb6c92ca53e`. Inner Cloud ZIP SHA-256 `10a174bbe931e0de2a9405b752b2aa583d4e5ddd16b1f18a68a0161ecb4503e6`; 32 files under one `wp-ai-admin-cloud/` root, including the approved `config/plans.json`.
- Cloud provenance records GitHub's PR merge ref `04332cad6ac32f1855a7047839508f25b70a8e68`; its tree hash `49a24e2c4c1836630556f0d83cae0442c0aaaa59` exactly matches candidate commit `6c7c2c3`. The merge ref has candidate `6c7c2c3` and main `a06c68e` as parents. The packaged source tree is therefore the exact tested candidate tree, not a different code snapshot.

**Decision:** executable-code qualification and disposable package acceptance are complete for SHA `6c7c2c3`. The current branch HEAD has two docs-only commits beyond that code SHA; rerun all required workflows on the final documentation HEAD before merge. Beta is not yet approved for public/paid self-service because the real Robokassa end-to-end flow, ChatGPT OAuth expiry/reconnect/revoke test, independent security review, and owner/legal publication facts remain open.

No merge of PR #253 into `main`, release tag, SVN submission, production deployment, payment enablement, tariff/account migration, licence mutation or customer-data operation is authorized by this audit.

## 2. Source-of-truth and repository boundaries

- `darcreid163/okean-ai-admin` is the only active development source for Native + Cloud Core.
- The repository is **PUBLIC** at the time of this audit. Treat every branch, commit, PR, Actions log and artifact as publicly disclosed. Never place production secrets, customer data, database dumps, private backups or merchant credentials in it.
- `darcreid163/wp-ai-admin` is a historical Native publication snapshot, not the development source.
- `darcreid163/wp-ai-admin-cloud-core` is a historical Cloud snapshot, not the development source.
- `WP-AI-ADMIN-TEST` is test-artifact storage only. Other independent repositories are outside this release.
- Do not copy older split-repository snapshots over the canonical monorepo. Do not mass-delete branches or historical evidence.
- The project must use its own Native plugin, Cloud Core and MCP Gateway. No third-party competitor integration is part of this product or release workflow.

### Candidate reconciliation

PR #253 remains OPEN and Draft. The follow-up PRs #255–#260 were integrated into the candidate branch. The six documentation-only commits from `main` after merge base `32fa28ca2edb3e66dbdc2c24fde09fe36e49237f` have now been integrated into the candidate branch with a reviewed two-parent merge commit `0c7884777c1149f8eb35055ab7f90b2383c3f791`. Its parents are candidate `071ea5381c54e13ca3166e77bc01e68e2bf41f28` and main `a06c68e52ad17f52bb16902e2f75211500a30163`. The merge used the already-reviewed candidate tree, which includes all three restored main-only drafts and the reconciled candidate versions of root README, publication plan and WordPress.org readme draft. GitHub compare now reports 0 commits behind and PR mergeable true. This is a merge of `main` into the feature branch only; PR #253 remains Draft/open/unmerged, and `main` itself was not changed.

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

**Integrated exact-head qualification — PASS on one SHA `1681bedf19194a01936a806350306b1b1464ea1b`:**
- Native validation [46377171704](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171704): SUCCESS. PHP 8.2/8.3/8.4/8.5; pinned and latest WordPress smoke; WooCommerce HPOS 11.3; full scoped Test Automation regression matrix; artifact build; exact-package checksum/provenance and install/boot on WordPress 7.0.6/latest with PHP 8.3/8.5. Release publication was skipped by PR policy.
- Cloud Core validation [46377171679](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171679): SUCCESS. Contracts on PHP 8.2/8.3/8.4/8.5, browser contracts, SQLite/MySQL tenant and payment/licence contracts, Cloud artifact and WordPress upgrade/restore on PHP 8.3/8.5.
- Secret History Scan [46377171699](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171699): SUCCESS. Full fetched Git refs/history and working tree scanned.

All three runs target exact executable-code SHA `1681bedf19194a01936a806350306b1b1464ea1b`. The subsequent release-audit/index commit changes documentation only. This closes BETA-01 and integrated PHP 8.5 gate BETA-08. Keep PR #253 Draft; do not merge it into `main` until remaining external acceptance and independent review are complete.

## 6. Release blockers and acceptance evidence

A gate is closed only when its evidence is attached to the canonical tracker and identifies the exact tested commit, environment and outcome.

| ID | Priority | Gate | PASS criteria | Current state |
|---|---|---|---|---|
| BETA-01 | P0 | Final integrated code qualification | Follow-ups #255, #256, #257, #259, #260 and audit #258 integrated; Native + Cloud + Secret Scan pass on one exact executable-code SHA | PASS — exact SHA `1681bedf19194a01936a806350306b1b1464ea1b`; Native 46377171704 / Cloud 46377171679 / Secret 46377171699 |
| BETA-02 | P0 paid / P1 closed beta | Robokassa checkout-to-licence E2E ([#203](https://github.com/darcreid163/okean-ai-admin/issues/203)) | Disposable WooCommerce HPOS shop, Test Mode checkout, valid signed ResultURL, invalid signature/amount rejection, duplicate/delayed callback idempotency, one-time reveal/replay denial, registered email, retry, Native activation, full/partial refunds and concurrency | OPEN; CI uses test doubles, not real gateway/browser/email |
| BETA-03 | P0 | Two-owner tenant/site isolation | Two independently owned accounts; negative cross-owner/site access, forged IDs, selected-site enforcement, revoke/replay denial and no cross-tenant quota/side effects | PASS — 32 cross-account isolation assertions on both SQLite and MySQL in Cloud workflow 46377171679 on exact SHA `1681bedf19194a01936a806350306b1b1464ea1b`; independent alpha/beta/gamma owners, site/token scopes, gateway denial before upstream call, idempotency, quota/ledger isolation, revocation and disconnect |
| BETA-04 | P0 | External OAuth expiry/reconnect ([#92](https://github.com/darcreid163/okean-ai-admin/issues/92)) | Clean external ChatGPT client; wait for actual access-token expiry; prove safe reconnect/renewal behavior, unchanged scopes/site selection, revocation and replay denial; no token values in evidence | OPEN |
| BETA-05 | P0 | Staging operation lifecycle and restore | Disposable staging backup; Read → Sandbox → Diff → Approval → Apply → Verify → Receipt/Proof → Rollback → Verify; restore backup and verify site identity, grants, operation ledger and quota. Test default human approval and explicitly enabled automatic/Test Automation approval: setting must reach approve/apply, remain session/site scoped, and reject invalid, expired or replayed approval | PASS — Native disposable WordPress matrix in workflow 46377171704 on exact SHA `1681bedf19194a01936a806350306b1b1464ea1b`: real 15-minute Test Automation session with AI Lifecycle Control concurrently enabled; tagged approve/apply/verify/rollback/verify; full regression matrix (content, WooCommerce, Elementor, options, files, Gutenberg, media, menus) returned PASS with FAIL=0 and baseline_restored=true. Untagged operation, wrong MCP client, replayed apply, expired session and enabled-but-invalid/missing-session-ID config were denied. Native full code+DB restore/re-upgrade and Cloud upgrade/restore passed, preserving identity, paired credentials, OAuth client/token, operation ledger and quota/usage state. Disposable CI only; no production writes |
| BETA-06 | P0 | Final release artifacts | Exact approved SHA; Native-only ZIP and separate Cloud package; checksums/provenance; secret scan; dependency/license notices; clean install, upgrade and boot of exact artifacts | PASS — exact SHA `1681bedf19194a01936a806350306b1b1464ea1b`; Native artifact 15357660004 SHA-256 `6f7fe5c16038f779652afbb26d4a1bf99e9d227fa6faa724f649bb3aa821aa28`; Cloud artifact 15356638270 SHA-256 `2af7420028fbb99f69aadff4890dd88489f20dea7fb0a2dda4998ac07df05faf`; provenance/checksum, ZIP integrity, Native clean install/boot on WP 7.0.6/latest + PHP 8.3/8.5 and Cloud source hashes/upgrade/restore passed |
| BETA-07 | P0 | Product/legal release review | Terms, Privacy, data retention/deletion, hosting/subprocessor disclosure, refund policy, support/security contact, IP ownership, third-party notices, WordPress.org contributor identity/readme validation if submitting there | OPEN — read-only wpaiadmin.ru review on 2026-11-30 found Privacy Policy page #3 and Refund Policy page #17 are DRAFT sample/template pages; Privacy contains proposed-text markers and an http URL, Refund contains generic physical-goods copy and placeholders ({email}, {physical address}); no published Terms of Service page was present in the 59-page listing. Checkout page #15 is published. Owner/legal review and publication required; no production edits were made. Support contact and data-flow/subprocessor disclosures require owner confirmation. |
| BETA-08 | P1 | PHP 8.5 compatibility | Native and Cloud test matrix on PHP 8.5 matching observed live hosts; no warnings/fatals; install/upgrade and critical lifecycle smoke | PASS — exact SHA `1681bedf19194a01936a806350306b1b1464ea1b`; Native 46377171704 and Cloud 46377171679, including PHP 8.5 WordPress/package/upgrade checks |
| BETA-09 | Conditional | Windows file replacement ([#233](https://github.com/darcreid163/okean-ai-admin/issues/233)) | Dedicated Windows replacement/failure tests only if Windows hosting is included in the supported deployment promise | DEFERRED; fail-closed behavior remains required |

### Additional code-review finding — partial-refund key reveal

The candidate's refund ledger changes a payment status to `partially_refunded` while preserving the entitlement, but the one-time reveal endpoint originally accepted only `settled`. This could block an unused key reveal after a partial refund. Targeted fix and status-contract test from [#259](https://github.com/darcreid163/okean-ai-admin/pull/259) are integrated into the #253 candidate and covered by the passing integrated Cloud and Native validation. Real Robokassa Test Mode refund/reveal E2E remains part of BETA-02.

### Required operation families

The disposable CI staging acceptance now exercises the supported write-family matrix and scoped Test Automation behavior. Manual approval remains the default; when the temporary Test Automation setting is enabled, it takes precedence over broader AI Lifecycle Control and is bound to the session owner and first MCP client. Untagged operations, wrong clients, replay, expiry and invalid enabled-session configuration fail closed. The matrix verifies baseline restoration. Any separate external staging environment must still be treated as a no-production-data test target; do not test by mutating production business data.

## 7. Compatibility and coexistence observations

Both observed live sites run PHP 8.5.13. PR [#260](https://github.com/darcreid163/okean-ai-admin/pull/260) extended Native and Cloud Core contracts to PHP 8.5. The final integrated SHA `1681bedf19194a01936a806350306b1b1464ea1b` passed PHP 8.5 latest-WordPress smoke, package install/boot and Cloud upgrade/restore in Native [46377171704] and Cloud [46377171679].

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

1. **Documentation and PR reconciliation:** COMPLETE — all six main-branch documentation commits were reviewed and integrated into the candidate branch with merge commit `0c7884777c1149f8eb35055ab7f90b2383c3f791`; GitHub compare reports 0 behind and mergeable true. PR #253 remains Draft/open/unmerged.
2. **Integrated code candidate and prior exact-head CI baseline:** BASELINE PASS — #255, #256, #257, #259 and #260 are integrated into #253; executable-code SHA `1681bedf19194a01936a806350306b1b1464ea1b` passed Native, Cloud and Secret History Scan (46377171704 / 46377171679 / 46377171699). Subsequent changes include Local Owner quota runtime enforcement and its real WordPress acceptance test; those changes remain unqualified until the current exact HEAD passes.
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

Until then the correct status is **PRIOR INTEGRATED BASELINE CI PASS / LATEST LOCAL-OWNER QUOTA CANDIDATE NOT YET EXACT-HEAD QUALIFIED / EXTERNAL BETA ACCEPTANCE AND BRANCH RECONCILIATION INCOMPLETE**.


## 13. WordPress.org publication and legal documentation — 30 November 2026

A Native-only publication plan, English and Russian user guides, WordPress.org readme draft, English and Russian Privacy Policy drafts, English and Russian Terms of Service drafts and legal/licensing review checklist have been added to this candidate branch. The documentation index links the complete publication pack.

The technical data-flow document was reconciled with the current OAuth implementation:
- Authorization Code + PKCE S256 only.
- Access-token lifetime: 3600 seconds.
- No refresh tokens are issued.
- The refresh_token grant and offline_access scope are rejected.
- Completed idempotent tool results may be stored in sealed Cloud response storage; the service is not described as zero-retention.

The retention note now states that uninstall/deactivation does not erase Cloud data and that account suspension is not permanent data erasure.

**These documents are drafts, not final legal notices.** Operator identity, privacy/support contact, subprocessors, processing regions, retention periods, data-subject request process, account deletion workflow, governing law, payment/refund terms and public policy URLs remain unconfirmed. The readme placeholders for WordPress.org usernames, minimum WP/PHP versions, tested version, exact release tag, support URL and screenshots must be replaced from the final Native package.

### Current test evidence and remaining manual gates

- Executable code SHA `1681bedf19194a01936a806350306b1b1464ea1b`: Native [46377171704](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171704), Cloud Core [46377171679](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171679) and Secret History Scan [46377171699](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377171699) all SUCCESS.
- Documentation-only HEAD `a00d3f6fc949e888f64aabde72574924d0bb10e6`: Native [46377958036](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377958036), Cloud Core [46377958758](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377958758) and Secret History Scan [46377958104](https://github.com/darcreid163/okean-ai-admin/actions/runs/46377958104) all SUCCESS.
- The latest executable candidate SHA `59229a7d6454a01bbf2f51ef8c523a16a82ad86e` contains Local Owner quota enforcement and a WordPress/MySQL 50/51 acceptance test. Its fixture now fails closed when a Free ledger already exists and asserts that action 51 returns `oai_quota_exceeded` with HTTP status 429 before the callback runs. Exact-head Native, Cloud Core and Secret History Scan confirmation is still pending; no workflow run or commit status was returned for this SHA.
- External Robokassa Test Mode E2E, actual ChatGPT expiry/reconnect, independent security review and owner/legal publication approval remain open.

No main merge, release tag, SVN submission, publication, production deployment, payment enablement or customer-data mutation is authorized by this documentation update.


## 14. WordPress.org source-level review findings — 30 November 2026

### Metadata and readme

The Native entry point is `okean-ai-admin.php` with Version 2.1.18, Requires at least 6.4, Requires PHP 8.2, Tested up to 7.1, WooCommerce minimum 8.0 and WooCommerce tested up to 11.3.0. The current root `README.txt` matches the plugin version and has five tags. The disposable metadata test checks header presence, tag count, stable-tag/version match and required section structure; it is **not** the official WordPress.org readme validator. The official validator remains a submission gate.

The existing readme describes Cloud as optional and gives a general privacy disclosure, but it does not yet link to published Cloud Privacy Policy and Terms URLs or provide a complete subprocessor/processing-region disclosure. Those public documents are not ready; do not submit the current readme until they are published and linked.

### Local Owner and Cloud quota separation — owner decision and implementation

The owner confirmed that autonomous Local Owner without a valid Cloud pairing must be limited to the Native Free plan: **50 billable tool actions per UTC calendar day**. Existing zero-unit service helpers (status, receipts, proofs, preview, verification and rollback) remain non-deductible; no feature is removed from the Free feature set.

The implementation in this candidate:
- OAI_Quota::PLANS now matches the Cloud tariff catalogue: Free 50, Daily 500, Pro 2,000, PRO+ 5,000 and PRO++ 10,000 per day.
- A valid unpaired Local Owner licence resolves to the free plan even if a stale paid oai_plan option exists.
- The engineering/unmetered bypass has been retired; is_engineering_access() remains as a deprecated compatibility method returning false, and quota admission paths no longer skip Local Owner metering.
- Local daily period keys and reset timestamps use UTC, matching Cloud's calendar_day_utc tariff policy.
- Dashboard displays the enforced local Free balance only while unpaired. If Cloud is paired but signed server usage is unavailable, it shows unavailable server data rather than a local counter.
- tests/quota-authority.php now covers Local Owner Free selection, exact 50/day status, UTC day boundary, complete Native PRO++ fallback tier, Cloud-plan precedence after pairing and the absence of unlimited engineering access. The Native validation workflow already invokes this test.
- tests/wordpress-local-owner-quota.php is wired into the real disposable WordPress/MySQL smoke matrix. It verifies 50 successful billable operations, rejection of action 51 before dispatch, zero-unit helper exemption, stale paid-plan override protection and cleanup of the disposable quota fixture. This test has been added but is not yet qualified until exact-head Native workflow passes.

Exact-head workflow and full disposable WordPress execution are still required before treating this as qualified. Tracking issue: [#261](https://github.com/darcreid163/okean-ai-admin/issues/261).

### Uninstall behavior corrected in documentation

The Native source contains an explicit per-site administrator opt-in for deleting a reviewed allowlist of Native-owned local tables/options/transients during uninstall. The option is off by default, does not run on deactivation or upgrade, does not delete WordPress content or other plugins' data, and is checked separately per Multisite site. This local deletion option does not erase Cloud account records or Cloud ledger/audit evidence. The data-flow, retention, user guide, privacy, terms and readme drafts have been aligned to this behavior.

### Provenance and third-party references

The source repository retains `THIRD-PARTY.md` as development-only provenance and the repository-boundary test continues to require its attribution row; this preserves the history and does not conceal source reuse. Inspection of previously qualified workflow artifact `15357660004` (outer artifact SHA-256 `6f7fe5c16038f779652afbb26d4a1bf99e9d227fa6faa724f649bb3aa821aa28`; inner Native ZIP SHA-256 `3ac8e829dc5a1fa388634baeb48ee24472129f2be8a06681beb3b63b0581f703`) showed that the file, plus WPVibe mentions in two PHP comments and the starter-theme README, had entered the ZIP. No third-party source code was found in the archive. In this candidate, `tools/build-native-candidate.py` now excludes `THIRD-PARTY.md` from the distribution, rejects WPVibe/`vibe-ai`/Awesome Motive references in any packaged file, and the shipped PHP/starter-theme comments have been neutralized. The exact new ZIP has not yet been built or tested, so the old artifact is not suitable for WordPress.org submission; exact-head Native CI and package inspection must confirm the corrected boundary.

### Test status after this review

The last exact-SHA executable-code qualification remains `1681bedf19194a01936a806350306b1b1464ea1b` with Native, Cloud Core and Secret History Scan PASS. The subsequent docs-only HEAD `a00d3f6fc949e888f64aabde72574924d0bb10e6` also passed all three workflows. The current candidate also includes executable Local Owner quota enforcement and a real WordPress/MySQL 50/51 acceptance test. The latest PR HEAD is `a3f813fc9011a96502591abeeab2e49e61f3c5ba`; its Native, Cloud Core and Secret History Scan workflows are queued/pending as recorded above. Do not mark the latest head requalified until all three workflows are observed as successful.

No merge, tag, SVN submission, publication, production deployment, payment enablement or live data mutation was performed.


## 15. Documentation reconciliation — 30 November 2026

The following candidate-branch documents were refreshed to remove stale release claims and align with the current source-of-truth audit:

- Root `README.md`: corrected repository visibility to PUBLIC, current Native/Cloud candidate versions, approved five-tier tariff table, Local Owner vs paired Cloud quota authority, PR #253 state, exact-head CI limitation and remaining Beta blockers. Removed obsolete tariff values and old main-branch descriptions.
- `docs/README.md`: current release authority, candidate status, historical snapshot warnings and navigation to the current legal/publication pack.
- `SECURITY.md`: current repository visibility, candidate SHA, baseline-vs-current CI distinction, branch divergence and external security/payment gates.
- `docs/WORDPRESS-ORG-PUBLICATION-PLAN.md`: current candidate qualification and branch status; publication remains blocked by missing owner/legal facts and external acceptance.
- `docs/RELEASE-INTEGRATION-STATUS-2026-11-25.md`: prominently marked as a superseded historical snapshot; its old SHAs, artifact IDs and ahead/behind counts must not be treated as current.
- `docs/LEGAL-COMPLIANCE-CHECKLIST.md`, `docs/PRIVACY-AND-DATA-DISCLOSURE-DRAFT.md` and `docs/USER-DOCUMENTATION-DRAFT-RU.md`: restored from `main`, labeled as drafts and indexed. Duplicate topics are explicitly marked for consolidation against the existing candidate English/Russian user guides, Privacy drafts and legal review.

The PR branch now contains the six main documentation commits in its ancestry via merge commit `0c7884777c1149f8eb35055ab7f90b2383c3f791`; GitHub compare reports 0 behind and mergeable true. No force-push or merge of PR #253 into `main` was performed. No tag, SVN submission, publication or deployment was performed.

The latest executable/test candidate remains `59229a7d6454a01bbf2f51ef8c523a16a82ad86e`; the current PR HEAD is `a3f813fc9011a96502591abeeab2e49e61f3c5ba`. Its Native, Cloud Core and Secret History Scan runs are now queued/pending. The merge commit and documentation updates do not alter packaged runtime code, but all three current-head workflows must finish successfully before release qualification.



## 16. Tariff cleanup and current exact-head follow-up — 1 December 2026

**Current PR #253 HEAD:** `c75f8bfe3a40ea5fa30da459c03b4700f6a6946a`.

### Active catalogue disposition

- Candidate Cloud source `wp-ai-admin-cloud/config/plans.json` is `tariffs-v5-20261123`, with `default_scheme=tariffs_v3`, exactly five active slugs (`free`, `daily`, `pro`, `business`, `businesspro`) and no active legacy plan table or `tariffs_v2` scheme.
- Candidate catalogue contains only current monthly/yearly checkout products and approved prices; all quotas are daily UTC.
- Default `main` still has `tariffs-v4-20261116`, `default_scheme=tariffs_v2` and a stale `legacy_plans` block. This is a known outdated base-branch configuration and must be replaced by the reviewed #253 integration before the default branch is treated as current. Do not copy the old configuration back into the candidate.
- Added [Tariff Catalogue Policy](TARIFF-CATALOGUE-POLICY.md) and `tests/current-tariff-catalogue.php`. Cloud CI runs the contract to enforce the exact active catalogue, quotas, prices, checkout mappings and absence of legacy aliases from active configuration.
- Historical payment/callback records, financial receipts, quota ledger events, audit evidence, issued licences and activation history are retained. Historical entitlement formats may be read only to honor already-existing entitlements; they cannot be selected for new purchases or new licence issuance. No historical customer is silently repriced or migrated.

### Exact-head test fixes

- `tests/cloud-license-activation.php`: pending activation fixture now uses the current daily `tariffs_v3` period instead of an invalid monthly `tariffs_v3` combination.
- `tests/wordpress-pending-intent.php`: distinct MCP payloads now use distinct JSON-RPC request IDs; an identical retry keeps the original ID; a new request ID is used after a terminal operation.
- Added active catalogue contract and linked its policy from the root README and documentation index.

### CI evidence and remaining work

The immediately preceding exact-head run for `48e92390918c2771fef69976583159b6a44f6da1` failed Native validation:
- Cloud licence activation fixture asserted that signed usage was accepted, but its monthly period was mislabeled as current `tariffs_v3`.
- WordPress smoke failed in `wordpress-pending-intent.php` because different arguments reused one JSON-RPC request ID, correctly tripping the replay/idempotency guard.
- Cloud Core and Secret History Scan passed on that previous SHA.

Both test causes were corrected in the candidate. New exact-head runs for `c75f8bfe3a40ea5fa30da459c03b4700f6a6946a`:
- Native: [46583107445](https://github.com/darcreid163/okean-ai-admin/actions/runs/46583107445) — queued at audit update.
- Cloud Core: [46583107463](https://github.com/darcreid163/okean-ai-admin/actions/runs/46583107463) — pending at audit update.
- Secret History Scan: [46583107453](https://github.com/darcreid163/okean-ai-admin/actions/runs/46583107453) — in progress at audit update.

Do not mark this candidate qualified until all three exact-head workflows pass. Inspect the new tariff contract output and full WordPress smoke logs, then build and inspect the exact Native ZIP and run clean package install/upgrade acceptance.

PR #264 remains a separate older implementation of signed Cloud plan resolution. PR #253 now contains the newer tariff-verifier and MCP synchronization path tracked under #265; compare the exact behavior and regression coverage before closing #264 as superseded. No PR merge, tag, production deployment, tariff/account migration, customer-data deletion or payment enablement was performed.


### Follow-up after first WordPress smoke matrix

The first exact-head Native matrix exposed one remaining assertion mismatch in `tests/wordpress-pending-intent.php`: an exact retry with the same JSON-RPC ID and identical arguments correctly replays the original successful MCP response, while the test incorrectly expected a second duplicate-intent error. The fixture now asserts that the retry returns the original operation ID and does not create another SQL row. Different payloads retain different JSON-RPC IDs; a new request ID after the original operation reaches a terminal state remains a new intent. This preserves the transport's idempotent replay contract rather than weakening the production replay guard.

The pinned-compat Smoke job failed at this assertion; the other PHP-version matrix jobs passed, and the remaining Smoke profiles were still running when this correction was committed. New exact-head CI is required for the corrected test. Historical `tariffs_v2` and `legacy_monthly_v1` are explicitly documented as migration-only inputs for existing accounts; Cloud resolves them to current `tariffs_v3` daily terms. They are not active offers or new-licence inputs.
