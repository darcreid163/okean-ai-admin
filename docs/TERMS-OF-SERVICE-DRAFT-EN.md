# WP AI Admin Cloud — Terms of Service Draft

**DRAFT — NOT A BINDING OR PUBLISHED AGREEMENT.** Complete all placeholders and obtain legal review before use.

## 1. Operator and acceptance

These Terms govern use of WP AI Admin Cloud, including account registration, site connections, MCP gateway, hosted tools, quotas and related paid services.

Service operator: [FULL LEGAL NAME]  
Registered address: [ADDRESS, COUNTRY]  
Contact: [EMAIL / URL]  
Effective date: [DATE]

By creating an account or connecting a site, the user accepts these Terms only after the final terms are presented and the applicable acceptance mechanism is implemented.

## 2. Service description

WP AI Admin Cloud provides hosted account and site registration, authenticated MCP request routing, site/scope authorization, quota and idempotency controls, and related operation/security services. The WordPress Native plugin is distributed separately under GPL-2.0-or-later.

The exact service features, supported AI clients, availability commitments and exclusions must be described in the current product documentation. Do not promise an SLA unless one is separately agreed.

## 3. Eligibility and account security

The user must provide accurate account information, control or be authorized to administer every connected WordPress site, protect login credentials and promptly report suspected compromise. The user is responsible for selecting the sites and scopes granted to an AI client.

Site registration and AI-client OAuth authorization are separate. A new site is not silently added to an existing authorization grant.

## 4. Acceptable use

Users must not:
- access sites or data without authorization;
- attempt cross-tenant access, credential extraction or security-control bypass;
- use the service to violate law, privacy, intellectual-property or third-party rights;
- submit personal or confidential data without an appropriate legal basis and authority;
- use tools to damage, disrupt or overload sites or the service;
- attempt to execute arbitrary shell commands or use the service as an unrestricted network proxy.

## 5. Site changes and user approval

Supported write operations use the documented plan/sandbox/approval/apply/verify lifecycle. The user must review target, values and consequences before approval. Not every operation supports rollback. The user remains responsible for maintaining backups and reviewing changes. AI Lifecycle Control and Test Automation are separate administrator opt-ins; Test Automation is a bounded testing facility, not a production safety guarantee.

## 6. OAuth and access

The current authorization contract supports Authorization Code with PKCE S256. Access tokens expire after 3600 seconds. The service does not issue refresh tokens and rejects refresh_token grants and offline_access. Users must authorize again after token expiry. The service may revoke access for security, account suspension, policy violations or other grounds stated in the final agreement.

## 7. Plans, quotas and payment

The operator must insert the approved plan names, pricing, quota units, quota periods, site limits, overage behavior, payment processor, tax treatment and invoice terms here.

[INSERT CURRENT APPROVED PLAN TABLE AND PRICING.]

The service must explain how successful actions, failed calls, retries, rollbacks, idempotent replays and batch operations are counted. Cloud quotas apply to sites with a valid Cloud pairing and are authoritative for the connected account. The Native candidate also initializes a Local Owner licence after explicit administrator pairing consent when no licence exists; while unpaired, this path bypasses local metering. The current dashboard can display a finite Free balance during this unpaired stage even though that counter is not enforced. This mismatch is tracked in issue #261 and must be resolved before these Terms state any standalone local quota or promise a Free limit. Do not describe the current pre-pairing dashboard value as an enforceable quota. No charge or paid entitlement should be represented as active until the payment state has been verified under the published payment terms.

The Robokassa real Test Mode checkout-to-licence E2E remains an open release acceptance gate. Do not publish these Terms as a paid self-service agreement until the gate is complete and the operator approves payment activation.

## 8. Cancellation, refunds and digital services

[INSERT OPERATOR'S LEGALLY REVIEWED DIGITAL-SERVICE CANCELLATION, WITHDRAWAL, REFUND, PARTIAL-REFUND, FULL-REFUND AND DISPUTE POLICY.]

The operator must identify the applicable consumer/business rules and jurisdiction. Do not copy generic physical-goods refund wording into a software/cloud service policy. Payment processor rules do not replace statutory user rights.

## 9. Privacy and data processing

Use of Cloud is also governed by the final Privacy Policy at [URL] and, where applicable, a Data Processing Agreement at [URL]. The service may process site identifiers, authentication metadata, tool request metadata and tool results, which may contain WordPress content. Completed idempotent results and reconciliation evidence may be stored in sealed form. See the final privacy notice for purposes, providers, regions and retention.

## 10. Suspension and termination

The operator may suspend access to protect accounts, sites, users or the service, subject to the final legal requirements. The Native plugin has a separate, optional per-site setting for deleting selected Native-owned local data on uninstall. It does not delete Cloud records. Current Cloud account suspension revokes access and active site credentials but preserves some request ledger, audit and balance evidence. Suspension is not the same as permanent data deletion.

The final agreement must describe notice, appeal, account closure, data export, deletion and retained records.

## 11. Intellectual property and open-source plugin

The Native WordPress plugin is licensed separately under GPL-2.0-or-later. These Terms do not remove or restrict rights granted by that open-source license. Cloud service access, hosted infrastructure and account features are governed by the final Cloud agreement.

## 12. Warranties and liability

[INSERT JURISDICTION-SPECIFIC, LEGALLY REVIEWED WARRANTY, DISCLAIMER, LIABILITY LIMITATION AND MANDATORY CONSUMER-RIGHTS LANGUAGE.]

Do not assume that a blanket disclaimer or liability cap is enforceable in every jurisdiction.

## 13. Changes and governing law

Governing law, courts, notice of material changes and effective date: [COMPLETE AFTER LEGAL REVIEW.]

## Publication blockers

Do not publish until operator identity, plans/prices, quota semantics, payment activation, cancellation/refund rights, consumer-law treatment, privacy URL, support contact, governing law and liability terms are complete and approved.
