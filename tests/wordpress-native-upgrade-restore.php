<?php
// WP-CLI eval-file uses eval(); no strict_types declaration here.
if (!defined('WP_CLI') || !WP_CLI || getenv('OAI_DISPOSABLE_WP_TEST')!=='1') {
    throw new RuntimeException('Disposable WP-CLI opt-in required');
}
$phase=getenv('WPAI_UPGRADE_PHASE');
$snapshot=getenv('WPAI_UPGRADE_SNAPSHOT');
if (!in_array($phase,['seed','upgraded','repeat','restored','upgraded-again'],true) || !$snapshot) {
    throw new RuntimeException('Explicit acceptance phase and snapshot path required');
}
global $wpdb;
function nativeRestoreAssert($ok,$message) { if (!$ok) throw new RuntimeException($message); }
wp_set_current_user(1);
nativeRestoreAssert(current_user_can('manage_options'),'Disposable administrator missing');
$token='oai_pair_'.rtrim(strtr(base64_encode(hash('sha256','wpai-upgrade-pairing-token-fixture',true)),'+/','-_'),'=');
$oauthToken='synthetic-upgrade-oauth-access';
$pairCredentialOption=OAI_Gateway_Pairing::CREDENTIAL_PREFIX.hash('sha256',$token);
$pairKeys=sodium_crypto_sign_seed_keypair(hash('sha256','wpai-upgrade-pairing-signing-seed',true));$pairPublic=sodium_crypto_sign_publickey($pairKeys);
$pairPublicEncoded=rtrim(strtr(base64_encode($pairPublic),'+/','-_'),'=');
$pairKeyId=substr(hash('sha256',$pairPublic),0,16);
$legacyOauthTables=[
    $wpdb->prefix.'oai_oauth_clients',
    $wpdb->prefix.'oai_oauth_registry',
    $wpdb->prefix.'oai_oauth_codes',
    $wpdb->prefix.'oai_oauth_tokens'
];
$tables=[OAI_DB::table()];
$options=['oai_site_id','oai_installation_id','oai_mcp_enabled','oai_mcp_token_hash','oai_oauth_schema_version','oai_native_auth_cutover_v1','oai_native_mcp_toggle_retired_v1','oai_license','oai_bearer_token','oai_api_token','oai_bearer_token_hash','oai_bearer_user_id','oai_gateway_active_credential_hash','oai_gateway_paired',$pairCredentialOption,'wpai_upgrade_sentinel'];
if (!class_exists('OAI_DB') || !defined('OAI_VERSION')) {
    throw new RuntimeException('Native bootstrap classes are unavailable in upgrade phase '.$phase.'; active_plugins='.wp_json_encode((array)get_option('active_plugins',array())).'; plugin_file='.realpath(WP_PLUGIN_DIR.'/okean-ai-admin/okean-ai-admin.php'));
}
$now=gmdate('Y-m-d H:i:s');
if ($phase==='seed') {
    nativeRestoreAssert(OAI_VERSION==='2.1.14' && (int)get_option('oai_db_version')===23,'Historical code/schema not installed');
    nativeRestoreAssert(class_exists('OAI_MCP_OAuth'),'Historical Native OAuth class missing from 2.1.14 baseline');
    OAI_Platform::site_id(); OAI_Platform::installation_id();
    $license=OAI_License::activate_local_owner(1);
    nativeRestoreAssert(!is_wp_error($license),'Cannot seed historical local licence fixture');
    update_option('oai_mcp_enabled',true,false);
    update_option('oai_mcp_token_hash',hash('sha256','synthetic-manual-upgrade-token'),false);
    $legacyBearer='wpai_legacy_upgrade_bearer_'.str_repeat('b',32);
    update_option('oai_bearer_token',$legacyBearer,false);
    update_option('oai_bearer_token_hash',hash('sha256',$legacyBearer),false);
    update_option('oai_bearer_user_id',1,false);
    update_option($pairCredentialOption,['user_id'=>1,'account_id'=>'1','account_label'=>'Synthetic upgrade owner','site_url'=>untrailingslashit(home_url('/')),'created_at'=>time(),'signing_public_key'=>$pairPublicEncoded,'signing_key_id'=>$pairKeyId,'usage_projection'=>'wpai-site-usage-v1','status_key'=>hash('sha256','synthetic-upgrade-status-key')],false);
    update_option('oai_gateway_active_credential_hash',hash('sha256',$token),false);
    update_option('oai_gateway_paired',1,false);
    update_option('wpai_upgrade_sentinel','before-upgrade',false);
    $client='synthetic-upgrade-client';
    nativeRestoreAssert($wpdb->insert(OAI_MCP_OAuth::clients_table(),['client_id'=>$client,'client_name'=>'Synthetic upgrade acceptance','redirect_uris'=>'["https://example.invalid/callback"]','created_at'=>$now])===1,'Cannot seed legacy OAuth client');
    nativeRestoreAssert($wpdb->insert(OAI_MCP_OAuth::codes_table(),['code_hash'=>hash('sha256','synthetic-code'),'client_id'=>$client,'user_id'=>1,'redirect_uri'=>'https://example.invalid/callback','scope'=>'mcp:read','resource'=>rest_url('okean-ai/mcp'),'code_challenge'=>str_repeat('x',43),'created_at'=>$now,'expires_at'=>gmdate('Y-m-d H:i:s',time()+3600),'used'=>0])===1,'Cannot seed legacy OAuth code');
    nativeRestoreAssert($wpdb->insert(OAI_MCP_OAuth::tokens_table(),['access_hash'=>hash('sha256',$oauthToken),'refresh_hash'=>hash('sha256','synthetic-refresh'),'client_id'=>$client,'user_id'=>1,'scope'=>'mcp:read','resource'=>rest_url('okean-ai/mcp'),'created_at'=>$now,'expires_at'=>gmdate('Y-m-d H:i:s',time()+3600),'refresh_expires_at'=>gmdate('Y-m-d H:i:s',time()+86400),'revoked'=>0])===1,'Cannot seed legacy OAuth token');
    nativeRestoreAssert($wpdb->insert(OAI_MCP_OAuth::tokens_table(),['access_hash'=>hash('sha256','synthetic-revoked-access'),'client_id'=>$client,'user_id'=>1,'scope'=>'mcp:read','resource'=>rest_url('okean-ai/mcp'),'created_at'=>$now,'expires_at'=>gmdate('Y-m-d H:i:s',time()+3600),'revoked'=>1])===1,'Cannot seed revoked legacy OAuth token');
    nativeRestoreAssert($wpdb->insert($tables[0],['operation_id'=>'synthetic-upgrade-pending','status'=>'pending','type'=>'content_patch','target'=>'{"post_id":0}','created_at'=>$now])===1,'Cannot seed pending operation');
}
$actual=['options'=>[],'rows'=>[]];
foreach($options as $key) $actual['options'][$key]=$wpdb->get_var($wpdb->prepare('SELECT option_value FROM '.$wpdb->options.' WHERE option_name=%s',$key));
foreach($tables as $table) $actual['rows'][$table]=$wpdb->get_results('SELECT * FROM '.$table.' ORDER BY id',ARRAY_A);
nativeRestoreAssert($wpdb->last_error==='','Cannot read retained records');
if ($phase==='seed') {
    $actual['database_tables']=$wpdb->get_col('SHOW TABLES');
    nativeRestoreAssert(file_put_contents($snapshot,wp_json_encode($actual,JSON_THROW_ON_ERROR))!==false,'Cannot persist synthetic snapshot');
} else {
    $expected=json_decode(file_get_contents($snapshot),true,512,JSON_THROW_ON_ERROR);
    $expected_options=$expected['options'];
    if($phase!=='restored'){
        foreach(['oai_bearer_token','oai_api_token','oai_bearer_token_hash','oai_bearer_user_id','oai_mcp_token_hash','oai_oauth_schema_version','oai_mcp_enabled'] as $retired)$expected_options[$retired]=null;
        $expected_options['oai_native_auth_cutover_v1']='1';
        $expected_options['oai_native_mcp_toggle_retired_v1']='1';
        nativeRestoreAssert(get_option('oai_native_auth_cutover_v1')==='1','One-time Native auth cutover marker missing');
        nativeRestoreAssert(!class_exists('OAI_MCP_OAuth'),'Native local OAuth class must be absent after upgrade');
        foreach($legacyOauthTables as $table){
            $found=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
            nativeRestoreAssert((string)$found==='','Retired local OAuth table survived candidate upgrade: '.$table);
        }
    }
    nativeRestoreAssert($actual['options']===$expected_options,'Site identity, pairing credential, license record or sentinel changed');
    nativeRestoreAssert(get_option('oai_gateway_active_credential_hash')===hash('sha256',$token)&&(string)get_option('oai_gateway_paired')==='1','Active Cloud pairing pointer or connected state changed during upgrade/restore');
    if(method_exists('OAI_Gateway_Pairing','is_connected'))nativeRestoreAssert(OAI_Gateway_Pairing::is_connected(),'Cloud pairing no longer reports connected after upgrade/restore');
    $paired=get_option($pairCredentialOption,null);
    nativeRestoreAssert(is_array($paired)&&($paired['signing_public_key']??'')===$pairPublicEncoded&&($paired['signing_key_id']??'')===$pairKeyId&&($paired['usage_projection']??'')==='wpai-site-usage-v1','Cloud signing credential fields changed during upgrade/restore');
    nativeRestoreAssert($actual['rows']===$expected['rows'],'Pending sandbox operation changed');
    if ($phase==='restored') {
        nativeRestoreAssert(OAI_VERSION==='2.1.14' && (int)get_option('oai_db_version')===23,'Historical code/schema restore failed');
        nativeRestoreAssert(class_exists('OAI_MCP_OAuth'),'Historical Native OAuth class did not return with full backup restore');
        nativeRestoreAssert($wpdb->get_col('SHOW TABLES')===$expected['database_tables'],'Full database table restore failed');
    } else {
        nativeRestoreAssert(OAI_VERSION==='2.1.21' && (int)get_option('oai_db_version')===26,'Candidate migration did not run');
        foreach([OAI_DB::quota_table(),OAI_DB::quota_events_table(),OAI_DB::rate_limits_table()] as $table) {
            nativeRestoreAssert($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table,'Quota/rate-limit table missing');
        }
        if ($phase==='upgraded') {
            nativeRestoreAssert($wpdb->insert(OAI_DB::quota_table(),['plan'=>'synthetic-upgrade','period_key'=>'test','used'=>7,'reserved'=>2,'updated_at'=>$now])===1,'Cannot seed candidate quota row');
        } elseif ($phase==='repeat') {
            $quota=$wpdb->get_row("SELECT used,reserved FROM ".OAI_DB::quota_table()." WHERE plan='synthetic-upgrade' AND period_key='test'",ARRAY_A);
            nativeRestoreAssert($quota && (int)$quota['used']===7 && (int)$quota['reserved']===2,'Repeated boot reset quota');
        } elseif ($phase==='upgraded-again') {
            nativeRestoreAssert((int)$wpdb->get_var('SELECT COUNT(*) FROM '.OAI_DB::quota_table())===0,'Post-backup quota leaked through restore');
        }
        if ($phase==='repeat') update_option('wpai_upgrade_sentinel','after-upgrade',false);
    }
}
$legacyBearer=(string)($phase==='seed'?$actual['options']['oai_bearer_token']:$expected['options']['oai_bearer_token']);
$bearerRequest=new WP_REST_Request('GET','/okean-ai/v1/status');$bearerRequest->set_header('authorization','Bearer '.$legacyBearer);
wp_set_current_user(0);
if(in_array($phase,['seed','restored'],true)){
    nativeRestoreAssert(OAI_REST::perm($bearerRequest)===true,'Historical REST bearer did not authenticate under historical code');
    nativeRestoreAssert(class_exists('OAI_MCP_OAuth')&&is_array(OAI_MCP_OAuth::authenticate_access_token($oauthToken)),'Historical OAuth token did not restore with historical code');
}else{
    nativeRestoreAssert(OAI_REST::perm($bearerRequest)===false,'Legacy REST bearer still authenticates after Cloud-only upgrade');
    nativeRestoreAssert(!class_exists('OAI_MCP_OAuth'),'Native local OAuth class is still available after upgrade');
}
wp_set_current_user(1);
nativeRestoreAssert(is_array(get_option($pairCredentialOption,null)),'Retained Cloud pairing record was deleted during upgrade');
if(in_array($phase,['seed','restored'],true))nativeRestoreAssert(is_array(OAI_Gateway_Pairing::authenticate($token)),'Historical pairing credential did not restore with historical code');
else nativeRestoreAssert(OAI_Gateway_Pairing::authenticate($token,'{}')===false,'Legacy pairing bearer still authenticates Native MCP after Cloud-only cutover');
$retainedLocalLicense=get_option('oai_license',null);
nativeRestoreAssert(is_array($retainedLocalLicense)&&!empty($retainedLocalLicense['active']),'Historical local licence record was not retained byte-for-byte');
if(in_array($phase,['upgraded','repeat','upgraded-again'],true)){
    $candidateLicenseStatus=OAI_License::status();
    nativeRestoreAssert($candidateLicenseStatus['active']===false&&($candidateLicenseStatus['plan']??'')==='unknown','Legacy local licence incorrectly granted an entitlement after Cloud-only upgrade');
    nativeRestoreAssert(OAI_Quota::current_plan()==='unknown','Legacy local licence incorrectly granted a local quota after Cloud-only upgrade');
} else {
    nativeRestoreAssert(OAI_License::status()['active']===true,'Historical pre-Cloud licence status did not restore with historical code');
}
echo 'PASS: '.$phase.' site identity, server pairing, legacy credential retirement and pending sandbox operation'.PHP_EOL;
