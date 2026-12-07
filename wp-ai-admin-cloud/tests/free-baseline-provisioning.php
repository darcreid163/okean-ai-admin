<?php
declare(strict_types=1);

namespace WPAICloudGateway {
    final class Licenses { public const ACTIVE = 'active'; }
}

namespace {
    define('ARRAY_A', 'ARRAY_A');
    function get_user_by($field, $id) { return (int)$id > 0 ? (object)['ID' => (int)$id] : false; }
    $canManageOptions = false;
    $gatewayAccess = null;
    $gatewayAccessRevoked = null;
    $auditEvidence = null;
    $hasLicenseLinkColumn = true;
    function user_can($user, $capability) { global $canManageOptions; return $capability === 'read' || ($capability === 'manage_options' && $canManageOptions); }
    function get_user_meta($id,$key,$single=false) { global $gatewayAccess,$gatewayAccessRevoked; return $key==='wpai_gateway_access'?$gatewayAccess:($key==='wpai_gateway_access_revoked'?$gatewayAccessRevoked:''); }
    function update_user_meta($id,$key,$value) { global $gatewayAccess,$gatewayAccessRevoked; if($key==='wpai_gateway_access')$gatewayAccess=(string)$value; if($key==='wpai_gateway_access_revoked')$gatewayAccessRevoked=(string)$value; return true; }
    function delete_user_meta($id,$key) { global $gatewayAccess,$gatewayAccessRevoked; if($key==='wpai_gateway_access')$gatewayAccess=null; if($key==='wpai_gateway_access_revoked')$gatewayAccessRevoked=null; return true; }

    final class FreeBaselineWpdb {
        public string $prefix = 'wpai_';
        public ?array $row = null;
        public function prepare($sql, $owner) { return $sql; }
        public function get_row($sql, $format) { return $this->row; }
        public function get_var($sql) { global $auditEvidence,$hasLicenseLinkColumn; return str_contains($sql,'SHOW COLUMNS')?($hasLicenseLinkColumn?'license_id':null):$auditEvidence; }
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
    \WPAICloudGateway\Settings::grantGatewayAccess('42');
    $check(\WPAICloudGateway\Settings::eligible('42'), 'A newly registered ordinary user must receive an active Free entitlement');

    $wpdb->row = ['plan'=>'daily','status'=>'active','starts_at'=>$now-60,'expires_at'=>null];
    $check(\WPAICloudGateway\Settings::eligible('42'), 'An active paid entitlement must remain eligible');

    $wpdb->row = ['plan'=>'businesspro','status'=>'active','starts_at'=>$now-60,'expires_at'=>null];
    $check(\WPAICloudGateway\Settings::eligible('42'), 'An active PRO++ entitlement must remain eligible');

    $wpdb->row = ['plan'=>'free','status'=>'expired','starts_at'=>$now-600,'expires_at'=>null];
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'Expired entitlements must be rejected');

    $wpdb->row = ['plan'=>'free','status'=>'active','starts_at'=>$now+600,'expires_at'=>null];
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'Future entitlements must be rejected');

    $wpdb->row = null;
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'Missing server-side entitlement must fail closed');

    $wpdb->row = ['account_plan'=>'pro','account_scheme'=>'tariffs_v3'];
    $auditEvidence = hash('sha256','42|tariffs_v3|pro');
    $hasLicenseLinkColumn = false;
    $check(\WPAICloudGateway\Settings::eligible('42'), 'A pre-registry account without license_id must retain exact approved migration fallback');
    $hasLicenseLinkColumn = true;
    $check(\WPAICloudGateway\Settings::eligible('42'), 'Owner-approved migration evidence bound to the exact plan must preserve a legacy entitlement');
    // Migration evidence is a fallback only for accounts with no linked licence.
    // It must never bypass the authoritative status/expiry check of a linked key.
    $auditEvidence = hash('sha256','42|tariffs_v3|pro');
    $wpdb->row = ['account_plan'=>'pro','account_scheme'=>'tariffs_v3','account_license_id'=>'lic_linked','plan'=>'pro','status'=>'revoked','starts_at'=>$now-60,'expires_at'=>null];
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'Migration evidence must not bypass a linked revoked licence');
    $wpdb->row = ['account_plan'=>'pro','account_scheme'=>'tariffs_v3'];
    $auditEvidence = hash('sha256','42|legacy_monthly_v1|tariffs_v3');
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'A generic old quota-cutover receipt must not grant an unbound paid plan');
    $auditEvidence = hash('sha256','42|tariffs_v3|pro');
    $wpdb->row = ['account_plan'=>'businesspro','account_scheme'=>'tariffs_v3'];
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'Changing account.plan after migration must invalidate the plan-bound receipt');
    $auditEvidence = null;
    $wpdb->row = ['account_plan'=>'pro','account_scheme'=>'tariffs_v3'];
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'A paid-looking account row without a matching migration receipt must fail closed');
    $wpdb->row = null;
    $canManageOptions = true;
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'Administrator role alone must not grant an unlicensed paid or Free entitlement');
    // WordPress role changes are not service revocations: registered subscribers
    // retain access while their server-issued FREE licence remains active.
    $wpdb->row = ['plan'=>'free','status'=>'active','starts_at'=>$now-60,'expires_at'=>null];
    \WPAICloudGateway\Settings::grantGatewayAccess('42');
    $check(\WPAICloudGateway\Settings::eligible('42'), 'A registered subscriber must retain FREE access regardless of WordPress role');
    // Explicit service-access revocation must not be undone by eligibility
    // checks or by the idempotent registration marker helper.
    $gatewayAccess='1';
    $gatewayAccessRevoked='1';
    $wpdb->row = ['plan'=>'free','status'=>'active','starts_at'=>$now-60,'expires_at'=>null];
    $check(!\WPAICloudGateway\Settings::eligible('42'), 'Explicit service-access revocation must override an active FREE licence');
    \WPAICloudGateway\Settings::grantGatewayAccess('42');
    $check($gatewayAccess==='1' && $gatewayAccessRevoked==='1', 'Grant helper must not clear an explicit service-access revocation');
    $gatewayAccessRevoked=null;
    $check(\WPAICloudGateway\Settings::eligible('42'), 'Removing the explicit revocation marker must restore eligibility with the existing FREE licence');


    $surface = file_get_contents(__DIR__ . '/../src/Surface.php');
    if (!is_string($surface)) throw new \RuntimeException('Cloud Surface source unavailable');
    $account = strpos($surface, 'Settings::account($owner);');
    $core = strpos($surface, '$core=WordPress::operatorCore();', $account === false ? 0 : $account);
    $ensure = strpos($surface, '$core->ensureAccount($owner);', $core === false ? 0 : $core);
    $eligible = strpos($surface, 'Settings::eligible($owner)', $ensure === false ? 0 : $ensure);
    $check($account !== false && $core > $account && $ensure > $core && $eligible > $ensure,
        'OAuth/connection surface must provision Free before checking eligibility');

    $core = file_get_contents(__DIR__ . '/../src/Core.php');
    if (!is_string($core)) throw new \RuntimeException('Cloud Core source unavailable');
    $ensureAccount = strpos($core, 'public function ensureAccount(string $owner): void');
    $freeProvision = strpos($core, 'Licenses::ensureBound(', $ensureAccount === false ? 0 : $ensureAccount);
    $check($ensureAccount !== false && $freeProvision !== false, 'An account without a valid server licence must receive the Free baseline');
    $check(strpos($core, "['free',\$scheme,\$owner]", $ensureAccount) !== false, 'A stale local paid plan must not be used to mint a paid entitlement');
    $expectedMigrationHash = <<<'CODE'
hash('sha256',$row['owner'].'|'.$active.'|'.$target)
CODE;
    $check(strpos($core, $expectedMigrationHash) !== false,
        'Quota migration evidence must bind owner, final scheme and exact target plan');

    $wordpress = file_get_contents(__DIR__ . '/../src/WordPress.php');
    if (!is_string($wordpress)) throw new \RuntimeException('Cloud WordPress source unavailable');
    $check(strpos($wordpress, "add_action('user_register',[self::class,'provisionRegisteredUser']") !== false,
        'New WordPress registrations must trigger server-side Free provisioning');
    $registrationMethod = strpos($wordpress, 'public static function provisionRegisteredUser(int $userId)');
    $registrationEnsure = strpos($wordpress, 'self::core()->ensureAccount($owner);', $registrationMethod === false ? 0 : $registrationMethod);
    $registrationGrant = strpos($wordpress, 'Settings::grantGatewayAccess($owner);', $registrationEnsure === false ? 0 : $registrationEnsure);
    $check($registrationMethod !== false && $registrationEnsure > $registrationMethod && $registrationGrant > $registrationEnsure,
        'Registration must create the Free licence and grant access immediately, respecting explicit revocation');
    $check(strpos($wordpress, "add_action('set_user_role',[Settings::class,'roleChanged']") === false
        && strpos($wordpress, "add_action('remove_user_role',[Settings::class,'roleRemoved']") === false,
        'WordPress role changes must not revoke registered-user Gateway entitlement');
    $permission = strpos($wordpress, 'public static function provisioningPermission():');
    $provision = strpos($wordpress, 'self::core()->ensureAccount($owner);', $permission === false ? 0 : $permission);
    $eligible = strpos($wordpress, 'Settings::eligible($owner)', $permission === false ? 0 : $permission);
    $check($permission !== false && $provision > $permission && $eligible > $provision,
        'Authenticated API access must provision Free before entitlement validation');
    $check(strpos($wordpress, 'paid_plan_requires_license_issue') !== false,
        'Direct account plan endpoint must reject paid plans outside licence issuance');
    $check(strpos($wordpress, 'Settings::account($id);self::core()->ensureAccount($id);return Settings::eligible($id);') !== false,
        'OAuth token exchange must provision the server entitlement before the access check');
    $authHeader = strpos($wordpress, 'public static function authenticateHeader(string $auth)');
    $authEnsure = strpos($wordpress, 'self::core()->ensureAccount($actor[\'owner\']);', $authHeader === false ? 0 : $authHeader);
    $authEligible = strpos($wordpress, 'Settings::eligible($actor[\'owner\'])', $authEnsure === false ? 0 : $authEnsure);
    $check($authHeader !== false && $authEnsure > $authHeader && $authEligible > $authEnsure,
        'MCP bearer authorization must synchronize Free fallback before checking entitlement');

    $licenses = file_get_contents(__DIR__ . '/../src/Licenses.php');
    if (!is_string($licenses)) throw new \RuntimeException('Licenses source unavailable');
    $check(strpos($licenses, "'activation_limit'") !== false && strpos($licenses, "'duration_days'") !== false
        && strpos($licenses, "self::SOURCE_MANUAL") !== false,
        'Manual key issuance must retain the existing plan, duration and activation-limit controls');

    echo 'PASS ' . $checks . ' server Free entitlement assertions' . PHP_EOL;
}
