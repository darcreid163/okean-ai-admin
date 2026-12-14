<?php
/** Browser-only onboarding for the WP AI Admin central gateway. */
if(!defined('ABSPATH'))exit;
class OAI_Gateway_Pairing {
 const GATEWAY='https://wpaiadmin.ru';
 const CALLBACK='https://wpaiadmin.ru/wpai-cloud/pair/callback';
 const CREDENTIAL_PREFIX='oai_pair_credential_';
 const CONNECTED_OPTION='oai_gateway_paired';
 const ACTIVE_CREDENTIAL_OPTION='oai_gateway_active_credential_hash';
 private static $connected=null;
 public static function gateway_url(){
  $url=defined('WPAI_CLOUD_GATEWAY_URL')?WPAI_CLOUD_GATEWAY_URL:self::GATEWAY;
  if(!is_string($url)||$url===''||strlen($url)>512)return false;
  $parts=parse_url($url);
  if(!is_array($parts)||strtolower((string)($parts['scheme']??''))!=='https'||empty($parts['host'])
   ||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])
   ||(isset($parts['port'])&&(int)$parts['port']!==443))return false;
  $host=strtolower((string)$parts['host']);
  if(filter_var($host,FILTER_VALIDATE_IP)||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\\.)+[a-z]{2,63}$/D',$host))return false;
  $path=(string)($parts['path']??'');
  if($path!==''&&!preg_match('#^(?:/[A-Za-z0-9_-]+)*$#D',$path))return false;
  return rtrim($url,'/');
 }
 public static function callback_url(){
  $gateway=self::gateway_url();return $gateway===false?false:$gateway.'/wpai-cloud/pair/callback';
 }
 private static function gateway_origin(){
  $url=self::gateway_url();$p=$url===false?false:parse_url($url);
  if(!is_array($p))return false;
  return 'https://'.strtolower((string)$p['host']).(isset($p['port'])?':'.(int)$p['port']:'');
 }
 public static function boot(){
  add_action('admin_post_oai_gateway_pair',array(__CLASS__,'authorize'));
  add_action('admin_post_nopriv_oai_gateway_pair',array(__CLASS__,'authorize'));
  add_action('rest_api_init',array(__CLASS__,'routes'));
  add_action('oai_gateway_pair_cleanup',array(__CLASS__,'cleanup'),10,1);
  add_action('oai_gateway_assertion_cleanup',array(__CLASS__,'cleanup_assertion'),10,1);
 }
 public static function routes(){
  register_rest_route('okean-ai/v1','/pairing/capabilities',array('methods'=>'GET','permission_callback'=>'__return_true','callback'=>function(){return new WP_REST_Response(array('protocol'=>'wpai-browser-pairing-v1','plugin_version'=>OAI_VERSION,'site_url'=>untrailingslashit(home_url('/'))),200,array('Cache-Control'=>'no-store'));}));
  register_rest_route('okean-ai/v1','/pairing/exchange',array('methods'=>'POST','permission_callback'=>'__return_true','callback'=>array(__CLASS__,'exchange_route')));
 }
 private static function fail($code,$status=400){return new WP_Error($code,'Не удалось завершить подключение. Начните подключение заново в кабинете WP AI Admin.',array('status'=>$status));}
 private static function valid($value){return is_string($value)&&preg_match('/^[A-Za-z0-9_-]{43}$/D',$value);}
 private static function b64($bytes){return rtrim(strtr(base64_encode($bytes),'+/','-_'),'=');}
 private static function valid_public_key($value){
  if(!is_string($value)||!preg_match('/^[A-Za-z0-9_-]{43}$/D',$value)||!function_exists('sodium_crypto_sign_verify_detached'))return false;
  $decoded=base64_decode(strtr($value,'-_','+/').'=',true);
  return $decoded!==false&&defined('SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES')&&strlen($decoded)===SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES;
 }
 private static function has_credentials(){
  global $wpdb;
  if(!is_object($wpdb)||!method_exists($wpdb,'get_var')||!method_exists($wpdb,'esc_like')||!isset($wpdb->options))return false;
  $like=$wpdb->esc_like(self::CREDENTIAL_PREFIX).'%';
  return (bool)$wpdb->get_var($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 1",$like));
 }
 /**
  * A paired site must not fall back to unlimited local usage. Scanning the
  * credentials also covers pairings created before the flag option existed.
  */
 public static function is_connected(){
  $active=get_option(self::ACTIVE_CREDENTIAL_OPTION,null);
  if($active==='revoked'||($active!==null&&$active!==''&&(!is_string($active)||!preg_match('/^[a-f0-9]{64}$/D',$active))))return self::$connected=false;
  // Once an explicit active pointer exists, never fall back to some other
  // credential row. The pointer target itself must belong to this site and
  // carry a valid signing key and a still-authorized WordPress administrator.
  if(is_string($active)&&preg_match('/^[a-f0-9]{64}$/D',$active)){
   $record=get_option(self::CREDENTIAL_PREFIX.$active,null);
   $owner=is_array($record)?get_user_by('id',(int)($record['user_id']??0)):false;
   $valid=is_array($record)
    &&($record['site_url']??'')===untrailingslashit(home_url('/'))
    &&is_string($record['account_id']??null)&&preg_match('/^[1-9][0-9]{0,19}$/D',$record['account_id'])===1
    &&self::valid_public_key($record['signing_public_key']??null)
    &&is_string($record['signing_key_id']??null)&&preg_match('/^[a-f0-9]{16}$/D',$record['signing_key_id'])===1
    &&$owner&&user_can($owner,'manage_options');
   return self::$connected=(bool)$valid;
  }
  if(self::$connected!==null)return self::$connected;
  // Legacy installations without an active pointer are kept discoverable so
  // active_credential() can perform the one-time compatibility migration.
  if(get_option(self::CONNECTED_OPTION,false)){
   if(self::has_credentials())return self::$connected=true;
   delete_option(self::CONNECTED_OPTION);
   return self::$connected=false;
  }
  if(!self::has_credentials())return self::$connected=false;
  update_option(self::CONNECTED_OPTION,1,false);
  return self::$connected=true;
 }
 /**
  * Paired-site read key. Cloud and Native derive the same value from the
  * one-use state and the PKCE verifier; it is only accepted for the
  * read-only usage projection.
  */
 public static function site_status_key($state,$verifier){
  return self::valid($state)&&self::valid($verifier)?hash_hmac('sha256','wpai-site-status-v1|'.$state,$verifier):'';
 }
 private static function exchange_key($code){return 'oai_pair_exchange_'.hash('sha256',$code);}
 private static function seal_exchange_token($token){
  if(!function_exists('sodium_crypto_secretbox')||!function_exists('wp_salt'))return '';
  $salt=(string)wp_salt('auth');if($salt==='')return '';
  $key=hash('sha256','wpai-pair-exchange-v1|'.$salt,true);
  $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
  return self::b64($nonce.sodium_crypto_secretbox($token,$nonce,$key));
 }
 private static function open_exchange_token($sealed){
  if(!is_string($sealed)||$sealed===''||!function_exists('sodium_crypto_secretbox_open')||!function_exists('wp_salt'))return false;
  $raw=base64_decode(strtr($sealed,'-_','+/').str_repeat('=',(4-strlen($sealed)%4)%4),true);
  if($raw===false||strlen($raw)<=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES)return false;
  $nonce=substr($raw,0,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
  $cipher=substr($raw,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
  $salt=(string)wp_salt('auth');if($salt==='')return false;
  $key=hash('sha256','wpai-pair-exchange-v1|'.$salt,true);
  $token=sodium_crypto_secretbox_open($cipher,$nonce,$key);
  return is_string($token)&&preg_match('/^oai_pair_[A-Za-z0-9_-]{43}$/D',$token)?$token:false;
 }
 /**
  * Return the exact encrypted response for a completed exchange. This short-lived
  * record is the idempotency boundary; revoke() removes it before credentials,
  * so a later callback retry cannot recreate a revoked Native credential.
  */
 private static function completed_exchange_result($done,$exchangeKey,$p,$now){
  if(!is_array($done)||($done['expires']??0)<=$now
   ||($done['site_url']??'')!==untrailingslashit(home_url('/'))
   ||!hash_equals((string)($done['state_hash']??''),hash('sha256',$p['state']))
   ||!hash_equals((string)($done['verifier_hash']??''),hash('sha256',$p['verifier'])))return self::fail('oai_pair_code_invalid',401);
  $token=self::open_exchange_token($done['token_ciphertext']??'');
  if(!$token)return self::fail('oai_pair_exchange_recovery_failed',503);
  $user=get_user_by('id',$done['user_id']);
  if(!$user||!user_can($user,'manage_options'))return self::fail('oai_pair_admin_revoked',403);
  $credentialKey=self::CREDENTIAL_PREFIX.hash('sha256',$token);
  $credential=array(
   'user_id'=>$done['user_id'],'account_id'=>$done['account_id'],'account_label'=>$done['account_label'],
   'site_url'=>$done['site_url'],'created_at'=>$done['created_at'],
   'signing_public_key'=>$done['signing_public_key'],'signing_key_id'=>$done['signing_key_id'],
   'usage_projection'=>$done['usage_projection'],'status_key'=>$done['status_key'],
   'pair_exchange_key'=>$exchangeKey
  );
  $existing=get_option($credentialKey,null);
  if(!is_array($existing)){
   if(!add_option($credentialKey,$credential,'',false))$existing=get_option($credentialKey,null);
   else $existing=$credential;
  }
  if(!is_array($existing)||(int)($existing['user_id']??0)!==(int)$done['user_id']
    ||($existing['site_url']??'')!==$done['site_url']
    ||($existing['account_id']??'')!==$done['account_id'])return self::fail('oai_pair_exchange_conflict',409);
  update_option(self::ACTIVE_CREDENTIAL_OPTION,hash('sha256',$token),false);
  update_option(self::CONNECTED_OPTION,1,false);
  return array('token'=>$token,'site_url'=>$done['site_url']);
 }
 public static function request($state,$now){
  if(!self::valid($state))return self::fail('oai_pair_state');
  $gateway=self::gateway_url();$callback=self::callback_url();if($gateway===false||$callback===false)return self::fail('oai_pair_gateway_config_invalid',503);
  $response=wp_remote_get($gateway.'/wp-json/wpai-cloud/v1/pairing/request?state='.rawurlencode($state),array('timeout'=>10,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>8192,'headers'=>array('Accept'=>'application/json')));
  if(is_wp_error($response)||wp_remote_retrieve_response_code($response)!==200)return self::fail('oai_pair_request_unavailable',502);
  $r=json_decode(wp_remote_retrieve_body($response),true);
  if(!is_array($r)||($r['protocol']??'')!=='wpai-browser-pairing-v1'||($r['state']??'')!==$state||($r['site_url']??'')!==untrailingslashit(home_url('/'))||($r['gateway']??'')!==$gateway||($r['callback']??'')!==$callback||!self::valid($r['challenge']??null)||!is_string($r['account_id']??null)||!preg_match('/^[1-9][0-9]{0,19}$/D',$r['account_id'])||!is_string($r['account_label']??null)||strlen($r['account_label'])>400||!is_int($r['expires']??null)||$r['expires']<=$now||$r['expires']>$now+600)return self::fail('oai_pair_request_invalid');
  if(($r['usage_projection']??null)!=='wpai-site-usage-v1'||!self::valid_public_key($r['signing_public_key']??null)||!is_string($r['signing_key_id']??null)||!preg_match('/^[a-f0-9]{16}$/D',$r['signing_key_id']))return self::fail('oai_pair_request_invalid');
  return $r;
 }
 public static function issue_code($r,$now){
  if(!is_ssl()||!current_user_can('manage_options'))return self::fail('oai_pair_admin_required',403);
  if(!is_array($r)||($r['expires']??0)<=$now||($r['callback']??'')!==self::callback_url()||!self::valid($r['state']??null)||!self::valid($r['challenge']??null))return self::fail('oai_pair_request_invalid');
  // Pairing is initiated by the trusted Cloud portal; the active WordPress
  // administrator session proves site ownership. Native does not decide access,
  // account entitlement, licence, tariff, or quota.
  $code=self::b64(random_bytes(32));$key='oai_pair_code_'.hash('sha256',$code);
  $record=array('user_id'=>get_current_user_id(),'state'=>$r['state'],'challenge'=>$r['challenge'],'account_id'=>$r['account_id'],'account_label'=>$r['account_label'],'signing_public_key'=>$r['signing_public_key'],'signing_key_id'=>$r['signing_key_id'],'usage_projection'=>$r['usage_projection'],'expires'=>min($r['expires'],$now+120));
  if(!add_option($key,$record,'',false))return self::fail('oai_pair_conflict',409);
  wp_schedule_single_event($record['expires'],'oai_gateway_pair_cleanup',array($key));
  return $code;
 }
 public static function exchange($p,$now){
  if(!is_ssl())return self::fail('oai_pair_https_required',403);
  if(!is_array($p)||array_diff(array_keys($p),array('code','state','verifier','callback'))||!self::valid($p['code']??null)||!self::valid($p['state']??null)||!self::valid($p['verifier']??null)||($p['callback']??'')!==self::callback_url())return self::fail('oai_pair_exchange_invalid');
  $exchangeKey=self::exchange_key($p['code']);
  $completed=get_option($exchangeKey,null);
  if(is_array($completed)&&($completed['expires']??0)>$now){
   return self::completed_exchange_result($completed,$exchangeKey,$p,$now);
  }
  if(is_array($completed)&&($completed['expires']??0)<=$now&&!delete_option($exchangeKey))return self::fail('oai_pair_exchange_conflict',409);
  $key='oai_pair_code_'.hash('sha256',$p['code']);$r=get_option($key,null);
  if(!is_array($r)||($r['expires']??0)<=$now||!hash_equals($r['state'],$p['state'])||!hash_equals($r['challenge'],self::b64(hash('sha256',$p['verifier'],true))))return self::fail('oai_pair_code_invalid',401);
  $user=get_user_by('id',$r['user_id']);
  if(!$user||!user_can($user,'manage_options'))return self::fail('oai_pair_admin_revoked',403);
  $token='oai_pair_'.self::b64(random_bytes(32));
  $sealed=self::seal_exchange_token($token);
  if($sealed==='')return self::fail('oai_pair_exchange_seal_unavailable',503);
  $site=untrailingslashit(home_url('/'));
  $statusKey=($r['usage_projection']??null)==='wpai-site-usage-v1'?self::site_status_key($r['state'],$p['verifier']):'';
  $completed=array(
   'user_id'=>$r['user_id'],'account_id'=>$r['account_id'],'account_label'=>$r['account_label'],
   'site_url'=>$site,'created_at'=>$now,'signing_public_key'=>$r['signing_public_key']??null,
   'signing_key_id'=>$r['signing_key_id']??null,'usage_projection'=>$r['usage_projection']??null,
   'status_key'=>$statusKey,'state_hash'=>hash('sha256',$p['state']),
   'verifier_hash'=>hash('sha256',$p['verifier']),'token_ciphertext'=>$sealed,'expires'=>$now+600
  );
  // add_option is an atomic unique insert. Concurrent exchanges converge on
  // the first stored encrypted response, so every retry receives one token.
  if(!add_option($exchangeKey,$completed,'',false)){
   $completed=get_option($exchangeKey,null);
   if(!is_array($completed))return self::fail('oai_pair_exchange_conflict',409);
  }
  $result=self::completed_exchange_result($completed,$exchangeKey,$p,$now);
  if(is_wp_error($result))return $result;
  delete_option($key); // best-effort cleanup; the encrypted result is authoritative.
  wp_schedule_single_event($completed['expires'],'oai_gateway_pair_cleanup',array($exchangeKey));
  return $result;
 }
 public static function exchange_route($req){
  if(strlen($req->get_body())>2048)return self::fail('oai_pair_body_too_large',413);
  if(stripos((string)$req->get_header('content-type'),'application/json')!==0)return self::fail('oai_pair_json_required',415);
  $value=self::exchange($req->get_json_params(),time());
  if(is_wp_error($value))return $value;
  return new WP_REST_Response($value,200,array('Cache-Control'=>'no-store','Pragma'=>'no-cache','X-Content-Type-Options'=>'nosniff'));
 }
 private static function site_url(){
  $parts=parse_url(home_url('/'));
  if(!is_array($parts)||($parts['scheme']??'')!=='https'||!is_string($parts['host']??null))return '';
  return 'https://'.strtolower($parts['host']).rtrim((string)($parts['path']??''),'/');
 }
 private static function unb64($value){
  if(!is_string($value)||!preg_match('/^[A-Za-z0-9_-]+$/D',$value))return false;
  return base64_decode(strtr($value,'-_','+/').str_repeat('=',(4-strlen($value)%4)%4),true);
 }
 private static function active_credential(){
  $hash=get_option(self::ACTIVE_CREDENTIAL_OPTION,null);
  if($hash==='revoked')return array(null,null);
  if(is_string($hash)&&preg_match('/^[a-f0-9]{64}$/D',$hash)){
   $r=get_option(self::CREDENTIAL_PREFIX.$hash,null);
   if(is_array($r)&&($r['site_url']??'')===self::site_url()&&self::valid_public_key($r['signing_public_key']??null))return array($hash,$r);
   return array(null,null);
  }
  if($hash!==null&&$hash!=='')return array(null,null);
  global $wpdb;
  if(!is_object($wpdb)||!isset($wpdb->options)||!method_exists($wpdb,'get_col'))return array(null,null);
  $like=$wpdb->esc_like(self::CREDENTIAL_PREFIX).'%';
  $names=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 1000",$like));
  $candidates=array();
  foreach((array)$names as $name){
   if(!is_string($name)||!str_starts_with($name,self::CREDENTIAL_PREFIX))continue;
   $candidate=substr($name,strlen(self::CREDENTIAL_PREFIX));
   if(!preg_match('/^[a-f0-9]{64}$/D',$candidate))continue;
   $record=get_option($name,null);
   if(!is_array($record)||($record['site_url']??'')!==self::site_url()||!self::valid_public_key($record['signing_public_key']??null))continue;
   $owner=get_user_by('id',(int)($record['user_id']??0));
   if(!$owner||!user_can($owner,'manage_options')
    ||!is_string($record['account_id']??null)||!preg_match('/^[1-9][0-9]{0,19}$/D',$record['account_id'])
    ||!is_string($record['signing_key_id']??null)||!preg_match('/^[a-f0-9]{16}$/D',$record['signing_key_id']))continue;
   $candidates[]=array($candidate,$record);
  }
  // With multiple legacy credentials, creation time is not proof of which
  // Cloud account the administrator intended to keep. Fail closed and let
  // the read-only diagnostics identify the ambiguity; never guess.
  if(count($candidates)!==1)return array(null,null);
  [$bestHash,$best]=$candidates[0];
  update_option(self::ACTIVE_CREDENTIAL_OPTION,$bestHash,false);
  return array($bestHash,$best);
 }
 public static function authenticate($token,$requestBody='',$now=null){
  if(!is_string($token)||!preg_match('/^wpai_site_([A-Za-z0-9_-]{40,4096})\\.([A-Za-z0-9_-]{86})$/D',$token,$m)||!is_string($requestBody))return false;
  $now=$now===null?time():$now;
  $payload=self::unb64($m[1]);$signature=self::unb64($m[2]);
  if($payload===false||$signature===false||strlen($signature)!==SODIUM_CRYPTO_SIGN_BYTES)return false;
  $claims=json_decode($payload,true,16);
  if(!is_array($claims)||!is_string($claims['key_id']??null)||!is_string($claims['issuer']??null)||$claims['issuer']!=='okean-cloud-gateway'
   ||($claims['audience']??'')!=='wpai-admin-native'||($claims['contract_version']??null)!==1
   ||!is_int($claims['issued_at']??null)||!is_int($claims['expires_at']??null)
   ||$claims['issued_at']>$now+30||$claims['issued_at']<$now-90
   ||$claims['expires_at']<=$now||$claims['expires_at']>$claims['issued_at']+90
   ||!is_string($claims['owner']??null)||!preg_match('/^[1-9][0-9]{0,19}$/D',$claims['owner'])
   ||!is_string($claims['site_url']??null)||$claims['site_url']!==self::site_url()
   ||!in_array($claims['scope']??null,array('mcp:read','mcp:write'),true)
   ||!in_array($claims['purpose']??null,array('dispatch','pairing_proof'),true)
   ||!is_string($claims['request_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$claims['request_hash'])
   ||!hash_equals($claims['request_hash'],hash('sha256',$requestBody))
   ||!is_string($claims['jti']??null)||!preg_match('/^[A-Za-z0-9_-]{22}$/D',$claims['jti']))return false;
  $siteId=$claims['site_id']??null;
  $rpc=json_decode($requestBody,true,32);
  if(!is_array($rpc)||!in_array($rpc['method']??null,array('tools/list','tools/call'),true))return false;
  if($claims['purpose']==='pairing_proof'){
   if($siteId!==null||$claims['scope']!=='mcp:read'||($rpc['method']??'')!=='tools/call'
    ||($rpc['params']['name']??'')!=='system_manifest'||!empty($rpc['params']['arguments']))return false;
  } else {
   if(!is_string($siteId)||!preg_match('/^reg_[a-f0-9]{32}$/D',$siteId))return false;
   if(($rpc['method']??'')==='tools/list'&&$claims['scope']!=='mcp:read')return false;
   if(($rpc['method']??'')==='tools/call'&&(!is_string($rpc['params']['name']??null)||$rpc['params']['name']===''||$rpc['params']['name']==='system_manifest'))return false;
  }
  [$hash,$record]=self::active_credential();
  if(!is_array($record)||($record['account_id']??'')!==$claims['owner'])return false;
  $public=self::unb64($record['signing_public_key']??'');
  if($public===false||strlen($public)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
   ||!hash_equals((string)$record['signing_key_id'],$claims['key_id'])
   ||!hash_equals(substr(hash('sha256',$public),0,16),$claims['key_id'])
   ||!sodium_crypto_sign_verify_detached($signature,"OAI-SITE-AUTH-V1\n".$m[1],$public))return false;
  $user=get_user_by('id',$record['user_id']??0);
  if(!$user||!user_can($user,'manage_options'))return false;
  $replayKey='oai_site_assertion_'.$claims['jti'];
  $existing=get_option($replayKey,null);
  if(is_numeric($existing)&&(int)$existing<=$now)delete_option($replayKey);
  if(!add_option($replayKey,(int)$claims['expires_at'],'',false))return false;
  wp_schedule_single_event((int)$claims['expires_at'],'oai_gateway_assertion_cleanup',array($replayKey));
  return array('user'=>$user,'client_id'=>'cloud_core','scope'=>$claims['scope'],'site_id'=>$siteId,'purpose'=>$claims['purpose'],'credential_hash'=>$hash);
 }
 public static function cleanup_assertion($key){
  if(!is_string($key)||!preg_match('/^oai_site_assertion_[A-Za-z0-9_-]{22}$/D',$key))return;
  $expires=get_option($key,null);
  if(is_numeric($expires)&&(int)$expires<=time())delete_option($key);
 }
 public static function revoke($hash){
  if(!current_user_can('manage_options')||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))return self::fail('oai_pair_revoke_denied',403);
  $key=self::CREDENTIAL_PREFIX.$hash;$r=get_option($key,null);
  if(!is_array($r)||(int)$r['user_id']!==get_current_user_id())return self::fail('oai_pair_revoke_denied',403);
  $activeHash=get_option(self::ACTIVE_CREDENTIAL_OPTION,null);
  $isActive=$activeHash===null||$activeHash===$hash;
  // Fence the active key before deleting any retry material. If cleanup fails,
  // the site stays disconnected rather than retaining a usable signer.
  if($isActive)update_option(self::ACTIVE_CREDENTIAL_OPTION,'revoked',false);
  $exchangeKey=is_string($r['pair_exchange_key']??null)?$r['pair_exchange_key']:'';
  if(preg_match('/^oai_pair_exchange_[a-f0-9]{64}$/D',$exchangeKey)){
   $codeKey='oai_pair_code_'.substr($exchangeKey,strlen('oai_pair_exchange_'));
   if(is_array(get_option($codeKey,null))&&!delete_option($codeKey))return self::fail('oai_pair_exchange_revoke_failed',503);
   if(is_array(get_option($exchangeKey,null))&&!delete_option($exchangeKey))return self::fail('oai_pair_exchange_revoke_failed',503);
  }
  delete_option($key);delete_option('oai_cloud_usage_'.substr($hash,0,32));
  if($isActive||!self::has_credentials()){delete_option(self::CONNECTED_OPTION);self::$connected=false;}
  return true;
 }
 public static function cleanup($key){
  if(!is_string($key)||!preg_match('/^(?:oai_pair_code_|oai_pair_exchange_|oai_pair_browser_state_)[a-f0-9]{64}$/D',$key))return;
  $r=get_option($key,null);if(!is_array($r))return;
  if(($r['expires']??0)<=time())delete_option($key);
 }
 /**
  * Cloud portal owns the connect action. Native only proves that the browser
  * arrived from the trusted Cloud origin with an authenticated WP admin
  * session, then returns a short-lived one-use code. No local consent screen,
  * local MCP switch, or local entitlement decision is involved.
  */
 private static function cloud_initiated_browser_request(){
  $referer=(string)($_SERVER['HTTP_REFERER']??'');$parts=parse_url($referer);
  return is_array($parts)
   &&strtolower((string)($parts['scheme']??''))==='https'
   &&($origin=self::gateway_origin())!==false
   &&strtolower((string)($parts['host']??''))===strtolower((string)parse_url($origin,PHP_URL_HOST))
   &&(!isset($parts['port'])||(int)$parts['port']===443)
   &&in_array((string)($parts['path']??'/'),array('','/'),true)
   &&!isset($parts['user'])&&!isset($parts['pass']);
 }
 public static function authorize(){
  if(!is_ssl()){wp_die('Для подключения нужен HTTPS.','',array('response'=>403));return;}
  if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){wp_die('Повторите подключение из кабинета WP AI Admin.','',array('response'=>405));return;}
  $state=wp_unslash($_GET['state']??'');if(!self::valid($state)){wp_die('Ссылка подключения недействительна.','',array('response'=>400));return;}
  if(!self::cloud_initiated_browser_request()){wp_die('Запустите подключение кнопкой в кабинете WP AI Admin.','',array('response'=>403));return;}
  if(!is_user_logged_in()||!current_user_can('manage_options')){wp_die('Сначала войдите в WordPress как администратор сайта, затем повторите подключение из кабинета WP AI Admin.','',array('response'=>403));return;}
  $r=self::request($state,time());if(is_wp_error($r)){wp_die(esc_html($r->get_error_message()),'',array('response'=>400));return;}
  $claimKey='oai_pair_browser_state_'.hash('sha256',$state);if(!add_option($claimKey,array('expires'=>(int)$r['expires']),'',false)){wp_die('Ссылка подключения уже использована. Начните подключение заново в кабинете.','',array('response'=>409));return;}
  $code=self::issue_code($r,time());if(is_wp_error($code)){delete_option($claimKey);wp_die(esc_html($code->get_error_message()),'',array('response'=>400));return;}
  wp_schedule_single_event((int)$r['expires'],'oai_gateway_pair_cleanup',array($claimKey));
  nocache_headers();header('Referrer-Policy: no-referrer');header('X-Content-Type-Options: nosniff');
  $callback=self::callback_url();if($callback===false)wp_die('Адрес Cloud Core настроен неверно.','',array('response'=>503));
  $url=add_query_arg(array('state'=>$state,'code'=>$code),$callback);
  header('Location: '.$url,true,303);exit;
 }

}
