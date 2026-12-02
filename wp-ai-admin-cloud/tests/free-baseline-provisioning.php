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
    $check(\\WPAICloudGateway\\Settings::eligible('42'), 'An active server-issued Free baseline must grant ordinary registered users access');

    $wpdb->row = ['plan'=>'daily','status'=>'active','starts_at'=>$now-60,'expires_at'=>null];
    $check(\\WPAICloudGateway\\Settings::eligible('42'), 'An active paid entitlement must remain eligible');

    $wpdb->row = ['plan'=>'businesspro','status'=>'active','starts_at'=>$now-60,'expires_at'=>null];
    $check(\\WPAICloudGateway\\Settings::eligible('42'), 'An active PRO++ entitlement must remain eligible');

    $wpdb->row = ['plan'=>'free','status'=>'expired','starts_at'=>$now-600,'expires_at'=>null];
    $check(!\\WPAICloudGateway\\Settings::eligible('42'), 'Expired entitlements must be rejected');

    $wpdb->row = ['plan'=>'free','status'=>'active','starts_at'=>$now+600,'expires_at'=>null];
    $check(!\\WPAICloudGateway\\Settings::eligible('42'), 'Future entitlements must be rejected');

    $wpdb->row = null;
    $check(!\\WPAICloudGateway\\Settings::eligible('42'), 'Missing server-side entitlement must fail closed');
    $canManageOptions = true;
    $check(!\\WPAICloudGateway\\Settings::eligible('42'), 'Administrator role alone must not grant an unlicensed paid or Free entitlement');

    $surface = file_get_contents(__DIR__ . '/../src/Surface.php');
    if (!is_string($surface)) throw new \\RuntimeException('Cloud Surface source unavailable');
    $account = strpos($surface, 'Settings::account($owner);');
    $core = strpos($surface, '$core=WordPress::operatorCore();', $account === false ? 0 : $account);
    $ensure = strpos($surface, '$core->ensureAccount($owner);', $core === false ? 0 : $core);
    $eligible = strpos($surface, 'Settings::eligible($owner)', $ensure === false ? 0 : $ensure);
    $check($account !== false && $core > $account && $ensure > $core && $eligible > $ensure,
        'OAuth/connection surface must provision Free before checking eligibility');

    $core = file_get_contents(__DIR__ . '/../src/Core.php');
    if (!is_string($core)) throw new \\RuntimeException('Cloud Core source unavailable');
    $ensureAccount = strpos($core, 'public function ensureAccount(string $owner): void');
    $freeProvision = strpos($core, "Licenses::ensureBound($this->store,$this->policy,$owner,'free',$scheme,$now)", $ensureAccount === false ? 0 : $ensureAccount);
    $activeLicenseRecovery = strpos($core, 'SELECT id,plan,quota_scheme FROM '.$this->store->table', $ensureAccount === false ? 0 : $ensureAccount);
    $check($ensureAccount !== false && $freeProvision !== false, 'An account without a valid server licence must receive the Free baseline');
    $check(strpos($core, "['free',$scheme,$owner]", $ensureAccount) !== false, 'A stale local paid plan must not be used to mint a paid entitlement');

    $wordpress = file_get_contents(__DIR__ . '/../src/WordPress.php');
    if (!is_string($wordpress)) throw new \\RuntimeException('Cloud WordPress source unavailable');
    $check(strpos($wordpress, "add_action('user_register',[self::class,'provisionRegisteredUser']") !== false,
        'New WordPress registrations must trigger server-side Free provisioning');
    $permission = strpos($wordpress, 'public static function provisioningPermission():');
    $provision = strpos($wordpress, 'self::core()->ensureAccount($owner);', $permission === false ? 0 : $permission);
    $eligible = strpos($wordpress, 'Settings::eligible($owner)', $permission === false ? 0 : $permission);
    $check($permission !== false && $provision > $permission && $eligible > $provision,
        'Authenticated API access must provision Free before entitlement validation');

    $licenses = file_get_contents(__DIR__ . '/../src/Licenses.php');
    if (!is_string($licenses)) throw new \\RuntimeException('Licenses source unavailable');
    $check(strpos($licenses, "'activation_limit'") !== false && strpos($licenses, "'duration_days'") !== false
        && strpos($licenses, "'source'=>self::SOURCE_MANUAL") !== false,
        'Manual key issuance must retain the existing plan, duration and activation-limit controls');

    echo 'PASS ' . $checks . ' server Free entitlement assertions' . PHP_EOL;
}
