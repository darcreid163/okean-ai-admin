<?php
/**
 * Server-authoritative licence facade.
 * Native intentionally has no local plan, licence or entitlement fallback.
 */
if (!defined('ABSPATH')) exit;

class OAI_License {
 const MODE='cloud-authoritative';

 public static function site_id(){
  $id=get_option('oai_site_id','');
  if(!$id){$id=wp_generate_uuid4();update_option('oai_site_id',$id,false);}
  return $id;
 }

 private static function cloud_state(){
  if(!class_exists('OAI_Gateway_Pairing')||!OAI_Gateway_Pairing::is_connected())return array('state'=>'unpaired','projection'=>null,'reason'=>'not_paired','checked_at'=>0);
  return class_exists('OAI_Cloud_Usage')?OAI_Cloud_Usage::status(false,false):array('state'=>'unknown','projection'=>null,'reason'=>'projection_unavailable','checked_at'=>0);
 }

 public static function status(){
  $cloud=self::cloud_state();
  $projection=is_array($cloud['projection']??null)?$cloud['projection']:array();
  $verified=($cloud['state']??'')==='verified'
   && is_string($projection['plan']??null)
   && preg_match('/^[a-z0-9_]{1,32}$/D',$projection['plan'])
   && is_int($projection['expires_at']??null)
   && $projection['expires_at']>time();
  return array(
   'mode'=>self::MODE,
   'active'=>$verified,
   'plan'=>$verified?(string)$projection['plan']:'unknown',
   'expires_at'=>$verified?(int)$projection['expires_at']:null,
   'features'=>array(),
   'site_id'=>self::site_id(),
   'license_id'=>$verified?($projection['license_id']??null):null,
   'source'=>'cloud',
   'owner_user_id'=>null,
   'local_valid'=>false,
   'entitlement_state'=>(string)($cloud['state']??'unknown'),
   'reason'=>(string)($cloud['reason']??'')
  );
 }

 public static function user_status(){
  $status=self::status();
  $quota=class_exists('OAI_Quota')?OAI_Quota::status():array('plan'=>'unknown','label'=>'Тариф не подтверждён сервером','state'=>'unknown','available'=>false,'limit'=>null,'used'=>null,'reserved'=>null,'remaining'=>null,'source'=>'cloud');
  $status['plan']=sanitize_key((string)($quota['plan']??'unknown'))?:'unknown';
  $status['plan_label']=(string)($quota['label']??'Тариф не подтверждён сервером');
  $status['entitlement_source']='cloud';
  $status['entitlement_state']=(string)($quota['state']??'unknown');
  $status['quota']=$quota;
  return $status;
 }

 public static function can($feature='mcp'){
  $feature=sanitize_key((string)$feature);
  if(class_exists('OAI_Entitlements')&&!OAI_Entitlements::can($feature))return new WP_Error('oai_feature_unavailable','Feature is not available',array('status'=>403,'feature'=>$feature));
  if(!class_exists('OAI_Gateway_Pairing')||!OAI_Gateway_Pairing::is_connected())return new WP_Error('oai_cloud_pairing_required','Connect this site to the WP AI Admin Cloud Gateway first',array('status'=>402,'feature'=>$feature));
  $cloud=self::cloud_state();
  $projection=is_array($cloud['projection']??null)?$cloud['projection']:array();
  if(($cloud['state']??'')!=='verified')return new WP_Error('oai_cloud_entitlement_unverified','The server entitlement is unavailable or stale; operations are blocked until it is verified',array('status'=>503,'reason'=>$cloud['reason']??'unknown'));
  if(!is_string($projection['plan']??null)||!preg_match('/^[a-z0-9_]{1,32}$/D',$projection['plan'])||!is_int($projection['expires_at']??null)||$projection['expires_at']<=time())return new WP_Error('oai_cloud_entitlement_expired','The server entitlement is invalid or expired',array('status'=>402));
  return true;
 }

 /** Legacy local licence writers are intentionally disabled; they never grant access. */
 public static function set_local_license(array $data){
  return new WP_Error('oai_local_entitlements_disabled','Local licences and tariff changes are disabled. Use the WP AI Admin Cloud account.',array('status'=>409));
 }
 public static function activate_local_owner($user_id=0){
  return new WP_Error('oai_local_entitlements_disabled','A Local Owner licence can no longer be issued. Connect through the WP AI Admin Cloud Gateway.',array('status'=>409));
 }
 public static function deactivate_local_owner(){
  return new WP_Error('oai_local_entitlements_disabled','Local licence management is disabled; server licences are managed in the Cloud account.',array('status'=>409));
 }
}
