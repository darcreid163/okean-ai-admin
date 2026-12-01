<?php
/**
 * Native entitlement and quota must be server-authoritative.
 * Run from repository root: php tests/quota-authority.php
 */
define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');

function get_option($key, $default = false) { return $GLOBALS['test_options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['test_options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['test_options'][$key]); return true; }
function sanitize_key($key) { return strtolower(preg_replace('/[^a-z0-9_\\-]/', '', (string) $key)); }
function get_user_by($field, $id) { return (object) array('ID'=>(int)$id); }
function absint($value) { return abs((int)$value); }
function wp_generate_uuid4() { return 'quota-test-site'; }
function is_wp_error($value) { return $value instanceof WP_Error; }
class WP_Error {
 public $code; public $message; public $data;
 public function __construct($code,$message='',$data=array()){ $this->code=$code;$this->message=$message;$this->data=$data; }
 public function get_error_code(){return $this->code;}
}

class TestWpdb {
 public $options='wp_options';
 public function esc_like($value){return addcslashes((string)$value,'_%\\\\');}
 public function prepare($sql,...$args){return $sql;}
 public function get_var($sql){
  foreach(array_keys($GLOBALS['test_options']) as $name)if(str_starts_with($name,'oai_pair_credential_'))return $name;
  return null;
 }
 public function get_col($sql){
  return array_values(array_filter(array_keys($GLOBALS['test_options']),static fn($name)=>str_starts_with($name,'oai_pair_credential_')));
 }
 public function get_row($sql,$output=ARRAY_A){return null;}
}
$GLOBALS['wpdb']=new TestWpdb();
$GLOBALS['test_options']=array(
 'oai_site_id'=>'quota-test-site',
 // Legacy local values are deliberately present to prove they are ignored.
 'oai_license'=>array('mode'=>'local-owner','active'=>true,'plan'=>'businesspro','owner_user_id'=>7,'site_id'=>'quota-test-site','signature'=>'forged-local-signature'),
 'oai_plan'=>'businesspro'
);

class OAI_DB { public static function quota_table(){return 'wp_oai_quota';} }
class OAI_Cloud_Usage {
 public static $state='verified';
 public static $projection=array('plan'=>'businesspro','plan_label'=>'PRO++','limit'=>10000,'used'=>125,'reserved'=>5,'remaining'=>9870,'period'=>'2026-12-01','period_kind'=>'calendar_day_utc','period_end_utc'=>'2026-12-02T00:00:00Z','quota_status'=>'approved','expires_at'=>2000000000,'license_status'=>'active');
 public static function status($refresh=false,$include_local=true){
  $known=in_array(self::$state,array('verified','stale'),true);
  return array('state'=>self::$state,'available'=>$known,'reason'=>$known?'':'unavailable','projection'=>$known?self::$projection:null,'checked_at'=>time());
 }
}

class OAI_MCP {
 public static $centralAuthorized=false;
 public static function central_gateway_dispatch_authorized(){return self::$centralAuthorized;}
}

require dirname(__DIR__).'/includes/class-oai-license.php';
require dirname(__DIR__).'/includes/class-oai-gateway-pairing.php';
require dirname(__DIR__).'/includes/class-oai-quota.php';
require dirname(__DIR__).'/includes/class-oai-entitlements.php';

function check($condition,$message){
 if(!$condition){fwrite(STDERR,"FAIL: {$message}\\n");exit(1);}
 echo "PASS: {$message}\\n";
}
$reset=static function(){
 $reflection=new ReflectionClass('OAI_Gateway_Pairing');
 $reflection->setStaticPropertyValue('connected',null);
};

$reset();
check(!OAI_Gateway_Pairing::is_connected(),'site begins unpaired');
check(OAI_Quota::plans()===array(),'Native exposes no local tariff catalogue');
check(OAI_Quota::current_plan()==='unknown','unpaired Native does not infer a local Free or paid plan');
$unpaired=OAI_Quota::status();
check($unpaired['plan']==='unknown'&&$unpaired['limit']===null&&$unpaired['remaining']===null&&!$unpaired['available'],'unpaired quota is unknown with null balances');
check(OAI_License::status()['active']===false,'legacy local-owner option grants no active licence');
check(OAI_License::user_status()['plan']==='unknown','user-facing status ignores local oai_plan and oai_license');
check(is_wp_error(OAI_License::can('mcp')),'unpaired MCP access is denied');
$GLOBALS['test_options']['oai_pair_credential_'.str_repeat('b',64)]=array('user_id'=>7);
$reset();
check(!OAI_Gateway_Pairing::is_connected(),'legacy pairing without a signed usage key is rejected');
unset($GLOBALS['test_options']['oai_pair_credential_'.str_repeat('b',64)]);
$reset();
check(!method_exists('OAI_License','activate_local_owner'),'Local Owner licence issuance code is removed');
$called=false;
$blocked=OAI_Quota::run_metered('a'.str_repeat('0',63),'test','fingerprint',static function()use(&$called){$called=true;return true;},1);
check(is_wp_error($blocked)&&!$called,'unpaired billable execution is rejected before callback');
check(is_wp_error(OAI_Quota::consume(1)),'local quota consumption is disabled');
$localCalled=false;
check(is_wp_error(OAI_Quota::without_local_metering(static function()use(&$localCalled){$localCalled=true;return true;}))&&!$localCalled,'local caller cannot invoke the Cloud no-metering execution path');

$GLOBALS['test_options']['oai_pair_credential_'.str_repeat('a',64)]=array('user_id'=>7,'usage_projection'=>'wpai-site-usage-v1','signing_public_key'=>str_repeat('A',43),'signing_key_id'=>'0123456789abcdef');
$reset();
check(OAI_Gateway_Pairing::is_connected(),'paired credential is detected');
$paid=OAI_Quota::status();
check($paid['plan']==='businesspro'&&$paid['label']==='PRO++'&&$paid['limit']===10000&&$paid['remaining']===9870&&$paid['source']==='cloud','paired status uses the signed Cloud projection verbatim');
check(OAI_Quota::current_plan()==='businesspro','current plan comes from the fresh signed server projection');
check(OAI_License::user_status()['plan']==='businesspro'&&OAI_License::user_status()['quota']['limit']===10000,'license and MCP status expose the server-issued PRO++ values');
check(OAI_License::can('mcp')===true,'fresh server entitlement authorizes paired MCP access');
OAI_MCP::$centralAuthorized=true;
$gatewayResult=OAI_Quota::without_local_metering(static function(){return OAI_Quota::run_metered('ignored','mcp','fingerprint',static function(){return 'executed';},1);});
check($gatewayResult==='executed','authenticated Cloud Gateway dispatch may execute without a second local meter');
OAI_MCP::$centralAuthorized=false;

// Tampering with local options cannot alter server plan or quota.
$GLOBALS['test_options']['oai_plan']='free';
$GLOBALS['test_options']['oai_license']=array('mode'=>'local-owner','active'=>true,'plan'=>'free','signature'=>'attacker');
check(OAI_Quota::status()['plan']==='businesspro'&&OAI_Quota::status()['limit']===10000,'forged local Free values cannot downgrade or upgrade Cloud entitlement');

OAI_Cloud_Usage::$state='stale';
check(OAI_Quota::status()['state']==='stale'&&OAI_Quota::status()['plan']==='businesspro','last signed projection may be displayed as stale');
check(OAI_Quota::current_plan()==='unknown','stale projection cannot be treated as an active plan');
check(is_wp_error(OAI_License::can('mcp')),'stale server projection blocks operations');

OAI_Cloud_Usage::$state='unknown';
check(OAI_Quota::status()['plan']==='unknown'&&OAI_Quota::status()['limit']===null,'unavailable server projection clears entitlement and quota');
check(is_wp_error(OAI_License::can('mcp')),'unknown server entitlement blocks operations');

unset($GLOBALS['test_options']['oai_pair_credential_'.str_repeat('a',64)]);
$reset();
check(!OAI_Gateway_Pairing::is_connected(),'removing Cloud pairing removes authority');
check(OAI_Quota::current_plan()==='unknown'&&OAI_Quota::status()['limit']===null,'disconnect never restores a local fallback');

echo "All server-only quota authority regression tests passed.\\n";
