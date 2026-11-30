<?php
/**
 * Regression tests for local quota authority.
 *
 * A site paired with Cloud Core must never fall back to the unlimited
 * local-owner plan. This is the guard that keeps a direct Native OAuth call
 * from bypassing the account-wide cloud quota.
 *
 * Run: php tests/quota-authority.php
 */
define('ABSPATH', __DIR__);
if (!defined('ARRAY_A')) define('ARRAY_A', 'ARRAY_A');

function get_option($key, $default = false) { return $GLOBALS['test_options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['test_options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['test_options'][$key]); return true; }

class TestWpdb {
    public $options = 'wp_options';
    public function esc_like($value) { return addcslashes((string) $value, '_%\\'); }
    public function prepare($sql, ...$args) { return $sql; }
    public function get_row($sql, $output = null) { return null; }
    public function get_var($sql) {
        foreach (array_keys($GLOBALS['test_options']) as $name) {
            if (str_starts_with($name, 'oai_pair_credential_')) return $name;
        }
        return null;
    }
}
$GLOBALS['wpdb'] = new TestWpdb();
$GLOBALS['test_options'] = array();

function sanitize_key($key) { return strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $key)); }
function absint($value) { return abs((int) $value); }
function current_time($type = 'mysql', $gmt = false) { return $GLOBALS['test_now'] ?? time(); }
function wp_date($format, $timestamp = null, $timezone = null) { return gmdate($format, $timestamp ?? time()); }

class OAI_DB {
    public static function quota_table() { return 'wp_oai_quota'; }
    public static function quota_events_table() { return 'wp_oai_quota_events'; }
}

class OAI_Cloud_Usage {
    public static $stub = null;
    public static function projection($max_age = 0) { return self::$stub; }
}

$GLOBALS['test_now'] = 1793534400; // 2026-11-30 12:00:00 UTC

class OAI_License {
    const LOCAL_MODE = 'local-owner';
    public static function status() {
        return array('active' => true, 'mode' => self::LOCAL_MODE, 'local_valid' => true, 'plan' => 'local-owner');
    }
}

require dirname(__DIR__) . '/includes/class-oai-gateway-pairing.php';
require dirname(__DIR__) . '/includes/class-oai-quota.php';

function check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

$reset = static function () {
    $reflection = new ReflectionClass('OAI_Gateway_Pairing');
    $reflection->setStaticPropertyValue('connected', null);
};

$reset();
check(!OAI_Gateway_Pairing::is_connected(), 'standalone site is not marked as paired');
check(OAI_Quota::is_engineering_access(), 'standalone local-owner license keeps its historical unlimited mode');

$GLOBALS['test_options']['oai_pair_credential_' . str_repeat('a', 64)] = array('user_id' => 7);
$reset();
check(OAI_Gateway_Pairing::is_connected(), 'legacy pairing credential is detected without a flag option');
check(!OAI_Quota::is_engineering_access(), 'paired site cannot use the unlimited engineering plan');
check(!empty($GLOBALS['test_options']['oai_gateway_paired']), 'pairing detection persists the connection flag');

unset($GLOBALS['test_options']['oai_pair_credential_' . str_repeat('a', 64)]);
$reset();
check(!OAI_Gateway_Pairing::is_connected(), 'site without credentials is not marked as paired');
check(OAI_Quota::is_engineering_access(), 'local-owner mode is restored after the last credential is removed');

$fixture = static function (array $overrides = array()) {
    $period_start = gmdate('Y-m-d', $GLOBALS['test_now']) . 'T00:00:00Z';
    $period_end = gmdate('Y-m-d', $GLOBALS['test_now'] + 86400) . 'T00:00:00Z';
    return array_merge(array(
        'plan' => 'businesspro',
        'plan_label' => 'PRO++',
        'limit' => 10000,
        'used' => 62,
        'reserved' => 0,
        'remaining' => 9938,
        'period' => gmdate('Y-m-d', $GLOBALS['test_now']),
        'period_kind' => 'calendar_day_utc',
        'quota_status' => 'approved',
        'quota_scheme' => 'tariffs_v3',
        'period_start_utc' => $period_start,
        'period_end_utc' => $period_end,
        'policy_version' => 'tariffs-v3-test',
    ), $overrides);
};

// The local fallback catalogue must match the approved table.
check(OAI_Quota::status()['limit'] === 50, 'standalone Free fallback is the approved 50 per UTC day');
check(OAI_Quota::PLANS['businesspro']['limit'] === 10000, 'local catalogue knows the PRO++ tier');

// Pair again and publish a signed businesspro projection.
$GLOBALS['test_options']['oai_pair_credential_' . str_repeat('b', 64)] = array('user_id' => 7);
$reset();
check(!OAI_Quota::is_engineering_access(), 'paired site stays commercially metered');

$signed = static function (array $projection) {
    return array('projection' => $projection, 'verified_at' => $GLOBALS['test_now'], 'state' => 'verified', 'site_id' => 'reg_test', 'account_id' => '1', 'hash' => str_repeat('c', 32));
};

OAI_Cloud_Usage::$stub = $signed($fixture());
check(OAI_Quota::current_plan() === 'businesspro', 'signed Cloud plan outranks the local placeholder');
check(OAI_Quota::period_key() === gmdate('Y-m-d', $GLOBALS['test_now']), 'local period follows the server UTC period');
$status = OAI_Quota::status();
check($status['plan'] === 'businesspro' && $status['label'] === 'PRO++', 'status reports the signed server plan');
check($status['limit'] === 10000, 'status reports the server limit, not the fallback tier');
check($status['used'] === 62 && $status['remaining'] === 9938, 'status reports the signed server balance');
check($status['source'] === 'cloud_gateway', 'status marks the Cloud Gateway as the quota source');

$free = $signed($fixture(array('plan' => 'free', 'plan_label' => 'Free', 'limit' => 50, 'used' => 3, 'remaining' => 47)));
OAI_Cloud_Usage::$stub = $free;
check(OAI_Quota::status()['limit'] === 50, 'a paired Free account reports the approved 50, not 100');

OAI_Cloud_Usage::$stub = $signed($fixture(array('plan' => 'platinum_future')));
check(OAI_Quota::current_plan() === 'free', 'an unknown future plan slug falls back safely');
check(OAI_Quota::status()['limit'] === 50, 'an unknown plan never fabricates or removes a limit');

OAI_Cloud_Usage::$stub = $signed($fixture(array('quota_status' => 'requires_owner_approval', 'limit' => null, 'remaining' => null)));
check(OAI_Quota::current_plan() === 'free', 'a quota pending owner approval is not treated as an entitlement');
check(OAI_Quota::status()['limit'] === 50, 'a pending quota keeps the guarded local fallback');

OAI_Cloud_Usage::$stub = $signed($fixture(array('remaining' => 9999)));
check(OAI_Quota::current_plan() === 'free', 'an inconsistent server balance is rejected');

OAI_Cloud_Usage::$stub = null;
check(OAI_Quota::current_plan() === 'free', 'an absent projection falls back to the licence plan');
check(OAI_Quota::status()['limit'] === 50, 'an absent projection never becomes an unlimited plan');
check(!isset(OAI_Quota::status()['source']), 'a local fallback is not mislabelled as Cloud Gateway');

echo "All quota authority regression tests passed.\n";
