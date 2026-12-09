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
$token='oai_pair_'.str_repeat('u',43);
$oauthToken='synthetic-upgrade-oauth-access';
$pairCredentialOption='oai_pair_credential_'.hash('sha256',$token); // Literal key also exists before the pairing class was introduced.
if (!class_exists('OAI_DB') || !class_exists('OAI_MCP_OAuth') || !defined('OAI_VERSION')) {
    throw new RuntimeException('Native bootstrap classes are unavailable in upgrade phase '.$phase.'; active_plugins='.wp_json_encode((array)get_option('active_plugins',array())).'; plugin_file='.realpath(WP_PLUGIN_DIR.'/okean-ai-admin/okean-ai-admin.php'));
}
$options=['oai_site_id','oai_installation_id','oai_mcp_enabled','oai_mcp_token_hash','oai_oauth_schema_version','oai_license','oai_bearer_token','oai_api_token','oai_bearer_token_hash','oai_bearer_user_id',$pairCredentialOption,'wpai_upgrade_sentinel'];
$tables=[OAI_DB::table(),OAI_MCP_OAuth::clients_table(),OAI_MCP_OAuth::codes_table(),OAI_MCP_OAuth::tokens_table()];
$now=gmdate('Y-m-d H:i:s');
if ($phase==='seed') {
    nativeRestoreAssert(OAI_VERSION==='2.1.14' && (int)get_option('oai_db_version')===23,'Historical code/schema not installed');
    OAI_Platform::site_id(); OAI_Platform::installation_id();
    $license=OAI_License::activate_local_owner(1);
    nativeRestoreAssert(!is_wp_error($license),'Cannot seed local license');
    update_option('oai_mcp_enabled',true,false);
    update_option('oai_mcp_token_hash',hash('sha256','synthetic-manual-upgrade-token'),false);
    update_option('oai_bearer_token','wpai_legacy_upgrade_bearer_'.str_repeat('b',32),false);
    update_option('oai_bearer_user_id',1,false);
    update_option($pairCredentialOption,['user_id'=>1,'account_id'=>'1','account_label'=>'Synthetic upgrade owner','created_at'=>time()],false);
    update_option('wpai_upgrade_sentinel','before-upgrade',false);
    $client='synthetic-upgrade-client';
    nativeRestoreAssert($wpdb->insert($tables[1],['client_id'=>$client,'client_name'=>'Synthetic upgrade acceptance','redirect_uris'=>'["https://example.invalid/callback"]','created_at'=>$now])===1,'Cannot seed OAuth client');
    nativeRestoreAssert($wpdb->insert($tables[2],['code_hash'=>hash('sha256','synthetic-code'),'client_id'=>$client,'user_id'=>1,'redirect_uri'=>'https://example.invalid/callback','scope'=>'mcp:read','resource'=>rest_url('okean-ai/mcp'),'code_challenge'=>str_repeat('x',43),'created_at'=>$now,'expires_at'=>gmdate('Y-m-d H:i:s',time()+3600),'used'=>0])===1,'Cannot seed OAuth code');
    nativeRestoreAssert($wpdb->insert($tables[3],['access_hash'=>hash('sha256',$oauthToken),'refresh_hash'=>hash('sha256','synthetic-refresh'),'client_id'=>$client,'user_id'=>1,'scope'=>'mcp:read','resource'=>rest_url('okean-ai/mcp'),'created_at'=>$now,'expires_at'=>gmdate('Y-m-d H:i:s',time()+3600),'refresh_expires_at'=>gmdate('Y-m-d H:i:s',time()+86400),'revoked'=>0])===1,'Cannot seed OAuth token');
    nativeRestoreAssert($wpdb->insert($tables[3],['access_hash'=>hash('sha256','synthetic-revoked-access'),'client_id'=>$client,'user_id'=>1,'scope'=>'mcp:read','resource'=>rest_url('okean-ai/mcp'),'created_at'=>$now,'expires_at'=>gmdate('Y-m-d H:i:s',time()+3600),'revoked'=>1])===1,'Cannot seed revoked OAuth token');
    nativeRestoreAssert($wpdb->insert($tables[0],['operation_id'=>'synthetic-upgrade-pending','status'=>'pending','type'=>'content_patch','target'=>'{"post_id":0}','created_at'=>$now])===1,'Cannot seed pending operation');
}
$actual=['options'=>[],'rows'=>[]];
// Compare persisted values: freshly updated bools and values read on a new
// WordPress process have different PHP types, despite identical DB contents.
foreach($options as $key) $actual['options'][$key]=$wpdb->get_var($wpdb->prepare('SELECT option_value FROM '.$wpdb->options.' WHERE option_name=%s',$key));
foreach($tables as $table) $actual['rows'][$table]=$wpdb->get_results('SELECT * FROM `'.$table.'` ORDER BY id',ARRAY_A);
nativeRestoreAssert($wpdb->last_error==='','Cannot read retained records');
if ($phase==='seed') {
    $actual['database_tables']=$wpdb->get_col('SHOW TABLES');
    nativeRestoreAssert(file_put_contents($snapshot,wp_json_encode($actual,JSON_THROW_ON_ERROR))!==false,'Cannot persist synthetic snapshot');
} else {
    $expected=json_decode(file_get_contents($snapshot),true,512,JSON_THROW_ON_ERROR);
    $expected_options=$expected['options'];
    if($phase!=='restored'){
        $legacy_bearer=(string)$expected_options['oai_bearer_token'];
        nativeRestoreAssert($legacy_bearer!==''&&hash_equals(hash('sha256',$legacy_bearer),(string)$actual['options']['oai_bearer_token_hash']),'Legacy REST bearer hash migration changed the credential');
        nativeRestoreAssert($actual['options']['oai_bearer_token']===null&&$actual['options']['oai_api_token']===null,'Plaintext REST bearer option survived candidate upgrade');
        $expected_options['oai_bearer_token_hash']=$actual['options']['oai_bearer_token_hash'];
        $expected_options['oai_bearer_token']=null;$expected_options['oai_api_token']=null;
        nativeRestoreAssert((int)$actual['options']['oai_oauth_schema_version']===OAI_MCP_OAuth::SCHEMA_VERSION,'OAuth schema version migration did not complete');
        $expected_options['oai_oauth_schema_version']=$actual['options']['oai_oauth_schema_version'];
    }
    nativeRestoreAssert($actual['options']===$expected_options,'Identity, credentials, license or sentinel changed');
    nativeRestoreAssert($actual['rows']===$expected['rows'],'OAuth rows or pending operation changed');
    if ($phase==='restored') {
        nativeRestoreAssert(OAI_VERSION==='2.1.14' && (int)get_option('oai_db_version')===23,'Historical code/schema restore failed');
        nativeRestoreAssert($wpdb->get_col('SHOW TABLES')===$expected['database_tables'],'Full database table restore failed');
    } else {
        nativeRestoreAssert(OAI_VERSION==='2.1.20' && (int)get_option('oai_db_version')===25,'Candidate migration did not run');
        $registry_table=OAI_MCP_OAuth::registry_table();
        nativeRestoreAssert($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($registry_table)))===$registry_table,'OAuth registry mutex table missing after upgrade');
        nativeRestoreAssert($wpdb->get_var($wpdb->prepare('SELECT registry_key FROM '.$registry_table.' WHERE registry_key=%s',OAI_MCP_OAuth::CLIENT_REGISTRY_LOCK))===OAI_MCP_OAuth::CLIENT_REGISTRY_LOCK,'OAuth registry mutex row missing after upgrade');
        foreach([OAI_DB::quota_table(),OAI_DB::quota_events_table(),OAI_DB::rate_limits_table()] as $table) {
            nativeRestoreAssert($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table,'Quota table missing');
        }
        if ($phase==='upgraded') {
            nativeRestoreAssert($wpdb->insert(OAI_DB::quota_table(),['plan'=>'synthetic-upgrade','period_key'=>'test','used'=>7,'reserved'=>2,'updated_at'=>$now])===1,'Cannot seed candidate quota row');
        } elseif ($phase==='repeat') {
            $quota=$wpdb->get_row("SELECT used,reserved FROM ".OAI_DB::quota_table()." WHERE plan='synthetic-upgrade' AND period_key='test'",ARRAY_A);
            nativeRestoreAssert($quota && (int)$quota['used']===7 && (int)$quota['reserved']===2,'Repeated boot reset quota');
        } elseif ($phase==='upgraded-again') {
            nativeRestoreAssert((int)$wpdb->get_var('SELECT COUNT(*) FROM '.OAI_DB::quota_table())===0,'Post-backup quota leaked through restore');
        }
        if ($phase==='repeat') {
            // Prove the subsequent import restores data as well as table shape.
            update_option('wpai_upgrade_sentinel','after-upgrade',false);
        }
    }
}
$legacyBearer=(string)($phase==='seed'?$actual['options']['oai_bearer_token']:$expected['options']['oai_bearer_token']);
$bearerRequest=new WP_REST_Request('GET','/okean-ai/v1/status');$bearerRequest->set_header('authorization','Bearer '.$legacyBearer);
wp_set_current_user(0);nativeRestoreAssert(OAI_REST::perm($bearerRequest)===true,'Retained legacy REST bearer no longer authenticates');
wp_set_current_user(0);$badBearer=new WP_REST_Request('GET','/okean-ai/v1/status');$badBearer->set_header('authorization','Bearer '.$legacyBearer.'-wrong');
nativeRestoreAssert(OAI_REST::perm($badBearer)===false,'Wrong REST bearer token was accepted');wp_set_current_user(1);
if(method_exists('OAI_REST','token_hash')){$bearerAutoload=$wpdb->get_var($wpdb->prepare('SELECT autoload FROM '.$wpdb->options.' WHERE option_name=%s','oai_bearer_token_hash'));nativeRestoreAssert(in_array($bearerAutoload,['no','off','auto-off'],true),'REST bearer hash became autoloaded');}
if (class_exists('OAI_Gateway_Pairing')) {
    nativeRestoreAssert(is_array(OAI_Gateway_Pairing::authenticate($token)),'Retained paired credential no longer authenticates');
} elseif ($phase!=='seed') {
    throw new RuntimeException('Candidate Native did not load the gateway pairing class');
}
nativeRestoreAssert(is_array(OAI_MCP_OAuth::authenticate_access_token($oauthToken)),'Retained OAuth credential no longer authenticates');
nativeRestoreAssert(OAI_MCP_OAuth::authenticate_access_token('synthetic-revoked-access')===false,'Revoked OAuth credential became valid');
if (class_exists('OAI_Gateway_Pairing')) nativeRestoreAssert(OAI_Gateway_Pairing::authenticate('oai_pair_'.str_repeat('z',43))===false,'Unknown paired credential became valid');
$retainedLocalLicense=get_option('oai_license',null);
nativeRestoreAssert(is_array($retainedLocalLicense)&&!empty($retainedLocalLicense['active']),'Historical local licence record was not retained byte-for-byte');
if(in_array($phase,['upgraded','repeat','upgraded-again'],true)){
    $candidateLicenseStatus=OAI_License::status();
    nativeRestoreAssert($candidateLicenseStatus['active']===false&&($candidateLicenseStatus['plan']??'')==='unknown','Legacy local licence incorrectly granted an entitlement after Cloud-only upgrade');
    nativeRestoreAssert(OAI_Quota::current_plan()==='unknown','Legacy local licence incorrectly granted a local quota after Cloud-only upgrade');
} else {
    nativeRestoreAssert(OAI_License::status()['active']===true,'Historical pre-Cloud licence status did not restore with historical code');
}
echo 'PASS: '.$phase.' identities, license, paired credential, OAuth client/code/token and pending operation'."
";
