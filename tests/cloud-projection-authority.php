<?php
declare(strict_types=1);
/**
 * #263 Plan authority: only a verified, signed Cloud projection that belongs
 * to this site may supply the account plan and balance. The accessor is
 * read-only, refuses foreign sites and malformed caches, prefers the newest
 * verified snapshot and never needs an authenticated user or network call.
 *
 * Run: php tests/cloud-projection-authority.php
 */
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/class-oai-cloud-usage.php';

$GLOBALS['test_options'] = array();

function get_option($key, $default = false) { return array_key_exists($key, $GLOBALS['test_options']) ? $GLOBALS['test_options'][$key] : $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['test_options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['test_options'][$key]); return true; }
function untrailingslashit($value) { return rtrim((string) $value, '/\\'); }
function home_url($path = '') { return 'https://okean.market'; }

class TestWpdb {
    public $options = 'wp_options';
    public function esc_like($value) { return addcslashes((string) $value, '_%\\'); }
    public function prepare($sql, ...$args) { return $sql; }
    public function get_col($sql) {
        $names = array();
        foreach (array_keys($GLOBALS['test_options']) as $name) {
            if (str_starts_with((string) $name, 'oai_cloud_usage_')) $names[] = $name;
        }
        return $names;
    }
}
$GLOBALS['wpdb'] = new TestWpdb();

function check($condition, $message) {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    echo "PASS: {$message}\n";
}

function projectionFixture(array $overrides = array()) {
    return array_merge(array(
        'plan' => 'businesspro',
        'plan_label' => 'PRO++',
        'limit' => 10000,
        'used' => 62,
        'reserved' => 0,
        'remaining' => 9938,
        'period' => '2026-11-30',
        'period_kind' => 'calendar_day_utc',
        'quota_status' => 'approved',
        'quota_scheme' => 'tariffs_v3',
        'period_start_utc' => '2026-11-30T00:00:00Z',
        'period_end_utc' => '2026-12-01T00:00:00Z',
        'policy_version' => 'tariffs-v3-test',
        'site_url' => 'https://okean.market',
    ), $overrides);
}

function seedCache($hash, $site, $verifiedAt, array $projection, $valid = true) {
    update_option('oai_cloud_usage_' . $hash, array(
        'fetched_at' => $verifiedAt,
        'verified_at' => $verifiedAt,
        'valid' => $valid,
        'reason' => $valid ? '' : 'signature',
        'projection' => $projection,
        'site_url' => $site,
        'site_id' => 'reg_test',
        'account_id' => '1',
        'retry_at' => 0,
    ));
}

$now = time();
$hash = static function ($char) { return str_repeat($char, 32); };

check(OAI_Cloud_Usage::projection() === null, 'no cached projection yields no authority');

seedCache($hash('a'), 'https://other.example', $now, projectionFixture());
check(OAI_Cloud_Usage::projection() === null, 'a projection cached for another site is ignored');

seedCache($hash('b'), 'https://okean.market', $now, projectionFixture(), false);
check(OAI_Cloud_Usage::projection() === null, 'an unverified cache is ignored even on this site');

seedCache($hash('c'), 'https://okean.market', $now, array('plan' => 'businesspro', 'period' => '2026-11-30'));
check(OAI_Cloud_Usage::projection() === null, 'a structurally incomplete projection is ignored');

delete_option('oai_cloud_usage_' . $hash('a'));
delete_option('oai_cloud_usage_' . $hash('b'));
delete_option('oai_cloud_usage_' . $hash('c'));

seedCache($hash('d'), 'https://okean.market', $now, projectionFixture());
$selected = OAI_Cloud_Usage::projection();
check(is_array($selected) && $selected['projection']['plan'] === 'businesspro', 'a signed projection for this site is published');
check($selected['projection']['limit'] === 10000 && $selected['projection']['remaining'] === 9938, 'the server balance is returned unchanged');
check($selected['state'] === 'verified' && $selected['hash'] === $hash('d'), 'the newest verified cache is identified');

seedCache($hash('e'), 'https://okean.market', $now - 3600, projectionFixture(array('plan' => 'free', 'limit' => 50, 'used' => 3, 'remaining' => 47)));
$selected = OAI_Cloud_Usage::projection();
check($selected['projection']['plan'] === 'businesspro', 'the newest verified projection wins over an older snapshot');

delete_option('oai_cloud_usage_' . $hash('d'));
$selected = OAI_Cloud_Usage::projection();
check($selected['projection']['plan'] === 'free' && $selected['state'] === 'stale', 'a stale signed snapshot is still server authority');

check(OAI_Cloud_Usage::projection(300) === null, 'max_age rejects a projection older than the requested window');

seedCache($hash('f'), 'https://okean.market', $now - 30, projectionFixture());
check(OAI_Cloud_Usage::projection(300) !== null, 'max_age accepts a fresh projection');
delete_option('oai_cloud_usage_' . $hash('f'));

update_option('oai_cloud_usage_not-a-hash', array('valid' => true, 'verified_at' => $now, 'projection' => projectionFixture(), 'site_url' => 'https://okean.market'));
check(OAI_Cloud_Usage::projection()['projection']['plan'] === 'free', 'an option that is not a projection cache is ignored');

echo "All Cloud projection authority tests passed.\n";
