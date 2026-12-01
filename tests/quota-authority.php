<?php
/**
 * Regression tests for standalone Local Owner quota authority.
 *
 * A valid unpaired Local Owner licence is the Free plan: it grants the normal
 * Free feature set but must always be metered at 50 actions per UTC day.
 * Pairing must never restore the historical unlimited engineering bypass.
 *
 * Run: php tests/quota-authority.php
 */
define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');

function get_option($key, $default = false) { return $GLOBALS['test_options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['test_options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['test_options'][$key]); return true; }
function sanitize_key($key) { return strtolower(preg_replace('/[^a-z0-9_\\-]/', '', (string) $key)); }
function get_user_by($field, $id) { return (object) array('ID'=>(int)$id); }
function wp_salt($scheme='auth') { return 'quota-test-salt'; }
function wp_generate_uuid4() { return 'quota-test-site'; }
function absint($value) { return abs((int)$value); }

class TestWpdb {
    public $options = 'wp_options';
    public function esc_like($value) { return addcslashes((string) $value, '_%\\\\'); }
    public function prepare($sql, ...$args) { return $sql; }
    public function get_var($sql) {
        foreach (array_keys($GLOBALS['test_options']) as $name) {
            if (str_starts_with($name, 'oai_pair_credential_')) return $name;
        }
        return null;
    }
    public function get_row($sql, $output = ARRAY_A) { return null; }
}
$GLOBALS['wpdb'] = new TestWpdb();
$GLOBALS['test_options'] = array();
$testSite='quota-test-site';
$GLOBALS['test_options']['oai_site_id']=$testSite;
$GLOBALS['test_options']['oai_license']=array('mode'=>'local-owner','active'=>true,'plan'=>'local-owner','owner_user_id'=>7,'site_id'=>$testSite,'signature'=>hash_hmac('sha256','AI-Admin|local-owner|'.$testSite.'|7','quota-test-salt'));

class OAI_DB {
    public static function quota_table() { return 'wp_oai_quota'; }
}

class OAI_Cloud_Usage {
    public static $state = 'verified';
    public static $projection = array('plan'=>'businesspro','plan_label'=>'PRO++','limit'=>10000,'used'=>125,'reserved'=>5,'remaining'=>9870,'period'=>'2026-12-01','period_kind'=>'calendar_day_utc','period_end_utc'=>'2026-12-02T00:00:00Z','quota_status'=>'approved');
    public static function status($refresh=false,$include_local=true) { return array('state'=>self::$state,'available'=>self::$state==='verified','reason'=>self::$state==='verified'?'':'unavailable','projection'=>self::$state==='verified'?self::$projection:null,'checked_at'=>time()); }
}

require dirname(__DIR__) . '/includes/class-oai-license.php';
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
check(!OAI_Quota::is_engineering_access(), 'standalone Local Owner is never exempt from quota metering');
$GLOBALS['test_options']['oai_plan'] = 'businesspro';
check(OAI_Quota::current_plan() === 'free', 'unpaired Local Owner is pinned to Free even if a stale paid local plan exists');
$status = OAI_Quota::status();
check($status['plan'] === 'free' && $status['label'] === 'Free', 'Local Owner dashboard status is Free');
check($status['limit'] === 50 && $status['remaining'] === 50, 'Local Owner receives exactly 50 Free actions per day');
check(OAI_License::user_status()['plan']==='free', 'unpaired user-facing license status remains Free');
check($status['period'] === 'day', 'Local Owner Free quota resets daily');
check($status['period_key'] === gmdate('Y-m-d'), 'standalone daily quota period uses UTC calendar day');
check(OAI_Quota::plans()['businesspro']['limit'] === 10000, 'Native fallback catalogue includes the approved PRO++ quota');

$GLOBALS['test_options']['oai_pair_credential_' . str_repeat('a', 64)] = array('user_id' => 7);
$reset();
check(OAI_Gateway_Pairing::is_connected(), 'legacy pairing credential is detected without a flag option');
check(!OAI_Quota::is_engineering_access(), 'paired site cannot use an unlimited engineering plan');
check(OAI_Quota::current_plan() === 'businesspro', 'after pairing the signed Cloud PRO++ plan overrides standalone Local Owner Free');
$cloudStatus=OAI_Quota::status();
check($cloudStatus['plan']==='businesspro'&&$cloudStatus['label']==='PRO++'&&$cloudStatus['limit']===10000&&$cloudStatus['remaining']===9870&&$cloudStatus['source']==='cloud','paired status exposes the authoritative PRO++ quota to Native/MCP clients');
$userLicense=OAI_License::user_status();
check($userLicense['plan']==='businesspro'&&$userLicense['plan_label']==='PRO++'&&$userLicense['quota']['limit']===10000,'user-facing license/MCP info no longer reports local Free for a paid paired site');
OAI_Cloud_Usage::$state='unknown';
check(OAI_Quota::current_plan()==='unknown'&&OAI_Quota::status()['limit']===null,'paired site never silently falls back to Free when Cloud projection is unavailable');
check(OAI_License::user_status()['plan']==='unknown','user-facing license status reports unknown, not Free, when paired Cloud authority is unavailable');
OAI_Cloud_Usage::$state='verified';
check(!empty($GLOBALS['test_options']['oai_gateway_paired']), 'pairing detection persists the connection flag');

unset($GLOBALS['test_options']['oai_pair_credential_' . str_repeat('a', 64)]);
$reset();
check(!OAI_Gateway_Pairing::is_connected(), 'site without credentials is not marked as paired');
check(!OAI_Quota::is_engineering_access(), 'removing Cloud pairing never restores unlimited Local Owner access');
check(OAI_Quota::current_plan() === 'free', 'unpaired Local Owner remains on Free after Cloud disconnect');
check(OAI_License::user_status()['plan']==='free', 'user-facing license status returns to Free after Cloud disconnect');

echo "All quota authority regression tests passed.\n";
