<?php
// Production central/native pairing and MCP authentication; WordPress identity/HTTP are fixtures.
declare(strict_types=1);
define('ABSPATH',__DIR__.'/');define('OAI_VERSION','2.1.20');
use WPAICloudGateway\{Core,Store,Vault,Signer,Security,Pairing,Transport,PairingTransport,Fault};
$origin='https://wpaiadmin.ru';$uid=42;$admin=true;$ssl=true;$options=[];$deleteFails=[];$httpOverride=null;$checks=0;
function home_url($path=''){global $origin;return $origin.$path;}
function untrailingslashit($s){return rtrim($s,'/');}
function is_ssl(){global $ssl;return $ssl;}
function current_user_can($cap){global $admin;return $admin;}
function get_current_user_id(){global $uid;return $uid;}
function get_user_by($field,$id){return $id>0?(object)['ID'=>(int)$id]:false;}
function user_can($user,$cap){global $admin;return $admin;}
function wp_set_current_user($id){global $uid;$uid=$id;}
function get_option($key,$default=false){global $options,$origin;return $options[$origin][$key]??$default;}
function wp_salt($scheme='auth'){return 'fixture-auth-salt-for-retry-safe-pairing';}
function add_option($key,$value,$ignored='',$autoload=true){global $options,$origin;if(isset($options[$origin][$key]))return false;$options[$origin][$key]=$value;return true;}
function update_option($key,$value,$autoload=null){global $options,$origin;$options[$origin][$key]=$value;return true;}
function delete_option($key){global $options,$origin,$deleteFails;if(isset($deleteFails[$key]))return false;if(!isset($options[$origin][$key]))return false;unset($options[$origin][$key]);return true;}
function wp_schedule_single_event($when,$hook,$args){return true;}
function wp_unslash($s){return $s;}
function absint($n){return abs((int)$n);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_remote_get($url,$args){global $pairing,$now,$httpOverride;if($httpOverride!==null)return $httpOverride;parse_str(parse_url($url,PHP_URL_QUERY),$q);$data=at('https://wpaiadmin.ru',42,fn()=>$pairing->descriptor($q['state'],$now));return ['response'=>['code'=>200],'body'=>json_encode($data)];}
function wp_remote_retrieve_response_code($r){return $r['response']['code'];}
function wp_remote_retrieve_body($r){return $r['body'];}
class WP_Error {public function __construct(public $code,public $message,public $data=[]){ }public function get_error_code(){return $this->code;}public function get_error_message(){return $this->message;}}
class WP_REST_Response {public function __construct(public $data,public $status=200,public $headers=[]){ }public function set_status($s){$this->status=$s;}public function header($k,$v){$this->headers[$k]=$v;}}
class OAI_License {public static function can($feature){return true;}public static function activate_local_owner($uid){update_option('oai_license',['owner_user_id'=>$uid,'active'=>true],false);return true;}}
class OAI_Rate_Limit {public static function check(...$args){return true;}}
class OAI_REST {public static function site(){return ['url'=>home_url('/')];}}
class OAI_Platform {public static function content_navigation_allowed(){return true;}}
function at($host,$user,callable $fn){global $origin,$uid;$old=[$origin,$uid];$origin=$host;$uid=$user;try{return $fn();}finally{[$origin,$uid]=$old;}}
function check($ok,$message){global $checks;$checks++;if(!$ok)throw new RuntimeException($message);}
function rejects(callable $fn,$reason){try{$fn();}catch(Fault $e){check($e->reason===$reason,'Wrong fault: '.$e->reason);return;}throw new RuntimeException('Expected '.$reason);}
foreach(['Time','Diagnostics','Security','Transport','Store','QuotaPolicy','BatchAccounting','AbilitiesPolicy','Core','Skills','Unsplash','MediaPolicy','Gateway','Pairing'] as $file)require dirname(__DIR__).'/wp-ai-admin-cloud/src/'.$file.'.php';
require dirname(__DIR__).'/includes/class-oai-gateway-pairing.php';require dirname(__DIR__).'/includes/class-oai-mcp.php';
class BrowserTransport implements Transport,PairingTransport {
 public $wrongSite=false;public $lastToken='';public $dropNextPairingResponse=false;
 public function pairing(string $home,string $action,array $p=[]):array {
  return at($home,7,function()use($action,$p){global $now;if($action==='capabilities')return ['protocol'=>'wpai-browser-pairing-v1','site_url'=>$this->wrongSite?'https://mismatch.example':untrailingslashit(home_url('/'))];$r=OAI_Gateway_Pairing::exchange($p,$now);if(is_wp_error($r))throw new Fault($r->code,401);$this->lastToken=$r['token'];if($this->dropNextPairingResponse){$this->dropNextPairingResponse=false;throw new Fault('upstream_outcome_unknown',502);}return $r;});
 }
 public function rpc(string $home,string $token,array $p):array {
  return at($home,7,function()use($token,$p,$home){global $now;$body=Security::canonical($p);
   if(($p['params']['name']??'')==='system_manifest'){
    $actor=OAI_Gateway_Pairing::authenticate($token,$body,$now);if(!$actor)throw new Fault('upstream_outcome_unknown',502);
    return ['jsonrpc'=>'2.0','id'=>$p['id'],'result'=>['content'=>[['type'=>'text','text'=>json_encode(['plugin_name'=>'WP AI Admin','site_id'=>'site-'.hash('sha256',$home),'installation_id'=>'inst-'.hash('sha256',$home),'release'=>['production_defaults'=>['direct_live_writes'=>false]]])]]]];
   }
   $_SERVER['HTTP_AUTHORIZATION']='Bearer '.$token;$req=new class($p,$body){public function __construct(private $p,private $body){}public function get_json_params(){return $this->p;}public function get_body(){return $this->body;}};$r=OAI_MCP::handle($req);return $r->data;
  });
 }
}
$db=tempnam(sys_get_temp_dir(),'pairing-');$store=new Store(new PDO('sqlite:'.$db),'pair_fixture_');$store->migrate();$vault=new Vault(str_repeat('p',32));$transport=new BrowserTransport();$keys=sodium_crypto_sign_keypair();
$policy=json_decode(file_get_contents(dirname(__DIR__).'/wp-ai-admin-cloud/config/plans.json'),true);
// Pairing fixture exercises two sites independently of production plan capacity.
$policy['site_limits']=array_fill_keys(['free','daily','pro','business','businesspro'],50);
$signer=new Signer(sodium_crypto_sign_secretkey($keys));$core=new Core($store,$vault,$transport,$policy,$signer);
$pairing=new Pairing($core,$vault,$transport);$now=time();
$preflight=$pairing->checkSite('42','https://okean.market',$now);
check($preflight['site_url']==='https://okean.market'&&$preflight['pairing_available']===true,'Preflight failed');
check(count($core->sites('42'))===0,'Preflight registered a site without consent');
$transport->wrongSite=true;rejects(fn()=>$pairing->checkSite('42','https://okean.market',$now),'pairing_client_update_required');$transport->wrongSite=false;
rejects(fn()=>$pairing->checkSite('42','http://okean.market',$now),'public_https_site_required');
function begin($home){global $pairing,$now;$url=$pairing->start('42',$home,'Николай',$now);parse_str(parse_url($url,PHP_URL_QUERY),$q);return $q['state'];}
function approve($home,$state){global $now;return at($home,7,function()use($state){global $now;$r=OAI_Gateway_Pairing::request($state,$now);check(!is_wp_error($r),'Trusted descriptor rejected');return OAI_Gateway_Pairing::issue_code($r,$now);});}
$state=begin('https://okean.market');$descriptor=$pairing->descriptor($state,$now);check(!isset($descriptor['verifier']),'PKCE verifier leaked');
check($descriptor['callback']===Pairing::CALLBACK&&$descriptor['account_label']==='Николай','Wrong callback/account identity');
check(($descriptor['usage_projection']??null)==='wpai-site-usage-v1'&&is_string($descriptor['signing_public_key']??null)&&preg_match('/^[a-f0-9]{16}$/D',$descriptor['signing_key_id']??'')===1,'Pairing did not publish the usage projection key');
$code=approve('https://okean.market',$state);check(is_string($code)&&strlen($code)===43,'Code missing');
$pending=get_option('wpai_pair_request_'.hash('sha256',$state));$verifier=$vault->open($pending['verifier'],'pairing:'.$state);
at('https://okean.market',7,function()use($state,$code){global $now;$r=OAI_Gateway_Pairing::exchange(['state'=>$state,'code'=>$code,'verifier'=>str_repeat('x',43),'callback'=>Pairing::CALLBACK],$now);check(is_wp_error($r),'Wrong verifier accepted');});
rejects(fn()=>$pairing->complete('99',$state,$code,$now),'pairing_account_mismatch');
$site=$pairing->complete('42',$state,$code,$now);$token=$transport->lastToken;
check($site['home']==='https://okean.market'&&count($core->sites('42'))===1,'Automatic registration failed');
check(!str_contains(json_encode($options['https://okean.market']),$token),'Native credential stored in plaintext');
$credential=null;foreach($options['https://okean.market'] as $key=>$value){if(str_starts_with($key,OAI_Gateway_Pairing::CREDENTIAL_PREFIX))$credential=$value;}
check(is_array($credential)&&($credential['status_key']??'')===OAI_Gateway_Pairing::site_status_key($state,$verifier),'Native read key not derived from the PKCE verifier');
check(($credential['usage_projection']??'')==='wpai-site-usage-v1'&&($credential['signing_public_key']??'')===$descriptor['signing_public_key'],'Native projection key binding lost');
$usage=$core->siteUsage('https://okean.market',$credential['status_key'],$now,'2.1.20');
check(($usage['contract']??'')==='wpai-site-usage-v1'&&($usage['site_id']??'')===$site['id'],'Cloud usage projection missing after pairing');
check(!str_contains(json_encode($usage),$token),'Projection exposed the site token');
$row=$store->row('SELECT * FROM '.$store->table('sites').' WHERE id=?',[$site['id']]);check(!str_contains($row['token_sealed'],$token),'Central token stored in plaintext');
$retriedSite=$pairing->complete('42',$state,$code,$now);check($retriedSite['id']===$site['id']&&count($core->sites('42'))===1,'Repeated successful callback did not converge on the same site');
at('https://okean.market',7,function()use($state,$code,$verifier,$token){global $now;$r=OAI_Gateway_Pairing::exchange(['state'=>$state,'code'=>$code,'verifier'=>$verifier,'callback'=>Pairing::CALLBACK],$now);check(!is_wp_error($r)&&$r['token']===$token,'Authenticated retry did not return the same exchange token');});
$stateRetry=begin('https://okean.market');$codeRetry=approve('https://okean.market',$stateRetry);$transport->dropNextPairingResponse=true;rejects(fn()=>$pairing->complete('42',$stateRetry,$codeRetry,$now),'upstream_outcome_unknown');check(is_array(get_option('wpai_pair_request_'.hash('sha256',$stateRetry))),'Cloud consumed pairing state after a lost Native response');$retrySite=$pairing->complete('42',$stateRetry,$codeRetry,$now);check($retrySite['id']===$site['id']&&count($core->sites('42'))===1,'Retry after lost Native response did not complete pairing idempotently');
$state2=begin('https://wpaiadmin.ru');$code2=approve('https://wpaiadmin.ru',$state2);$site2=$pairing->complete('42',$state2,$code2,$now);
check(count($core->sites('42'))===2&&$site2['id']!==$site['id'],'Two-site registration failed');
$access=$core->mint('42',[$site['id'],$site2['id']],['mcp:read','mcp:write'],$now);$actor=$core->authenticate($access['access_token'],$now);
try{$catalog=$core->catalog($actor,$site['id'],$now);}catch(Fault $e){throw new RuntimeException('Signed Native catalog dispatch failed: '.$e->reason);}
check(in_array('wp.get_site',array_column($catalog,'name'),true),'Native MCP catalog omitted wp.get_site');
foreach([$site,$site2] as $s){$r=$core->call($actor,$s['id'],'wp.get_site',[],'read-'.$s['id'],$now);check($r['state']==='succeeded','Read dispatch failed');$json=str_replace('\\/','/',json_encode($r,JSON_UNESCAPED_SLASHES));check(str_contains($json,$s['home']),'Read crossed site boundary');}
$state3=begin('https://okean.market');$code3=approve('https://okean.market',$state3);$again=$pairing->complete('42',$state3,$code3,$now);check($again['id']===$site['id']&&count($core->sites('42'))===2,'Reconnect duplicated site');
$freshToken=$transport->lastToken;$state3Pending=get_option('wpai_pair_request_'.hash('sha256',$state3));$state3Verifier=$vault->open($state3Pending['verifier'],'pairing:'.$state3);$core->disconnect('42',$site['id'],$now);
$state4=begin('https://okean.market');$code4=approve('https://okean.market',$state4);$restored=$pairing->complete('42',$state4,$code4,$now);$activeToken=$transport->lastToken;$state4Pending=get_option('wpai_pair_request_'.hash('sha256',$state4));$state4Verifier=$vault->open($state4Pending['verifier'],'pairing:'.$state4);check($restored['id']!==$site['id'],'Revoked registration ID reused');
rejects(fn()=>$core->catalog($actor,$restored['id'],$now),'scope_or_site_denied');
at('https://okean.market',7,function()use($freshToken,$activeToken,$state4,$code4,$state4Verifier,$site,$signer){global $now,$admin;$usageKey='oai_cloud_usage_'.substr(hash('sha256',$activeToken),0,32);$credentialKey=OAI_Gateway_Pairing::CREDENTIAL_PREFIX.hash('sha256',$activeToken);$credential=get_option($credentialKey);$exchangeKey=$credential['pair_exchange_key']??'';check(is_string($exchangeKey)&&str_starts_with($exchangeKey,'oai_pair_exchange_'),'Exchange retry key missing from active credential');add_option($usageKey,['cached'=>true],'',false);$request=['jsonrpc'=>'2.0','id'=>'auth-test','method'=>'tools/list'];$body=Security::canonical($request);$assertion=$signer->siteAuthorization('42','https://okean.market',$site['id'],'mcp:read',$request,$now,'dispatch');$r=OAI_Gateway_Pairing::authenticate($assertion,$body,$now);check($r['user']->ID===7,'Cloud-signed assertion owner lost');check(OAI_Gateway_Pairing::authenticate($freshToken,$body,$now)===false,'Legacy or superseded pairing secret still authenticates MCP');$admin=false;$demoted=$signer->siteAuthorization('42','https://okean.market',$site['id'],'mcp:read',$request,$now,'dispatch');check(OAI_Gateway_Pairing::authenticate($demoted,$body,$now)===false,'Demoted administrator retained access');$admin=true;check(OAI_Gateway_Pairing::revoke(hash('sha256',$activeToken))===true,'Revocation failed');check(get_option($usageKey)===false,'Revocation kept a stale usage projection');check(get_option($exchangeKey)===false,'Revocation kept an encrypted retry response that could recreate credentials');$revoked=$signer->siteAuthorization('42','https://okean.market',$site['id'],'mcp:read',$request,$now,'dispatch');check(OAI_Gateway_Pairing::authenticate($revoked,$body,$now)===false,'Revoked signing credential accepted');$replay=OAI_Gateway_Pairing::exchange(['state'=>$state4,'code'=>$code4,'verifier'=>$state4Verifier,'callback'=>OAI_Gateway_Pairing::CALLBACK],$now);check(is_wp_error($replay),'Revoked pairing response was replayed to recreate a credential');});
$cancel=begin('https://cancel.example');$pairing->cancel('42',$cancel,$now);rejects(fn()=>$pairing->descriptor($cancel,$now),'pairing_request_expired');
$expired=begin('https://expire.example');rejects(fn()=>$pairing->descriptor($expired,$now+601),'pairing_request_expired');
$bad=begin('https://bad.example');$httpOverride=['response'=>['code'=>200],'body'=>json_encode($pairing->descriptor($bad,$now)+[])];
$altered=json_decode($httpOverride['body'],true);$altered['callback']='https://evil.example/callback';$httpOverride['body']=json_encode($altered);
at('https://bad.example',7,function()use($bad){global $now;check(is_wp_error(OAI_Gateway_Pairing::request($bad,$now)),'Untrusted callback accepted');});$httpOverride=null;
$transport->wrongSite=true;rejects(fn()=>begin('https://wrong.example'),'pairing_client_update_required');$transport->wrongSite=false;
rejects(fn()=>$pairing->descriptor('bad',$now),'invalid_pairing_state');
$state5=begin('https://admin.example');at('https://admin.example',7,function()use($state5){global $admin,$now,$ssl;$r=OAI_Gateway_Pairing::request($state5,$now);$admin=false;check(is_wp_error(OAI_Gateway_Pairing::issue_code($r,$now)),'Non-admin consent accepted');$admin=true;$ssl=false;check(is_wp_error(OAI_Gateway_Pairing::issue_code($r,$now)),'HTTP consent accepted');$ssl=true;});
$now+=61; // Start a fresh per-minute pairing-rate-limit slot for the final retry case.
$race=begin('https://race.example');$raceCode=approve('https://race.example',$race);$raceKey='wpai_pair_request_'.hash('sha256',$race);$raceSite=$pairing->complete('42',$race,$raceCode,$now);$raceToken=$transport->lastToken;check($raceSite['home']==='https://race.example'&&is_array(get_option($raceKey)),'Successful callback did not retain its short-lived retry state');$raceAgain=$pairing->complete('42',$race,$raceCode,$now);check($raceAgain['id']===$raceSite['id']&&$transport->lastToken===$raceToken,'Repeated final callback did not converge on one site credential');
$racePending=get_option($raceKey);$raceVerifier=$vault->open($racePending['verifier'],'pairing:'.$race);
at('https://race.example',7,function()use($race,$raceCode,$raceVerifier){global $deleteFails,$now;$key='oai_pair_code_'.hash('sha256',$raceCode);$deleteFails[$key]=true;$p=['state'=>$race,'code'=>$raceCode,'verifier'=>$raceVerifier,'callback'=>Pairing::CALLBACK];$r=OAI_Gateway_Pairing::exchange($p,$now);check(!is_wp_error($r),'Native exchange failed when best-effort one-use code cleanup was unavailable');$again=OAI_Gateway_Pairing::exchange($p,$now);check(!is_wp_error($again)&&$again['token']===$r['token'],'Native exchange retry did not return the exact same token');unset($deleteFails[$key]);$r=OAI_Gateway_Pairing::exchange($p,$now+601);check(is_wp_error($r),'Expired native exchange result was accepted');});
// The existing manual token hash is independent from every newly paired credential.
at('https://okean.market',7,function(){check(get_option('oai_mcp_token_hash','untouched')==='untouched','Pairing rotated manual token');});
$buildMetadata=file_get_contents(dirname(__DIR__).'/BUILD-SIGNATURE.txt');
check(is_string($buildMetadata)&&str_contains($buildMetadata,'58 browser-pairing assertions including revoked-exchange replay rejection'),'Build metadata is not synchronized with the pairing regression suite');
@unlink($db);@unlink($db.'-wal');@unlink($db.'-shm');echo "PASS $checks browser pairing assertions; two sites, PKCE, owner binding, replay, revocation and native MCP read\n";
