<?php
declare(strict_types=1);

namespace WPAICloudGateway {
    final class WordPress {
        public static bool $serverEligible = true;
        public static function serverAccountEligible(string $owner): bool {
            return self::$serverEligible && $owner === '42';
        }
    }
}

namespace {
    function get_user_by($field,$id) { return (int)$id>0 ? (object)['ID'=>(int)$id] : false; }
    function user_can($user,$capability) { return $capability==='read'; }
    $gatewayAccess=null;
    $gatewayAccessRevoked=null;
    function get_user_meta($id,$key,$single=false) {
        global $gatewayAccess,$gatewayAccessRevoked;
        return $key==='wpai_gateway_access'?$gatewayAccess:($key==='wpai_gateway_access_revoked'?$gatewayAccessRevoked:'');
    }
    function update_user_meta($id,$key,$value) {
        global $gatewayAccess,$gatewayAccessRevoked;
        if($key==='wpai_gateway_access')$gatewayAccess=(string)$value;
        if($key==='wpai_gateway_access_revoked')$gatewayAccessRevoked=(string)$value;
        return true;
    }

    require_once __DIR__.'/../src/Settings.php';
    $checks=0;
    $check=static function(bool $ok,string $message)use(&$checks):void {
        ++$checks;
        if(!$ok)throw new RuntimeException($message);
    };

    \\WPAICloudGateway\\Settings::grantGatewayAccess('42');
    $check(\\WPAICloudGateway\\Settings::eligible('42'),'A newly registered user with a server-provisioned FREE entitlement must be eligible');
    $check($gatewayAccess==='1','Eligible account must retain its server access marker');

    \\WPAICloudGateway\\WordPress::$serverEligible=false;
    $check(!\\WPAICloudGateway\\Settings::eligible('42'),'A missing, expired or revoked server entitlement must fail closed');
    \\WPAICloudGateway\\WordPress::$serverEligible=true;

    $gatewayAccessRevoked='1';
    $check(!\\WPAICloudGateway\\Settings::eligible('42'),'Explicit server access revocation must override an active entitlement');
    \\WPAICloudGateway\\Settings::grantGatewayAccess('42');
    $check($gatewayAccess==='1'&&$gatewayAccessRevoked==='1','Grant helper must never clear an explicit revocation');
    $gatewayAccessRevoked=null;
    $check(\\WPAICloudGateway\\Settings::eligible('42'),'Removing explicit revocation restores eligibility from Cloud Core');

    $settings=file_get_contents(__DIR__.'/../src/Settings.php');
    $core=file_get_contents(__DIR__.'/../src/Core.php');
    $wordpress=file_get_contents(__DIR__.'/../src/WordPress.php');
    foreach(['Settings'=>$settings,'Core'=>$core,'WordPress'=>$wordpress] as $name=>$source)if(!is_string($source))throw new RuntimeException($name.' source unavailable');
    $check(strpos($settings,'WordPress::serverAccountEligible($owner)')!==false,'Settings must delegate entitlement decisions to Cloud Core');
    $check(strpos($core,'Licenses::ensureBound(')!==false,'New accounts must receive a server-bound FREE licence');
    $check(strpos($core,"'license_required',403")!==false,'Paid-looking account rows without a licence or migration receipt must fail closed');
    $check(strpos($core,"'quota_scheme_retired',$receipt")!==false,'Only exact owner+scheme+plan migration receipts may preserve legacy paid access');
    $check(strpos($wordpress,"add_action('user_register',[self::class,'provisionRegisteredUser']")!==false,'New WordPress registrations must provision FREE server-side');
    $check(strpos($wordpress,'public static function serverAccountEligible(string $owner): bool')!==false,'All server authorization surfaces must share the same Core eligibility check');
    $check(strpos($wordpress,'public static function siteActivateLicense')!==false||strpos($wordpress,'siteActivateLicense(')!==false,'Paid activation must remain a Cloud Core operation');
    echo 'PASS '.$checks.' Cloud Core entitlement and FREE provisioning assertions'.PHP_EOL;
}
