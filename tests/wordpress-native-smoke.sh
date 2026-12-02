#!/usr/bin/env bash
set -euo pipefail
: "${RUNNER_TEMP:=/tmp}"
WORK="$RUNNER_TEMP/wpai-native-smoke"
mkdir -p "$WORK/site"
curl -fsSL --retry 3 https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar -o "$WORK/wp-cli.phar"
wp_test() { php "$WORK/wp-cli.phar" --path="$WORK/site" --allow-root "$@"; }
wp_test core download --version="${WP_TEST_VERSION:-latest}"
wp_test config create --dbname=wp_test --dbuser=root --dbpass=test-password --dbhost=127.0.0.1
wp_test core install --url=http://localhost:8080 --title=Smoke --admin_user=ci-admin --admin_password=test-only-ci-password --admin_email=ci@example.invalid --skip-email

# Provide a real loopback HTTP listener for same-site HTML inspection during
# the WP-CLI regression matrix; WP-CLI alone does not serve home_url().
php -S 127.0.0.1:8080 -t "$WORK/site" > "$WORK/wp-http.log" 2>&1 &
WP_HTTP_PID=$!
trap 'kill "$WP_HTTP_PID" 2>/dev/null || true' EXIT
for attempt in $(seq 1 30); do
  if curl -fsS http://localhost:8080/ >/dev/null; then break; fi
  sleep 1
done
curl -fsS http://localhost:8080/ >/dev/null
# OAuth schema v2 migration: durable registry mutex row for atomic client-cap admission.
DB_HOST=127.0.0.1 DB_USER=root DB_PASSWORD=test-password DB_NAME=wp_test php "$GITHUB_WORKSPACE/tests/oauth-schema-upgrade.php"
install_ci_plugin() {
  local plugin="$1" version="$2"
  if [[ "$version" == "latest" ]]; then
    wp_test plugin install "$plugin" --activate
  else
    wp_test plugin install "$plugin" --version="$version" --activate
  fi
}
install_ci_plugin elementor "${ELEMENTOR_TEST_VERSION:-latest}"
install_ci_plugin woocommerce "${WOO_TEST_VERSION:-latest}"
# Install the historical Native first, then exercise real code upgrade and a
# complete pre-upgrade code/database restore. Restore the clean fixture before
# the remaining smoke suites, including their unlicensed-denial assertions.
OAI_DISPOSABLE_WP_TEST=1 bash tests/wordpress-native-upgrade-restore.sh "$WORK/site" "$WORK/wp-cli.phar"
mkdir -p "$WORK/site/wp-content/plugins/okean-ai-admin"
# Fail with a precise diagnostic if a packaged Native source is missing; use
# archive-preserving copy consistently with the historical fixture helper.
for source in okean-ai-admin.php includes starter-themes README.txt; do
  [[ -e "$GITHUB_WORKSPACE/$source" ]] || { echo "Missing current Native smoke source: $GITHUB_WORKSPACE/$source" >&2; exit 1; }
done
cp -a "$GITHUB_WORKSPACE/okean-ai-admin.php" "$GITHUB_WORKSPACE/includes" "$GITHUB_WORKSPACE/starter-themes" "$GITHUB_WORKSPACE/README.txt" "$WORK/site/wp-content/plugins/okean-ai-admin/"
echo "PASS: current Native files restored into disposable WordPress site"
if ! wp_test plugin activate okean-ai-admin/okean-ai-admin.php; then
  echo "FAIL: current Native plugin activation failed immediately after historical restore" >&2
  echo "=== Disposable plugin inventory ===" >&2
  wp_test plugin list --fields=name,status,version --format=table >&2 || true
  echo "=== Disposable WordPress/PHP diagnostic ===" >&2
  wp_test eval 'echo wp_json_encode(array("php"=>PHP_VERSION,"wp"=>get_bloginfo("version"),"active_plugins"=>(array)get_option("active_plugins",array()),"plugin_file"=>is_file(WP_PLUGIN_DIR."/okean-ai-admin/okean-ai-admin.php"),"includes_dir"=>is_dir(WP_PLUGIN_DIR."/okean-ai-admin/includes")))."\\n";' >&2 || true
  echo "=== Loopback PHP server log ===" >&2
  tail -n 100 "$WORK/wp-http.log" >&2 || true
  exit 1
fi
echo "PASS: current Native plugin activation succeeded"
# Verify activation in the same WordPress bootstrap used by the following
# runtime probe; WP-CLI's is-active command has inconsistent slug handling
# for a plugin installed under a nested directory.
wp_test eval 'global $wpdb; $active=(array)get_option("active_plugins",array()); $network=(array)get_site_option("active_sitewide_plugins",array()); $plugins=get_plugins(); $probe=array("active_plugins"=>$active,"network_active"=>array_keys($network),"plugin_keys"=>array_keys($plugins),"plugin_dir"=>WP_PLUGIN_DIR,"main_file"=>WP_PLUGIN_DIR."/okean-ai-admin/okean-ai-admin.php","main_file_exists"=>is_file(WP_PLUGIN_DIR."/okean-ai-admin/okean-ai-admin.php"),"db_prefix"=>$wpdb->prefix,"db_version_defined"=>defined("OAI_DB_VERSION"),"db_class_loaded"=>class_exists("OAI_DB")); echo "Native activation diagnostic: ".wp_json_encode($probe)."\\n"; if(!defined("OAI_DB_VERSION") || !class_exists("OAI_DB")){ throw new RuntimeException("Current Native plugin activation did not bootstrap OAI_DB"); } echo "PASS: current Native runtime bootstrap confirmed\\n";'
# The paired historical-code/database restore can leave WooCommerce's
# install routine pending on fresh/latest WordPress profiles. Reconcile its
# schema explicitly on this disposable site before creating managed QA products.
if [[ ! -f "$WORK/site/wp-content/plugins/woocommerce/woocommerce.php" ]]; then
  echo "WooCommerce plugin files are absent after the Native restore fixture; reinstalling the disposable test dependency"
  install_ci_plugin woocommerce "${WOO_TEST_VERSION:-latest}"
fi
wp_test eval 'if(!in_array("woocommerce/woocommerce.php",(array)get_option("active_plugins",array()),true)){ $activation=activate_plugin("woocommerce/woocommerce.php"); if(is_wp_error($activation)){ throw new RuntimeException("WooCommerce activation failed: ".$activation->get_error_message()); } } if(!class_exists("WooCommerce") || !class_exists("WC_Install")) { throw new RuntimeException("WooCommerce did not bootstrap after restore"); } WC_Install::install(); if(!class_exists("WC_Product_Simple") || !class_exists("WC_Product_Variable") || !class_exists("WC_Product_Variation") || !class_exists("WC_Product_Attribute")) { throw new RuntimeException("WooCommerce product classes unavailable after install reconciliation"); } echo "PASS: WooCommerce bootstrap and schema reconciled for managed QA fixtures\\n";'
wp_test eval 'echo "Current Native activation probe: ".wp_json_encode(array("active_plugins"=>(array)get_option("active_plugins",array()),"network_active"=>(array)get_site_option("active_sitewide_plugins",array()),"plugin_file"=>is_file(WP_PLUGIN_DIR."/okean-ai-admin/okean-ai-admin.php"),"version_constant_defined"=>defined("OAI_DB_VERSION"),"version_constant"=>defined("OAI_DB_VERSION")?OAI_DB_VERSION:null,"stored_schema"=>(int)get_option("oai_db_version",0),"db_class_loaded"=>class_exists("OAI_DB")))."\\n"; if(!defined("OAI_DB_VERSION")||!class_exists("OAI_DB")){ throw new RuntimeException("Current Native activation/bootstrap incomplete"); } OAI_DB::maybe_upgrade(); if((int)get_option("oai_db_version",0)<OAI_DB_VERSION){ throw new RuntimeException("Current Native schema upgrade did not complete"); }'
# Standalone Local Owner is the metered Free plan: 50 successful billable actions per UTC day.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-local-owner-quota.php"
# Run the complete live Native self-test against the freshly installed current schema.
wp_test eval '$r=OAI_Platform::self_test(); if(!is_array($r)||($r["failed"]??-1)!==0){ fwrite(STDERR,wp_json_encode($r)); exit(1); } echo "PASS: Native runtime self-test ".$r["passed"]."/".$r["total"]."\\n";'
# Enforce the strict OAuth policy against the disposable WordPress runtime.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-oauth-no-refresh.php"
# Exercise the durable administrator principal across MCP pairing identity rotation in real WordPress.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-lifecycle-principal.php"
# Test Automation is the narrower authority when both lifecycle settings are
# enabled; prove tagged apply/rollback and fail-closed expiry in real WordPress.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-test-automation-lifecycle.php"

# Register the disposable Ability before the compatibility test; WordPress
# freezes the registry after wp_abilities_api_init.
mkdir -p "$WORK/site/wp-content/mu-plugins"
cp "$GITHUB_WORKSPACE/tests/fixtures/oai-abilities-mu.php" "$WORK/site/wp-content/mu-plugins/oai-abilities-mu.php"
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-bearer-token-hash.php"
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-abilities-compat.php"
# File snapshots distinguish missing targets from existing files that exceed read limits.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-file-snapshot.php"
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-file-lifecycle.php"
# OAuth registration bounds, retention and atomic global capacity under concurrent requests.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-oauth-registration.php"
# Disposable site only: exercise the additive Native 23 -> 25 schema migration,
# preserving paired identity, registered OAuth client and pending operations.
wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-quota-upgrade-23-24.php"
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-rate-limit-concurrency.php"
wp_test eval 'if(!class_exists("OAI_Elementor")) { throw new Exception("Missing Elementor adapter"); } echo "PASS: Elementor adapter loaded\\n";'
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-elementor-settings-cas.php"
wp_test eval 'if(!class_exists("OAI_MCP")) { throw new Exception("Missing MCP"); } echo "PASS: MCP loaded\\n";'
wp_test plugin status okean-ai-admin

# Draft-only disposable WooCommerce/Gutenberg regression imported after its
# original Native PR #20 passed both WP profiles. No site publishing.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-commerce-blocks-matrix.php"
# Gutenberg preservation: raw before bytes, merged/removed attributes, explicit
# innerContent part and byte-exact apply -> verify -> rollback.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-gutenberg-preservation.php"
# Normal Native license/approval/rollback lifecycle, temporary product only.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-woocommerce-lifecycle.php"
# Rollback compares the complete product snapshot; newer variation/taxonomy edits block it (issue #141).
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-woocommerce-rollback-parity.php"
# Order lifecycle (#142): approval, addresses/quantities, WooCommerce totals, 409 and rollback.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-woocommerce-order-lifecycle.php"
# HPOS acceptance: enable the authoritative custom order datastore on this disposable site,
# assert the active datastore, then rerun the complete order lifecycle and verify table parity.
if [[ "${OAI_HPOS_TEST:-0}" == "1" ]]; then
  echo "=== HPOS status before acceptance ==="
  wp_test wc hpos status
  if [[ "$(wp_test option get woocommerce_custom_orders_table_enabled 2>/dev/null || true)" != "yes" ]]; then
    wp_test wc hpos enable --with-sync
  fi
  OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-woocommerce-hpos.php"
  OAI_DISPOSABLE_WP_TEST=1 OAI_EXPECT_HPOS=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-woocommerce-order-lifecycle.php"
  wp_test wc hpos verify_data
fi
# Customers read surface (#166): capability-gated PII, pagination, REST/MCP/batch parity.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-woocommerce-customers.php"
# Coupons (#167): sandbox-only create/update, duplicate codes, 409 conflicts and rollback.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-woocommerce-coupons.php"
# Current target policy also applies to historical pending/approved options.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-option-policy.php"
# Decode real images before upload, then exercise approval/verify/rollback.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-media-upload.php"
# Durable media admission precedes persistent artifacts and survives ambiguity.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-media-creation.php"
# Stored operation risk agrees across real sandbox creators and audit/receipt.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-operation-risk.php"
# Atomic duplicate rejection for new existing-target intents (six WP workers).
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-pending-intent.php"
# #124: one creation key through Native REST and the MCP adapter, plus zero
# local ledger writes for central-gateway MCP calls.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-creation-transport.php"
# Historical evidence is projected without rewriting raw records or proof hashes.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-public-evidence.php"

# Exercise actual WP Abilities registration and Native read-only discovery.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-abilities-smoke.php"

# Disposable workspace creation: durable admission before draft filesystem artifacts.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-workspace-creation.php"

# Atomic menu creation: prevent a retry from creating extra terms or operations.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-menu-creation.php"

# WooCommerce new draft products: atomic pre-save intent admission and six workers.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-product-creation.php"

# Reserve Elementor drafts before post creation; exercise random wrappers and 6 workers.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-elementor-creation.php"

# Post/page lifecycle (#138): creation-intent idempotency, atomic bundle apply/
# verify/rollback with byte-exact content, reject cleanup and proof/receipt.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-post-lifecycle.php"

# One canonical fingerprint across REST and MCP; legacy rows stay held.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-creation-intent.php"

# Every non-WP_Error business failure is isError:true for the Gateway Ledger.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-mcp-error-contract.php"

# Preserve created artifact operation evidence before any operator-only reconciliation.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-creation-evidence-cleanup.php"
# Failed rollback / failed verification evidence is protected unless explicitly opted in (issue #143).
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-operations-cleanup-policy.php"
# Plugin header and README.txt completeness: Requires at least/PHP/Tested up to/WC (issue #144).
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-plugin-metadata.php"

# Durable navigation-menu item creation: retries, actor isolation and six workers.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-menu-item-creation.php"

# Read-only privileged claim inventory on synthetic options; never a reconciliation/cleanup.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-creation-claim-audit.php"
# Explicit administrator reconciliation with exact-generation CAS, evidence,
# audit and retention; must run after the read-only inventory fixture.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-creation-claim-reconciliation.php"

# Classic (non-block) theme surface: theme mods, nav-menu locations, classic
# content and theme file scopes. Runs last because it switches the active theme.
# Twenty Twenty-One ships with WordPress, but install it explicitly so the test
# never silently depends on bundled-theme presence.
wp_test theme install twentytwentyone || true
wp_test theme activate twentytwentyone
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-classic-theme.php"

# Uninstall is data-preserving by default; explicit per-site opt-in is required.
# Run last because the opted-in fixture removes only the plugin's disposable tables.
OAI_DISPOSABLE_WP_TEST=1 wp_test eval-file "$GITHUB_WORKSPACE/tests/wordpress-uninstall-policy.php"
