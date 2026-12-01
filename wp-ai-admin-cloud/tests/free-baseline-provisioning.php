<?php
declare(strict_types=1);

namespace WPAICloudGateway {
    final class Licenses { public const ACTIVE = 'active'; }
}

namespace {
    define('ARRAY_A', 'ARRAY_A');
    function get_user_by($field, $id) { return (int)$id > 0 ? (object)['ID' => (int)$id] : false; }
    $canManageOptions = false;
    function user_can($user, $capability) { global $canManageOptions; return $capability === 'read' || ($capability === 'manage_options' && $canManageOptions); }
    function get_option($name, $default = false) { return $default; }

    final class FreeBaselineWpdb {
        public string $prefix = 'wpai_';
        public ?array $row = null;
        public function prepare($sql, $owner) { return $sql; }
        public function get_row($sql, $format) { return $this->row; }
    }
    global $wpdb;
    $wpdb = new FreeBaselineWpdb();

    require_once __DIR__ . '/../src/Settings.php';

    $checks = 0;
    $check = static function(bool $ok, string $message) use (&$checks): void {
        ++$checks;
        if (!$ok) throw new RuntimeException($message);
    };
    $now = time();

    $wpdb->row = ['plan'=>'free','status'=>'active','starts_at'=>$now-60,'expires_at'=>null];
    $check(\\WPAICloudGateway\\Settings::eligible('42'), 'An active server-issued Free baseline must make a new authenticated account eligible');

    $wpdb->row = ['plan'=>'businesspro','status'=>'active','starts_at'=>$now-60,'expires_at'=>null];
    $check(\WPAICloudGateway\Settings::eligible('42'), 'An active paid account must remain eligible');

    $wpdb->row = ['plan'=>'free','status'=>'expired','starts_at'=>$now-600,'expires_at'=>null];
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'An expired entitlement must be rejected');

    $wpdb->row = ['plan'=>'free','status'=>'active','starts_at'=>$now+600,'expires_at'=>null];
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'A future entitlement must be rejected');

    $wpdb->row = null;
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'An account without a server entitlement must not pass the post-provisioning check');

    $surface = file_get_contents(__DIR__ . '/../src/Surface.php');
    if (!is_string($surface)) throw new \RuntimeException('Cloud Surface source unavailable');
    $account = strpos($surface, 'Settings::account($owner);');
    $core = strpos($surface, '$core=WordPress::operatorCore();', $account === false ? 0 : $account);
    $ensure = strpos($surface, '$core->ensureAccount($owner);', $core === false ? 0 : $core);
    $eligible = strpos($surface, 'Settings::eligible($owner)', $ensure === false ? 0 : $ensure);
    $check($account !== false && $core > $account && $ensure > $core && $eligible > $ensure,
        'Cloud portal must provision the server Free entitlement before checking eligibility');

    echo 'PASS ' . $checks . ' Free baseline provisioning assertions' . PHP_EOL;
}
