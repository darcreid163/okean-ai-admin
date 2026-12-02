<?php
/**
 * Disposable real-WordPress acceptance: local metadata cannot grant quota.
 *
 * Run only on the clean MySQL WordPress smoke site:
 * OAI_DISPOSABLE_WP_TEST=1 wp eval-file tests/wordpress-local-owner-quota.php
 */
if (!defined('WP_CLI') || !WP_CLI || getenv('OAI_DISPOSABLE_WP_TEST') !== '1' || !defined('OAI_DB_VERSION') || OAI_DB_VERSION < 25) {
    $diagnostic = array(
        'wp_cli' => defined('WP_CLI') ? (bool)WP_CLI : false,
        'disposable_opt_in' => getenv('OAI_DISPOSABLE_WP_TEST') === '1',
        'native_db_version' => defined('OAI_DB_VERSION') ? OAI_DB_VERSION : null,
        'active_plugins' => (array)get_option('active_plugins', array()),
        'native_plugin_file' => defined('WP_PLUGIN_DIR') ? is_file(WP_PLUGIN_DIR.'/okean-ai-admin/okean-ai-admin.php') : false,
    );
    throw new RuntimeException('Disposable WP-CLI, explicit test opt-in and Native DB schema 25 required: '.wp_json_encode($diagnostic));
}

if (!class_exists('OAI_Quota') || !class_exists('OAI_License') || !class_exists('OAI_Gateway_Pairing')) {
    throw new RuntimeException('Native quota, licence and pairing classes must be loaded');
}
if (OAI_Gateway_Pairing::is_connected()) {
    throw new RuntimeException('Fixture must be unpaired to verify fail-closed local behaviour');
}

$admins = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
$adminId = isset($admins[0]) ? absint($admins[0]) : 0;
if ($adminId <= 0) throw new RuntimeException('Disposable site administrator not found');
wp_set_current_user($adminId);

$previousLicense = get_option('oai_license', null);
$previousPlan = get_option('oai_plan', null);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException('Server-only quota acceptance failed: ' . $message);
};

try {
    // Even a valid Local Owner bootstrap record and a forged/stale local paid
    // option are not server entitlements and must not create a local balance.
    $license = OAI_License::activate_local_owner($adminId);
    $assert(!is_wp_error($license) && !empty($license['active']), 'Local Owner installation capability could not be activated for fixture');
    update_option('oai_plan', 'businesspro', false);

    $status = OAI_Quota::status();
    $assert(($status['plan'] ?? '') === 'unknown', 'unpaired site exposed a local plan');
    $assert(($status['limit'] ?? null) === null && ($status['remaining'] ?? null) === null, 'unpaired site exposed a local quota');
    $assert(empty($status['available']), 'unpaired site marked quota as available');
    $assert(OAI_Quota::current_plan() === 'unknown', 'current_plan trusted Local Owner or oai_plan');
    $assert(OAI_License::user_status()['plan'] === 'unknown', 'public license status mislabeled Local Owner as Free');

    $consume = OAI_Quota::consume(1);
    $assert(is_wp_error($consume) && $consume->get_error_code() === 'oai_cloud_entitlement_required', 'direct local quota consume was not rejected');

    $executed = false;
    $key = hash('sha256', 'server-only-local-owner-acceptance-' . wp_generate_uuid4());
    $result = OAI_Quota::run_metered($key, 'server-only-acceptance', hash('sha256', 'must-not-run'), static function () use (&$executed) {
        $executed = true;
        return true;
    }, 1);
    $assert(is_wp_error($result) && $result->get_error_code() === 'oai_cloud_entitlement_required', 'metered action did not fail closed without Cloud entitlement');
    $assert($executed === false, 'billable callback executed without server entitlement');

    echo "PASS: Local Owner and mutable oai_plan cannot grant a tariff, quota, or billable action without a verified Cloud entitlement\n";
} finally {
    if ($previousLicense === null) delete_option('oai_license');
    else update_option('oai_license', $previousLicense, false);
    if ($previousPlan === null) delete_option('oai_plan');
    else update_option('oai_plan', $previousPlan, false);
}
