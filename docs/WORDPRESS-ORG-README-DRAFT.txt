=== WP AI Admin ===
Contributors: andriyanovng
Tags: ai, mcp, woocommerce, elementor, gutenberg
Requires at least: 6.4
Tested up to: 7.1
Stable tag: 2.1.18
Requires PHP: 8.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect WordPress to an MCP-compatible AI client with sandboxed, approval-gated site operations.

== Description ==

WP AI Admin connects a WordPress site to an MCP-compatible AI client through WP AI Admin Cloud. Depending on the version and site configuration, supported tools can inspect and manage WordPress content and selected media, Gutenberg, Elementor and WooCommerce workflows.

The Cloud service provides account and site registration, tenant/site/scope authorization, MCP request routing, quota and idempotency controls, and related security services. Some functionality requires an account and an explicit site connection to WP AI Admin Cloud.

**External service and data disclosure**

Cloud service: https://wpaiadmin.ru/

When an administrator connects a site and uses Cloud-backed tools, the service processes the site URL and identifiers, connection/authentication metadata, tool names and request metadata, and the arguments/results needed to perform the selected operation. Depending on the selected tool, arguments and results may include WordPress content, product information, metadata or configuration.

Completed tool results used for idempotent replay may be retained in sealed (encrypted) Cloud response storage. The service is not a zero-retention relay. The service also retains certain request ledger, audit and accounting evidence. Deactivation or uninstalling the Native plugin does not automatically erase Cloud account data.

The OAuth connection uses Authorization Code with PKCE S256. Access tokens expire after 3600 seconds. Refresh tokens are not issued; the service rejects the refresh_token grant and offline_access scope. Users must authorize again after token expiry.

Privacy Policy: [PUBLISH PUBLIC URL]
Terms of Service: [PUBLISH PUBLIC URL]
Subprocessors and processing regions: [PUBLISH PUBLIC URL]

Read the privacy notice and terms before connecting a site. Do not connect a site or submit personal data unless you have authority and a lawful basis to do so.

**Safety model**

Supported write operations follow a plan/sandbox/approval/apply/verify lifecycle, with receipts and rollback where supported. Direct live writes are disabled by default and human approval is the default. Not every operation type supports rollback. Keep backups and review every proposed change.

AI Lifecycle Control and Test Automation are separate administrator opt-ins. Test Automation is intended for bounded testing, not ordinary production use.

**Source and license**

Native WordPress plugin code is distributed under GPL-2.0-or-later. The hosted WP AI Admin Cloud service is separate and is not included in this plugin package.

== Installation ==

1. Download the complete WP AI Admin ZIP from the WordPress.org plugin directory.
2. In WordPress, open Plugins → Add New and install WP AI Admin.
3. Activate the plugin.
4. Open the WP AI Admin administration page and review the connection/security information.
5. For Cloud-backed functionality, read the published Privacy Policy and Terms first.
6. Sign in to WP AI Admin Cloud and start the site-connection flow.
7. Enter the canonical HTTPS address of the site and continue to the site's administrator session.
8. Review the site and receiving account, then explicitly approve site registration.
9. Return to the Cloud cabinet and verify the site is connected.
10. Configure the MCP-compatible AI client using the published central endpoint and authorize only the intended sites.

Site registration and AI-client authorization are separate consent steps. A new site is not silently added to an existing AI-client grant.

== Frequently Asked Questions ==

= Does WP AI Admin work without Cloud? =

The Native plugin provides the WordPress-side integration, while account registration, central MCP routing and other hosted features require WP AI Admin Cloud. The exact local/Cloud feature matrix is published at [DOCUMENTATION URL]. Do not assume every tool works without a Cloud connection. During explicit administrator-approved pairing, Native may initialize a Local Owner licence if no licence exists. Before a valid Cloud pairing, Local Owner is limited to 50 billable tool actions per UTC calendar day under the Native Free plan; zero-unit service helpers are not deducted. Native enforces this local quota. After pairing, Cloud is authoritative for the connected account plan and usage. The dashboard displays the local Free balance before pairing and the signed Cloud balance after pairing. The product decision and implementation are tracked in issue #261; require exact-head CI, the observed 50/51 WordPress acceptance and final package verification before submission.

= Does an AI request immediately change my live site? =

Supported write operations use a sandbox and approval/apply workflow. Review the target and proposed values before approval. Direct live writes are disabled by default.

= Can every operation be rolled back? =

No. Rollback depends on the operation type and whether the prior state can be restored safely. The operation details must be reviewed before approval.

= What information is sent to WP AI Admin Cloud? =

Site registration and Cloud-backed tool use transmit connection metadata and the request/result data required for the selected operation. Depending on the tool, this can include WordPress content or configuration. Some completed results are stored in sealed form for idempotent replay. See the published Privacy Policy for purposes, providers, regions and retention.

= Does the service use refresh tokens? =

No. The current OAuth contract uses Authorization Code with PKCE S256. Access tokens expire after 3600 seconds; refresh tokens are not issued, and refresh_token/offline_access are rejected. Authorize again after expiry.

= Does uninstall delete my Cloud data? =

By default, deactivation and uninstall preserve Native data. An administrator may explicitly enable the per-site option to delete selected WP AI Admin-owned local data during uninstall. This does not delete Cloud records. Use the published account/data deletion procedure for Cloud records.

= Where can I get support? =

[PUBLIC SUPPORT URL]

== Screenshots ==

1. [ADD ACTUAL SCREENSHOT FROM THE EXACT RELEASE ZIP]
2. [ADD ACTUAL SCREENSHOT FROM THE EXACT RELEASE ZIP]
3. [ADD ACTUAL SCREENSHOT FROM THE EXACT RELEASE ZIP]
4. [ADD ACTUAL SCREENSHOT FROM THE EXACT RELEASE ZIP]

== Changelog ==

= 2.1.18 =
* Atomic request rate-limit admission and Native v25 rate-counter table.
* Declare WooCommerce HPOS compatibility; preserve operation, OAuth and quota data during upgrade.

== Upgrade Notice ==

= 2.1.18 =
* Security and compatibility update. Back up your site before upgrading.
