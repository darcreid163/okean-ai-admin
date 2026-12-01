# Data Retention and Uninstall Policy

Status: release-candidate policy for **Native 2.1.18 (DB25)** / **Cloud Core 0.3.13-dev (schema4)**.
This candidate is not an approved production release.

## Principle

Deactivation is not uninstall and must never silently destroy user data, identity, audit history, operation history, OAuth registrations, site registrations, quota/accounting history or recovery evidence.

## Native plugin deactivation

When WP AI Admin is deactivated:
- AI Lifecycle Control is disabled;
- Test Automation is disabled;
- persistent site identity remains;
- installation identity remains;
- MCP/OAuth credential records remain;
- license state remains;
- sandbox/operation history remains;
- creation claims and unresolved intents remain;
- user content is not deleted.

On reactivation, autonomous modes remain OFF until explicitly enabled again.

## Operation and sandbox evidence

Operation rows, diffs, verification results, receipts/proofs and audit events are retained as rollback and incident evidence.

A sandbox snapshot has a validity deadline (currently seven days). Expiry makes the snapshot ineligible for approval/apply and may clean an unapproved sandbox artifact; it is not a retention policy for the operation record, audit trail or creation claim.

Creation claims are retained until an operator reconciles them. They are not deleted by age, by a missing response, or because the referenced object cannot be found through one lookup.

## Uninstall

By default, uninstall preserves WP AI Admin data. The dashboard provides an explicit administrator opt-in named 'Allow deletion of WP AI Admin local data when uninstalling the plugin'. The option is disabled by default and is saved with a WordPress nonce after an administrator action.

When the option is enabled, the uninstall hook deletes only the reviewed Native-owned tables, an explicit allowlist of Native options, reviewed plugin-specific dynamic option prefixes and short-lived plugin transients. It does not delete WordPress pages, products, media, users, themes or data belonging to other plugins. In Multisite, each site is checked independently; only sites with their own opt-in are cleaned. The operation is irreversible.

This local uninstall option does not delete Cloud Core account records, site registrations, request ledger, sealed responses, audit or balance evidence. Cloud account suspension is a separate revoke-first action and is not permanent data erasure.

The uninstall deletion option itself must remain explicit and off by default. Before extending its scope, review and test:
- exact native tables/options to remove;
- exact Cloud Core records to remove;
- ownership/authorization requirements;
- export/backup behavior;
- retention periods for security/audit/accounting evidence;
- revocation ordering;
- multi-site and shared-account effects;
- confirmation UX;
- recovery/rollback limitations;
- applicable privacy/legal requirements.

## User-requested erasure

Public commercial release must provide a documented Cloud account/site deletion process consistent with the final Privacy Policy and Terms. Local Native data removal is available only through the explicit per-site uninstall opt-in described above. Neither action alone should be described as complete deletion of all Cloud, backup, payment or third-party records.

## Secrets

Raw access tokens, pairing credentials, authorization codes and PKCE verifiers must not be retained in plaintext. The current OAuth contract does not issue or accept refresh tokens. Hashed/sealed records and sanitized audit evidence may persist only as required by the product's security, reconciliation and accounting model.

## Central account suspension

The release candidate provides a revoke-first self-service suspension flow.

Before suspension, the authenticated owner can request a non-destructive closure preview containing counts only. It does not return site credentials, bearer tokens or OAuth secrets.

Confirmed suspension:
- disables the Cloud Core account;
- revokes Cloud bearer tokens;
- revokes OAuth grants and invalidates unused authorization codes;
- marks active site registrations revoked;
- clears sealed site credentials from active registrations;
- preserves request ledger, audit and balance evidence;
- does not perform destructive data deletion.

A suspended account is not automatically re-enabled by normal account bootstrap/ensure logic.

Permanent deletion remains a separate future process governed by the final retention/privacy policy.
