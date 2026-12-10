<?php
// Isolated regression for the one-time Native auth cutover migration.
define('ABSPATH', __DIR__.'/');
class WP_Error {
    public function __construct(public string $code,public string $message='',public array $data=[]) {}
}
class MigrationWpdb {
    public string $prefix='wp_';
    public array $queries=[];
    public bool $failNextDrop=false;
    public function query(string $sql) {
        $this->queries[]=$sql;
        if($this->failNextDrop){$this->failNextDrop=false;return false;}
        return 0;
    }
}
$options=[
    'oai_bearer_token'=>'legacy-plain',
    'oai_bearer_token_hash'=>str_repeat('a',64),
    'oai_api_token'=>'legacy-alias',
    'oai_bearer_user_id'=>'7',
    'oai_mcp_token_hash'=>str_repeat('b',64),
    'oai_mcp_token'=>'legacy-mcp',
    'oai_oauth_schema_version'=>'4',
    'oai_mcp_enabled'=>'1',
];
function get_option($key,$default=false){global $options;return array_key_exists($key,$options)?$options[$key]:$default;}
function delete_option($key){global $options;$exists=array_key_exists($key,$options);unset($options[$key]);return $exists;}
function add_option($key,$value='',$deprecated='',$autoload='yes'){global $options;if(array_key_exists($key,$options))return false;$options[$key]=$value;return true;}
$wpdb=new MigrationWpdb();
require dirname(__DIR__).'/includes/class-oai-db.php';
$wpdb->failNextDrop=true;
$failed=OAI_DB::migrate_token();
if(!$failed instanceof WP_Error||$failed->code!=='oai_native_auth_migration_failed')throw new RuntimeException('Failed table retirement must fail closed');
if(get_option('oai_native_auth_cutover_v1','')==='1')throw new RuntimeException('Failed migration must not set completion marker');
if(get_option('oai_mcp_enabled',null)!==null||get_option('oai_native_mcp_toggle_retired_v1')!=='1')throw new RuntimeException('Independent local MCP toggle retirement did not complete before OAuth DDL retry');
$first=OAI_DB::migrate_token();
if($first!==true||get_option('oai_native_auth_cutover_v1')!=='1')throw new RuntimeException('Successful migration did not set completion marker');
foreach(['oai_bearer_token','oai_bearer_token_hash','oai_api_token','oai_bearer_user_id','oai_mcp_token_hash','oai_mcp_token','oai_oauth_schema_version','oai_mcp_enabled'] as $key){
    if(get_option($key,null)!==null)throw new RuntimeException('Legacy credential survived migration: '.$key);
}
if(count($wpdb->queries)!==2)throw new RuntimeException('Expected one failed and one successful table-retirement query');
$second=OAI_DB::migrate_token();
if($second!==true||count($wpdb->queries)!==2)throw new RuntimeException('Migration performed destructive DDL again after completion');
// Simulate an older candidate that already set the auth marker but retained the old UI toggle.
$options['oai_mcp_enabled']='1';delete_option('oai_native_mcp_toggle_retired_v1');
$third=OAI_DB::migrate_token();
if($third!==true||get_option('oai_mcp_enabled',null)!==null||get_option('oai_native_mcp_toggle_retired_v1')!=='1'||count($wpdb->queries)!==2)throw new RuntimeException('Existing auth marker prevented independent MCP toggle retirement');
if(!str_contains($wpdb->queries[1],'DROP TABLE IF EXISTS')||substr_count($wpdb->queries[1],chr(96).'wp_oai_')!==4)throw new RuntimeException('Migration did not retire exactly four Native-local OAuth tables');
echo "PASS: Native auth cutover retries after failure and runs destructive DDL only once\n";
