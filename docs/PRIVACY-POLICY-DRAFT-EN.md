# WP AI Admin Cloud — Privacy Policy Draft

**DRAFT — NOT A PUBLISHED PRIVACY POLICY OR LEGAL ADVICE.** This document is based on the current technical data-flow and retention notes for Native 2.1.18 / Cloud Core 0.3.13-dev. The operator must complete all placeholders, verify the live infrastructure and subprocessors, and obtain legal review before publication.

## 1. Controller and contact

Service operator / data controller: [FULL LEGAL NAME]  
Registered address: [ADDRESS, COUNTRY]  
Privacy contact: [PRIVACY EMAIL]  
Support contact: [SUPPORT EMAIL / URL]  
Effective date: [DATE]

Do not publish this draft until these fields are complete and the correct controller/processor roles have been established for each processing activity.

## 2. Services covered

This notice covers the WP AI Admin Cloud account, site-registration, MCP gateway, authentication, quota/accounting and related support services. The WP AI Admin Native plugin is installed on a WordPress site controlled by the site owner. The site owner remains responsible for ensuring that any content or personal data submitted to AI tools is lawfully processed and that the site's users receive any required notice.

## 3. Data categories and purposes

The current technical design indicates that the following categories may be processed. The final public policy must validate exact fields and purposes against the production configuration.

| Data category | Examples | Purpose |
|---|---|---|
| Account data | Account identifier, email and account profile fields | Account access, notices and support |
| Site registration data | Canonical site URL, site and installation identifiers, registration status and timestamps | Pairing, site ownership and routing |
| Authentication/security data | OAuth client metadata, selected-site grants, scopes, access-token hashes, authorization-code hashes, expiry/revocation metadata | Authentication, authorization and abuse prevention |
| Tool request metadata | Site registration, tool name, request fingerprint, idempotency key/hash, state, policy version, quota units and timestamps | Request routing, idempotency, quota and audit |
| Tool results | Returned WordPress content, metadata, product or configuration data | Delivering the requested tool result and safe idempotent replay |
| Operation evidence | Sealed reconciliation evidence, operation identifiers and sanitized audit events | Recovery, integrity, security and dispute investigation |
| Billing/accounting metadata | Plan identifier, billing-period key, used/reserved units, order/payment references where applicable | Quota accounting and licence/payment reconciliation |
| Diagnostics/support | Sanitized error codes, hashes, timestamps and user-submitted support messages | Troubleshooting and security response |

## 4. How data moves

### Site registration

The user enters a canonical HTTPS WordPress site URL and explicitly approves registration in the site's administrator session. The Native plugin proves its site/installation identity and a site credential is issued. Cloud Core stores the site credential in sealed form and binds it to the central owner and registration ID. The normal pairing flow does not require the user to copy a WordPress password or Application Password into Cloud.

### AI client authorization and MCP requests

Cloud Core acts as the OAuth authorization server for the central MCP endpoint. The supported OAuth flow is Authorization Code with PKCE S256. Access tokens expire after 3600 seconds. Refresh tokens are not issued; refresh_token grants and offline_access are rejected. After expiry, the user must authorize again.

When an authorized client calls a tool, Cloud Core authenticates the bearer, rechecks owner/site/scope authorization, enforces quota and idempotency controls, opens the sealed site credential and forwards the bounded request to the selected WordPress site over HTTPS. The tool result is returned to the authorized client.

### WordPress content

Depending on the selected tool, request arguments and returned results may include site content, product information, metadata or configuration. Such data moves from the managed WordPress site through Cloud Core to the authorized AI client.

### Sealed response storage

Completed tool results used for idempotent replay are stored in sealed response storage. A result can contain WordPress content or other site data. Users must therefore assume that the returned data may be retained in encrypted/sealed form by Cloud Core for the idempotency/replay purpose. The service is not a zero-retention relay.

## 5. Recipients and subprocessors

Cloud hosting, database, backup, email, payment and AI/model providers must be listed here after the operator verifies actual production configuration and contracts.

| Provider | Service | Data received | Processing location | Contract / safeguards |
|---|---|---|---|---|
| [PROVIDER] | [HOSTING / DATABASE] | [FIELDS] | [COUNTRY/REGION] | [DPA / SAFEGUARDS] |
| [PROVIDER] | [EMAIL] | [FIELDS] | [COUNTRY/REGION] | [DPA / SAFEGUARDS] |
| [PROVIDER] | [PAYMENT] | [FIELDS] | [COUNTRY/REGION] | [DPA / SAFEGUARDS] |
| [PROVIDER] | [AI / MODEL] | [FIELDS] | [COUNTRY/REGION] | [DPA / TRAINING TERMS] |

Do not publish guessed providers or claim that a provider does not train on data without checking the applicable contract and settings.

## 6. Legal bases and user responsibilities

The operator must identify a lawful basis for each processing purpose under the laws that apply to the operator and user. Potential bases may include performance of a contract, legitimate interests, legal obligations or consent, depending on the exact activity. This draft does not choose a legal basis.

The site owner must ensure it has the authority and lawful basis to submit site content, personal data or customer information to the selected AI client and Cloud service.

## 7. Retention and deletion

The current candidate has the following technical behavior:

- Native deactivation disables autonomous AI Lifecycle Control and Test Automation but preserves identities, credentials, licence state, operation history and audit evidence.
- Native uninstall preserves plugin-owned data by default. The dashboard offers an explicit, off-by-default per-site administrator opt-in to delete a reviewed allowlist of Native-owned tables, options and transients during uninstall. This does not delete WordPress content or Cloud records.
- Cloud account suspension revokes bearer/OAuth access, revokes site registrations and clears active sealed site credentials.
- Suspension does not erase request ledger, audit or balance evidence.
- The Native local uninstall option does not trigger Cloud deletion; Cloud account/site deletion must use a separate documented process.
- Completed idempotent tool results and uncertain-write reconciliation evidence may be retained in sealed storage.
- A permanent Cloud account/site data deletion workflow and definitive retention schedule must be published before commercial launch.

The operator must fill in specific retention periods for account records, access/security records, request ledger, sealed responses, audit evidence, backups, support tickets and payment records. No indefinite or zero-retention claim should be made unless technically and legally verified.

## 8. Security

The candidate uses HTTPS for service/site communication, tenant/site/scope authorization, short-lived access tokens, hashed/sealed credentials, bounded tool requests, sanitized audit events and approval-gated site mutations. These are technical controls, not a guarantee that every incident or unauthorized access is impossible.

The operator must describe actual hosting, encryption-at-rest, backup, access-control, incident response and vulnerability-handling measures after verifying deployment settings.

## 9. International transfers

[COMPLETE COUNTRIES/REGIONS, TRANSFER MECHANISMS AND SAFEGUARDS.] If GDPR or other cross-border rules apply, the operator must determine the applicable transfer mechanism and provide any required contractual information.

## 10. Data subject rights and requests

[PUBLISH THE AVAILABLE RIGHTS, IDENTITY VERIFICATION PROCESS, REQUEST CHANNEL AND RESPONSE PERIODS.] Define how a user can request access, correction, export, restriction, objection or deletion where applicable.

## 11. Changes

Policy changes will be published at [PUBLIC POLICY URL] with an updated effective date.

## Publication blockers

This document is not ready for publication until operator identity, legal bases, providers/subprocessors, regions, retention periods, deletion workflow, security details, data-subject process and privacy contact are verified and approved.
