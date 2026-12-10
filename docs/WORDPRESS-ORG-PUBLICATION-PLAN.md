# WP AI Admin — WordPress.org publication plan

**Status:** working publication checklist, 30 November 2026. Not an approval or a statement that the candidate is ready to submit.

**Current candidate control:** PR #253 is OPEN/Draft/unmerged. The latest executable/test change is `59229a7d6454a01bbf2f51ef8c523a16a82ad86e`; current PR HEAD is `a3f813fc9011a96502591abeeab2e49e61f3c5ba`. Native run 46418793500 and Secret History Scan 46418793533 are queued; Cloud Core run 46418793521 is pending. The candidate branch now contains all six documentation commits from `main` via merge commit `0c7884777c1149f8eb35055ab7f90b2383c3f791`. File-by-file review restored three missing drafts and reconciled overlapping publication-plan/readme files. They were integrated into the candidate branch with merge commit `0c7884777c1149f8eb35055ab7f90b2383c3f791`; GitHub compare reports 0 behind and `mergeable:true`. PR #253 remains Draft/open/unmerged. See [the 30 November Release Audit](RELEASE-AUDIT-2026-11-30.md). The canonical development repository is currently **PUBLIC**; treat its contents as disclosed.


## 1. Publication target and repository boundaries

- Canonical development source: darcreid163/okean-ai-admin (current integration candidate PR #253).
- Public Native-only repository `darcreid163/wp-ai-admin`: historical 2.1.16 snapshot; not the current release source. It is a possible destination for a separately reviewed Native-only export, not the authoritative development source; do not overwrite it until the exact candidate is approved and the export/package checks pass.
- Cloud Core split repository darcreid163/wp-ai-admin-cloud-core: historical 0.3.6 snapshot; not the current release source.
- Current candidate components: Native 2.1.18 / DB schema 25 and Cloud Core 0.3.13-dev / Gateway schema 4.
- The WordPress.org package must contain Native plugin code only. Do not include Cloud Core, private service configuration, credentials, production data, test artifacts or unrelated repository files.

The active integration PR #253 remains Draft/open and unmerged. The candidate must be qualified and exported to the Native-only repository from the exact approved commit. Do not submit the historical public snapshot as the release.

## 2. Official directory requirements

Before submission, check the current official requirements:
- GPLv2 or later or a compatible license for all distributed code, data and images.
- Human-readable source and a complete, stable plugin package.
- Complete and accurate main plugin header and root readme.txt.
- Clear documentation of external services, when they are contacted, what data is sent, and links to service terms/privacy policy.
- Explicit consent for external service connections; no hidden tracking.
- No trialware, artificial locks or paid gates on functionality included in the plugin code.
- A paid SaaS integration must provide substantial service functionality; it cannot exist solely to validate keys or move arbitrary code out of the plugin to evade the rules.
- No remotely delivered executable code outside permitted service-management cases.
- No unsolicited public-site credits or links.
- A complete ready-to-install ZIP at submission; after approval, the WordPress.org SVN repository must be used for distribution.

Primary sources:
- https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/
- https://developer.wordpress.org/plugins/wordpress-org/planning-submitting-and-maintaining-plugins/
- https://developer.wordpress.org/plugins/wordpress-org/how-your-readme-txt-works/
- https://developer.wordpress.org/plugins/wordpress-org/common-issues/
- https://wordpress.org/plugins/developers/add/

## 3. WP AI Admin-specific review risks

### 3.1 Native versus Cloud

Document exactly which features execute locally in Native and which require WP AI Admin Cloud. Cloud must provide genuine, substantial service functionality: authenticated multi-site registration, tenant/site/scope authorization, MCP request routing, bounded tool execution, quota/idempotency controls and associated account/security services. The service must not be presented as a thin licence-key validator.

The directory package must not artificially disable local functionality included in the distributed code because a trial expires, a quota is exhausted or a user has not paid. Review every licence, plan, quota and feature-flag branch in Native. If a capability is intrinsically Cloud-hosted, explain that dependency transparently and do not claim it is a local feature. The current approved product behavior is: after explicit administrator consent, an unpaired Local Owner site receives the complete Free feature set and is metered locally at 50 billable tool actions per UTC calendar day. The existing zero-unit service helpers remain available without deduction. `OAI_Quota` must never bypass metering for Local Owner. After a valid Cloud pairing, Cloud is authoritative for the connected account plan and usage; the dashboard must not substitute a local balance when signed server data is unavailable. Native's fallback plan catalogue must match Cloud's Free 50, Daily 500, Pro 2,000, PRO+ 5,000 and PRO++ 10,000 limits. Issue #261 records the product decision and acceptance evidence. The latest 50/51 WordPress test is wired into Native smoke but exact-head CI and observed acceptance pass are still pending. Do not submit until exact-head CI and package qualification pass.

### 3.2 External data and consent

The documented Cloud flow sends selected tool requests from the managed WordPress site through Cloud Core to the authorized AI client. Results may include site content and configuration. Completed idempotent tool responses can be stored in sealed Cloud response storage. The product is not a zero-retention relay.

The current OAuth policy is Authorization Code + PKCE S256 only. Access tokens expire after 3600 seconds. Refresh tokens are not issued; the refresh_token grant and offline_access scope are rejected. The user must authorize again after expiry.

The readme and plugin UI must explain the Cloud connection before the user connects. Audit every outbound HTTP call, including update checks, diagnostics, AI-provider, email and payment calls, and document each service and data category.

### 3.3 Privacy, retention and deletion

The candidate preserves Native identity, operation evidence and audit history on deactivation and upgrade. It also contains an explicit per-site administrator opt-in to delete a reviewed allowlist of Native-owned local tables, options and transients during uninstall. The option is off by default, does not run on deactivation or upgrade, does not delete WordPress content or other plugins' data, and is checked separately for each site in Multisite. This Native uninstall option does not erase Cloud account records. Cloud account suspension revokes access and active site credentials but retains request ledger, audit and balance evidence. It is not permanent data erasure.

Before public commercial launch, publish a lawful account/site deletion process, retention schedule, subprocessors, processing regions, privacy contact and applicable data-subject request process. Do not claim uninstall deletes Cloud data.

### 3.4 Payment and licence lifecycle

Robokassa settlement and automatic licence-issuance code is present in PR #253 and automated SQLite/MySQL contract tests pass. Real Robokassa Test Mode callback, email delivery, one-time reveal, Native activation, refund and concurrency E2E is still open. Paid self-service must remain disabled until that test and legal review pass. Do not market the candidate as production-ready billing.

## 4. Required submission artifacts

- [ ] Exact approved Native source commit and provenance.
- [ ] Native-only ZIP, complete and installable.
- [ ] Main PHP plugin header with verified version, minimum WordPress, tested WordPress, PHP requirement, author, text domain and GPL fields.
- [ ] `readme.txt` metadata: Contributors, Tags, Requires at least, Tested up to, Stable tag, Requires PHP and license fields verified against the exact candidate package.
- [ ] Root readme.txt, official validator PASS.
- [ ] GPL-2.0-or-later license file and copyright notices.
- [ ] Third-party notices and dependency/license inventory. The development-only `THIRD-PARTY.md` is intentionally excluded from the Native ZIP; verify the exact artifact contains no third-party behavioral-reference text and no unlicensed bundled code.
- [ ] Privacy policy, terms of service and subprocessor disclosure URLs.
- [ ] Accurate local/Cloud feature matrix.
- [ ] User guide, installation and upgrade instructions, FAQ and support route. Current internal drafts include [English guide](USER-GUIDE-EN-DRAFT.md), [Russian guide](USER-GUIDE-RU-DRAFT.md) and [restored Russian first draft](USER-DOCUMENTATION-DRAFT-RU.md); consolidate duplicates against the final UI before publishing.
- [ ] Data-flow inventory and privacy disclosure draft reviewed against actual outbound HTTP calls and server-side providers.
- [ ] Legal/licensing checklist and owner-supplied operator/contact/retention details completed with evidence.
- [ ] Real screenshots from the exact candidate package.
- [ ] Changelog and upgrade notice.
- [ ] Security reporting contact and vulnerability disclosure process.
- [ ] Test report for clean install, upgrade, deactivation, uninstall behavior, WP_DEBUG and supported PHP/WordPress versions.
- [ ] ZIP scan for credentials, test fixtures, logs, database dumps and build leftovers.

## 5. Release and submission sequence

1. Close external acceptance gates and independent security review.
2. Owner/legal approves privacy, terms, refunds, retention, support and operator details.
3. Freeze and tag the exact Native + Cloud source candidate; record commit SHA and artifact hashes.
4. Export Native-only source to the public Native repository; do not copy the historical 2.1.16 snapshot over current source.
5. Build the exact Native ZIP and run install/upgrade tests on that ZIP.
6. Finalize root readme.txt and run the official validator.
7. Create the submission using an active WordPress.org account and monitored email.
8. Upload the complete ZIP through https://wordpress.org/plugins/developers/add/.
9. Respond to Plugin Review questions and make requested corrections.
10. After approval, upload the first release to the assigned SVN repository (trunk, tag and assets); verify directory install and automatic updates.

## 6. Stop conditions

Do not submit while any of these remain unresolved:
- plugin ZIP is not generated from the exact approved Native commit;
- minimum/tested WP/PHP headers are guessed;
- any included asset/library has unknown or incompatible licensing;
- local features are artificially gated by payment/trial/quota;
- external requests or data transfers are undisclosed;
- public Privacy/Terms URLs are missing or contain template placeholders;
- no real security contact/support channel exists;
- package includes Cloud Core or secrets;
- legal, privacy, security or payment claims exceed verified behavior.

## 7. Evidence tracking

The current technical test evidence and external acceptance blockers are maintained in the consolidated Beta Release Audit, Data Flow and Data Retention documents. Update this publication plan after each test gate; never infer a pass from code presence alone.


## 8. Reconciliation with the main-branch publication drafts — 30 November 2026

The six documentation-only commits on `main` were inspected against the candidate tree:

- `docs/LEGAL-COMPLIANCE-CHECKLIST.md`, `docs/PRIVACY-AND-DATA-DISCLOSURE-DRAFT.md` and `docs/USER-DOCUMENTATION-DRAFT-RU.md` were absent from the candidate and have now been restored from `main`. Their status remains draft/internal; none is legal approval or a final public policy.
- `docs/WORDPRESS-ORG-PUBLICATION-PLAN.md` exists in both branches. The candidate version is retained because it contains newer Native/Cloud boundaries, Local Owner 50/day policy, OAuth 3600-second/no-refresh-token policy, uninstall/Cloud retention behavior, Robokassa status and exact release stop conditions. The main-branch publication-target and SVN notes have been incorporated here.
- `docs/WORDPRESS-ORG-README-DRAFT.txt` exists in both branches. The candidate version is retained because it targets Native 2.1.18 and includes the current Cloud consent, data/retention, OAuth, safety, Local Owner and uninstall disclosures. Its placeholders and factual claims still require final validation against the exact ZIP and operator configuration.
- Root `README.md` was deliberately kept candidate-specific and refreshed; it is not overwritten with the short main-branch link-only change.

The content and Git ancestry reconciliation are complete for these six documentation commits. The merge was performed only from `main` into the candidate feature branch; PR #253 was not merged into `main`. No force-push, tag, SVN submission or deployment was performed.


## 9. Consolidation note — avoid duplicate publication documents

The restored `USER-DOCUMENTATION-DRAFT-RU.md` is an initial Russian guide; the candidate already contains `USER-GUIDE-RU-DRAFT.md` and `USER-GUIDE-EN-DRAFT.md`. The restored `PRIVACY-AND-DATA-DISCLOSURE-DRAFT.md` is a technical inventory and should be reconciled with the existing English/Russian Privacy Policy drafts, not published as a second policy. The restored `LEGAL-COMPLIANCE-CHECKLIST.md` supplements the more comprehensive `LEGAL-AND-LICENSING-REVIEW.md`; consolidate overlapping checkboxes before submission. Keep source history, but select one canonical public document per language/topic.
