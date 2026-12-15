<?php
// Executed by WP-CLI on a disposable real WordPress with the new native plugin active.
use WPAICloudGateway\{Core,Store,Vault,Signer,Security,Pairing,Transport,PairingTransport,Fault};
function pair_expect($ok,$message){global $pair_checks;$pair_checks++;if(!$ok)throw new RuntimeException($message);}
function pair_reject(callable $fn,$reason){try{$fn();}catch(Fault $e){pair_expect($e->reason===$reason,'Unexpected pairing fault: '.$e->reason);return;}throw new RuntimeException('Expected '.$reason);}
global $pair_checks;$pair_checks=0;wp_set_current_user(1);$_SERVER['HTTPS']='on';
$old_home=get_option('home');$old_siteurl=get_option('siteurl');update_option('home','https://wpaiadmin.ru');update_option('siteurl','https://wpaiadmin.ru');
$subscriber=wp_create_user('pair-fixture-subscriber-'.wp_generate_password(8,false,false),'disposable-password','pair-fixture@example.test');
if(is_wp_error($subscriber))throw new RuntimeException('Pairing fixture user setup failed');
foreach(['Time','Diagnostics','Security','Transport','Store','Licenses','QuotaPolicy','BatchAccounting','AbilitiesPolicy','Core','Gateway','Pairing'] as $component)require_once dirname(__DIR__).'/wp-ai-admin-cloud/src/'.$component.'.php';
class RealWpPairTransport implements Transport,PairingTransport {
 public $lastToken='';
 public function pairing(string $home,string $action,array $data=[]):array {
  $req=new WP_REST_Request($action==='capabilities'?'GET':'POST','/okean-ai/v1/pairing/'.$action);$req->set_header('content-type','application/json');if($action!=='capabilities')$req->set_body(wp_json_encode($data));
  $response=rest_do_request($req);if($response->get_status()!==200)throw new Fault('pairing_exchange_failed',502);$r=$response->get_data();if(isset($r['token']))$this->lastToken=$r['token'];return $r;
 }
 public function rpc(string $home,string $token,array $data):array {
  $_SERVER['HTTP_AUTHORIZATION']='Bearer '.$token;$req=new WP_REST_Request('POST','/wpai-ai/mcp');$req->set_header('content-type','application/json');$req->set_body(Security::canonical($data));$r=rest_do_request($req);
  if($r->get_status()!==200)throw new Fault('upstream_outcome_unknown',502);return $r->get_data();
 }
}
global $wpdb;
$dsn='mysql:host=127.0.0.1;dbname='.DB_NAME.';charset=utf8mb4';$store=new Store(new PDO($dsn,DB_USER,DB_PASSWORD),'pair_real_');$store->migrate();
$transport=new RealWpPairTransport();$vault=new Vault(str_repeat('w',32));$keys=sodium_crypto_sign_keypair();$policy=json_decode(file_get_contents(dirname(__DIR__).'/wp-ai-admin-cloud/config/plans.json'),true);
$signer=new Signer(sodium_crypto_sign_secretkey($keys));$core=new Core($store,$vault,$transport,$policy,$signer);$pairing=new Pairing($core,$vault,$transport);$now=time();$state='';$code='';
$http_filter=function($pre,$args,$url)use(&$state,$pairing,&$now){if(str_starts_with($url,'https://wpaiadmin.ru/wp-json/wpai-cloud/v1/pairing/request?state=')){parse_str(parse_url($url,PHP_URL_QUERY),$query);$d=$pairing->descriptor($query['state'],$now);return ['headers'=>[],'body'=>wp_json_encode($d),'response'=>['code'=>200,'message'=>'OK'],'cookies'=>[]];}return $pre;};
add_filter('pre_http_request',$http_filter,10,3);
try {
 $cap=rest_do_request(new WP_REST_Request('GET','/okean-ai/v1/pairing/capabilities'));pair_expect($cap->get_status()===200&&$cap->get_data()['protocol']==='wpai-browser-pairing-v1','Native capabilities route missing');
 pair_expect(get_option('oai_mcp_token_hash',null)===null,'Legacy local MCP token must be absent after the cutover');pair_expect(!class_exists('OAI_MCP_OAuth'),'Native local OAuth must not be loaded');
 $url=$pairing->start('1','https://wpaiadmin.ru','Real WP administrator',$now);parse_str(parse_url($url,PHP_URL_QUERY),$query);$state=$query['state'];$descriptor=OAI_Gateway_Pairing::request($state,$now);pair_expect(!is_wp_error($descriptor),'Trusted server descriptor rejected');
 pair_expect(!isset($descriptor['verifier'])&&$descriptor['callback']===Pairing::CALLBACK,'Secret/callback descriptor invalid');
 pair_expect(($descriptor['usage_projection']??null)==='wpai-site-usage-v1'&&is_string($descriptor['signing_public_key']??null)&&preg_match('/^[a-f0-9]{16}$/D',$descriptor['signing_key_id']??'')===1,'Descriptor omitted the usage projection key');
 $nonce=wp_create_nonce('oai_gateway_pair_'.$state);pair_expect(wp_verify_nonce($nonce,'oai_gateway_pair_'.$state)!==false,'Administrator nonce failed');pair_expect(wp_verify_nonce($nonce,'oai_gateway_pair_other_state')===false,'Nonce was not request-bound');
 wp_set_current_user($subscriber);pair_expect(is_wp_error(OAI_Gateway_Pairing::issue_code($descriptor,$now)),'Subscriber could approve');wp_set_current_user(1);
 $code=OAI_Gateway_Pairing::issue_code($descriptor,$now);pair_expect(is_string($code)&&strlen($code)===43,'Native code was not issued');
 $bad=new WP_REST_Request('POST','/okean-ai/v1/pairing/exchange');$bad->set_header('content-type','application/json');$bad->set_body(wp_json_encode(['code'=>$code,'state'=>$state,'verifier'=>str_repeat('x',43),'callback'=>Pairing::CALLBACK]));pair_expect(rest_do_request($bad)->get_status()===401,'Incorrect verifier exchanged');
 pair_reject(fn()=>$pairing->complete((string)$subscriber,$state,$code,$now),'pairing_account_mismatch');
 $site=$pairing->complete('1',$state,$code,$now);$token=$transport->lastToken;pair_expect($site['home']==='https://wpaiadmin.ru'&&count($core->sites('1'))===1,'Real WordPress pairing did not register');
 pair_expect(get_option('oai_mcp_token_hash',null)===null,'Pairing must not reintroduce a local MCP bearer token');pair_expect(!class_exists('OAI_MCP_OAuth'),'Pairing must never load Native OAuth');
 $stored=get_option(OAI_Gateway_Pairing::CREDENTIAL_PREFIX.hash('sha256',$token));
 pair_expect(is_array($stored)&&!str_contains(wp_json_encode($stored),$token),'Native token stored plaintext');
 $pairDiag=OAI_Pairing_Diagnostics::snapshot();pair_expect(!is_wp_error($pairDiag)&&$pairDiag['credential_count']===1&&$pairDiag['same_site_count']===1,'Read-only pairing diagnostics did not report the active credential');
 pair_expect($pairDiag['active_pointer_state']==='set'&&$pairDiag['records'][0]['status']==='active','Pairing diagnostics did not identify the active pointer');
 $realActive=get_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION);update_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION,str_repeat('f',64),false);
 pair_expect(OAI_Gateway_Pairing::is_connected()===false,'A stale active pointer must not fall back to another saved credential');
 $staleDiag=OAI_Pairing_Diagnostics::snapshot();pair_expect($staleDiag['active_pointer_state']==='target_missing','Diagnostics did not identify an orphaned active pointer');
 update_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION,$realActive,false);
 pair_expect(OAI_Gateway_Pairing::is_connected()===true,'Restoring the valid active pointer did not restore paired status');
 $fakeHash=str_repeat('a',64);$fakeKey=OAI_Gateway_Pairing::CREDENTIAL_PREFIX.$fakeHash;
 add_option($fakeKey,['user_id'=>1,'account_id'=>'1','account_label'=>'Real WP administrator','site_url'=>'https://wpaiadmin.ru','created_at'=>$now-10,'signing_public_key'=>$stored['signing_public_key'],'signing_key_id'=>$stored['signing_key_id'],'usage_projection'=>'wpai-site-usage-v1'],'',false);
 $pairDiag=OAI_Pairing_Diagnostics::snapshot();pair_expect($pairDiag['duplicate_groups']===1&&$pairDiag['credential_count']===2,'Pairing diagnostics failed to flag duplicate site/account credentials');
 $savedPointer=get_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION);delete_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION);
 $legacyResolver=new ReflectionMethod('OAI_Gateway_Pairing','active_credential');$legacyResolver->setAccessible(true);$legacyResolution=$legacyResolver->invoke(null);
 pair_expect($legacyResolution===[null,null]&&get_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION,false)===false,'Ambiguous legacy credentials must not be resolved by newest timestamp');
 update_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION,$savedPointer,false);
 $fakeRow=null;foreach($pairDiag['records'] as $diagRow)if($diagRow['fingerprint']===substr($fakeHash,0,12))$fakeRow=$diagRow;
 pair_expect(is_array($fakeRow)&&$fakeRow['status']==='duplicate_legacy'&&!array_key_exists('signing_public_key',$fakeRow)&&!array_key_exists('status_key',$fakeRow),'Pairing diagnostics exposed secrets or misclassified a duplicate');
 delete_option($fakeKey);
pair_expect(($stored['usage_projection']??null)==='wpai-site-usage-v1'&&preg_match('/^[a-f0-9]{64}$/D',$stored['status_key']??'')===1,'Native credential missing the read key');
 $usage=$core->siteUsage('https://wpaiadmin.ru',$stored['status_key'],$now,OAI_VERSION);pair_expect(($usage['contract']??null)==='wpai-site-usage-v1'&&($usage['site_id']??null)===$site['id'],'Server usage projection missing after real pairing');
 $row=$store->row('SELECT token_sealed FROM '.$store->table('sites').' WHERE id=?',[$site['id']]);pair_expect(!str_contains($row['token_sealed'],$token),'Gateway token stored plaintext');
 pair_expect(get_option('oai_mcp_enabled',null)===null,'Retired Native MCP toggle must not be required or recreated after pairing');pair_expect(OAI_MCP::info()['enabled']===true,'MCP status must derive from the Cloud pairing credential, not a local toggle');$access=$core->mint('1',[$site['id']],['mcp:read','mcp:write'],$now);$actor=$core->authenticate($access['access_token'],$now);$reply=$core->call($actor,$site['id'],'wp.get_site',[],'real-wp-pair-read',$now);pair_expect($reply['state']==='succeeded','Cloud-authorized MCP read must work without the retired local enable toggle');
 $data=json_decode($reply['upstream']['result']['content'][0]['text'],true);pair_expect(str_starts_with($data['url'],'https://wpaiadmin.ru'),'MCP read selected wrong site');
 $again=$pairing->complete('1',$state,$code,$now);pair_expect($again['id']===$site['id']&&$transport->lastToken===$token,'Repeated browser callback did not converge on the same site credential');
 // A genuinely new pairing for the same Cloud account/site must rotate the active
 // Native credential, preserve the old record for audit, and never activate both.
 $secondUrl=$pairing->start('1','https://wpaiadmin.ru','Real WP administrator re-pair',$now);parse_str(parse_url($secondUrl,PHP_URL_QUERY),$secondQuery);$secondState=$secondQuery['state'];
 $secondDescriptor=OAI_Gateway_Pairing::request($secondState,$now);pair_expect(!is_wp_error($secondDescriptor),'Second pairing descriptor rejected');
 $secondCode=OAI_Gateway_Pairing::issue_code($secondDescriptor,$now);pair_expect(is_string($secondCode)&&strlen($secondCode)===43,'Second pairing code was not issued');
 $secondSite=$pairing->complete('1',$secondState,$secondCode,$now);$secondToken=$transport->lastToken;$secondHash=hash('sha256',$secondToken);
 pair_expect($secondSite['id']===$site['id']&&$secondToken!==$token,'A new pairing must reuse the Cloud site registration but mint a distinct Native credential');
 pair_expect(is_array(get_option(OAI_Gateway_Pairing::CREDENTIAL_PREFIX.hash('sha256',$token),null))
  &&is_array(get_option(OAI_Gateway_Pairing::CREDENTIAL_PREFIX.$secondHash,null))
  &&get_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION)=== $secondHash,'Re-pair must preserve the old credential and point only to the new credential');
 $repairedDiag=OAI_Pairing_Diagnostics::snapshot();pair_expect($repairedDiag['credential_count']===2&&$repairedDiag['duplicate_groups']===1,'Re-pair diagnostics must expose the retained superseded credential');
 $oldRow=null;$newRow=null;foreach($repairedDiag['records'] as $diagRow){if($diagRow['fingerprint']===substr(hash('sha256',$token),0,12))$oldRow=$diagRow;if($diagRow['fingerprint']===substr($secondHash,0,12))$newRow=$diagRow;}
 pair_expect(is_array($oldRow)&&$oldRow['active']===false&&is_array($newRow)&&$newRow['active']===true,'Re-pair must classify exactly one credential as active');
 pair_expect(OAI_Gateway_Pairing::revoke(hash('sha256',$token))===true&&OAI_Gateway_Pairing::is_connected()===true,'Revoking a superseded credential must not disconnect the current pairing');
 $expiredUrl=$pairing->start('1','https://wpaiadmin.ru','Expired fixture',$now);parse_str(parse_url($expiredUrl,PHP_URL_QUERY),$expiredQuery);$expiredState=$expiredQuery['state'];
 pair_reject(fn()=>$pairing->complete('1',$expiredState,str_repeat('x',43),$now+601),'pairing_request_expired');
 $req=new WP_REST_Request('POST','/wpai-ai/mcp');$req->set_header('content-type','application/json');$guardRequest=['jsonrpc'=>'2.0','id'=>'apply-guard','method'=>'tools/call','params'=>['name'=>'operation_apply','arguments'=>['id'=>1]]];$guardBody=Security::canonical($guardRequest);$req->set_body($guardBody);$_SERVER['HTTP_AUTHORIZATION']='Bearer '.$signer->siteAuthorization('1','https://wpaiadmin.ru',$site['id'],'mcp:write',$guardRequest,$now,'dispatch');
 pair_expect(!is_wp_error(OAI_AI_Lifecycle_Control::enable(1)),'Could not seed legacy lifecycle authorization for denial test');$guard=rest_do_request($req)->get_data();pair_expect(($guard['error']['code']??0)===-32000&&str_contains((string)($guard['error']['message']??''),'Human wp-admin apply is required'),'Cloud signed assertion bypassed apply approval or returned an unexpected denial');
 // The ordinary wp-admin path must still apply and roll back a proposal.
 $oldAuth=$_SERVER['HTTP_AUTHORIZATION'];$_SERVER['HTTP_AUTHORIZATION']='';
 $mcpContext=new ReflectionProperty('OAI_MCP','auth_context');$mcpContext->setAccessible(true);
 $oldContext=$mcpContext->getValue();$mcpContext->setValue(null,array('scope'=>''));
 wp_set_current_user(1);
 $draft=wp_insert_post(['post_type'=>'page','post_status'=>'draft','post_title'=>'Before human approval'],true);
 pair_expect(!is_wp_error($draft)&&$draft>0,'Could not create disposable wp-admin approval page');
 try{
  // Cover both admin and MCP proposal formats. A legacy ID-only title
  // target must never be treated as post_content during Apply.
  $legacy=new WP_REST_Request('POST','/okean-ai/v1/sandbox');
  foreach(['type'=>'post_title','target'=>(string)$draft,'value'=>'After human approval'] as $key=>$value)$legacy->set_param($key,$value);
  $canonical=new WP_REST_Request('POST','/okean-ai/v1/content/patch');
  foreach(['post_id'=>$draft,'field'=>'post_title','old_content'=>'Before human approval','new_content'=>'After human approval'] as $key=>$value)$canonical->set_param($key,$value);
  $click=new ReflectionMethod('OAI_Admin','sandbox_admin_action');$click->setAccessible(true);
  foreach(['sandbox_create'=>$legacy,'content_patch'=>$canonical] as $entry=>$request){
   $operation=OAI_REST::$entry($request);
   pair_expect(is_array($operation)&&!empty($operation['id']),'Could not create a sandbox title proposal');
   $op=(int)$operation['id'];
   pair_expect((OAI_DB::get($op)['target']??'')===$draft.':post_title','Sandbox field target is not canonical');
   pair_expect(get_post_field('post_title',$draft)==='Before human approval','Proposal changed content without approval');
   foreach(['approve'=>'Before human approval','apply'=>'After human approval','rollback'=>'Before human approval'] as $action=>$expected){
    $result=$click->invoke(null,$op,$action);
    if(is_wp_error($result))throw new RuntimeException('wp-admin '.$action.' failed: '.$result->get_error_code());
    pair_expect(get_post_field('post_title',$draft)===$expected&&get_post_field('post_content',$draft)==='', 'wp-admin '.$action.' did not preserve the approved field scope');
   }
  }
 }finally{
  wp_delete_post($draft,true);
  $_SERVER['HTTP_AUTHORIZATION']=$oldAuth;$mcpContext->setValue(null,$oldContext);
  OAI_AI_Lifecycle_Control::disable(1);
 }
 pair_expect(OAI_Gateway_Pairing::authenticate($token,$guardBody,$now)===false,'Legacy pairing secret still authenticates MCP');
 $usageCache='oai_cloud_usage_'.substr(hash('sha256',$secondToken),0,32);add_option($usageCache,['cached'=>true],'',false);pair_expect(OAI_Gateway_Pairing::revoke($secondHash)===true,'Active Native revoke failed');pair_expect(get_option($usageCache,false)===false,'Revocation kept a stale usage projection');pair_expect(OAI_Gateway_Pairing::authenticate($signer->siteAuthorization('1','https://wpaiadmin.ru',$site['id'],'mcp:write',$guardRequest,$now,'dispatch'),$guardBody,$now)===false,'Revoked Cloud signing key still authenticated');
 $_SERVER['HTTP_AUTHORIZATION']='Bearer '.$signer->siteAuthorization('1','https://wpaiadmin.ru',$site['id'],'mcp:write',$guardRequest,$now,'dispatch');pair_expect(rest_do_request($req)->get_status()===401,'Revoked signing key passed actual MCP REST authentication');
 echo 'PASS '.$pair_checks.' real WordPress browser pairing checks; WP '.get_bloginfo('version').', native '.OAI_VERSION."\n";
}finally{
 remove_filter('pre_http_request',$http_filter,10);update_option('home',$old_home);update_option('siteurl',$old_siteurl);if(!function_exists('wp_delete_user'))require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user($subscriber);$_SERVER['HTTP_AUTHORIZATION']='';
}
