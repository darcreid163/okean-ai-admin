<?php
if (!defined('ABSPATH')) exit;
function upgrade_cloud_assert($ok,$message){if(!$ok)throw new RuntimeException($message);}
global $wpdb;
$now=time();
$siteId='upgrade-site-'.wp_generate_password(12,false,false);
$installationId='upgrade-install-'.wp_generate_password(12,false,false);
update_option('oai_site_id',$siteId,false);
update_option('oai_installation_id',$installationId,false);
// The retired local MCP toggle must not be seeded or recreated by schema upgrades.

$pairToken='oai_pair_'.rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');
$pairOption=OAI_Gateway_Pairing::CREDENTIAL_PREFIX.hash('sha256',$pairToken);
$pairRecord=['user_id'=>(int)get_current_user_id(),'site_url'=>untrailingslashit(home_url('/')),'created_at'=>$now,'status_key'=>'synthetic-upgrade-status-key'];
update_option($pairOption,$pairRecord,false);

// Rewind only the one-time cutover marker to model an actual pre-cutover database.
// Plugin bootstrap already ran the migration before this fixture injects legacy credentials.
delete_option('oai_native_auth_cutover_v1');
$legacy='legacy-upgrade-local-token-'.wp_generate_password(20,false,false);
update_option('oai_bearer_token',$legacy,false);
update_option('oai_bearer_token_hash',hash('sha256',$legacy),false);
update_option('oai_mcp_token_hash',hash('sha256',$legacy),false);
update_option('oai_api_token',$legacy,false);

$operationKey='upgrade-pending-'.wp_generate_password(10,false,false);
$wpdb->insert(OAI_DB::table(),['operation_id'=>$operationKey,'status'=>'pending','type'=>'content_patch','target'=>wp_json_encode(['post_id'=>0]),'created_at'=>current_time('mysql',true)],['%s','%s','%s','%s','%s']);
foreach([OAI_DB::quota_table(),OAI_DB::quota_events_table(),OAI_DB::rate_limits_table()] as $table)$wpdb->query("DROP TABLE IF EXISTS {$table}");
update_option('oai_db_version',OAI_DB_VERSION-1,false);
OAI_DB::maybe_upgrade();

upgrade_cloud_assert((string)get_option('oai_site_id')===$siteId,'Site identity changed during upgrade');
upgrade_cloud_assert((string)get_option('oai_installation_id')===$installationId,'Installation identity changed during upgrade');
upgrade_cloud_assert(get_option($pairOption) === $pairRecord,'Cloud pairing credential was not preserved during upgrade');
upgrade_cloud_assert(get_option('oai_mcp_enabled',null)===null,'Retired local MCP enable toggle was recreated during upgrade');
upgrade_cloud_assert(get_option('oai_native_mcp_toggle_retired_v1')==='1','Independent local MCP toggle retirement marker missing');
upgrade_cloud_assert(get_option('oai_bearer_token',null)===null&&get_option('oai_bearer_token_hash',null)===null&&get_option('oai_api_token',null)===null&&get_option('oai_mcp_token_hash',null)===null,'Legacy local bearer credentials were not retired');
upgrade_cloud_assert(!class_exists('OAI_MCP_OAuth'),'Native local OAuth must remain absent after upgrade');
upgrade_cloud_assert((int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.OAI_DB::table('operations').' WHERE operation_id=%s',$operationKey))===1,'Pending sandbox operation was lost during upgrade');
$quotaTable=OAI_DB::quota_table();
$quotaFound=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($quotaTable)));
upgrade_cloud_assert((string)$quotaFound===$quotaTable,'Quota diagnostic table not restored; expected='.$quotaTable.' found='.(string)$quotaFound.' db_version='.(string)get_option('oai_db_version','missing').' target_version='.(string)OAI_DB_VERSION.' last_error='.(string)$wpdb->last_error.' last_query='.(string)$wpdb->last_query);
$rateTable=OAI_DB::rate_limits_table();
$rateFound=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($rateTable)));
$rateIndexes=$wpdb->get_results("SHOW INDEX FROM `".esc_sql($rateTable)."`",ARRAY_A);
$ratePrimary=array_values(array_filter(is_array($rateIndexes)?$rateIndexes:array(),static fn($row)=>(string)($row['Key_name']??'')==='PRIMARY'));
usort($ratePrimary,static fn($a,$b)=>(int)$a['Seq_in_index']<=>(int)$b['Seq_in_index']);
$ratePrimaryColumns=array_map(static fn($row)=>(string)$row['Column_name'],$ratePrimary);
upgrade_cloud_assert((string)$rateFound===$rateTable,'Rate-limit table not restored; expected='.$rateTable.' found='.(string)$rateFound.' db_version='.(string)get_option('oai_db_version','missing').' target_version='.(string)OAI_DB_VERSION.' primary='.wp_json_encode($ratePrimaryColumns).' last_error='.(string)$wpdb->last_error.' last_query='.(string)$wpdb->last_query);
OAI_DB::maybe_upgrade();
upgrade_cloud_assert(get_option($pairOption) === $pairRecord,'Repeated upgrade changed Cloud pairing credential');
delete_option($pairOption);
echo "Native upgrade preserves Cloud pairing and sandbox state; retires local credentials: PASS\n";
