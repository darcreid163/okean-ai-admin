<?php
/**
 * Disposable real-WordPress acceptance for standalone Local Owner Free quota.
 *
 * Run only on the clean MySQL WordPress smoke site after plugin activation:
 * OAI_DISPOSABLE_WP_TEST=1 wp eval-file tests/wordpress-local-owner-quota.php
 */
if (!defined('WP_CLI') || !WP_CLI || getenv('OAI_DISPOSABLE_WP_TEST') !== '1' || !defined('OAI_DB_VERSION') || OAI_DB_VERSION < 25) {
    throw new RuntimeException('Disposable WP-CLI, explicit test opt-in and Native DB schema 25 required');
}

global $wpdb;
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('Local Owner quota acceptance failed: ' . $message);
    }
};

if (!class_exists('OAI_Quota') || !class_exists('OAI_License') || !class_exists('OAI_Gateway_Pairing')) {
    throw new RuntimeException('Native quota, licence and pairing classes must be loaded');
}
$assert(!OAI_Gateway_Pairing::is_connected(), 'fixture must be an unpaired standalone site');

$admins = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));
$adminId = isset($admins[0]) ? absint($admins[0]) : 0;
$assert($adminId > 0, 'disposable site administrator not found');
wp_set_current_user($adminId);

$previousLicense = get_option('oai_license', null);
$previousPlan = get_option('oai_plan', null);
$period = gmdate('Y-m-d');
$quotaTable = OAI_DB::quota_table();
$eventsTable = OAI_DB::quota_events_table();

// This test must never erase pre-existing quota history, even on a disposable
// runner. Require a clean Free ledger for the current UTC day and fail closed
// if another fixture has already written to it.
$existingEvents = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$eventsTable} WHERE plan=%s AND period_key=%s",
    'free',
    $period
));
$existingBalance = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$quotaTable} WHERE plan=%s AND period_key=%s",
    'free',
    $period
));
if ($wpdb->last_error !== '') {
    throw new RuntimeException('Unable to inspect disposable Free quota fixture: ' . $wpdb->last_error);
}
$assert($existingEvents === 0 && $existingBalance === 0, 'disposable fixture must start with an empty Free ledger');

try {
    update_option('oai_plan', 'businesspro', false); // stale paid value must not override Local Owner Free.
    $license = OAI_License::activate_local_owner($adminId);
    $assert(!is_wp_error($license) && !empty($license['active']), 'Local Owner activation failed');
    $assert(OAI_Quota::current_plan() === 'free', 'unpaired Local Owner did not resolve to Free');
    $assert(OAI_Quota::is_engineering_access() === false, 'Local Owner retained an unlimited engineering bypass');
    $assert(OAI_License::can('mcp_apply') === true, 'Free feature set was incorrectly reduced');

    $initial = OAI_Quota::status();
    $assert($initial['limit'] === 50 && $initial['used'] === 0 && $initial['remaining'] === 50, 'initial Free balance is not 50/50');
    $assert($initial['period_key'] === gmdate('Y-m-d'), 'quota period is not the current UTC calendar day');

    for ($i = 1; $i <= 50; $i++) {
        $requestId = 'local-owner-free-50-' . $i . '-' . wp_generate_uuid4();
        $key = OAI_Quota::request_key('local-owner-quota-acceptance', $requestId);
        $result = OAI_Quota::run_metered($key, 'local-owner-acceptance', hash('sha256', 'action-' . $i), static function () {
            return true;
        }, 1);
        $assert($result === true, 'billable action ' . $i . ' was not admitted');
    }

    $full = OAI_Quota::status();
    $assert($full['used'] === 50 && $full['reserved'] === 0 && $full['remaining'] === 0, '50 successful actions were not fully settled');

    $executed = false;
    $requestId = 'local-owner-free-51-' . wp_generate_uuid4();
    $key = OAI_Quota::request_key('local-owner-quota-acceptance', $requestId);
    $blocked = OAI_Quota::run_metered($key, 'local-owner-acceptance', hash('sha256', 'action-51'), static function () use (&$executed) {
        $executed = true;
        return true;
    }, 1);
    $blockedData = is_wp_error($blocked) ? $blocked->get_error_data() : null;
    $assert(is_wp_error($blocked) && $blocked->get_error_code() === 'oai_quota_exceeded' && is_array($blockedData) && (int) ($blockedData['status'] ?? 0) === 429, '51st billable action was not rejected with HTTP 429 quota exceeded');
    $assert($executed === false, '51st action callback executed despite quota rejection');

    $beforeFreeHelper = OAI_Quota::status()['used'];
    $requestId = 'local-owner-free-helper-' . wp_generate_uuid4();
    $key = OAI_Quota::request_key('local-owner-quota-acceptance', $requestId);
    $helper = OAI_Quota::run_metered($key, 'local-owner-acceptance', hash('sha256', 'zero-unit-helper'), static function () {
        return true;
    }, 0);
    $assert($helper === true && OAI_Quota::status()['used'] === $beforeFreeHelper, 'zero-unit service helper was deducted');

    echo "PASS: standalone Local Owner enforces 50 successful billable actions per UTC day; action 51 is rejected before dispatch; zero-unit helper remains free\n";
} finally {
    $wpdb->query($wpdb->prepare("DELETE FROM {$eventsTable} WHERE plan=%s AND period_key=%s", 'free', $period));
    $wpdb->query($wpdb->prepare("DELETE FROM {$quotaTable} WHERE plan=%s AND period_key=%s", 'free', $period));
    if ($previousLicense === null) {
        delete_option('oai_license');
    } else {
        update_option('oai_license', $previousLicense, false);
    }
    if ($previousPlan === null) {
        delete_option('oai_plan');
    } else {
        update_option('oai_plan', $previousPlan, false);
    }
}
