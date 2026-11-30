<?php
declare(strict_types=1);
/**
 * #263 MCP licence surface: a paired site must publish the signed Cloud plan
 * instead of the internal local-owner placeholder. The local licence state is
 * kept, but the plan/limit/balance shown to MCP clients is the server's.
 *
 * Run: php tests/license-plan-authority.php
 */
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/class-oai-license.php';

$GLOBALS['test_options'] = array();

function get_option($key, $default = false) { return array_key_exists($key, $GLOBALS['test_options']) ? $GLOBALS['test_options'][$key] : $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['test_options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['test_options'][$key]); return true; }
function sanitize_key($key) { return strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $key)); }
function wp_generate_uuid4() { return '11111111-2222-4333-8444-555555555555'; }
function get_user_by($field, $value) { return (object) array('ID' => (int) $value); }
function wp_salt($scheme = 'auth') { return str_repeat('salt', 16); }

class OAI_Quota {
    public static $terms = null;
    public static function server_terms() { return self::$terms; }
}

function check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

$GLOBALS['test_options']['oai_license'] = array('mode' => 'subscription-ready', 'active' => true, 'plan' => 'local-owner');
$GLOBALS['test_options']['oai_site_id'] = 'site-uuid';

$local = OAI_License::user_status();
check($local['active'] === true && $local['plan'] === 'free', 'an unpaired placeholder still reports the normalized local plan');
check(!isset($local['source']) && !isset($local['limit']), 'no server terms means no server plan is fabricated');

OAI_Quota::$terms = array(
    'plan' => 'businesspro',
    'plan_label' => 'PRO++',
    'limit' => 10000,
    'used' => 62,
    'reserved' => 0,
    'remaining' => 9938,
    'period_key' => '2026-11-30',
    'period_end_utc' => '2026-12-01T00:00:00Z',
    'quota_status' => 'approved',
);

$server = OAI_License::user_status();
check($server['active'] === true, 'the local licence remains active');
check($server['plan'] === 'businesspro' && $server['plan_label'] === 'PRO++', 'the MCP licence surface reports the signed Cloud plan');
check($server['limit'] === 10000 && $server['remaining'] === 9938, 'the MCP licence surface reports the server limit and balance');
check($server['used'] === 62 && $server['reserved'] === 0, 'the MCP licence surface reports the server usage counters');
check($server['period_key'] === '2026-11-30' && $server['reset_at'] === '2026-12-01T00:00:00Z', 'the MCP licence surface reports the server period');
check($server['quota_status'] === 'approved' && $server['source'] === 'cloud_gateway', 'the MCP licence surface marks Cloud Gateway authority');

OAI_Quota::$terms = null;
$fallback = OAI_License::user_status();
check($fallback['plan'] === 'free' && !isset($fallback['limit']), 'losing the projection restores the guarded local plan');

echo "All licence plan authority tests passed.\n";
