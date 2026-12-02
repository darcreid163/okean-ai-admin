<?php
/** Okean AI Admin plan quota. */
if (!defined('ABSPATH')) exit;

class OAI_Quota {
 private const DISPATCH_LEASE_SECONDS=300;
 private static $metered_depth=0;
 private static $transactional_storage_checked=false;
 private static $transaction_dbh=null;
 private const FREE_TOOLS=array('operation_get','operation_status','operation_verify','operation_proof','operation_preview_link','operation_get_receipt','operation_diff','operation_rollback','verify_operation','proof_operation','preview_get','batch_receipt','batch_proof','batch_status','batch_list','batch_rollback');

 public static function units($tool){return in_array(str_replace('.','_',strtolower((string)$tool)),self::FREE_TOOLS,true)?0:1;}

 public const PLANS=array(
  'free'=>array('label'=>'Free','limit'=>50,'period'=>'day'),
  'daily'=>array('label'=>'Daily','limit'=>500,'period'=>'day'),
  'pro'=>array('label'=>'Pro','limit'=>2000,'period'=>'day'),
  'business'=>array('label'=>'PRO+','limit'=>5000,'period'=>'day'),
  'businesspro'=>array('label'=>'PRO++','limit'=>10000,'period'=>'day'),
 );

 public static function plans(){return self::PLANS;}

 public static function usage_events($limit=100){
  global $wpdb; $limit=max(1,min(500,absint($limit))); $table=OAI_DB::quota_events_table();
  return $wpdb->get_results($wpdb->prepare('SELECT request_key,channel,units,state,reserved_units,created_at FROM '.$table.' ORDER BY created_at DESC,request_key DESC LIMIT %d',$limit),ARRAY_A);
 }

 /** @deprecated Local Owner is the Free plan; it never bypasses metering. */
 public static function is_engineering_access(){return false;}

 /** Local options and Local Owner metadata are never quota authorities. */
 private static function local_plan(){return 'unknown';}

 /** Current paid plan for paired sites is derived only from a verified Cloud projection. */
 public static function current_plan(){
  $paired=class_exists('OAI_Gateway_Pairing')&&OAI_Gateway_Pairing::is_connected();
  if($paired){
   if(!class_exists('OAI_Cloud_Usage'))return 'unknown';
   $cloud=OAI_Cloud_Usage::status(false,false);
   $projection=is_array($cloud['projection']??null)?$cloud['projection']:array();
   $plan=sanitize_key((string)($projection['plan']??''));
   return in_array($cloud['state']??'',['verified','stale'],true)&&isset(self::PLANS[$plan])?$plan:'unknown';
  }
  // An unpaired installation has no entitlement until the Cloud Gateway
  // provisions and signs one. Never infer Free (or a paid plan) locally.
  return 'unknown';
 }

 public static function period_key($plan=null){
  $plan=$plan?:self::current_plan();
  $period=self::PLANS[$plan]['period']??'day';
  // Daily tariff accounting is UTC in the Cloud catalogue; standalone Free
  // uses the same boundary so the 50/day limit cannot drift by site timezone.
  $now=time();
  return $period==='day'?gmdate('Y-m-d',$now):gmdate('Y-m',$now);
 }

 public static function local_status(){
  return array('plan'=>'unknown','label'=>'Тариф не подтверждён сервером','limit'=>null,'used'=>null,'reserved'=>null,'remaining'=>null,'period'=>'','period_key'=>'','reset_at'=>'','source'=>'cloud','state'=>'unpaired','available'=>false,'reason'=>'cloud_pairing_required','quota_status'=>'unknown','verified_at'=>0,'expires_at'=>0);
 }

 public static function status(){
  $paired=class_exists('OAI_Gateway_Pairing')&&OAI_Gateway_Pairing::is_connected();
  if($paired){
   $cloud=class_exists('OAI_Cloud_Usage')?OAI_Cloud_Usage::status(false,false):array('state'=>'unknown','projection'=>null,'reason'=>'projection_unavailable');
   $projection=is_array($cloud['projection']??null)?$cloud['projection']:array();
   $plan=sanitize_key((string)($projection['plan']??''));
   if(in_array($cloud['state']??'',['verified','stale'],true)&&isset(self::PLANS[$plan])){
    $cfg=self::PLANS[$plan];
    return array('plan'=>$plan,'label'=>(string)($projection['plan_label']??$cfg['label']),'limit'=>isset($projection['limit'])?(int)$projection['limit']:null,'used'=>(int)($projection['used']??0),'reserved'=>(int)($projection['reserved']??0),'remaining'=>isset($projection['remaining'])?(int)$projection['remaining']:null,'period'=>(string)($projection['period_kind']??'calendar_day_utc'),'period_key'=>(string)($projection['period']??''),'reset_at'=>(string)($projection['period_end_utc']??''),'source'=>'cloud','state'=>(string)$cloud['state'],'available'=>true,'reason'=>(string)($cloud['reason']??''),'quota_status'=>(string)($projection['quota_status']??'approved'),'verified_at'=>(int)($cloud['checked_at']??0),'expires_at'=>(int)($projection['expires_at']??0));
   }
   return array('plan'=>'unknown','label'=>'Тариф не подтверждён сервером','limit'=>null,'used'=>null,'reserved'=>null,'remaining'=>null,'period'=>'','period_key'=>'','reset_at'=>'','source'=>'cloud','state'=>'unknown','available'=>false,'reason'=>(string)($cloud['reason']??'projection_unavailable'),'quota_status'=>'unknown','verified_at'=>(int)($cloud['checked_at']??0),'expires_at'=>0);
  }
  // No local counter, option or Local Owner licence may provide a quota.
  return self::local_status();
 }

 private static function public_status($plan){
  global $wpdb;
  $cfg=self::PLANS[$plan]??self::PLANS['free'];
  $period=self::period_key($plan);
  $row=$wpdb->get_row($wpdb->prepare(
   'SELECT used,reserved FROM '.OAI_DB::quota_table().' WHERE plan=%s AND period_key=%s',
   $plan,$period
  ),ARRAY_A);
  $used=$row?(int)$row['used']:0;
  $reserved=$row?(int)($row['reserved']??0):0;
  return array(
   'plan'=>$plan,
   'label'=>$cfg['label'],
   'limit'=>(int)$cfg['limit'],
   'used'=>$used,
   'reserved'=>$reserved,
   'remaining'=>max(0,(int)$cfg['limit']-$used-$reserved),
   'period'=>$cfg['period'],
   'period_key'=>$period,
   'reset_at'=>self::reset_at($cfg['period']),
  );
 }

 public static function request_key($channel,$request_id,$fingerprint='',$client_id=''){
  $uid=get_current_user_id();
  $channel=sanitize_key((string)$channel);
  $request_id=(string)$request_id;
  $fingerprint=(string)$fingerprint;
  // Bind the logical ID independently of its payload: changed arguments must
  // conflict, rather than silently becoming another billable execution.
  return hash('sha256',$channel.'|'.$uid.'|'.(string)$client_id.'|'.$request_id);
 }
 public static function legacy_request_key($channel,$request_id,$fingerprint=''){
  return hash('sha256',sanitize_key((string)$channel).'|'.get_current_user_id().'|'.(string)$request_id.'|'.(string)$fingerprint);
 }

 public static function consume_request($request_key,$channel='unknown',$amount=1){
  if(self::$metered_depth>0)return self::status();
  if((string)$request_key==='')return self::consume($amount);
  $reservation=self::reserve($request_key,$channel,max(1,absint($amount)),hash('sha256',(string)$request_key));
  if(is_wp_error($reservation))return $reservation;
  if(empty($reservation['replayed'])){
   $settled=self::settle($request_key,'succeeded');if(is_wp_error($settled))return $settled;
  }
  return self::status();
 }

 /** Business receipts contain only state/units/fingerprint, never tool output. */
 public static function run_metered($key,$channel,$fingerprint,$callback,$amount=1,$legacy_key=''){
  if(self::$metered_depth>0 || $amount===0)return self::without_local_metering($callback);
  $r=self::reserve($key,$channel,max(1,absint($amount)),hash('sha256',(string)$fingerprint),$legacy_key);
  if(is_wp_error($r))return $r;
  if(!empty($r['replayed']))return array('_oai_quota_replay'=>true,'state'=>$r['state'],'charged_units'=>0,'original_output_retained'=>false);
  try{$result=self::without_local_metering($callback);}
  catch(Throwable $e){self::settle($key,'uncertain');return self::pending_error();}
  $ok=self::successful_result($result);
  $settled=self::settle($key,$ok?'succeeded':'failed');
  return is_wp_error($settled)?$settled:$result;
 }

 private static function successful_result($result){
  if($result===false||$result===null)return false;
  // One shared, enumerable failure contract for the local meter and the MCP
  // transport (#136): a business failure must never settle as succeeded.
  return !OAI_Errors::failed($result);
 }

 public static function without_local_metering($callback){
  self::$metered_depth++;
  try{return $callback();}finally{self::$metered_depth--;}
 }

 private static function pending_error(){return new WP_Error('oai_quota_outcome_pending','The original request needs evidence-based reconciliation; do not repeat it with a new ID',array('status'=>409));}

 /** wpdb retries a lost connection outside the original transaction. Never
  * allow that retry for quota writes: keep one captured mysqli connection. */
 private static function raw_query($sql){
  global $wpdb;
  if($wpdb->dbh!==self::$transaction_dbh)throw new RuntimeException('Quota connection changed');
  $sql=apply_filters('query',$sql);
  if(!$sql || $wpdb->dbh!==self::$transaction_dbh)throw new RuntimeException('Quota connection changed');
  $result=mysqli_query(self::$transaction_dbh,$sql);
  if($result===false)throw new RuntimeException('Quota storage unavailable');
  return $result;
 }
 private static function query($sql){
  global $wpdb;
  if(self::$transaction_dbh!==null){
   $result=self::raw_query($sql);
   if($result instanceof mysqli_result)$result->free();
   return mysqli_affected_rows(self::$transaction_dbh);
  }
  $n=$wpdb->query($sql);if($n===false)throw new RuntimeException('Quota storage unavailable');return $n;
 }
 private static function row($sql){
  global $wpdb;
  if(self::$transaction_dbh===null)return $wpdb->get_row($sql,ARRAY_A);
  $result=self::raw_query($sql);
  if(!($result instanceof mysqli_result))throw new RuntimeException('Quota row unavailable');
  try{return $result->fetch_assoc();}finally{$result->free();}
 }

 private static function transaction($callback){
  global $wpdb;
  // Row locks/rollback must not be simulated on a nontransactional WP table.
  if(!self::$transactional_storage_checked){
   $n=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (%s,%s) AND ENGINE='InnoDB'",OAI_DB::quota_table(),OAI_DB::quota_events_table()));
   if((int)$n!==2)return new WP_Error('oai_quota_storage','Transactional quota storage is required',array('status'=>503));
   self::$transactional_storage_checked=true;
  }
  // WordPress/drop-ins must provide a real mysqli connection. The standalone
  // non-WordPress fixture retains its small adapter; no production PDO fallback.
  if(class_exists('wpdb',false)){
   if(!($wpdb->dbh instanceof mysqli))return new WP_Error('oai_quota_storage','Transactional mysqli quota storage is required',array('status'=>503));
   self::$transaction_dbh=$wpdb->dbh;
  }
  try{
   self::query('START TRANSACTION');$result=$callback();self::query('COMMIT');return $result;
  }catch(Throwable $e){
   try{self::query('ROLLBACK');}catch(Throwable $ignored){}
   return new WP_Error('oai_quota_storage','Quota storage could not confirm the outcome; do not redispatch',array('status'=>503));
  }finally{self::$transaction_dbh=null;}
 }

 private static function reserve($key,$channel,$amount,$fingerprint,$legacy_key=''){
  if(class_exists('OAI_Gateway_Pairing')&&OAI_Gateway_Pairing::is_connected())return new WP_Error('oai_cloud_quota_authority','Paired sites must use the centrally metered Cloud Gateway; local quota writes are disabled',array('status'=>409));
  if(!preg_match('/^[a-f0-9]{64}$/D',(string)$key))return new WP_Error('oai_quota_request','A stable request key is required',array('status'=>400));
  return self::transaction(function()use($key,$channel,$amount,$fingerprint,$legacy_key){
   global $wpdb;$s=self::status();
   if(empty($s['available'])||!is_int($s['limit']??null)||$s['limit']<1)return new WP_Error('oai_cloud_entitlement_required','A verified server entitlement is required before billable actions',array('status'=>503,'reason'=>$s['reason']??'entitlement_unavailable'));
   $usage=OAI_DB::quota_table();$events=OAI_DB::quota_events_table();$at=current_time('mysql',true);
   self::query($wpdb->prepare('INSERT INTO '.$usage.' (plan,period_key,used,reserved,updated_at) VALUES (%s,%s,0,0,%s) ON DUPLICATE KEY UPDATE updated_at=updated_at',$s['plan'],$s['period_key'],$at));
   $balance=self::row($wpdb->prepare('SELECT used,reserved FROM '.$usage.' WHERE plan=%s AND period_key=%s FOR UPDATE',$s['plan'],$s['period_key']));
   if(!is_array($balance))throw new RuntimeException('Quota balance missing');
   $previous=self::row($wpdb->prepare('SELECT * FROM '.$events.' WHERE request_key=%s FOR UPDATE',$key));
   if($previous){
    if(($previous['fingerprint']??'')!==''&&!hash_equals($previous['fingerprint'],$fingerprint))return new WP_Error('oai_quota_idempotency_conflict','Request ID is already bound to different arguments',array('status'=>409));
    if(!in_array($previous['state'],array('succeeded','failed'),true))return self::pending_error();
    return array('replayed'=>true,'state'=>$previous['state'],'units'=>(int)$previous['units']);
   }
   // Bridge a matching v23 receipt before testing capacity. No balance reset
   // and no second debit when a client retries across the schema upgrade.
   if(preg_match('/^[a-f0-9]{64}$/D',(string)$legacy_key)){
    $legacy=self::row($wpdb->prepare('SELECT * FROM '.$events.' WHERE request_key=%s FOR UPDATE',$legacy_key));
    if($legacy && $legacy['state']==='succeeded'){
     self::query($wpdb->prepare('INSERT INTO '.$events.' (request_key,channel,units,state,reserved_units,plan,period_key,fingerprint,created_at,updated_at) VALUES (%s,%s,0,%s,0,%s,%s,%s,%s,%s)',$key,sanitize_key((string)$channel),'succeeded',$s['plan'],$s['period_key'],$fingerprint,$at,$at));
     return array('replayed'=>true,'state'=>'succeeded','units'=>(int)$legacy['units']);
    }
   }
   if((int)$balance['used']+(int)$balance['reserved']+$amount>$s['limit'])return new WP_Error('oai_quota_exceeded','Лимит запросов текущего периода исчерпан',array('status'=>429,'limit'=>$s['limit'],'used'=>(int)$balance['used'],'reserved'=>(int)$balance['reserved']));
   if(self::query($wpdb->prepare('UPDATE '.$usage.' SET reserved=reserved+%d,updated_at=%s WHERE plan=%s AND period_key=%s',$amount,$at,$s['plan'],$s['period_key']))!==1)throw new RuntimeException('Quota reservation missing');
   self::query($wpdb->prepare('INSERT INTO '.$events.' (request_key,channel,units,state,reserved_units,plan,period_key,fingerprint,created_at,updated_at) VALUES (%s,%s,0,%s,%d,%s,%s,%s,%s,%s)',$key,sanitize_key((string)$channel),'dispatching',$amount,$s['plan'],$s['period_key'],$fingerprint,$at,$at));
   return array('replayed'=>false);
  });
 }

 private static function settle($key,$state,$operator=false,$evidence=''){
  return self::transaction(function()use($key,$state,$operator,$evidence){
   global $wpdb;$events=OAI_DB::quota_events_table();$usage=OAI_DB::quota_table();
   $hint=self::row($wpdb->prepare('SELECT plan,period_key FROM '.$events.' WHERE request_key=%s',$key));
   if(!$hint)throw new RuntimeException('Quota receipt missing');
   $balance=self::row($wpdb->prepare('SELECT used,reserved FROM '.$usage.' WHERE plan=%s AND period_key=%s FOR UPDATE',$hint['plan'],$hint['period_key']));
   $row=self::row($wpdb->prepare('SELECT * FROM '.$events.' WHERE request_key=%s FOR UPDATE',$key));
   if(!$balance||!$row)throw new RuntimeException('Quota reservation missing');
   $expired=$row['state']==='dispatching' && strtotime((string)$row['updated_at'].' UTC')+self::DISPATCH_LEASE_SECONDS<=time();
   if($operator){if($row['state']!=='uncertain'&&!$expired)return self::pending_error();}
   elseif($row['state']!=='dispatching')return self::pending_error();
   $at=current_time('mysql',true);
   if($state==='uncertain'){
    self::query($wpdb->prepare('UPDATE '.$events.' SET state=%s,updated_at=%s WHERE request_key=%s','uncertain',$at,$key));return true;
   }
   $reserved=(int)$row['reserved_units'];$charged=$state==='succeeded'?$reserved:0;
   if(self::query($wpdb->prepare('UPDATE '.$usage.' SET reserved=reserved-%d,used=used+%d,updated_at=%s WHERE plan=%s AND period_key=%s AND reserved>=%d',$reserved,$charged,$at,$row['plan'],$row['period_key'],$reserved))!==1)throw new RuntimeException('Invalid quota reservation');
   self::query($wpdb->prepare('UPDATE '.$events.' SET state=%s,units=%d,reserved_units=0,evidence_sha256=%s,updated_at=%s WHERE request_key=%s',$state,$charged,$evidence,$at,$key));return true;
  });
 }

 /** Server-side administrator/CLI recovery only; not exposed as a model tool. */
 public static function reconcile_request($key,$outcome,$receipt_sha256){
  if(!current_user_can('manage_options')||!in_array($outcome,array('succeeded','failed'),true)||!preg_match('/^[a-f0-9]{64}$/D',(string)$receipt_sha256))return new WP_Error('oai_quota_reconcile','Administrator and independent receipt evidence required',array('status'=>403));
  return self::settle($key,$outcome,true,$receipt_sha256);
 }

 public static function consume($amount=1){
  if(self::$metered_depth>0)return self::status();
  if(class_exists('OAI_Gateway_Pairing')&&OAI_Gateway_Pairing::is_connected())return new WP_Error('oai_cloud_quota_authority','Paired sites must use the centrally metered Cloud Gateway; local quota writes are disabled',array('status'=>409));

  global $wpdb;
  $amount=max(1,absint($amount));
  $s=self::status();
  if(empty($s['available'])||!is_int($s['limit']??null)||$s['limit']<1)return new WP_Error('oai_cloud_entitlement_required','A verified server entitlement is required before billable actions',array('status'=>503,'reason'=>$s['reason']??'entitlement_unavailable'));
  if($s['used']+$s['reserved']+$amount>$s['limit']){
   return new WP_Error('oai_quota_exceeded','Лимит запросов текущего периода исчерпан',array(
    'status'=>429,'limit'=>$s['limit'],'used'=>$s['used'],
    'remaining'=>$s['remaining'],'reset_at'=>$s['reset_at']
   ));
  }

  $table=OAI_DB::quota_table();
  $wpdb->query($wpdb->prepare(
   'INSERT IGNORE INTO '.$table.' (plan,period_key,used,updated_at) VALUES (%s,%s,0,%s)',
   $s['plan'],$s['period_key'],current_time('mysql',true)
  ));
  $updated=$wpdb->query($wpdb->prepare(
   'UPDATE '.$table.' SET used=used+%d, updated_at=%s WHERE plan=%s AND period_key=%s AND used+reserved+%d<=%d',
   $amount,current_time('mysql',true),$s['plan'],$s['period_key'],$amount,$s['limit']
  ));
  if($updated!==1){
   $latest=self::status();
   return new WP_Error('oai_quota_exceeded','Лимит запросов текущего периода исчерпан',array(
    'status'=>429,'limit'=>$latest['limit'],'used'=>$latest['used'],
    'remaining'=>$latest['remaining'],'reset_at'=>$latest['reset_at']
   ));
  }
  return self::status();
 }

 private static function reset_at($period){
  $utc=(new DateTimeImmutable('@'.time()))->setTimezone(new DateTimeZone('UTC'));
  $next=$period==='day'
   ?$utc->modify('tomorrow')->setTime(0,0,0)
   :$utc->modify('first day of next month')->setTime(0,0,0);
  return $next->format(DateTimeInterface::ATOM);
 }
}

