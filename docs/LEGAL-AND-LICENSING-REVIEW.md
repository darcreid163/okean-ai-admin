# WP AI Admin — Legal, licensing and directory compliance review

**Status:** internal review checklist, not legal advice.

## GPL and ownership

- [ ] Confirm the copyright holders and contributor rights for all Native code.
- [ ] Confirm GPL-2.0-or-later is declared in the main plugin header and readme.
- [ ] Include the complete GPL license text in the package.
- [ ] Inventory every PHP/JS/CSS dependency, font, icon, image and bundled asset.
- [ ] Verify the exact Native ZIP excludes development-only provenance documents and contains no competitor/reference branding; retain source provenance in the development repository without concealing any copied code.
- [ ] Record source, version, license and required notices for each dependency.
- [ ] Remove or replace assets with unknown, incompatible or proprietary redistribution terms.
- [ ] Confirm the plugin name and any logos/trademarks may be used.
- [ ] Verify the final ZIP includes human-readable source and does not obfuscate code.

## WordPress.org policy review

- [ ] No trialware or artificial restrictions on built-in local plugin functionality.
- [ ] Paid Cloud service provides substantial functionality and is not merely a licence validator.
- [ ] No hidden outbound requests, telemetry or tracking.
- [ ] Explicit and informed user action before connecting to Cloud.
- [ ] All external services and data transfers described in readme and UI.
- [ ] No remote executable code delivery except a permitted and documented service-management flow.
- [ ] No forced public-site credits or links.
- [ ] Admin notices are contextual, dismissible and not intrusive.
- [ ] Complete package and accurate readme are ready at submission.
- [ ] Official readme validator passes.

## Privacy and data protection

- [ ] Identify controller, processors and joint-controller roles as applicable.
- [ ] Document all data categories, purposes, legal bases and recipients.
- [ ] Verify exact data flows for Native, Cloud, AI/model providers, email and payment gateway.
- [ ] List subprocessors, hosting regions and international-transfer safeguards.
- [ ] Set retention periods for account data, site registration, tokens, request ledger, sealed responses, audit evidence, backups, payment records and support tickets.
- [ ] Implement and document account/site data export and permanent deletion.
- [ ] Ensure suspension, revocation and erasure are not described as interchangeable.
- [ ] Publish user-rights request channel and response procedure.
- [ ] Determine whether a DPA, SCCs or other contractual safeguards are required.
- [ ] Legal review for GDPR and other applicable consumer/privacy laws.

## Payments and digital service terms

- [ ] Real Robokassa Test Mode E2E passes.
- [ ] Verify settlement callback signatures and amounts.
- [ ] Verify duplicate/replayed callbacks are idempotent.
- [ ] Verify account email, one-time key reveal and Native activation.
- [ ] Verify partial/full refunds, retries and concurrency.
- [ ] Publish accurate digital-service cancellation/refund terms.
- [ ] Publish approved plans, quotas, periods, limits, payment processor and taxes.
- [ ] Keep production payments disabled until release approval.

## Security and support

- [ ] Publish a monitored security disclosure address.
- [ ] Publish support contact and supported release policy.
- [ ] Define incident response and user notification process.
- [ ] Review tenant isolation, OAuth PKCE, token expiry/revocation, secret redaction and artifact scanning.
- [ ] Independent security review complete and findings resolved.

## Facts already established by candidate evidence

- Native 2.1.18 / DB schema 25 and Cloud Core 0.3.13-dev / schema 4 are the current integrated candidate components.
- Exact executable-code SHA 1681bedf19194a01936a806350306b1b1464ea1b passed Native, Cloud Core and Secret History Scan workflows.
- The following documentation-only candidate HEAD a00d3f6fc949e888f64aabde72574924d0bb10e6 also passed all three workflows.
- Automated SQLite/MySQL payment/licence contracts pass, but real Robokassa browser/callback/email/reveal/activation/refund E2E remains open.
- OAuth Authorization Code + PKCE S256 only; access token TTL 3600 seconds; no refresh tokens issued; refresh_token and offline_access rejected.
- Native deactivation disables AI Lifecycle Control and Test Automation but preserves identities and operation/audit evidence.
- Cloud suspension revokes access and active site credentials but retains some request ledger, audit and balance evidence. Permanent deletion workflow remains to be finalized.

## Additional source-level finding — standalone Local Owner Free quota

The owner has confirmed that standalone Local Owner must use the Free quota: 50 billable tool actions per UTC calendar day. The Native implementation must enforce this limit locally while no valid Cloud pairing exists. The same full feature set remains available; existing zero-unit service helpers (status, receipts, proofs, preview, verification and rollback) are not deducted. After a valid Cloud pairing, Cloud is authoritative for the connected account plan and usage.

Implementation requirements and evidence:
- `OAI_Gateway_Pairing::issue_code()` initializes Local Owner only after explicit administrator consent and only if no licence record exists.
- `OAI_Quota::current_plan()` pins a valid unpaired Local Owner licence to `free`, regardless of a stale local paid-plan option.
- Local Owner must not trigger an engineering/unmetered bypass in `consume_request()`, `run_metered()` or `consume()`.
- Native fallback `OAI_Quota::PLANS` must match Cloud: Free 50, Daily 500, Pro 2,000, PRO+ 5,000 and PRO++ 10,000 per day.
- Local daily period keys and reset time use UTC, matching `wp-ai-admin-cloud/config/plans.json`.
- Dashboard shows the enforced local Free balance only while unpaired. If paired Cloud usage is unavailable, it must show that server data is unavailable rather than substitute a local counter.
- Regression tests cover Local Owner Free selection, 50/day status, UTC period, Cloud-plan precedence after pairing and no unlimited bypass.

Tracking issue: https://github.com/darcreid163/okean-ai-admin/issues/261. Do not publish until exact-head Native/Cloud/Secret Scan workflows pass and the package/install tests qualify the same candidate.

## Do not claim

Do not claim WordPress.org approval, GDPR compliance, zero retention, complete data erasure on uninstall, no data processing by Cloud, complete rollback for every operation, production-ready paid checkout, or independent security certification unless separately proven and approved.
