<?php
/**
 * Read-only, server-signed usage projection for this paired site.
 *
 * The Cloud Gateway ledger is the only billing authority. This class verifies
 * an Ed25519 projection and exposes it for display; it never counts, reserves
 * or changes usage locally and never turns a local counter into server data.
 */
if(!defined('ABSPATH'))exit;
class OAI_Cloud_Usage {
 const ENDPOINT='https://wpaiadmin.ru/wp-json/wpai-cloud/v1/site/usage';
 const LICENSE_ENDPOINT='https://wpaiadmin.ru/wp-json/wpai-cloud/v1/site/license/activate';
 const CONTRACT='wpai-site-usage-v1';
 const LICENSE_CONTRACT='wpai-site-license-v1';
 const DOMAIN="OAI-SITE-USAGE-V1\n";
 const TTL=300;
 const SKEW=60;
 const RETRY=60;
 const CACHE_PREFIX='oai_cloud_usage_';

 /** Format a UTC epoch/SQL/ISO timestamp for the fixed Moscow display zone. */
 public static function format_moscow($value,$format='d.m.Y H:i'){
  try{
   if(is_string($value)&&trim($value)==='')return '';
   $utc=new \DateTimeZone('UTC');
   if(is_int($value)||(is_string($value)&&preg_match('/^-?[0-9]{1,12}$/D',$value)))$date=new \DateTimeImmutable('@'.(string)$value);
   elseif(is_string($value)&&preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D',$value))$date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,$utc);
   else $date=new \DateTimeImmutable((string)$value,$utc);
   if(!$date)return '';
   return $date->setTimezone(new \DateTimeZone('Europe/Moscow'))->format($format);
  }catch(Throwable $e){return '';}
 }

 private static function unb64($value){
  if(!is_string($value)||$value===''||!preg_match('/^[A-Za-z0-9_-]+$/D',$value))return null;
  $padding=(4-strlen($value)%4)%4;
  $decoded=base64_decode(strtr($value,'-_','+/').str_repeat('=',$padding),true);
  return $decoded===false?null:$decoded;
 }

 /**
  * Pure verification: contract shape, envelope, Ed25519 signature, claim
  * binding to this site/account and freshness. Returns claims only when every
  * check passes; any failure is an explicit, non-fatal reason.
  */
 public static function verify($response,$context,$now){
  $bad=static function($reason){return array('valid'=>false,'reason'=>$reason,'claims'=>null);};
  if(!is_array($response)||($response['contract']??null)!==self::CONTRACT)return $bad('contract');
  if(!is_string($response['site_url']??null)||!is_string($response['site_id']??null)||$response['site_id']==='')return $bad('site');
  $envelope=$response['envelope']??null;
  if(!is_array($envelope)||($envelope['alg']??null)!=='Ed25519'||!is_string($envelope['key_id']??null)||!is_string($envelope['payload']??null)||!is_string($envelope['signature']??null))return $bad('envelope');
  if(!is_array($context)||!is_string($context['key_id']??null)||!hash_equals($context['key_id'],$envelope['key_id']))return $bad('key_id');
  if(!function_exists('sodium_crypto_sign_verify_detached'))return $bad('crypto_unavailable');
  $public=self::unb64($context['public_key']??null);
  $signature=self::unb64($envelope['signature']);
  if($public===null||strlen($public)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES)return $bad('public_key');
  if($signature===null||strlen($signature)!==SODIUM_CRYPTO_SIGN_BYTES)return $bad('signature');
  if(!sodium_crypto_sign_verify_detached($signature,self::DOMAIN.$envelope['payload'],$public))return $bad('signature');
  $json=self::unb64($envelope['payload']);
  if($json===null)return $bad('payload');
  try{$claims=json_decode($json,true,16,JSON_THROW_ON_ERROR);}catch(Throwable $e){return $bad('payload');}
  if(!is_array($claims)||array_is_list($claims))return $bad('payload');
  if(($claims['contract_version']??null)!==1||($claims['issuer']??null)!=='okean-cloud-gateway'||($claims['audience']??null)!=='wp-ai-admin-native')return $bad('claims');
  if(!is_string($claims['site_url']??null)||$claims['site_url']!==$response['site_url'])return $bad('site_url');
  if(!is_string($context['site_url']??null)||$context['site_url']!==$claims['site_url'])return $bad('site_url');
  if(!is_string($claims['site_id']??null)||$claims['site_id']!==$response['site_id']||$claims['site_id']==='')return $bad('site_id');
  if(!is_string($context['account_id']??null)||$context['account_id']===''||!is_string($claims['account_id']??null)||!hash_equals($context['account_id'],$claims['account_id']))return $bad('account_id');
  foreach(array('issued_at','expires_at') as $key){
   if(!is_int($claims[$key]??null)||$claims[$key]<0)return $bad('claims');
  }
  $quota_status=$claims['quota_status']??'approved';
  if(!in_array($quota_status,array('approved','requires_owner_approval'),true))return $bad('claims');
  // A paid plan whose quota the owner has not approved is an explicit pending
  // state with no fabricated balance. It must never be shown as zero/unlimited.
  $pending=$quota_status!=='approved';
  if($pending){
   if(array_key_exists('limit',$claims)&&$claims['limit']!==null)return $bad('quota_pending');
   if(array_key_exists('remaining',$claims)&&$claims['remaining']!==null)return $bad('quota_pending');
   foreach(array('used','reserved') as $key){
    if(!is_int($claims[$key]??null)||$claims[$key]<0||$claims[$key]>10000000)return $bad('claims');
   }
  }else{
   foreach(array('limit','used','reserved','remaining') as $key){
    if(!is_int($claims[$key]??null)||$claims[$key]<0||$claims[$key]>10000000)return $bad('claims');
   }
   if($claims['limit']<=0||$claims['expires_at']<=$claims['issued_at'])return $bad('claims');
   if($claims['remaining']!==max(0,$claims['limit']-$claims['used']-$claims['reserved']))return $bad('remaining');
  }
  if($pending&&$claims['expires_at']<=$claims['issued_at'])return $bad('claims');
  if(!is_string($claims['plan']??null)||!preg_match('/^[a-z0-9_]{1,32}$/D',$claims['plan']))return $bad('claims');
  // Paired-site capacity is optional for older Gateways, but all signed fields are required together.
  $site_keys=array('site_limit','active_sites','sites_over_limit');
  $site_present=0;foreach($site_keys as $key)if(array_key_exists($key,$claims))$site_present++;
  if($site_present>0){
   if($site_present!==count($site_keys))return $bad('site_limit');
   if(!is_int($claims['site_limit'])||$claims['site_limit']<1||$claims['site_limit']>50)return $bad('site_limit');
   if(!is_int($claims['active_sites'])||$claims['active_sites']<0||$claims['active_sites']>50)return $bad('site_limit');
   if(!is_bool($claims['sites_over_limit'])||$claims['sites_over_limit']!==($claims['active_sites']>$claims['site_limit']))return $bad('site_limit');
  }
  if(array_key_exists('plan_label',$claims)
   &&(!is_string($claims['plan_label'])||$claims['plan_label']===''||strlen($claims['plan_label'])>40||preg_match('/^[\p{L}\p{N}+ ._-]+$/u',$claims['plan_label'])!==1))return $bad('claims');
  // Licence claims are optional for backward compatibility with an older
  // Gateway, but all-or-nothing and strictly typed when present. They are
  // display evidence only; plan/quota authority stays with the signed terms.
  $license_keys=array('license_id','license_key_prefix','license_status','license_activation_limit','license_activations','license_issued_at');
  $license_expiry=array_key_exists('license_expires_at',$claims);
  $license_present=0;foreach($license_keys as $key)if(array_key_exists($key,$claims)&&$claims[$key]!==null)$license_present++;
  if($license_present>0||$license_expiry){
   // A perpetual licence has a null expiry; the other claims must all be
   // present, and the expiry key itself must still be part of the set.
   if($license_present!==count($license_keys)||!$license_expiry)return $bad('license');
   if(!is_string($claims['license_id'])||!preg_match('/^lic_[a-f0-9]{24}$/D',$claims['license_id']))return $bad('license');
   if(!is_string($claims['license_key_prefix'])||!preg_match('/^wpai_lic_[A-Za-z0-9_-]{7}$/D',$claims['license_key_prefix']))return $bad('license');
   if(!in_array($claims['license_status'],array('unused','active','expired','suspended','revoked','exhausted','replaced'),true))return $bad('license');
   if(!is_int($claims['license_activation_limit'])||$claims['license_activation_limit']<1||$claims['license_activation_limit']>50)return $bad('license');
   if(!is_int($claims['license_activations'])||$claims['license_activations']<0||$claims['license_activations']>$claims['license_activation_limit'])return $bad('license');
   if(!is_int($claims['license_issued_at'])||$claims['license_issued_at']<=0)return $bad('license');
   if($claims['license_expires_at']!==null&&(!is_int($claims['license_expires_at'])||$claims['license_expires_at']<=$claims['license_issued_at']))return $bad('license');
  }
  if(!is_string($claims['period']??null)||!preg_match('/^[0-9]{4}-[0-9]{2}(-[0-9]{2})?$/D',$claims['period']))return $bad('claims');
  $rawPeriodKind=$claims['period_kind']??null;
  $rawTimezone=$claims['timezone']??null;
  if(!in_array($rawPeriodKind,array('calendar_day_utc','calendar_month_utc','calendar_day_moscow','calendar_month_moscow'),true))return $bad('claims');
  if(!in_array($claims['quota_scheme']??null,array('tariffs_v2','tariffs_v3','legacy_monthly_v1'),true))return $bad('claims');
  $hasQuotaPeriod=array_key_exists('quota_period_kind',$claims);
  $hasQuotaTimezone=array_key_exists('quota_timezone',$claims);
  // Current Cloud Core signs both explicit fields. Never silently accept the
  // old UTC-only projection: it would make Native display a different quota day.
  if(!$hasQuotaPeriod||!$hasQuotaTimezone)return $bad('timezone_period_mismatch');
  $effectivePeriodKind=$claims['quota_period_kind'];
  $effectiveTimezone=$claims['quota_timezone'];
  $legacyPeriodKind=str_ends_with((string)$effectivePeriodKind,'_moscow')
      ? substr((string)$effectivePeriodKind,0,-7).'_utc'
      : '';
  if($rawTimezone!=='UTC'||$rawPeriodKind!==$legacyPeriodKind||$effectiveTimezone!=='Europe/Moscow')
   return $bad('timezone_period_mismatch');
  $isMoscowDay=$effectivePeriodKind==='calendar_day_moscow'
      && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$claims['period']);
  $isLegacyMoscowMonth=$effectivePeriodKind==='calendar_month_moscow'
      && ($claims['quota_scheme']??null)==='legacy_monthly_v1'
      && preg_match('/^[0-9]{4}-[0-9]{2}$/D',$claims['period']);
  if(!$isMoscowDay&&!$isLegacyMoscowMonth)return $bad('timezone_period_mismatch');
  // tariffs_v3 is the currently approved daily catalogue. Keep legacy monthly
  // projections readable, but never let a signed current projection revive
  // obsolete monthly limits or disagree with the canonical plan identity.
  if(($claims['quota_scheme']??null)==='tariffs_v3'){
   $plan=$claims['plan'];
   if(!preg_match('/^[a-z0-9_]{1,32}$/D',$plan))return $bad('tariff_plan');
   if($effectivePeriodKind!=='calendar_day_moscow'||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$claims['period']))return $bad('tariff_period');
  }
  if(!is_string($claims['period_start_utc']??null)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/D',$claims['period_start_utc']))return $bad('claims');
  if(!is_string($claims['period_end_utc']??null)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/D',$claims['period_end_utc']))return $bad('claims');
  // Verify UTC wire timestamps against the exact Moscow civil-day or
  // grandfathered civil-month boundaries, never against UTC midnight.
  try{
   $moscow=new DateTimeZone('Europe/Moscow');
   $utc=new DateTimeZone('UTC');
   $monthly=$effectivePeriodKind==='calendar_month_moscow';
   $localStart=DateTimeImmutable::createFromFormat($monthly?'!Y-m':'!Y-m-d',$claims['period'],$moscow);
   $dateErrors=DateTimeImmutable::getLastErrors();
   if(!$localStart||($dateErrors!==false&&($dateErrors['warning_count']>0||$dateErrors['error_count']>0)))return $bad('quota_period');
   $expectedStart=$localStart->setTimezone($utc)->format('Y-m-d\\TH:i:s\\Z');
   $expectedEnd=$localStart->modify($monthly?'+1 month':'+1 day')->setTimezone($utc)->format('Y-m-d\\TH:i:s\\Z');
   if(!hash_equals($expectedStart,$claims['period_start_utc'])||!hash_equals($expectedEnd,$claims['period_end_utc']))return $bad('quota_boundary');
  }catch(Throwable $e){return $bad('quota_period');}
  if(!is_string($claims['policy_version']??null)||$claims['policy_version']===''||strlen($claims['policy_version'])>80)return $bad('claims');
  if(!in_array($effectiveTimezone,array('UTC','Europe/Moscow'),true))return $bad('claims');
  if($effectiveTimezone==='Europe/Moscow'&&str_ends_with((string)$effectivePeriodKind,'_utc'))return $bad('timezone_period_mismatch');
  if($effectiveTimezone==='UTC'&&str_ends_with((string)$effectivePeriodKind,'_moscow'))return $bad('timezone_period_mismatch');
  $now=(int)$now;
  if($now<$claims['issued_at']-self::SKEW)return $bad('not_yet_valid');
  if($now>$claims['expires_at']+self::SKEW)return $bad('expired');
  if($now-$claims['issued_at']>self::TTL+self::SKEW)return $bad('stale');
  // Normalize the public projection to the effective calendar while preserving
  // the signed legacy fields above for older Native plugin versions.
  $claims['period_kind']=$effectivePeriodKind;
  $claims['timezone']=$effectiveTimezone;
  return array('valid'=>true,'reason'=>'','claims'=>$claims);
 }

 private static function public_projection($claims){
  $pending=(($claims['quota_status']??'approved')!=='approved');
  return array(
   'plan'=>(string)$claims['plan'],
   'plan_label'=>isset($claims['plan_label'])&&is_string($claims['plan_label'])?(string)$claims['plan_label']:ucfirst((string)$claims['plan']),
   'limit'=>$pending?null:(int)$claims['limit'],
   'used'=>(int)$claims['used'],
   'reserved'=>(int)$claims['reserved'],
   'remaining'=>$pending?null:(int)$claims['remaining'],
   'period'=>(string)$claims['period'],
   'period_kind'=>(string)$claims['period_kind'],
   'quota_period_kind'=>(string)$claims['quota_period_kind'],
   'quota_timezone'=>(string)$claims['quota_timezone'],
   'quota_scheme'=>(string)$claims['quota_scheme'],
   'quota_status'=>(string)($claims['quota_status']??'approved'),
   'period_start_utc'=>(string)$claims['period_start_utc'],
   'period_end_utc'=>(string)$claims['period_end_utc'],
   'policy_version'=>(string)$claims['policy_version'],
   'timezone'=>(string)$claims['timezone'],
   'issued_at'=>(int)$claims['issued_at'],
   'expires_at'=>(int)$claims['expires_at'],
   'site_url'=>(string)$claims['site_url'],
   'site_id'=>(string)$claims['site_id'],
   'account_id'=>(string)$claims['account_id'],
   'license_id'=>isset($claims['license_id'])?(string)$claims['license_id']:null,
   'license_key_prefix'=>isset($claims['license_key_prefix'])?(string)$claims['license_key_prefix']:null,
   'license_status'=>isset($claims['license_status'])?(string)$claims['license_status']:null,
   'license_activation_limit'=>isset($claims['license_activation_limit'])?(int)$claims['license_activation_limit']:null,
   'license_activations'=>isset($claims['license_activations'])?(int)$claims['license_activations']:null,
   'license_issued_at'=>isset($claims['license_issued_at'])?(int)$claims['license_issued_at']:null,
   'license_expires_at'=>isset($claims['license_expires_at'])?(int)$claims['license_expires_at']:null,
   'site_limit'=>isset($claims['site_limit'])?(int)$claims['site_limit']:null,
   'active_sites'=>isset($claims['active_sites'])?(int)$claims['active_sites']:null,
   'sites_over_limit'=>isset($claims['sites_over_limit'])?(bool)$claims['sites_over_limit']:null,
  );
 }

 private static function cache_key($hash){return self::CACHE_PREFIX.substr((string)$hash,0,32);}

 /** Credentials that negotiated the projection, newest first, own account only. */
 public static function credentials($hash=null){
  if(!is_user_logged_in()||!current_user_can('manage_options')||!class_exists('OAI_Gateway_Pairing'))return array();
  global $wpdb;$prefix=OAI_Gateway_Pairing::CREDENTIAL_PREFIX;
  $names=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 1000",$wpdb->esc_like($prefix).'%'));
  $found=array();
  foreach((array)$names as $name){
   $candidate=substr((string)$name,strlen($prefix));
   if(!preg_match('/^[a-f0-9]{64}$/D',$candidate))continue;
   if($hash!==null&&!hash_equals((string)$hash,$candidate))continue;
   $record=get_option($name,null);
   if(!is_array($record)||(int)($record['user_id']??0)!==get_current_user_id())continue;
   if(($record['usage_projection']??null)!==self::CONTRACT)continue;
   if(!is_string($record['status_key']??null)||!preg_match('/^[a-f0-9]{64}$/D',$record['status_key']))continue;
   if(!is_string($record['signing_public_key']??null)||!is_string($record['signing_key_id']??null))continue;
   $record['hash']=$candidate;
   $found[]=$record;
  }
  usort($found,static function($a,$b){return ((int)($b['created_at']??0))<=>((int)($a['created_at']??0));});
  return $found;
 }

 /** Newest usable pairing for the current administrator, or null. */
 public static function credential($hash=null){
  foreach(self::credentials($hash) as $record)return $record;
  return null;
 }

 /** One authenticated read of this site's projection. Never invents values. */
 public static function fetch($record){
  if(!is_array($record)||!isset($record['hash']))return array('valid'=>false,'reason'=>'unpaired','claims'=>null);
  $site=untrailingslashit(home_url('/'));
  $body=wp_json_encode(array('site_url'=>$site,'status_key'=>(string)$record['status_key'],'native_version'=>defined('OAI_VERSION')?(string)OAI_VERSION:'0.0.0'));
  if(!is_string($body))return array('valid'=>false,'reason'=>'request','claims'=>null);
  $response=wp_remote_post(self::ENDPOINT,array(
   'timeout'=>8,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>16384,
   'headers'=>array('Accept'=>'application/json','Content-Type'=>'application/json'),
   'body'=>$body,
  ));
  if(is_wp_error($response))return array('valid'=>false,'reason'=>'unavailable','claims'=>null);
  $httpStatus=(int)wp_remote_retrieve_response_code($response);
  $decoded=json_decode(wp_remote_retrieve_body($response),true);
  if($httpStatus!==200){
   $reason=is_array($decoded)&&is_string($decoded['error']??null)&&preg_match('/^[a-z0-9_]{1,64}$/D',$decoded['error'])?$decoded['error']:'rejected';
   return array('valid'=>false,'reason'=>$reason==='native_update_required'?'native_update_required':'rejected','claims'=>null);
  }
  $result=self::verify($decoded,array(
   'public_key'=>(string)$record['signing_public_key'],
   'key_id'=>(string)$record['signing_key_id'],
   'site_url'=>$site,
   'account_id'=>(string)($record['account_id']??''),
  ),time());
  return array('valid'=>(bool)$result['valid'],'reason'=>$result['reason'],'claims'=>$result['claims']);
 }

 /** Administrator-facing text for a Cloud activation fault; never echoes the key. */
 private static function license_error_message($reason){
  $messages=array(
   'license_invalid'=>'Ключ не найден. Проверьте ключ и повторите ввод.',
   'license_bound_to_other_account'=>'Ключ уже привязан к другому аккаунту WP AI Admin.',
   'license_revoked'=>'Ключ отозван.',
   'license_suspended'=>'Ключ приостановлен.',
   'license_expired'=>'Срок действия ключа истёк.',
   'license_exhausted'=>'Лимит активаций ключа исчерпан.',
   'license_unavailable'=>'Ключ сейчас недоступен.',
   'license_not_started'=>'Срок действия ключа ещё не начался.',
   'license_activation_limit_reached'=>'Достигнут лимит активаций ключа. Освободите слот в кабинете WP AI Admin.',
   'site_license_denied'=>'Сайт не подтверждён для активации. Переподключите сайт в кабинете WP AI Admin.',
   'site_license_credentials_required'=>'Сервер отклонил запрос активации.',
   'rate_limit_exceeded'=>'Слишком много попыток активации. Повторите через минуту.',
   'account_unavailable'=>'Аккаунт WP AI Admin недоступен.',
  );
  return isset($messages[$reason])?$messages[$reason]:'Не удалось активировать ключ. Код: '.$reason;
 }

 /**
  * Activate a purchased key for this paired site. Cloud derives the account,
  * site and plan; this method never stores the key and never grants an
  * entitlement locally. The signed usage projection is refreshed afterwards
  * and remains the only display authority for plan and quota.
  */
 public static function activate_license($key){
  if(!is_user_logged_in()||!current_user_can('manage_options'))return new WP_Error('oai_license_admin_required','Активировать ключ может только администратор сайта.',array('status'=>403));
  $record=self::credential();
  if(!is_array($record)||empty($record['status_key']))return new WP_Error('oai_license_unpaired','Сначала подключите сайт в кабинете WP AI Admin.',array('status'=>409));
  $key=is_string($key)?trim($key):'';
  if(!preg_match('/^wpai_lic_[A-Za-z0-9_-]{43}$/D',$key))return new WP_Error('oai_license_format','Ключ должен иметь вид wpai_lic_… (52 символа).',array('status'=>400));
  $site=untrailingslashit(home_url('/'));
  $body=wp_json_encode(array('site_url'=>$site,'status_key'=>(string)$record['status_key'],'license_key'=>$key));
  if(!is_string($body))return new WP_Error('oai_license_request','Не удалось подготовить запрос активации.',array('status'=>500));
  $response=wp_remote_post(self::LICENSE_ENDPOINT,array(
   'timeout'=>10,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>16384,
   'headers'=>array('Accept'=>'application/json','Content-Type'=>'application/json'),
   'body'=>$body,
  ));
  if(is_wp_error($response))return new WP_Error('oai_license_unavailable','Сервер WP AI Admin недоступен. Повторите позже.',array('status'=>502));
  $status=(int)wp_remote_retrieve_response_code($response);
  $decoded=json_decode(wp_remote_retrieve_body($response),true);
  if($status!==200){
   $reason=is_array($decoded)&&is_string($decoded['error']??null)&&preg_match('/^[a-z0-9_]{1,64}$/D',$decoded['error'])?$decoded['error']:'rejected';
   return new WP_Error('oai_license_'.$reason,self::license_error_message($reason),array('status'=>$status));
  }
  if(!is_array($decoded)||($decoded['contract']??'')!==self::LICENSE_CONTRACT||($decoded['activated']??false)!==true||!is_array($decoded['license']??null)||!is_string($decoded['site_id']??null)||!preg_match('/^reg_[a-f0-9]{32}$/D',$decoded['site_id'])){
   return new WP_Error('oai_license_response','Сервер вернул неожиданный ответ активации. Обновите данные с сервера.',array('status'=>502));
  }
  $cache=self::refresh($record);
  $projection=is_array($cache)&&!empty($cache['valid'])&&is_array($cache['projection']??null)?$cache['projection']:null;
  return array(
   'activation'=>$decoded,
   'usage_valid'=>$projection!==null,
   'plan'=>$projection['plan']??null,
   'plan_label'=>$projection['plan_label']??null,
   'quota_status'=>$projection['quota_status']??null,
   'quota_pending'=>$projection!==null&&(($projection['quota_status']??'approved')!=='approved'),
  );
 }

 /** Fetch and persist, preserving the last verified projection on failure. */
 public static function refresh($record=null){
  $record=$record?:self::credential();
  if($record===null)return null;
  $key=self::cache_key($record['hash']);
  $previous=get_option($key,null);
  $cache=is_array($previous)?$previous:array();
  $cache+=array('fetched_at'=>0,'verified_at'=>0,'valid'=>false,'reason'=>'', 'projection'=>null,'site_url'=>'','site_id'=>'','account_id'=>'','retry_at'=>0);
  $result=self::fetch($record);
  $cache['fetched_at']=time();
  if(!empty($result['valid'])){
   $claims=$result['claims'];
   $cache['valid']=true;$cache['reason']='';$cache['verified_at']=time();
   $cache['projection']=self::public_projection($claims);
   $cache['site_url']=(string)$claims['site_url'];$cache['site_id']=(string)$claims['site_id'];$cache['account_id']=(string)$claims['account_id'];
   $cache['retry_at']=0;
  }else{
   $cache['valid']=false;$cache['reason']=(string)($result['reason']??'invalid');$cache['retry_at']=time()+self::RETRY;
  }
  update_option($key,$cache,false);
  return $cache;
 }

 public static function forget($record=null){
  $record=$record?:self::credential();
  if($record===null)return false;
  return delete_option(self::cache_key($record['hash']));
 }

 /**
  * Display state: 'verified' (fresh, signed), 'stale' (last signed value older
  * than TTL), 'unknown' (no trusted projection) or 'unpaired'.
  */
 public static function status($refresh=false,$include_local=true){
  $local=array();
  if($include_local&&class_exists('OAI_Quota'))$local=method_exists('OAI_Quota','local_status')?OAI_Quota::local_status():OAI_Quota::status();
  $record=self::credential();
  if($record===null)return array('state'=>'unpaired','available'=>false,'reason'=>'not_paired','projection'=>null,'checked_at'=>0,'account_label'=>'','account_id'=>'','hash'=>'','local'=>$local);
  $key=self::cache_key($record['hash']);
  $cache=get_option($key,null);
  $now=time();
  $stale=!is_array($cache)||$now-(int)($cache['verified_at']??0)>self::TTL;
  if($refresh||($stale&&(int)($cache['retry_at']??0)<=$now)){
   $updated=self::refresh($record);
   if(is_array($updated))$cache=$updated;
  }
  $projection=is_array($cache)&&is_array($cache['projection']??null)?$cache['projection']:null;
  $verified=is_array($cache)&&!empty($cache['valid'])&&$projection!==null;
  $verified_at=is_array($cache)?(int)($cache['verified_at']??0):0;
  if(!$verified)return array('state'=>'unknown','available'=>false,'reason'=>is_array($cache)?(string)($cache['reason']??'invalid'):'missing','projection'=>null,'checked_at'=>$verified_at,'account_label'=>(string)($record['account_label']??''),'account_id'=>(string)($record['account_id']??''),'hash'=>$record['hash'],'local'=>$local);
  $fresh=$now-$verified_at<=self::TTL;
  return array('state'=>$fresh?'verified':'stale','available'=>true,'reason'=>$fresh?'':'stale','projection'=>$projection,'checked_at'=>$verified_at,'account_label'=>(string)($record['account_label']??''),'account_id'=>(string)($record['account_id']??''),'hash'=>$record['hash'],'local'=>$local);
 }
}
