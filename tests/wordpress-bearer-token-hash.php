<?php
if (!defined('ABSPATH')) exit;
function cloud_only_assert($ok,$message){if(!$ok)throw new RuntimeException($message);}
// Simulate a historical installation before the one-time cutover marker was written.
delete_option('oai_native_auth_cutover_v1');
$legacy='legacy-local-bearer-secret-'.wp_generate_password(24,false,false);
update_option('oai_bearer_token',$legacy,false);
update_option('oai_bearer_token_hash',hash('sha256',$legacy),false);
update_option('oai_mcp_token_hash',hash('sha256',$legacy),false);
update_option('oai_mcp_token','legacy-local-mcp-token-'.$legacy,false);
update_option('oai_mcp_token_user_id',(int)get_current_user_id(),false);
update_option('oai_api_token',$legacy,false);
update_option('oai_bearer_user_id',(int)get_current_user_id(),false);
OAI_DB::migrate_token();
cloud_only_assert(get_option('oai_bearer_token',null)===null,'Legacy local bearer plaintext must be retired');
cloud_only_assert(get_option('oai_bearer_token_hash',null)===null,'Legacy local bearer hash must be retired');
cloud_only_assert(get_option('oai_mcp_token_hash',null)===null,'Legacy local MCP token hash must be retired');
cloud_only_assert(get_option('oai_mcp_token',null)===null,'Legacy local MCP token plaintext must be retired');
cloud_only_assert(get_option('oai_mcp_token_user_id',null)===null,'Legacy local MCP token owner must be retired');
cloud_only_assert(get_option('oai_api_token',null)===null,'Legacy local API token must be retired');
cloud_only_assert(get_option('oai_bearer_user_id',null)===null,'Legacy local bearer owner must be retired');

$request=new WP_REST_Request('GET','/okean-ai/v1/site-info');
$request->set_header('Authorization','Bearer '.$legacy);
cloud_only_assert(OAI_REST::perm($request)===false,'Local Bearer token must not authorize plugin REST endpoints');
$request->set_header('Authorization','Basic '.base64_encode('admin:application-password'));
cloud_only_assert(OAI_REST::perm($request)===false,'WordPress Application Password must not provide a direct AI/technical API path');
$request->remove_header('Authorization');
unset($_SERVER['HTTP_AUTHORIZATION'],$_SERVER['REDIRECT_HTTP_AUTHORIZATION'],$_SERVER['PHP_AUTH_USER'],$_SERVER['PHP_AUTH_PW']);
wp_set_current_user(1);
cloud_only_assert(OAI_REST::perm($request)===true,'A logged-in site administrator must retain wp-admin REST access for manual administration');
echo "Cloud-only REST authorization: PASS\n";
