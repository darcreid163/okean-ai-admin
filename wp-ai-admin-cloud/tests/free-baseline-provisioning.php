<?php
declare(strict_types=1);

namespace WPAICloudGateway {
    final class Licenses { public const ACTIVE = 'active'; }
}

namespace {
    define('ARRAY_A', 'ARRAY_A');
    function get_user_by($field, $id) { return (int)$id > 0 ? (object)['ID' => (int)$id] : false; }
    $gatewayAccess = null;
    $gatewayAccessRevoked = null;
    function get_user_meta($id, $key, $single = false) { global $gatewayAccess, $gatewayAccessRevoked; return $key === 'wpai_gateway_access' ? $gatewayAccess : ($key === 'wpai_gateway_access_revoked' ? $gatewayAccessRevoked : ''); }
    function update_user_meta($id, $key, $value) { global $gatewayAccess, $gatewayAccessRevoked; if ($key === 'wpai_gateway_access') $gatewayAccess = (string)$value; if ($key === 'wpai_gateway_access_revoked') $gatewayAccessRevoked = (string)$value; return true; }
    function delete_user_meta($id, $key) { global $gatewayAccess, $gatewayAccessRevoked; if ($key === 'wpai_gateway_access') $gatewayAccess = null; if ($key === 'wpai_gateway_access_revoked') $gatewayAccessRevoked = null; return true; }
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
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'A subscriber without a provisioned gateway marker must remain blocked');
    \WPAICloudGateway\Settings::grantGatewayAccess('42');
    $check(\WPAICloudGateway\Settings::eligible('42'), 'A newly provisioned Free account receives least-privilege gateway access');
    \WPAICloudGateway\Settings::roleChanged(42, 'subscriber', ['administrator']);
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'Demoting an administrator revokes the gateway marker');
    \WPAICloudGateway\Settings::grantGatewayAccess('42');
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'A revoked gateway marker is not automatically re-granted');
    $gatewayAccessRevoked = null; $gatewayAccess = null;
    \WPAICloudGateway\Settings::grantGatewayAccess('42');
    \WPAICloudGateway\Settings::roleRemoved(42, 'administrator');
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'Removing the administrator role revokes the gateway marker');
    $gatewayAccess = '1'; $gatewayAccessRevoked = null;
    $check(\WPAICloudGateway\Settings::eligible('42'), 'An active server-issued Free baseline must make a new authenticated account eligible');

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

    $wordpress = file_get_contents(__DIR__ . '/../src/WordPress.php');
    if (!is_string($wordpress)) throw new \RuntimeException('Cloud WordPress source unavailable');
    $provision = strpos($wordpress, 'Settings::account($owner); self::core()->ensureAccount($owner);');
    $permission = strpos($wordpress, 'if (!Settings::eligible($owner))', $provision === false ? 0 : $provision);
    $check($provision !== false && $permission > $provision,
        'Provisioning permission must create the Free entitlement before evaluating eligibility');
    $permissionStart = strpos($wordpress, 'public static function provisioningPermission():');
    $https = strpos($wordpress, 'if (!is_ssl())', $permissionStart === false ? 0 : $permissionStart);
    $permissionAccount = strpos($wordpress, 'Settings::account($owner);', $permissionStart === false ? 0 : $permissionStart);
    $check($permissionStart !== false && $https > $permissionStart && $permissionAccount > $https,
        'Provisioning must reject HTTP before creating an account or issuing Gateway access');
    $oauth = strpos($wordpress, '$eligible=function(string $id): bool { try { Settings::account($id);self::core()->ensureAccount($id);return Settings::eligible($id);');
    $check($oauth !== false, 'OAuth exchange must provision the Free account before eligibility validation');

    echo 'PASS ' . $checks . ' Free baseline provisioning assertions' . PHP_EOL;
}
