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
  if(self::$connected!==null)return self::$connected;
  if(get_option(self::CONNECTED_OPTION,false)){
   if(self::has_credentials())return self::$connected=true;
   // Self-heal a stale flag left behind by manual cleanup or a database restore.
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
  $response=wp_remote_get(self::GATEWAY.'/wp-json/wpai-cloud/v1/pairing/request?state='.rawurlencode($state),array('timeout'=>10,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>8192,'headers'=>array('Accept'=>'application/json')));
  if(is_wp_error($response)||wp_remote_retrieve_response_code($response)!==200)return self::fail('oai_pair_request_unavailable',502);
  $r=json_decode(wp_remote_retrieve_body($response),true);
  if(!is_array($r)||($r['protocol']??'')!=='wpai-browser-pairing-v1'||($r['state']??'')!==$state||($r['site_url']??'')!==untrailingslashit(home_url('/'))||($r['gateway']??'')!==self::GATEWAY||($r['callback']??'')!==self::CALLBACK||!self::valid($r['challenge']??null)||!is_string($r['account_id']??null)||!preg_match('/^[1-9][0-9]{0,19}$/D',$r['account_id'])||!is_string($r['account_label']??null)||strlen($r['account_label'])>400||!is_int($r['expires']??null)||$r['expires']<=$now||$r['expires']>$now+600)return self::fail('oai_pair_request_invalid');
  if(($r['usage_projection']??null)!=='wpai-site-usage-v1'||!self::valid_public_key($r['signing_public_key']??null)||!is_string($r['signing_key_id']??null)||!preg_match('/^[a-f0-9]{16}$/D',$r['signing_key_id']))return self::fail('oai_pair_request_invalid');
  return $r;
 }
 public static function issue_code($r,$now){
  if(!is_ssl()||!current_user_can('manage_options'))return self::fail('oai_pair_admin_required',403);
  if(!is_array($r)||($r['expires']??0)<=$now||($r['callback']??'')!==self::CALLBACK||!self::valid($r['state']??null)||!self::valid($r['challenge']??null))return self::fail('oai_pair_request_invalid');
  // Pairing is authorised by the Cloud account and this explicit local admin
  // consent. Native must not create or consult a local licence/tariff.
  $code=self::b64(random_bytes(32));$key='oai_pair_code_'.hash('sha256',$code);
  $record=array('user_id'=>get_current_user_id(),'state'=>$r['state'],'challenge'=>$r['challenge'],'account_id'=>$r['account_id'],'account_label'=>$r['account_label'],'signing_public_key'=>$r['signing_public_key'],'signing_key_id'=>$r['signing_key_id'],'usage_projection'=>$r['usage_projection'],'expires'=>min($r['expires'],$now+120));
  if(!add_option($key,$record,'',false))return self::fail('oai_pair_conflict',409);
  wp_schedule_single_event($record['expires'],'oai_gateway_pair_cleanup',array($key));
  update_option('oai_mcp_enabled',true,false);
  return $code;
 }
 public static function exchange($p,$now){
  if(!is_ssl())return self::fail('oai_pair_https_required',403);
  if(!is_array($p)||array_diff(array_keys($p),array('code','state','verifier','callback'))||!self::valid($p['code']??null)||!self::valid($p['state']??null)||!self::valid($p['verifier']??null)||($p['callback']??'')!==self::CALLBACK)return self::fail('oai_pair_exchange_invalid');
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
  $bestHash=null;$best=null;$bestCreated=-1;
  foreach((array)$names as $name){
   if(!is_string($name)||!str_starts_with($name,self::CREDENTIAL_PREFIX))continue;
   $candidate=substr($name,strlen(self::CREDENTIAL_PREFIX));
   if(!preg_match('/^[a-f0-9]{64}$/D',$candidate))continue;
   $record=get_option($name,null);
   if(!is_array($record)||($record['site_url']??'')!==self::site_url()||!self::valid_public_key($record['signing_public_key']??null))continue;
   $created=(int)($record['created_at']??0);
   if($created>$bestCreated){$bestCreated=$created;$bestHash=$candidate;$best=$record;}
  }
  if($bestHash!==null)update_option(self::ACTIVE_CREDENTIAL_OPTION,$bestHash,false);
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
  if(!is_string($key)||!preg_match('/^(?:oai_pair_code_|oai_pair_exchange_)[a-f0-9]{64}$/D',$key))return;
  $r=get_option($key,null);if(!is_array($r))return;
  if(($r['expires']??0)<=time())delete_option($key);
 }
 public static function authorize(){
  if(!is_ssl()){wp_die('Для подключения нужен HTTPS.','',array('response'=>403));return;}
  $state=wp_unslash($_REQUEST['state']??'');if(!self::valid($state)){wp_die('Ссылка подключения недействительна.','',array('response'=>400));return;}
  if(!is_user_logged_in()){wp_safe_redirect(wp_login_url(add_query_arg(array('action'=>'oai_gateway_pair','state'=>$state),admin_url('admin-post.php')),false));exit;}
  if(!current_user_can('manage_options')){wp_die('Войдите как администратор этого сайта.','',array('response'=>403));return;}
  $r=self::request($state,time());if(is_wp_error($r)){wp_die(esc_html($r->get_error_message()),'',array('response'=>400));return;}
  if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
   check_admin_referer('oai_gateway_pair_'.$state,'oai_pair_nonce');
   $decision=$_POST['decision']??'';
   if($decision==='deny')$query=array('state'=>$state,'error'=>'access_denied');
   elseif($decision==='allow'){$code=self::issue_code($r,time());if(is_wp_error($code)){wp_die(esc_html($code->get_error_message()),'',array('response'=>400));return;}$query=array('state'=>$state,'code'=>$code);}
   else{wp_die('Подтвердите или отмените подключение.','',array('response'=>400));return;}
   // Commit a document before cross-origin navigation: Chromium applies the
   // consent form's self-only CSP to every redirect in its POST chain.
   // Only the fixed trusted callback receives a one-use code, never a credential.
   self::browser_headers();
   $url=add_query_arg($query,self::CALLBACK);
   echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="refresh" content="'.esc_attr('0;url='.$url).'"><title>Возврат в WP AI Admin</title></head><body><main><h1>Возврат в кабинет</h1><p>Завершаем подключение. Если переход не произошёл, нажмите ссылку.</p><p><a href="'.esc_url($url).'" rel="noreferrer">Продолжить в кабинете</a></p></main></body></html>';exit;
  }
  self::browser_headers();
  echo '<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Подключение к WP AI Admin</title><style>body{font:16px system-ui;max-width:640px;margin:50px auto;padding:24px;background:#f5f7fc;color:#14234a}main{padding:28px;background:white;border-radius:18px}button{padding:12px;margin:8px;font:inherit}</style><main><h1>Подключить этот сайт?</h1><p><strong>'.esc_html(home_url('/')).'</strong></p><p>Сайт будет доступен в кабинете <strong>'.esc_html($r['account_label']).'</strong> на <strong>wpaiadmin.ru</strong>.</p><p>ИИ сможет читать сайт и готовить изменения. Применение изменений сохраняет проверки и подтверждение WP AI Admin. Доступ можно отозвать в разделе «Подключения к gateway».</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
  echo '<input type="hidden" name="action" value="oai_gateway_pair"><input type="hidden" name="state" value="'.esc_attr($state).'">';wp_nonce_field('oai_gateway_pair_'.$state,'oai_pair_nonce');
  echo '<button name="decision" value="allow">Подключить сайт</button><button name="decision" value="deny">Отмена</button></form></main></html>';exit;
 }
 private static function browser_headers(){
  nocache_headers();header('Content-Type: text/html; charset=utf-8');header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: no-referrer');header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
 }
 public static function connections_url(){return admin_url('admin.php?page=oai-gateway-connections');}
 /** Central portal URL with this installation suggested, never trusted as proof of site ownership. */
 public static function portal_url(){return add_query_arg('home',untrailingslashit(home_url('/')),self::GATEWAY.'/wpai-cloud/connect');}
 public static function menu(){add_submenu_page('okean-ai-admin','WP AI Admin — Подключения к gateway','Подключения к gateway','manage_options','oai-gateway-connections',array(__CLASS__,'page'));}
 public static function page(){
  if(!current_user_can('manage_options'))return;
  if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
   $hash=wp_unslash($_POST['credential_hash']??'');if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))return;
   check_admin_referer('oai_gateway_revoke_'.$hash,'oai_pair_nonce');$result=self::revoke($hash);
   echo '<div class="notice '.(is_wp_error($result)?'notice-error':'notice-success').'"><p>'.esc_html(is_wp_error($result)?$result->get_error_message():'Доступ отозван.').'</p></div>';
  }
  echo '<div class="wrap"><h1>Подключения к gateway</h1><p><a class="button" href="'.esc_url(OAI_Admin::dashboard_url()).'">Рабочий стол WP AI Admin</a> <a class="button button-primary" href="' . esc_url(self::portal_url()) . '">Подключить сайт</a></p><p>Здесь можно отозвать доступ к этому сайту. Автоматическое подключение выполняется в кабинете WP AI Admin.</p>';
  global $wpdb;$keys=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 1000",$wpdb->esc_like(self::CREDENTIAL_PREFIX).'%'));
  $count=0;foreach($keys as $key){$r=get_option($key,null);if(!is_array($r)||(int)$r['user_id']!==get_current_user_id())continue;$hash=substr($key,strlen(self::CREDENTIAL_PREFIX));$count++;
   echo '<p>Кабинет: <strong>'.esc_html($r['account_label']).'</strong> · '.esc_html(OAI_Cloud_Usage::format_moscow((int)$r['created_at'] )).' МСК</p><form method="post">';wp_nonce_field('oai_gateway_revoke_'.$hash,'oai_pair_nonce');echo '<input type="hidden" name="credential_hash" value="'.esc_attr($hash).'"><button class="button" type="submit">Отозвать доступ</button></form>';
  }if(!$count)echo '<p>Подключений пока нет.</p>';echo '</div>';
 }
}
