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

 private static function disposable_test_mode(){
  if(getenv('OAI_DISPOSABLE_WP_TEST')!=='1'||!function_exists('home_url'))return false;
  $host=(string)parse_url(home_url(),PHP_URL_HOST);
  return in_array($host,array('localhost','127.0.0.1'),true);
 }
 private static function test_fixture(){
  if(!self::disposable_test_mode())return null;
  $fixture=get_option('oai_test_entitlement',null);
  if(!is_array($fixture)||absint($fixture['user_id']??0)!==absint(get_current_user_id())||($fixture['site_id']??'')!==self::site_id())return null;
  return $fixture;
 }
 private static function cloud_state(){
  if(!class_exists('OAI_Gateway_Pairing')||!OAI_Gateway_Pairing::is_connected())return array('state'=>'unpaired','projection'=>null,'reason'=>'not_paired','checked_at'=>0);
  return class_exists('OAI_Cloud_Usage')?OAI_Cloud_Usage::status(false,false):array('state'=>'unknown','projection'=>null,'reason'=>'projection_unavailable','checked_at'=>0);
 }

 public static function status(){
  $test=self::test_fixture();
  if($test)return array('mode'=>'disposable-test-only','active'=>true,'plan'=>'test','expires_at'=>null,'features'=>array(),'site_id'=>self::site_id(),'license_id'=>null,'source'=>'test','owner_user_id'=>(int)$test['user_id'],'local_valid'=>false,'entitlement_state'=>'test','reason'=>'disposable_test_only');
  $cloud=self::cloud_state();
  $projection=is_array($cloud['projection']??null)?$cloud['projection']:array();
  $licenseStatus=$projection['license_status']??null;
  $licenseExpiry=$projection['license_expires_at']??null;
  $verified=($cloud['state']??'')==='verified'
   && is_string($projection['plan']??null)
   && preg_match('/^[a-z0-9_]{1,32}$/D',$projection['plan'])
   && ($licenseStatus===null||$licenseStatus==='active')
   && ($licenseExpiry===null||(is_int($licenseExpiry)&&$licenseExpiry>time()));
  return array(
   'mode'=>self::MODE,
   'active'=>$verified,
   'plan'=>$verified?(string)$projection['plan']:'unknown',
   'expires_at'=>$verified?$licenseExpiry:null,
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
  if(self::test_fixture())return true;
  if(!class_exists('OAI_Gateway_Pairing')||!OAI_Gateway_Pairing::is_connected())return new WP_Error('oai_cloud_pairing_required','Connect this site to the WP AI Admin Cloud Gateway first',array('status'=>402,'feature'=>$feature));
  $cloud=self::cloud_state();
  $projection=is_array($cloud['projection']??null)?$cloud['projection']:array();
  if(($cloud['state']??'')!=='verified')return new WP_Error('oai_cloud_entitlement_unverified','The server entitlement is unavailable or stale; operations are blocked until it is verified',array('status'=>503,'reason'=>$cloud['reason']??'unknown'));
  $licenseStatus=$projection['license_status']??null;
  $licenseExpiry=$projection['license_expires_at']??null;
  if(!is_string($projection['plan']??null)||!preg_match('/^[a-z0-9_]{1,32}$/D',$projection['plan'])||($licenseStatus!==null&&$licenseStatus!=='active')||($licenseExpiry!==null&&(!is_int($licenseExpiry)||$licenseExpiry<=time())))return new WP_Error('oai_cloud_entitlement_expired','The server entitlement is invalid or expired',array('status'=>402));
  return true;
 }

 /** Isolated permission fixture for disposable localhost CI only; never creates a tariff or quota. */
 public static function activate_local_owner($user_id=0){
  if(!self::disposable_test_mode())return new WP_Error('oai_test_entitlement_forbidden','Local test entitlements are disabled outside disposable localhost CI',array('status'=>403));
  $user_id=absint($user_id?:get_current_user_id());
  if(!$user_id||!user_can($user_id,'manage_options'))return new WP_Error('oai_test_entitlement_forbidden','A disposable site administrator is required',array('status'=>403));
  $fixture=array('user_id'=>$user_id,'site_id'=>self::site_id(),'created_at'=>time());
  update_option('oai_test_entitlement',$fixture,false);
  return array('active'=>true,'mode'=>'disposable-test-only','plan'=>'test');
 }
 public static function deactivate_local_owner(){
  if(!self::disposable_test_mode())return new WP_Error('oai_test_entitlement_forbidden','Local test entitlements are disabled outside disposable localhost CI',array('status'=>403));
  delete_option('oai_test_entitlement');
  return true;
 }
}
