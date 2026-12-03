# WP AI Admin — consolidated Release Audit

**Date:** 3 December 2026  
**Status:** **PUBLICATION BLOCKED — NOT PUBLISHED**  
**Canonical candidate:** [PR #282](https://github.com/darcreid163/okean-ai-admin/pull/282)  
**Production mutation status:** none

This is the current release audit. Older dated audits remain historical evidence only. PR #282 remains Draft and must not be merged, tagged, published or deployed until all gates below are closed.

## 1. Executive result

The working production runtime was healthy at the point of the initial read-only audit. The active server entitlement was PRO++ / businesspro, 10,000 actions per UTC day, on tariffs_v3. Native reported direct live writes disabled and human approval required.

The GitHub project was not ready when this audit began. PR #282 removed local plan/quota tables but still retained local licence/quota execution paths. Those gaps were identified and reconciled with the stronger Cloud-only Native implementation from PR #269 and the WooCommerce rollback freshness fix from PR #280. Additional correctness defects were found and fixed in the integration branch.

The candidate is Native 2.1.19 / Cloud Core 0.3.13-dev. It remains a candidate only. Latest exact-head CI is running; earlier CI runs include failures that were corrected but do not qualify the current SHA. Do not mark the candidate green until all three workflows complete on the same latest HEAD.

## 2. Production baseline — read-only observations

Observed through the registered Cloud site tool before the connector became unavailable:

| Component | Observed value |
|---|---|
| Native | 2.1.18 |
| Cloud Core | 0.3.13-dev |
| WordPress | 7.1.5 |
| PHP | 8.5.13 |
| WooCommerce | 11.3.1 |
| Elementor | 4.4.2 |
| Theme | Woodmart Child 1.0.0 |
| Active plugins | 14 of 16 |
| Cloud Gateway | enabled |
| Cloud DB schema | 4 |
| Cloud plan policy | tariffs-v3 |
| Active entitlement | PRO++ / businesspro |
| Entitlement scheme | tariffs_v3 |
| Daily quota | 10,000 actions / UTC day |

Runtime diagnostics reported DB, REST, HTTPS, uploads, WooCommerce and Elementor healthy. Native reported 44 registered commands, 36 handlers and zero missing handlers. Direct live-write execution was false; human approval was required. AI Lifecycle Control was off in the observed runtime.

The read-only options snapshot showed the plan-alias migration flag set and wpai_gateway_quota_cutover_v1 absent. No migration or option update was issued. The current tariffs_v3 PRO++ account and licence must remain unchanged by any retired-scheme migration.

### Connector availability limitation

After the initial successful read-only calls, a later Cloud site-tool request returned site_unavailable (404), and cloud_sites_list returned an empty list. No disconnect, re-pair, pairing reset or mutation was requested or issued. This is a connector-side availability change; it is not evidence that the production WordPress installation itself is disconnected. Further live product/order/source verification is blocked until the Cloud site registration is available again.

### Quota accounting during audit

The last available usage projection reported 14 used, 2 reserved and 9,984 remaining. One read-only operation-history request returned request_outcome_pending_reconciliation and was not retried with a new idempotency key. The origin of both reservations was not independently established. No quota reset was performed.

### Source parity limitation

The available remote file interface did not permit reading PHP source from plugin directories. Exact SHA-256 parity between installed production PHP files and GitHub source remains unverified. Runtime behavior and version headers are not a substitute for byte-for-byte source verification.

## 3. Canonical tariff and entitlement rules

Cloud Core is the only source of truth. Canonical catalogue: wp-ai-admin-cloud/config/plans.json, version tariffs-v5-20261123, active scheme tariffs_v3.

| Plan | Slug | Actions/day UTC | Monthly | Annual | Sites |
|---|---|---:|---:|---:|---:|
| Free | free | 50 | 0 ₽ | — | 1 |
| Daily | daily | 500 | 899 ₽ | 9,999 ₽ | 1 |
| Pro | pro | 2,000 | 1,499 ₽ | 16,999 ₽ | 1 |
| PRO+ | business | 5,000 | 3,999 ₽ | 46,999 ₽ | 5 |
| PRO++ | businesspro | 10,000 | 8,999 ₽ | 105,999 ₽ | 50 |

Mandatory rules:
- Every newly registered WordPress user receives a server-issued lifetime FREE licence with 50 actions/day immediately; no beta allowlist or manual beta admission.
- Paid licences require verified payment settlement or explicit owner/admin issuance.
- Repeated FREE provisioning must preserve a valid active paid licence.
- Native contains no local tariff catalogue, Local Owner licence authority or local quota fallback.
- Without a fresh valid signed Cloud entitlement, billable actions fail closed.
- All plans have the same feature set; quota limits billable action count, not tool visibility.
- Daily periods are UTC calendar days.
- Historical payment, licence, activation, quota and audit evidence must be retained.
- Retired-scheme cutover must not rewrite tariffs_v3 production accounts or their linked licences.

## 4. GitHub repository and PR reconciliation

- Canonical repository: darcreid163/okean-ai-admin.
- Default branch main observed at SHA 5b2f0508c5eb68846009e17d5d18455a5aa10097.
- Current integration PR: #282, branch integration/cloud-free-native-diagnostics-20261203.
- PR #282 is Draft/open and GitHub reports mergeable; no merge or deployment occurred.
- Candidate Native version 2.1.19, DB schema 25.
- Candidate Cloud Core version 0.3.13-dev, Gateway schema 4.

PR disposition:
- #253 and #268 are merged into main.
- #279, #267, #271 and #281 are closed unmerged; accepted changes were consolidated/reconciled in #282.
- #269 supplied additional Native Cloud-only entitlement and security changes. Relevant code/tests were transplanted into #282.
- #280 supplied the WooCommerce rollback cache freshness fix. The relevant patch was combined with #269 external REST read-only changes in #282.
- #270 remains excluded because its older role-marker eligibility model conflicts with the later server licence-registry policy.
- #266 i18n remains a separate optional effort and is outside the release freeze.
- #269 and #280 should be closed as superseded only after the current #282 exact-head CI is green and the transplant is confirmed.

## 5. Changes now represented in PR #282

### Cloud Core
- New WordPress registrations are provisioned with server-owned FREE entitlement.
- FREE provisioning is idempotent and preserves a valid active paid licence.
- Entitlement checks require a server licence or exact owner/scheme/plan-bound migration evidence.
- Explicit wpai_gateway_access_revoked marker is respected; eligibility backfill cannot silently restore revoked service access.
- Cloud admin operator bootstrap is capability-gated and independent of public Gateway enablement.
- operatorCore, operatorStore and operatorOwner no longer route administrative licence/quota work through public core/owner gates.
- Public REST/MCP remains gated when Gateway is disabled.
- Safe diagnostics expose incident ID and bounded metadata only, never raw exception text or stack traces.
- Retired-scheme migration tests explicitly prove an active tariffs_v3 PRO++ account and linked licence remain unchanged.

### Native
- Local quota reservation/consumption is retired for normal production use.
- Local Owner licence activation exists only as an explicit disposable localhost test fixture.
- Local licence option is retained for rollback/history but cannot grant a production entitlement.
- Billable MCP calls require verified paired Cloud Gateway dispatch; direct Application Password/OAuth/legacy MCP writes cannot self-meter or bypass Cloud.
- External REST/Application Password/Bearer clients are read-only; wp-admin human workflows remain the explicit local approval surface.
- Native Agent is read-only and cannot directly execute writes.
- Native OAuth requires a fresh signed Cloud entitlement; refresh_token and offline_access remain prohibited.
- Control Plane validates server-defined signed limits without duplicating a plan-to-limit catalogue in Native.
- Legacy read-only Bearer identity is bound to the current authenticated wp-admin administrator, not derived from a local licence record.
- WooCommerce rollback conflict checks refresh product/post/taxonomy caches and read persisted taxonomy relationships before comparing snapshots.

### Build and documentation
- Native candidate version 2.1.19.
- Candidate Build ID: 2.1.19-cloud-authority-v2-20261203.
- BUILD-SIGNATURE.txt and BUILD_SIGNATURE.txt are identical metadata files, explicitly not cryptographic signatures.
- README.md, README.txt, docs/README.md and MIGRATION-STATUS.md were reconciled with the working server and candidate.
- MIGRATION-STATUS.md explicitly says PUBLICATION BLOCKED — NOT PUBLISHED.

## 6. Important defects found during qualification

1. **Local licence/quota authority remained in Native after plan tables were removed.** Fixed by transplanting Cloud-only OAI_License/OAI_Quota and central dispatch restrictions from #269.
2. **External REST/Application Password writes could bypass the Cloud-only execution boundary.** Fixed by making external REST clients read-only.
3. **Agent write execution was not fully constrained to Cloud.** Fixed by read-only Agent path.
4. **Control Plane retained duplicated tariff/limit assumptions.** Replaced with validation of signed server-defined plan limits.
5. **Pairing could create a Local Owner entitlement.** Removed from production pairing; local activation remains disposable-test-only.
6. **Eligibility backfill could override explicit service-access revocation.** Fixed and covered by FREE provisioning regression.
7. **Operator identity/store path still called public Gateway readiness methods.** Fixed and guarded by source-contract tests.
8. **WooCommerce rollback conflict checks could read stale product/taxonomy caches.** Combined #280 cache refresh with #282 persisted taxonomy reads.
9. **Upgrade/restore acceptance still expected local licence to grant entitlement and used stale candidate version.** Updated to prove the legacy local record is preserved but inert after upgrade to 2.1.19, including the second re-upgrade phase.
10. **Build metadata retained an old build ID/date after source reconciliation.** Updated to a new 2026-12-03 build ID and refreshed runtime evidence labels.
11. **Root release docs contained stale PR #253/Local Owner status.** Replaced current index/status with PR #282 candidate and current server baseline.

## 7. CI evidence and current status

### Earlier exact-head evidence (historical, not current qualification)

- SHA d24bce51e7708b49b916e03b681432289c9752ec: Native, Cloud and Secret History Scan passed before the later Cloud-only Native transplant.
- SHA 62090914813d20ae5ac3e7fe05c81b6e5e26ccd8: Secret History Scan passed; Native smoke exposed stale version/local licence assertions and the publication-boundary check.
- SHA d3af025c88254f5e55a0c168459b2ade3ea7860c: PHP matrices and Secret History Scan passed, but Native WordPress smoke exposed the second-upgrade phase assertion. This was corrected in the next commit.
- These earlier results do not qualify the latest candidate.

### Latest exact-head checks

The latest code/test head before documentation-only cleanup was 29d88174892f2617b35d28a3c3166404ce053ea4. PR workflow runs:
- Native validation: 47052716981 — running at last check.
- Cloud Core validation: 47052717012 — queued at last check.
- Secret History Scan: 47052716976 — running at last check.

The latest branch head after that code/test head contains documentation-only cleanup. Check the current PR Checks tab for final run state; do not infer success from in-progress or previous-SHA runs.

### Earlier failures and corrections

- Native-only publication boundary failed because MIGRATION-STATUS.md lacked the required explicit publication state. Fixed by adding PUBLICATION BLOCKED — NOT PUBLISHED.
- Upgrade smoke first failed because the test expected Native 2.1.18 after the candidate was bumped to 2.1.19. Fixed.
- Upgrade smoke then failed because the legacy local licence assertion treated the local option as an entitlement. Fixed to assert the legacy record is preserved but ignored by the Cloud-only candidate.
- The second upgrade phase was initially classified as historical; corrected to treat both upgraded and upgraded-again as candidate phases.
- The exact latest-head CI must confirm these corrections.

## 8. Remaining risks and unknowns

- Production source-file hashes cannot be verified through the available file scope.
- The Cloud site connector later returned site_unavailable and an empty site list; re-pair/reconnect is required before further live catalogue/product/order checks. Do not create a new registration or reset the existing pairing until the reason is known.
- The production account/licence inventory by quota scheme was not available. Since wpai_gateway_quota_cutover_v1 was absent, the candidate's first migration path may process legacy accounts. The migration is idempotent/audited and current tariffs_v3 PRO++ is protected by regression, but the complete production impact must be inventoried before deployment.
- No real Robokassa browser checkout/callback/email/reveal/refund E2E was executed.
- No actual ChatGPT OAuth expiry/reconnect/revoke E2E was executed.
- No two-independent-owner production-like tenant isolation acceptance was executed in this session.
- No exact production Native ZIP was deployed or tested.
- Legal/privacy/terms/refund/support/subprocessor/retention disclosures remain draft and need owner/legal review.
- Independent security review remains open.
- The user's local Docker lab was unavailable during this session; CI disposable WordPress matrix is not a substitute for the user's manual acceptance.

## 9. Final release gates — must all close

1. Latest exact PR #282 HEAD: Native validation, Cloud Core validation and Secret History Scan all green on one commit or documented docs-only successor.
2. Review exact Native ZIP and Cloud artifact provenance, checksums and package contents.
3. Disposable WordPress clean install, upgrade, full code+DB restore and repeat upgrade on exact candidate artifacts.
4. Two-account FREE 50/day onboarding and cross-tenant isolation.
5. Existing PRO++ account pairing and signed Cloud projection compatibility; verify no local plan/license/quota fallback.
6. Cloud MCP write dispatch: sandbox → explicit approval → apply → verify → receipt/proof → rollback; direct REST and Agent writes blocked.
7. Robokassa Test Mode checkout, signed callback, payment ledger, licence issuance, one-time reveal, email retry, partial/full refunds, duplicate and out-of-order callbacks.
8. OAuth PKCE, expiry, reconnect and revocation; no refresh-token grant or offline_access.
9. WooCommerce HPOS, product/taxonomy rollback conflicts, Elementor, Gutenberg, Media, Menus and files lifecycle acceptance.
10. Inventory production legacy quota schemes and review the exact migration plan; verify current tariffs_v3 accounts/licences, OAuth/site identities and keys remain intact.
11. Independent security review, legal/privacy review and final publication metadata.
12. Owner's explicit approval for merge, release and production deployment.

## 10. Actions explicitly not performed

- No merge of PR #282 into main.
- No tag, release, WordPress.org submission or publication.
- No production deployment or plugin update.
- No Cloud DB migration or quota cutover.
- No licence issue/revoke/reactivate or quota reset.
- No payment mode change or real charge.
- No pairing reset, site disconnect or re-registration.
- No production content, product, order, user or option write.

**Final decision:** the repository is substantially more consistent and secure than the starting PR #282, but it is not yet beta-ready. Keep PR #282 Draft and production unchanged until the exact-head CI and all external acceptance gates are complete.
