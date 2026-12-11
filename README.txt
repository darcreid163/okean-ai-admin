=== WP AI Admin ===
Contributors: andriyanovng
Tags: ai, mcp, woocommerce, elementor, gutenberg
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 2.1.21
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect AI assistants to WordPress with a controlled workflow for planning, reviewing, applying and verifying site changes.

== Description ==

WP AI Admin connects WordPress to compatible AI assistants and Model Context Protocol (MCP) clients. It helps administrators inspect a site, prepare proposed changes, review a before-and-after diff, authorize an operation, apply it and verify the result.

The normal operation lifecycle is:

READ > PLAN > SANDBOX > DIFF > APPROVAL > APPLY > VERIFY > RECEIPT

Rollback is available for supported operations when the recorded before-state can be safely restored. If the site has changed since an operation was prepared, conflict checks are designed to stop the operation rather than overwrite newer content.

**Main features**

* **MCP connection:** expose supported WordPress capabilities to compatible, authenticated AI clients.
* **Controlled changes:** prepare sandbox operations and review proposed diffs before applying them.
* **Approval controls:** use the site's configured approval policy. Manual approval is the safe default; automation modes must be explicitly enabled by an administrator.
* **Verification and rollback:** verify persisted state and use recorded before-state for conflict-checked rollback of supported operations.
* **Operation history:** review operation status, audit information and receipts.
* **Gutenberg:** inspect and update supported block content while preserving block structure.
* **Elementor:** inspect page structure and prepare supported page and widget changes.
* **WooCommerce:** work with supported products, prices, stock, categories, tags, attributes and related product data. WooCommerce is required only for these features.
* **Media and menus:** upload supported media, update selected attachment metadata, and manage supported navigation menus and items.
* **WordPress content:** work with supported posts, pages, excerpts and content.
* **Guarded settings and files:** allowlisted option and file operations use security checks; executable files and sensitive paths are restricted.
* **Optional Cloud service:** connect to WP AI Admin Cloud for centralized account/site management, server-authoritative usage information and licensing features. Cloud features require a separate service connection and are governed by the service's terms.

Available tools depend on the connected client, site permissions, installed plugins and server policy. Not every third-party plugin or custom field is automatically supported.

**Security**

* Authenticated, site-scoped access and OAuth Authorization Code with PKCE.
* Changes are checked again at Apply; stale or conflicting operations fail safely.
* Direct, unrestricted live writes are not the normal operation path.
* Deactivation disables plugin automation modes.
* Uninstall data removal is controlled separately by the administrator.

Review proposed changes and keep current backups before enabling write capabilities. AI-generated changes may be incorrect.

== Installation ==

1. Download the official WP AI Admin plugin ZIP.
2. In WordPress, open **Plugins > Add New Plugin > Upload Plugin**.
3. Select the ZIP, choose **Install Now**, then **Activate Plugin**.
4. Open **WP AI Admin** in the administration menu.
5. Follow the connection instructions to pair with WP AI Admin Cloud, or configure a compatible direct MCP OAuth client if supported by your setup.
6. Review available tools, permissions and approval settings before enabling write operations.

**Requirements**

* WordPress 6.4 or later.
* PHP 8.2 or later; PHP 8.3 is recommended.
* PHP Sodium extension.
* HTTPS is strongly recommended for authenticated remote connections.
* WooCommerce 8.0 or later is needed only for WooCommerce features.
* Elementor is needed only for Elementor-specific features.

Update through the WordPress Plugins screen or install a newer official ZIP. Back up your site before major updates.

== Frequently Asked Questions ==

= Does Native assign a local tariff before Cloud pairing? =

No. Native has no standalone tariff catalogue, Local Owner licence or local quota fallback. Until a fresh signed entitlement is received from WP AI Admin Cloud, the plan and quota are shown as unknown and billable MCP/Agent actions are blocked. The Cloud Gateway is the sole authority for plan, quota and usage.


= Can an AI assistant change my live site without review? =

The normal workflow prepares a sandbox operation and sends it through the configured approval policy before Apply. Manual approval is the safe default. Optional automation controls are administrator-managed; enable them only after reviewing their scope and risks.

= Can I undo a change? =

Supported operations retain a before-state for conflict-checked rollback. Rollback may be blocked if the content changed independently. It is not a replacement for a full site backup.

= Which AI assistants can connect? =

Native does not provide a standalone local MCP/OAuth connection screen. Pairing is initiated and managed in the WP AI Admin Cloud cabinet. The Native MCP REST endpoint remains an internal transport for Cloud Core and accepts only short-lived, signed Cloud Core site assertions. Compatible AI clients connect through the Cloud cabinet; availability may also depend on the client's product, plan and settings.

= Do I need WP AI Admin Cloud? =

Native-local MCP/OAuth authorization and token issuance are retired. All AI requests, including reads and writes, are brokered by WP AI Admin Cloud, which authenticates the account and site, applies permissions, and accounts for usage. The Cloud service is the sole source of truth for licences, plans and quotas; an unpaired, disconnected or unverified Native site has no local tariff or authorization fallback.

= Are WooCommerce and Elementor required? =

No. Each is required only for its own integration features. Core WordPress tools can be used without either plugin.

= Does WP AI Admin store AI conversations? =

The plugin stores operation and audit information needed for lifecycle, verification and rollback features. It is not designed to store full AI conversations or arbitrary tool-response transcripts.

= What happens when I deactivate or uninstall the plugin? =

Deactivation disables plugin functionality and automation modes but does not delete operation history or connection records. By default, uninstall preserves plugin-owned data. An administrator can explicitly enable the uninstall data-removal option before deleting the plugin. WordPress content and data belonging to other plugins are not removed.

= Is a backup still necessary? =

Yes. Keep regular database and file backups, test important changes on staging, and review each proposed operation.

== Privacy ==

WP AI Admin processes site information needed for tools and operations requested by an administrator. Depending on the tools used, this can include site content, product, order or customer data, and site metadata. When connected to WP AI Admin Cloud or another MCP client, relevant information is transmitted to that service/client to perform the requested operation.

The plugin stores operation records and audit data required for verification and rollback. Optional Cloud account, licensing and usage information is processed by the Cloud service under its separate policies. Do not include passwords, API keys, access tokens or private keys in prompts or support messages. Review the connected service's terms and privacy information before pairing.

== Uninstall and data retention ==

By default, uninstall preserves local operation history, audit records, Cloud pairing identity and license settings. Native-local OAuth clients, authorization codes and tokens are retired and are not retained. To remove plugin-owned data, an administrator must explicitly enable the uninstall deletion option in the dashboard before deleting the plugin. Deactivation and upgrades do not delete this data. WordPress pages, products, media, users and other plugins' data are not removed. On Multisite, consent is checked separately for each site.

== Support ==

For usage questions, use the plugin's WordPress.org support forum when available. Include the plugin version and sanitized error details. Never post passwords, tokens, private keys, customer records or unredacted callback URLs.

For security issues, follow the private reporting instructions in the project's SECURITY.md file: https://github.com/darcreid163/okean-ai-admin/blob/main/SECURITY.md

== Changelog ==

= 2.1.21 =
* Security: remove the Native local OAuth server, local token issuance and local MCP entitlement/quota authorization; paired-site credentials are accepted only from Cloud Core.
* Security: Cloud Core is the sole authority for account eligibility, FREE/paid licences, activation keys, tariffs, quota and 12-hour MCP sessions.
* Fix: make server entitlement eligibility use the Cloud Core account/licence registry; preserve only exact owner-bound legacy migration receipts.
* Compatibility: preserve existing site pairing credentials and the wp-admin manual sandbox approval lifecycle.

= 2.1.20 =
* Quota accounting and paid calendar terms use Europe/Moscow.
* Native operation, licence, pairing and diagnostics timestamps display in Moscow time.

= 2.1.19 =
* Security: make WP AI Admin Cloud the sole source of licence, tariff and quota authority; remove standalone Native Local Owner and local quota fallback.
* Security: block direct Native MCP/Agent billable writes and restrict external REST bearer/Application Password credentials to read-only requests; preserve the wp-admin human approval flow.
* Fix: distinguish signed Cloud projection expiry from the actual licence expiry so perpetual Free entitlements remain valid.
* Compatibility: preserve legacy local licence records as inert history and show unknown quota until a fresh signed Cloud projection is verified.

= 2.1.18 =
* Security: make request rate-limit admission atomic across concurrent requests and fail closed if counter storage is unavailable.
* Database: add the Native v25 rate-counter table with bounded expiry cleanup; preserve existing operations, OAuth records and quota data during upgrade.
* WooCommerce: declare High-Performance Order Storage (HPOS) compatibility and test the order sandbox lifecycle against WooCommerce 11.3.0.

= 2.1.17 =
* Security: pin the usage-signing key at pairing, bind usage projections to the stored account owner, and purge superseded pairing credentials.
* Feature: show signed server usage information and an unknown state when the projection is absent or stale.
* Fix: standardize MCP tool-call error responses and preserve Gutenberg block structure for rollback.

= 2.1.14-2.1.16 =
* Earlier security, compatibility and lifecycle improvements.

== Upgrade Notice ==

= 2.1.21 =
Cloud Core now owns all account, licence, tariff, quota and AI authorization decisions. Update Native and Cloud Core as a matched pair; do not uninstall the Native plugin during upgrade, so existing site pairing credentials and WordPress sandbox records remain intact. Manual wp-admin sandbox approvals remain available.

= 2.1.19 =
Cloud now owns all plan and quota decisions. Paired sites display the signed server entitlement; unpaired or unverified sites no longer receive a local Free fallback. Reconnect a site if its existing pairing does not provide a current signed usage projection. As a safety measure, the build update disables AI Lifecycle Control and Test Automation sessions; an administrator must review and re-enable them if still required.

= 2.1.18 =
Security and compatibility update. Rate-limit admission is now atomic across concurrent requests. The database upgrade adds a dedicated counter table and preserves existing operation, connection and quota records.
