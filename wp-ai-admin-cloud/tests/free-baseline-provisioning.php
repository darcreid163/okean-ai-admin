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
    // A legacy beta allowlist entry must never override the server licence registry.
    function get_option($name, $default = false) { return $name === 'wpai_gateway_beta_users' ? [42] : $default; }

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
    $check(\WPAICloudGateway\Settings::eligible('42'), 'An active server-issued Free licence must grant ordinary users full service access');

    $wpdb->row = ['plan'=>'businesspro','status'=>'active','starts_at'=>$now-60,'expires_at'=>null];
    $check(\WPAICloudGateway\Settings::eligible('42'), 'An active paid account must remain eligible');

    $wpdb->row = ['plan'=>'free','status'=>'revoked','starts_at'=>$now-600,'expires_at'=>null];
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'A legacy beta allowlist entry must not bypass a revoked licence');

    $canManageOptions = true;
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'Administrator role must not bypass a revoked server licence');
    $canManageOptions = false;

    $wpdb->row = ['plan'=>'free','status'=>'expired','starts_at'=>$now-600,'expires_at'=>null];
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'An expired entitlement must be rejected');

    $wpdb->row = ['plan'=>'free','status'=>'active','starts_at'=>$now+600,'expires_at'=>null];
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'A future entitlement must be rejected');

    $wpdb->row = null;
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'An account without a server entitlement must not pass even if legacy beta metadata exists');
    $check(!\WPAICloudGateway\Settings::eligible('0'), 'A missing WordPress user must be rejected');

    $surface = file_get_contents(__DIR__ . '/../src/Surface.php');
    if (!is_string($surface)) throw new \RuntimeException('Cloud Surface source unavailable');
    $provision = strpos($surface, 'WordPress::provisionUser((int)$owner);');
    $eligible = strpos($surface, 'Settings::eligible($owner)', $provision === false ? 0 : $provision);
    $check($provision !== false && $eligible > $provision,
        'Cloud portal must provision the server Free entitlement before checking eligibility');

    $wordpress = file_get_contents(__DIR__ . '/../src/WordPress.php');
    if (!is_string($wordpress)) throw new \RuntimeException('Cloud WordPress source unavailable');
    $check(str_contains($wordpress, "add_action('user_register',[self::class,'provisionRegisteredUser'],10,1);"),
        'New WordPress registrations must trigger immediate server Free provisioning');
    $permission = strpos($wordpress, 'public static function provisioningPermission()');
    $permissionProvision = strpos($wordpress, 'self::provisionUser((int)get_current_user_id());', $permission === false ? 0 : $permission);
    $permissionCheck = strpos($wordpress, 'Settings::eligible((string)get_current_user_id())', $permissionProvision === false ? 0 : $permissionProvision);
    $check($permission !== false && $permissionProvision > $permission && $permissionCheck > $permissionProvision,
        'First authenticated REST access must provision Free before the entitlement check');
    $check(str_contains($wordpress, 'self::provisionUser((int)$id); return Settings::eligible($id);'),
        'OAuth token exchange must provision Free before evaluating account access');
    $check(str_contains($wordpress, '$core->assertActiveAccount($owner,false,time());') && str_contains($wordpress, '$core->ensureAccount($owner);'),
        'Expired paid licences must be synchronized to the FREE fallback and reprovisioned before access checks');
    $check(str_contains($wordpress, '$core->ensureAccount($owner);') && str_contains($wordpress, '$core->assertActiveAccount($owner,false,time());'),
        'Provisioning must preserve server-owned licence state while repairing expiry transitions');

    echo 'PASS ' . $checks . ' Free baseline provisioning assertions' . PHP_EOL;
}
