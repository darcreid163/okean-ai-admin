<?php
/**
 * Server-authoritative licence facade.
 * Native intentionally has no local plan, licence or entitlement fallback.
 */
if (!defined('ABSPATH')) exit;

class OAI_License {
 const MODE='cloud-authoritative';
 private static $disposable_test_user=0;

 public static function site_id(){
  $id=get_option('oai_site_id','');
  if(!$id){$id=wp_generate_uuid4();update_option('oai_site_id',$id,false);}
  return $id;
 }

 private static function cloud_state(){
  if(!class_exists('OAI_Gateway_Pairing')||!OAI_Gateway_Pairing::is_connected())return array('state'=>'unpaired','projection'=>null,'reason'=>'not_paired','checked_at'=>0);
  return class_exists('OAI_Cloud_Usage')?OAI_Cloud_Usage::status(false,false):array('state'=>'unknown','projection'=>null,'reason'=>'projection_unavailable','checked_at'=>0);
 }

 /** A narrowly scoped feature-only fixture for disposable localhost WP-CLI tests. */
 private static function disposable_test_allowed(){
  if(!defined('WP_CLI')||!WP_CLI||getenv('OAI_DISPOSABLE_WP_TEST')!=='1'||!function_exists('current_user_can')||!current_user_can('manage_options'))return false;
  $host=(string)parse_url(home_url('/'),PHP_URL_HOST);
  return in_array(strtolower($host),array('localhost','127.0.0.1','::1'),true);
 }

 private static function valid_cloud_entitlement($projection){
  if(!is_array($projection))return false;
  if(!is_string($projection['plan']??null)||!preg_match('/^[a-z0-9_]{1,32}$/D',$projection['plan']))return false;
  if(!is_int($projection['expires_at']??null)||$projection['expires_at']<=time())return false;
  if(($projection['license_status']??'')!=='active')return false;
  $licenseExpiry=$projection['license_expires_at']??null;
  return $licenseExpiry===null||(is_int($licenseExpiry)&&$licenseExpiry>time());
 }

 public static function status(){
  if(self::$disposable_test_user>0&&self::disposable_test_allowed()&&self::$disposable_test_user===get_current_user_id()){
   return array('mode'=>'disposable-test-only','active'=>true,'plan'=>'unknown','expires_at'=>null,'features'=>array(),'site_id'=>self::site_id(),'license_id'=>null,'source'=>'test','owner_user_id'=>self::$disposable_test_user,'local_valid'=>false,'entitlement_state'=>'test');
  }
  $cloud=self::cloud_state();
  $projection=is_array($cloud['projection']??null)?$cloud['projection']:array();
  $verified=($cloud['state']??'')==='verified'&&self::valid_cloud_entitlement($projection);
  return array(
   'mode'=>self::MODE,
   'active'=>$verified,
   'plan'=>$verified?(string)$projection['plan']:'unknown',
   // This is the actual licence expiry, not the short-lived signed projection expiry.
   'expires_at'=>$verified?($projection['license_expires_at']??null):null,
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
  $status['entitlement_source']=(string)($quota['source']??'cloud');
  $status['entitlement_state']=(string)($quota['state']??'unknown');
  $status['quota']=$quota;
  return $status;
 }

 public static function can($feature='mcp'){
  $feature=sanitize_key((string)$feature);
  // Cloud Gateway already checked account, entitlement, site ownership and quota.
  if(class_exists('OAI_MCP')&&OAI_MCP::central_gateway_dispatch_authorized())return true;
  if(class_exists('OAI_Entitlements')&&!OAI_Entitlements::can($feature))return new WP_Error('oai_feature_unavailable','Feature is not available',array('status'=>403,'feature'=>$feature));
  if(self::$disposable_test_user>0&&self::disposable_test_allowed()&&self::$disposable_test_user===get_current_user_id())return true;
  if(!class_exists('OAI_Gateway_Pairing')||!OAI_Gateway_Pairing::is_connected())return new WP_Error('oai_cloud_pairing_required','Connect this site to the WP AI Admin Cloud Gateway first',array('status'=>402,'feature'=>$feature));
  $cloud=self::cloud_state();
  $projection=is_array($cloud['projection']??null)?$cloud['projection']:array();
  if(($cloud['state']??'')!=='verified')return new WP_Error('oai_cloud_entitlement_unverified','The server entitlement is unavailable or stale; operations are blocked until it is verified',array('status'=>503,'reason'=>$cloud['reason']??'unknown'));
  if(!self::valid_cloud_entitlement($projection))return new WP_Error('oai_cloud_entitlement_expired','The server entitlement is invalid, inactive or expired',array('status'=>402));
  return true;
 }

 /** Test-only feature fixture; it never creates a plan, quota or licence record. */
 public static function activate_local_owner($user_id=0){
  if(!self::disposable_test_allowed())return new WP_Error('oai_local_entitlements_disabled','Local licences are disabled outside explicitly opted-in disposable localhost tests',array('status'=>403));
  $userId=absint($user_id?:get_current_user_id());
  if(!$userId||$userId!==get_current_user_id()||!user_can($userId,'manage_options'))return new WP_Error('oai_test_fixture_forbidden','Disposable test fixture must belong to the current administrator',array('status'=>403));
  self::$disposable_test_user=$userId;
  return array('mode'=>'disposable-test-only','active'=>true,'plan'=>'unknown','source'=>'test');
 }

 public static function deactivate_local_owner(){
  if(!self::disposable_test_allowed())return new WP_Error('oai_local_entitlements_disabled','Local licence management is disabled outside disposable localhost tests',array('status'=>403));
  self::$disposable_test_user=0;
  return true;
 }
}
