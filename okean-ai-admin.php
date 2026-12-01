<?php
/**
 * Plugin Name: WP AI Admin
 * Description: Universal AI Admin for WordPress with sandbox, diff, preview, approval, verification, rollback, Elementor, WooCommerce, Gutenberg, files and MCP.
 * Version: 2.1.18
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Tested up to: 7.1
 * WC requires at least: 8.0
 * WC tested up to: 11.3.0
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Author: Андриянов Н.Г.
 * Copyright: Андриянов Н.Г.
 * Text Domain: okean-ai-admin
 * Domain Path: /languages
 */
if (!defined('ABSPATH')) exit;
add_action('before_woocommerce_init', function(){
 if(class_exists('\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil')){
  \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
 }
});
define('OAI_VERSION','2.1.18');
define('OAI_BUILD_ID','2.1.18-native-rate-limit-hpos-v1-20261117');
define('OAI_DB_VERSION',25);
define('OAI_MCP_VERSION','2025-06-18');
define('OAI_COPYRIGHT','Авторские права Андриянов Н.Г.');
define('OAI_RELEASE_CHANNEL','commercial_beta');
define('OAI_RELEASE_PROFILE','commercial_beta_candidate');
define('OAI_RELEASE_CANDIDATE',true);
define('OAI_DIR',plugin_dir_path(__FILE__));
require_once OAI_DIR.'includes/class-oai-i18n.php';
add_action('init', array('OAI_I18n','load_textdomain'), 0);
require_once OAI_DIR.'includes/class-oai-creation-intent.php';
require_once OAI_DIR.'includes/class-oai-db.php';
require_once OAI_DIR.'includes/class-oai-operations-cleanup.php';
require_once OAI_DIR.'includes/class-oai-creation-claim-audit.php';
require_once OAI_DIR.'includes/class-oai-creation-claim-reconciler.php';
require_once OAI_DIR.'includes/class-oai-errors.php';
require_once OAI_DIR.'includes/class-oai-operation-schema.php';
require_once OAI_DIR.'includes/class-oai-intent.php';
require_once OAI_DIR.'includes/class-oai-read-engine.php';
require_once OAI_DIR.'includes/class-oai-workspace.php';
require_once OAI_DIR.'includes/class-oai-lifecycle.php';
require_once OAI_DIR.'includes/class-oai-surfaces.php';
require_once OAI_DIR.'includes/class-oai-security.php';
require_once OAI_DIR.'includes/class-oai-audit.php';
require_once OAI_DIR.'includes/class-oai-qa-fixtures.php';
require_once OAI_DIR.'includes/class-oai-test-automation.php';
require_once OAI_DIR.'includes/class-oai-ai-lifecycle-control.php';
require_once OAI_DIR.'includes/class-oai-files.php';
require_once OAI_DIR.'includes/class-oai-abilities.php';
require_once OAI_DIR.'includes/class-oai-abilities-compat.php';
require_once OAI_DIR.'includes/class-oai-read.php';
require_once OAI_DIR.'includes/class-oai-diagnostics.php';
require_once OAI_DIR.'includes/class-oai-capabilities.php';
require_once OAI_DIR.'includes/class-oai-adapter-catalog.php';
require_once OAI_DIR.'includes/class-oai-planner.php';
require_once OAI_DIR.'includes/class-oai-elementor.php';
require_once OAI_DIR.'includes/class-oai-builder.php';
require_once OAI_DIR.'includes/class-oai-elementor-adapter.php';
require_once OAI_DIR.'includes/class-oai-rate-limit.php';
require_once OAI_DIR.'includes/class-oai-license.php';
require_once OAI_DIR.'includes/class-oai-control-plane.php';
require_once OAI_DIR.'includes/class-oai-html-inspector.php';
require_once OAI_DIR.'includes/class-oai-visual-qa.php';
require_once OAI_DIR.'includes/class-oai-page-qa.php';
require_once OAI_DIR.'includes/class-oai-theme-mods.php';
require_once OAI_DIR.'includes/class-oai-woodmart.php';
require_once OAI_DIR.'includes/class-oai-rest-resolver.php';
require_once OAI_DIR.'includes/class-oai-batch-executor.php';
require_once OAI_DIR.'includes/class-oai-platform.php';
require_once OAI_DIR.'includes/class-oai-quota.php';
require_once OAI_DIR.'includes/class-oai-entitlements.php';
require_once OAI_DIR.'includes/class-oai-mcp-oauth.php';
require_once OAI_DIR.'includes/class-oai-gateway-pairing.php';
require_once OAI_DIR.'includes/class-oai-cloud-usage.php';
require_once OAI_DIR.'includes/class-oai-mcp.php';
require_once OAI_DIR.'includes/class-oai-rest.php';
require_once OAI_DIR.'includes/class-oai-agent.php';

require_once OAI_DIR.'includes/class-oai-operations.php';
require_once OAI_DIR.'includes/class-oai-receipts.php';
require_once OAI_DIR.'includes/class-oai-proof.php';
require_once OAI_DIR.'includes/class-oai-authoritative.php';
require_once OAI_DIR.'includes/class-oai-verify.php';
require_once OAI_DIR.'includes/class-oai-content.php';
require_once OAI_DIR.'includes/class-oai-woocommerce.php';
require_once OAI_DIR.'includes/class-oai-p0.php';
require_once OAI_DIR.'includes/class-oai-gutenberg.php';
require_once OAI_DIR.'includes/class-oai-wp.php';
require_once OAI_DIR.'includes/class-oai-command-registry.php';
require_once OAI_DIR.'includes/class-oai-command-normalizer.php';
require_once OAI_DIR.'includes/class-oai-argument-parser.php';
require_once OAI_DIR.'includes/class-oai-permission-resolver.php';
require_once OAI_DIR.'includes/class-oai-wp-post-resolver.php';
require_once OAI_DIR.'includes/class-oai-gutenberg-resolver.php';
require_once OAI_DIR.'includes/class-oai-wp-cli-execution.php';
require_once OAI_DIR.'includes/class-oai-execution-dispatcher.php';
require_once OAI_DIR.'includes/class-oai-regression-runner.php';
require_once OAI_DIR.'includes/class-oai-regression-matrix.php';
require_once OAI_DIR.'includes/class-oai-regression-history.php';
require_once OAI_DIR.'includes/class-oai-security-fuzz.php';
require_once OAI_DIR.'includes/class-oai-admin.php';
register_activation_hook(__FILE__, array('OAI_DB','install'));
function oai_deactivation_safety_reset(){
 if(class_exists('OAI_AI_Lifecycle_Control'))OAI_AI_Lifecycle_Control::disable(0,'plugin_deactivated');
 if(class_exists('OAI_Test_Automation'))OAI_Test_Automation::disable('plugin_deactivated',0);
 if(class_exists('OAI_DB'))OAI_DB::clear_operation_leases();
}
register_deactivation_hook(__FILE__,'oai_deactivation_safety_reset');
add_action('plugins_loaded', array('OAI_DB','maybe_upgrade'));
add_action('plugins_loaded', function(){
 if(class_exists('OAI_AI_Lifecycle_Control'))OAI_AI_Lifecycle_Control::reset_stale_build();
 if(class_exists('OAI_Test_Automation'))OAI_Test_Automation::reset_stale_build();
}, 20);
add_action('plugins_loaded', function(){ OAI_Builder_Manager::register(new OAI_Elementor_Adapter()); });
add_action('wp_abilities_api_init', array('OAI_Abilities','register'));
add_action('rest_api_init', array('OAI_REST','register_routes'));
add_filter('rest_post_dispatch', array('OAI_REST','public_metadata_response'), 10, 3);
add_action('rest_api_init', array('OAI_MCP_OAuth','register_routes'), 19);
add_action('rest_api_init', array('OAI_MCP','register_routes'), 20);
add_action('init', array('OAI_MCP_OAuth','init_hooks'));
OAI_Gateway_Pairing::boot();
add_action('admin_menu', array('OAI_Admin','menu'));
add_action('admin_init', array('OAI_Admin','ensure_token'));

/** Initialize WordPress Filesystem for safe theme/file operations. */
function oai_fs(){
 global $wp_filesystem;
 if(!empty($wp_filesystem)) return $wp_filesystem;
 if(!function_exists('WP_Filesystem')) require_once ABSPATH.'wp-admin/includes/file.php';
 if(!WP_Filesystem()) return false;
 return $wp_filesystem;
}

/** Validate PHP syntax without executing the submitted source. */
function oai_check_php_syntax($source,$label=''){
 try{ @token_get_all($source,TOKEN_PARSE); }
 catch(Throwable $e){ return new WP_Error('oai_php_syntax',sprintf('Syntax error in %s: %s',$label?:'file',$e->getMessage()),array('status'=>422)); }
 return true;
}
