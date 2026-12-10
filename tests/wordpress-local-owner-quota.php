<?php
/**
 * Disposable WordPress acceptance: no standalone/local tariff or Local Owner licence.
 * OAI_DISPOSABLE_WP_TEST=1 wp eval-file tests/wordpress-local-owner-quota.php
 */
if (!defined('WP_CLI') || !WP_CLI || getenv('OAI_DISPOSABLE_WP_TEST') !== '1' || !defined('OAI_DB_VERSION') || OAI_DB_VERSION < 25) {
    throw new RuntimeException('Disposable WP-CLI, explicit test opt-in and Native DB schema 25 required');
}
$assert=static function(bool $condition,string $message):void{
    if(!$condition)throw new RuntimeException('Server-only quota acceptance failed: '.$message);
};
if(!class_exists('OAI_Quota')||!class_exists('OAI_License')||!class_exists('OAI_Gateway_Pairing'))throw new RuntimeException('Native quota, licence and pairing classes must be loaded');
$assert(!OAI_Gateway_Pairing::is_connected(),'fixture must begin unpaired');
$admins=get_users(array('role'=>'administrator','number'=>1,'fields'=>'ID'));
$adminId=isset($admins[0])?absint($admins[0]):0;
$assert($adminId>0,'disposable site administrator not found');
wp_set_current_user($adminId);

$previousLicense=get_option('oai_license',null);
$previousPlan=get_option('oai_plan',null);
$previousEnabled=get_option('oai_mcp_enabled',null);
try{
    update_option('oai_plan','businesspro',false);
    update_option('oai_license',array('mode'=>'local-owner','active'=>true,'plan'=>'businesspro','owner_user_id'=>$adminId,'signature'=>'forged-local-license'),false);
    $assert(OAI_Quota::plans()===array(),'Native tariff catalogue must be empty');
    $assert(OAI_Quota::current_plan()==='unknown','local PRO++ option must not become an active plan');
    $status=OAI_Quota::status();
    $assert($status['limit']===null&&$status['remaining']===null&&$status['plan']==='unknown','unpaired quota must remain unknown with null balances');
    $assert(OAI_License::status()['active']===false,'forged Local Owner licence must not activate');
    $testFixture=OAI_License::activate_local_owner($adminId);
    $assert(!is_wp_error($testFixture)&&($testFixture['mode']??'')==='disposable-test-only','Explicit localhost CI permission fixture must be available');
    $assert(OAI_License::status()['source']==='test'&&OAI_License::status()['active']===true,'Disposable test fixture must not be confused with a Cloud licence');
    $assert(OAI_Quota::current_plan()==='unknown'&&OAI_Quota::status()['limit']===null,'Disposable permission fixture must not create a local tariff or quota');
    $assert(OAI_License::deactivate_local_owner()===true,'Disposable test fixture cleanup failed');
    $assert(is_wp_error(OAI_License::can('mcp_apply')),'unpaired write permission must be rejected');
    $executed=false;
    $result=OAI_Quota::run_metered('a'.str_repeat('0',63),'local-owner-acceptance',hash('sha256','local-action'),static function()use(&$executed){$executed=true;return true;},1);
    $assert(is_wp_error($result)&&$executed===false,'local billable action must be rejected before dispatch');
    $assert(is_wp_error(OAI_Quota::consume(1)),'local quota consumption must be disabled');
    echo "PASS: Native has no local tariff fallback; forged Local Owner/PRO++ options cannot grant quota or execute billable actions\n";
}finally{
    if($previousLicense===null)delete_option('oai_license');else update_option('oai_license',$previousLicense,false);
    if($previousPlan===null)delete_option('oai_plan');else update_option('oai_plan',$previousPlan,false);
    if($previousEnabled===null)delete_option('oai_mcp_enabled');else update_option('oai_mcp_enabled',$previousEnabled,false);
}
