<?php
/** Server-authoritative entitlement/quota facade. No local tariff or meter exists. */
if (!defined('ABSPATH')) exit;

class OAI_Quota {
 private static $central_dispatch_depth=0;

 /**
  * Direct Native MCP may execute only tools absent from the canonical write-tool registry.
  * Cloud Gateway dispatch bypasses this local path and is metered by the server.
  */
 public static function units($tool){
  if(!class_exists('OAI_Platform'))return 1;
  $normalized=str_replace('.','_',strtolower((string)$tool));
  foreach(OAI_Platform::write_tools() as $writeTool){
   if(str_replace('.','_',strtolower((string)$writeTool))===$normalized)return 1;
  }
  return 0;
 }
 public static function plans(){return array();}
 public static function is_engineering_access(){return false;}

 private static function unknown_status($state='unknown',$reason='server_entitlement_unavailable'){
  return array('plan'=>'unknown','label'=>'Тариф не подтверждён сервером','limit'=>null,'used'=>null,'reserved'=>null,'remaining'=>null,'period'=>'','period_key'=>'','reset_at'=>'','source'=>'cloud','state'=>$state,'available'=>false,'reason'=>$reason,'quota_status'=>'unknown','verified_at'=>0,'expires_at'=>0);
 }

 public static function current_plan(){
  $status=self::status();
  return ($status['state']??'')==='verified'&&!empty($status['available'])?(string)$status['plan']:'unknown';
 }

 public static function period_key($plan=null){return (string)(self::status()['period_key']??'');}
 public static function local_status(){return self::unknown_status('unpaired','local_entitlements_disabled');}

 public static function status(){
  if(!class_exists('OAI_Gateway_Pairing')||!OAI_Gateway_Pairing::is_connected())return self::unknown_status('unpaired','not_paired');
  $cloud=class_exists('OAI_Cloud_Usage')?OAI_Cloud_Usage::status(false,false):array('state'=>'unknown','projection'=>null,'reason'=>'projection_unavailable','checked_at'=>0);
  $projection=is_array($cloud['projection']??null)?$cloud['projection']:array();
  $state=(string)($cloud['state']??'unknown');
  $plan=is_string($projection['plan']??null)?sanitize_key($projection['plan']):'';
  if(!in_array($state,array('verified','stale'),true)||$plan===''||!preg_match('/^[a-z0-9_]{1,32}$/D',$plan))return self::unknown_status('unknown',(string)($cloud['reason']??'projection_unavailable'));
  $pending=($projection['quota_status']??'approved')!=='approved';
  $unavailable=$state!=='verified'||$pending;
  return array(
   'plan'=>$plan,
   'label'=>(string)($projection['plan_label']??$plan),
   'limit'=>$unavailable||!isset($projection['limit'])?null:(int)$projection['limit'],
   'used'=>$unavailable?null:(int)($projection['used']??0),
   'reserved'=>$unavailable?null:(int)($projection['reserved']??0),
   'remaining'=>$unavailable||!isset($projection['remaining'])?null:(int)$projection['remaining'],
   'period'=>(string)($projection['period_kind']??''),
   'period_key'=>(string)($projection['period']??''),
   'reset_at'=>(string)($projection['period_end_utc']??''),
   'source'=>'cloud',
   'state'=>$state,
   'available'=>!$unavailable,
   'reason'=>(string)($cloud['reason']??''),
   'quota_status'=>(string)($projection['quota_status']??'approved'),
   'verified_at'=>(int)($cloud['checked_at']??0),
   'expires_at'=>(int)($projection['expires_at']??0)
  );
 }

 public static function usage_events($limit=100){return array();}

 public static function request_key($channel,$request_id,$fingerprint='',$client_id=''){
  return hash('sha256',sanitize_key((string)$channel).'|'.get_current_user_id().'|'.(string)$client_id.'|'.(string)$request_id);
 }
 public static function legacy_request_key($channel,$request_id,$fingerprint=''){
  return hash('sha256',sanitize_key((string)$channel).'|'.get_current_user_id().'|'.(string)$request_id.'|'.(string)$fingerprint);
 }

 /** Local reservations are retired. Only the authenticated Cloud MCP dispatch may execute. */
 public static function consume_request($request_key,$channel='unknown',$amount=1){
  if(self::$central_dispatch_depth>0)return self::status();
  return new WP_Error('oai_cloud_gateway_required','Usage is metered only by the WP AI Admin Cloud Gateway',array('status'=>409));
 }
 public static function run_metered($key,$channel,$fingerprint,$callback,$amount=1,$legacy_key=''){
  if(self::$central_dispatch_depth>0||absint($amount)===0)return $callback();
  return new WP_Error('oai_cloud_gateway_required','Billable operations must be dispatched and metered by the WP AI Admin Cloud Gateway',array('status'=>409));
 }
 public static function without_local_metering($callback){
  if(!class_exists('OAI_MCP')||!OAI_MCP::central_gateway_dispatch_authorized())return new WP_Error('oai_cloud_gateway_required','Only an authenticated Cloud Gateway dispatch may execute Native tools',array('status'=>403));
  self::$central_dispatch_depth++;
  try{return $callback();}finally{self::$central_dispatch_depth--;}
 }

 /** Local quota reconciliation is retired; historical rows are retained but inert. */
 public static function reconcile_request($key,$outcome,$receipt_sha256){
  return new WP_Error('oai_cloud_quota_authority','Local quota history is read-only; usage reconciliation belongs to Cloud',array('status'=>409));
 }
 public static function consume($amount=1){
  return new WP_Error('oai_cloud_quota_authority','Local quota consumption is disabled; the Cloud Gateway is the only usage authority',array('status'=>409));
 }
}
