<?php
/**
 * #136 real WordPress transport contract: every non-WP_Error business failure
 * returned by OAI_MCP::tool_result() must carry isError:true, and a WP_Error
 * must stay a JSON-RPC error. Runs only on the disposable CI WordPress.
 */
if(getenv('OAI_DISPOSABLE_WP_TEST')!=='1'||!in_array(wp_parse_url(home_url(),PHP_URL_HOST),['localhost','127.0.0.1'],true))
    throw new RuntimeException('Disposable localhost WordPress required');

global $mcp_error_checks;$mcp_error_checks=0;
function meAssert($value,$message){global $mcp_error_checks;++$mcp_error_checks;if(!$value)throw new RuntimeException($message);}
function meBody($response){
    meAssert($response instanceof WP_REST_Response,'MCP response is not a REST response');
    $data=$response->get_data();
    meAssert(is_array($data),'MCP response has no JSON body');
    return $data;
}
function meText(array $body){return json_decode((string)($body['result']['content'][0]['text']??''),true);}

require_once dirname(__DIR__).'/wp-ai-admin-cloud/src/Security.php';
wp_set_current_user(1);
$oldHome=get_option('home');$oldSiteurl=get_option('siteurl');
$oldActive=get_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION,null);
$oldConnected=get_option(OAI_Gateway_Pairing::CONNECTED_OPTION,null);
$oldEnabled=get_option('oai_mcp_enabled',null);
$testSite='https://mcp-error.example.test';
update_option('home',$testSite,false);update_option('siteurl',$testSite,false);
$keys=sodium_crypto_sign_keypair();
$GLOBALS['me_signer']=new \WPAICloudGateway\Signer(sodium_crypto_sign_secretkey($keys));
$GLOBALS['me_site_url']=$testSite;$GLOBALS['me_site_id']='reg_'.bin2hex(random_bytes(16));
$license=OAI_License::activate_local_owner(1);
meAssert(!is_wp_error($license),'Disposable license activation failed');
// The fixture stores only the Cloud public key; every MCP request below uses
// a fresh, short-lived assertion bound to its exact JSON-RPC body.
$token='mcp-error-contract-cloud-fixture-'.bin2hex(random_bytes(12));
$pairOption=OAI_Gateway_Pairing::CREDENTIAL_PREFIX.hash('sha256',$token);
meAssert(add_option($pairOption,array('user_id'=>1,'account_id'=>'1','account_label'=>'MCP error contract fixture','site_url'=>untrailingslashit(home_url('/')),'created_at'=>time(),'signing_public_key'=>$GLOBALS['me_signer']->publicKey(),'signing_key_id'=>$GLOBALS['me_signer']->keyId()),'',false),'Cannot create signed paired Gateway credential');
update_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION,hash('sha256',$token),false);
update_option(OAI_Gateway_Pairing::CONNECTED_OPTION,1,false);
update_option('oai_mcp_enabled',true,false);
$pairCache=new ReflectionProperty(OAI_Gateway_Pairing::class,'connected');$pairCache->setAccessible(true);$pairCache->setValue(null,null);

// Successful business result: no isError flag.
$ok=meBody(OAI_MCP::tool_result('ok',['ok'=>true,'id'=>7,'status'=>'publish']));
meAssert(!isset($ok['result']['isError']),'Successful result was flagged as an error');
meAssert((meText($ok)['id']??0)===7,'Successful payload was altered');

// Explicit isError marker.
$isError=meBody(OAI_MCP::tool_result('is-error',['ok'=>false,'code'=>'permission_denied','message'=>'Missing capability','status'=>403,'isError'=>true]));
meAssert(($isError['result']['isError']??false)===true,'Explicit isError was not forwarded');

// Legacy ok:false content without isError.
$legacy=meBody(OAI_MCP::tool_result('legacy',['ok'=>false,'code'=>'validation_error','message'=>'Bad argument','status'=>400]));
meAssert(($legacy['result']['isError']??false)===true,'ok:false content was not flagged as an error');
meAssert((meText($legacy)['ok']??true)===false,'Failure payload lost its ok:false marker');

// Legacy success:false and top-level error member.
meAssert((meBody(OAI_MCP::tool_result('success-false',['success'=>false,'message'=>'Handler failed']))['result']['isError']??false)===true,'success:false was not flagged');
meAssert((meBody(OAI_MCP::tool_result('error-member',['error'=>'wp_error','message'=>'Handler threw']))['result']['isError']??false)===true,'Top-level error member was not flagged');

// WordPress REST error objects (status >= 400).
$rest=meBody(OAI_MCP::tool_result('rest-error',new WP_REST_Response(['ok'=>false,'code'=>'unprocessable','status'=>422],422)));
meAssert(($rest['result']['isError']??false)===true,'REST error response was not flagged');
meAssert((meText($rest)['status']??0)===422,'REST error status was lost');

// WP_Error stays a JSON-RPC error, which the Gateway already treats as failed.
$wpError=meBody(OAI_MCP::tool_result('wp-error',new WP_Error('oai_forbidden','Forbidden',['status'=>403])));
meAssert(isset($wpError['error'])&&!isset($wpError['result']),'WP_Error did not stay a JSON-RPC error');
meAssert((int)($wpError['error']['data']['status']??0)===403,'WP_Error status was lost');

// Lists of rows may contain failed children but the read itself was successful.
$list=meBody(OAI_MCP::tool_result('list',[['ok'=>false,'code'=>'child_failed'],['ok'=>true,'id'=>2]]));
meAssert(!isset($list['result']['isError']),'A successful list with child failures was misclassified');
$entity=meBody(OAI_MCP::tool_result('entity',['ok'=>true,'status'=>'publish','id'=>9]));
meAssert(!isset($entity['result']['isError']),'Entity status "publish" was mistaken for an HTTP failure');

// Real tools/call through the public handler: success is unflagged, a real
// WordPress failure is a JSON-RPC error. Use a dedicated test client address
// so earlier MCP acceptance suites cannot exhaust this client's shared bucket.
final class McpErrorRequest { public function __construct(private $body,private string $raw){} public function get_json_params(){return $this->body;} public function get_body(){return $this->raw;} }
function meCall($unused,string $name,array $arguments){
    static $requestId=0;$requestId++;
    $rpc=['jsonrpc'=>'2.0','id'=>'contract-'.$requestId,'method'=>'tools/call','params'=>['name'=>$name,'arguments'=>$arguments]];
    $raw=\WPAICloudGateway\Security::canonical($rpc);
    $assertion=$GLOBALS['me_signer']->siteAuthorization('1',(string)$GLOBALS['me_site_url'],(string)$GLOBALS['me_site_id'],'mcp:read',$rpc,time(),'dispatch');
    $previous_remote_addr=$_SERVER['REMOTE_ADDR']??null;
    $_SERVER['REMOTE_ADDR']='198.51.100.136'; // RFC 5737 TEST-NET-2; disposable test only.
    $_SERVER['HTTP_AUTHORIZATION']='Bearer '.$assertion;
    try {
        return OAI_MCP::handle(new McpErrorRequest($rpc,$raw));
    } finally {
        if($previous_remote_addr===null) unset($_SERVER['REMOTE_ADDR']);
        else $_SERVER['REMOTE_ADDR']=$previous_remote_addr;
    }
}
$realOk=meBody(meCall($token,'wp_get_site',[]));
meAssert(isset($realOk['result'])&&!isset($realOk['error']),'Real wp_get_site call failed: '.wp_json_encode($realOk));
meAssert(!isset($realOk['result']['isError']),'Real successful tool was flagged as an error');
$realFail=meBody(meCall($token,'wp_read_post',['post_id'=>99999999]));
meAssert(isset($realFail['error'])&&!isset($realFail['result']),'Real missing post was not a JSON-RPC error');

unset($_SERVER['HTTP_AUTHORIZATION']);
OAI_License::deactivate_local_owner();
delete_option($pairOption);
if($oldActive===null)delete_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION);else update_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION,$oldActive,false);
if($oldConnected===null)delete_option(OAI_Gateway_Pairing::CONNECTED_OPTION);else update_option(OAI_Gateway_Pairing::CONNECTED_OPTION,$oldConnected,false);
if($oldEnabled===null)delete_option('oai_mcp_enabled');else update_option('oai_mcp_enabled',$oldEnabled,false);
update_option('home',$oldHome,false);update_option('siteurl',$oldSiteurl,false);
$pairCache=new ReflectionProperty(OAI_Gateway_Pairing::class,'connected');$pairCache->setAccessible(true);$pairCache->setValue(null,null);
unset($GLOBALS['me_signer'],$GLOBALS['me_site_url'],$GLOBALS['me_site_id']);
wp_set_current_user(1);
echo 'PASS '.$mcp_error_checks." real WordPress MCP error-contract assertions\n";
