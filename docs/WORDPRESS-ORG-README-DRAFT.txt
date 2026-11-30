=== WP AI Admin ===
Contributors: TBD
Tags: ai, administration, automation, elementor, woocommerce
Requires at least: TBD
Tested up to: TBD
Stable tag: 2.1.17
Requires PHP: TBD
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage supported WordPress site operations through an MCP-compatible AI integration, with sandboxed changes, approval, verification and rollback.

== Description ==

WP AI Admin connects a WordPress site to compatible AI clients through the Model Context Protocol (MCP). Depending on the installed version and connected services, it can expose supported WordPress administration, content, media, Elementor and WooCommerce operations.

Changes are designed around a controlled lifecycle: prepare an operation in a sandbox, review and approve it, apply it, verify the result and use rollback where supported. The plugin does not promise that every operation is reversible; review the operation details before approval and keep backups.

**External service disclosure:** Some connection, tool-routing, account, licence and quota features use the separately operated WP AI Admin Cloud service. When a site administrator explicitly connects a site and uses Cloud-backed tools, technical site identifiers, authentication/connection metadata and the arguments/results needed for the selected tool may be transmitted to the Cloud service. Depending on the selected operation, this may include WordPress content or configuration data. The exact data map, service operator, retention periods, subprocessors and public policy URLs must be completed and verified before this readme is published.

Cloud service: https://wpaiadmin.ru/
Privacy policy: TBD
Terms of service: TBD
Subprocessors: TBD

The plugin is distributed under GPL-2.0-or-later. The separately hosted Cloud service is not included in this plugin package.

== Installation ==

1. Install and activate WP AI Admin from the WordPress Plugins screen.
2. Open the plugin settings and review the connection and security information.
3. If you use Cloud-backed functionality, review the Cloud privacy policy and terms before connecting.
4. Follow the in-plugin flow to connect the site and authorize the AI client.
5. Confirm that the connection test succeeds and that the expected tools are available.
6. Review each proposed write operation carefully before approving it.

Exact minimum WordPress/PHP versions and supported client versions must be set from the final release qualification results before submission.

== Frequently Asked Questions ==

= Does WP AI Admin require a Cloud account? =

Some features use WP AI Admin Cloud. The exact list of local and Cloud-backed functionality must be documented for the submitted release. Do not assume every tool works without a Cloud connection.

= Does an AI request immediately change my live site? =

Supported write operations use a controlled sandbox and approval/apply workflow. Review the target and proposed values before approving. Some operation types may not support rollback.

= What information is sent to WP AI Admin Cloud? =

This depends on the selected Cloud-backed operation. Connection metadata and tool arguments/results required to perform the requested operation may be transmitted. Operations involving site content or settings can include that content or configuration. Consult the final privacy policy and data disclosure before connecting.

= Does the plugin send telemetry? =

The final release must document every outbound request and must not perform undisclosed tracking. This answer must be confirmed by an outbound-request audit before submission.

= Where can I get support? =

Support URL: TBD

== Screenshots ==

1. Plugin dashboard and connection status — add screenshot from the qualified release.
2. Available tools and connection diagnostics — add screenshot from the qualified release.
3. Sandbox operation review and approval — add screenshot from the qualified release.
4. Operation verification and rollback history — add screenshot from the qualified release.

== Changelog ==

= 2.1.17 =
* Draft listing for WordPress.org preparation. Replace with the exact qualified release notes before submission.

== Upgrade Notice ==

= 2.1.17 =
* Draft only. Do not submit until version, requirements, service disclosures, support links and screenshots are verified.
