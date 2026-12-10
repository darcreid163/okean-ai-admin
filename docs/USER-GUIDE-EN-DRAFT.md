# WP AI Admin — User Guide

**Draft for review.** This guide describes the 2.1.18 Native / 0.3.13-dev Cloud candidate. Confirm all screen labels and feature availability against the final directory ZIP before publication.

## What WP AI Admin does

WP AI Admin connects a WordPress site to an MCP-compatible AI client through WP AI Admin Cloud. The connected tool catalogue can expose supported WordPress administration and content operations, including selected media, Gutenberg, Elementor and WooCommerce workflows.

The Cloud service handles account/site registration, tenant and scope checks, MCP request routing, quota/idempotency controls and connection security. The exact tools available depend on the installed Native build, Cloud service, site configuration and the permissions of the connected administrator.

## Before you begin

- A supported WordPress installation and PHP version (publish exact minimums after final qualification).
- Administrator access to the WordPress site.
- An account in WP AI Admin Cloud for Cloud-backed functionality.
- An MCP-compatible AI client.
- A current backup before any planned content or configuration changes.

## Install

1. Download the ZIP from the official source.
2. In WordPress, open Plugins → Add New → Upload Plugin.
3. Select the WP AI Admin ZIP and choose Install Now.
4. Activate WP AI Admin.
5. Open the WP AI Admin administration page and review the connection and security information.

## Connect a site

1. Sign in to the WP AI Admin Cloud account using the service's official website.
2. Start the site-connection flow and enter the canonical HTTPS address of the WordPress site.
3. Continue to the target site's WordPress administrator session.
4. Review the displayed site and receiving Cloud account.
5. Explicitly approve site registration as an administrator.
6. Return to the Cloud cabinet and verify the site is registered.
7. Configure the MCP client using the documented central endpoint and authorize only the sites you intend to expose.

Site pairing and AI-client OAuth authorization are separate consent steps. Registering a new WordPress site does not silently add it to an existing AI-client grant.

### Local mode and Cloud quota

When an administrator explicitly approves the browser pairing flow, Native creates a Local Owner licence only if the site does not already have a licence record. While the site is not connected to Cloud, Local Owner uses the Free plan: up to 50 billable tool actions per UTC calendar day. The local counter is enforced by Native and resets at 00:00 UTC. Read-only status, receipt, proof, preview, verification and rollback helpers that the quota policy marks as zero-unit are not deducted. After a valid Cloud pairing, Cloud is authoritative for the account plan and usage; the standalone Local Owner allowance is no longer the source of truth. The dashboard displays the locally enforced Free balance before pairing and the signed server-side balance after pairing. See issue #261 for the implementation and regression coverage.

## OAuth and reconnect behavior

The current connection contract supports Authorization Code with PKCE S256. The access token expires after 3600 seconds. The service does not issue refresh tokens and rejects the refresh_token grant and offline_access scope. After expiry, authorize again through the client. Never copy tokens, authorization codes or PKCE values into support tickets or public logs.

## Read and inspect

Start with read-only tools to inspect site information, installed plugins/themes, content structure and supported products. Tool availability and output are bounded by permissions and privacy filters. A tool being present does not imply it can access every WordPress object.

## Change a site safely

Supported changes use the lifecycle:

1. **Plan / Sandbox:** prepare a typed operation and show its intended target and before/after values.
2. **Approval:** a user with the required authority reviews and confirms the operation.
3. **Apply:** execute only the approved operation.
4. **Verify:** read persisted state and confirm the result.
5. **Receipt / Proof:** preserve evidence of the operation.
6. **Rollback:** restore the prior state when that operation type supports a safe rollback.

Direct live writes are disabled by default. Human approval is the default. AI Lifecycle Control and Test Automation are separate administrator opt-ins; Test Automation is a bounded QA mode and is not intended for routine production operation. Deactivation disables these autonomous modes.

Not every operation type is reversible. Review the rollback capability and keep a backup before approving changes.

## Troubleshooting

- Confirm the WordPress site and Cloud service are reachable over HTTPS.
- Check that the site remains registered and the correct account is selected.
- Re-run the connection check from the plugin or Cloud cabinet.
- Confirm the AI client is using the current central MCP endpoint.
- If the access token expired, complete authorization again.
- Confirm the connected WordPress user still has the required capabilities.
- Save only sanitized diagnostics. Remove tokens, passwords, authorization codes, site credentials and customer data before sharing logs.

## Deactivation, uninstall and data deletion

Deactivation disables AI Lifecycle Control and Test Automation but preserves site identity, installation identity, credentials, licence state and operation/audit evidence. By default, uninstall also preserves Native data. An administrator can explicitly enable the dashboard option to delete only reviewed WP AI Admin-owned local tables and settings during uninstall. The option is off by default, is irreversible when used, and is checked separately for each site in Multisite. It does not delete WordPress content or data owned by other plugins.

The local uninstall option does not delete Cloud account records. Cloud account suspension revokes access but retains certain request ledger, audit and balance evidence. Permanent Cloud data deletion is a separate process and must be requested using the procedure published in the final Privacy Policy.

## Support

Support URL and monitored security/privacy contact: TO BE PROVIDED BEFORE PUBLICATION.

## Release-specific details to finalize

- Exact WordPress/PHP minimum versions.
- Final directory ZIP version and tool catalogue summary.
- Screenshots and final screen names.
- Supported MCP client configuration instructions.
- Public Privacy Policy and Terms URLs.
- Support and security contact.
