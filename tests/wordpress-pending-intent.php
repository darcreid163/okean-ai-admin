<?php
/** Duplicate rejection is not replay, approval or a Cloud charging policy. */
if(getenv('OAI_DISPOSABLE_WP_TEST')!=='1'||(strpos(home_url(),'localhost')===false&&strpos(home_url(),'.test')===false))throw new RuntimeException('Disposable WordPress required');
class PendingFixture {public static $ids=[];public static $checks=0;}
function pendingAssert($ok,$why){++PendingFixture::$checks;if(!$ok)throw new RuntimeException($why);}
function pendingOk($out){if(is_wp_error($out))throw new RuntimeException('Unexpected creation failure: '.$out->get_error_code());$id=is_array($out)?(int)$out['id']:(int)$out;PendingFixture::$ids[]=$id;return $id;}
function pendingError($out,$code){pendingAssert(is_wp_error($out)&&$out->get_error_code()===$code,'Expected '.$code);pendingAssert(array_keys($out->get_error_data())===['status'],'Existing operation identifier/evidence disclosed');}
function pendingPatch($post,$new='beta'){$r=new WP_REST_Request('POST','/okean-ai/v1/content/patch');foreach(['post_id'=>$post,'field'=>'post_content','old_content'=>'alpha','new_content'=>$new] as $k=>$v)$r->set_param($k,$v);return OAI_REST::content_patch($r);}
require_once dirname(__DIR__).'/wp-ai-admin-cloud/src/Security.php';
final class PendingMcpRequest{private $body;private $raw;public function __construct($body,$raw){$this->body=$body;$this->raw=$raw;}public function get_json_params(){return $this->body;}public function get_body(){return $this->raw;}}
function pendingMcp($post,$new='beta',$requestId='pending-mcp'){$body=['jsonrpc'=>'2.0','id'=>$requestId,'method'=>'tools/call','params'=>['name'=>'content.patch','arguments'=>['post_id'=>(int)$post,'field'=>'post_content','old_content'=>'alpha','new_content'=>$new]]];$raw=\WPAICloudGateway\Security::canonical($body);$signer=$GLOBALS['pending_signer']??null;if(!$signer instanceof \WPAICloudGateway\Signer)throw new RuntimeException('Cloud assertion signer fixture missing');$assertion=$signer->siteAuthorization('1',(string)$GLOBALS['pending_site_url'],(string)$GLOBALS['pending_site_id'],'mcp:write',$body,time(),'dispatch');$_SERVER['HTTP_AUTHORIZATION']='Bearer '.$assertion;$request=new PendingMcpRequest($body,$raw);$response=OAI_MCP::handle($request);if(is_wp_error($response))return ['error'=>['code'=>-32000,'message'=>$response->get_error_code(),'data'=>$response->get_error_data()]];if(!is_object($response)||!method_exists($response,'get_data'))return ['error'=>['code'=>-32000,'message'=>'invalid_mcp_response','data'=>['status'=>500]]];return $response->get_data();}
function pendingMcpFailure($body,$why){pendingAssert(is_array($body)&&empty($body['result'])&&isset($body['error']),'MCP error expected: '.$why);pendingAssert(($body['error']['code']??0)===-32000,'MCP duplicate error code');pendingAssert(($body['error']['data']['status']??0)===409,'MCP duplicate status');pendingAssert(array_keys($body['error']['data'])===['status'],'MCP duplicate disclosed existing operation evidence');return $body['error'];}
function pendingMcpId($body){global $wpdb;pendingAssert(is_array($body)&&empty($body['error'])&&isset($body['result']['content'][0]['text']),'MCP success expected');$raw=(string)$body['result']['content'][0]['text'];$payload=json_decode($raw,true);pendingAssert(is_array($payload),'MCP success payload is not JSON: '.substr($raw,0,500));$id=absint($payload['id']??0);if(!$id&&!empty($payload['operation_id'])){$id=absint($wpdb->get_var($wpdb->prepare('SELECT id FROM '.OAI_DB::table().' WHERE operation_id=%s',(string)$payload['operation_id'])));}pendingAssert($id>0,'MCP success payload has no resolvable operation identifier; keys: '.implode(',',array_keys($payload)));PendingFixture::$ids[]=$id;return $id;}function pendingMcpReplay($body){pendingAssert(is_array($body)&&empty($body['error'])&&isset($body['result']['content'][0]['text']),'MCP replay response expected');$payload=json_decode((string)$body['result']['content'][0]['text'],true);pendingAssert(is_array($payload)&&!empty($payload['_oai_quota_replay']),'MCP exact retry did not return quota replay metadata');pendingAssert(($payload['state']??'')==='succeeded'&&($payload['charged_units']??-1)===0,'MCP exact retry replay state/charge mismatch');pendingAssert(array_key_exists('original_output_retained',$payload)&&$payload['original_output_retained']===false,'MCP replay unexpectedly retained original output');return $payload;}
function pendingRow($target,$after,$meta='{}'){return ['operation_id'=>OAI_Operations::new_id('TEST'),'status'=>'pending','type'=>'option_update','target'=>$target,'before_data'=>'{"old":true}','after_data'=>$after,'meta_data'=>$meta,'risk'=>'high','phase'=>'awaiting_approval','created_at'=>current_time('mysql',true),'expires_at'=>gmdate('Y-m-d H:i:s',time()+3600)];}
wp_set_current_user(1);global $wpdb;$post=0;$racePost=0;$actor=0;$workers=[];$mcpWorkers=[];$lock='';$other=null;$licensePrior=null;$licenseActivated=false;$pairOption=null;$activePrior=get_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION,null);$connectedPrior=get_option(OAI_Gateway_Pairing::CONNECTED_OPTION,null);$oldHome=get_option('home');$oldSiteurl=get_option('siteurl');$siteId='reg_'.bin2hex(random_bytes(16));$pairingCache=new ReflectionProperty(OAI_Gateway_Pairing::class,'connected');$pairingCacheBefore=$pairingCache->getValue();
try{
 // The production signer deliberately requires HTTPS. Use a reserved .test
 // origin for this disposable fixture and restore the original site URL below.
 $fixtureSite='https://pending-intent.example.test';update_option('home',$fixtureSite,false);update_option('siteurl',$fixtureSite,false);
 $post=wp_insert_post(['post_title'=>'Disposable pending intent','post_type'=>'page','post_status'=>'draft','post_content'=>'alpha'],true);if(is_wp_error($post))throw new RuntimeException('Cannot create post');
 $id=pendingOk(pendingPatch($post));$row=OAI_DB::get($id);$count=OAI_DB::count_all();
 $audits=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.OAI_DB::audit_table().' WHERE operation_db_id=%d',$id),ARRAY_A);
 pendingError(pendingPatch($post),'oai_duplicate_pending');
 pendingAssert(OAI_DB::count_all()===$count&&OAI_DB::get($id)===$row,'Duplicate changed row/count');
 pendingAssert($wpdb->get_results($wpdb->prepare('SELECT * FROM '.OAI_DB::audit_table().' WHERE operation_db_id=%d',$id),ARRAY_A)===$audits,'Duplicate changed audit');
 pendingAssert(get_post_field('post_content',$post)==='alpha','Planning changed live content');
 // MCP content.patch uses the same canonical identity and atomic guard as REST.
 $licensePrior=get_option('oai_license',null);
 $license=OAI_License::activate_local_owner(1);pendingAssert(!is_wp_error($license)&&($license['mode']??'')==='disposable-test-only','Cannot activate a disposable feature-only fixture');$licenseActivated=true;
 $keys=sodium_crypto_sign_keypair();$secret=sodium_crypto_sign_secretkey($keys);$public=sodium_crypto_sign_publickey($keys);$publicB64=rtrim(strtr(base64_encode($public),'+/','-_'),'=');$keyId=substr(hash('sha256',$public),0,16);$GLOBALS['pending_signer']=new \WPAICloudGateway\Signer($secret);$GLOBALS['pending_site_url']=untrailingslashit(home_url('/'));$GLOBALS['pending_site_id']=$siteId;
 $credentialHash=hash('sha256',random_bytes(32));$pairOption=OAI_Gateway_Pairing::CREDENTIAL_PREFIX.$credentialHash;pendingAssert(add_option($pairOption,['user_id'=>1,'account_id'=>'1','account_label'=>'Disposable pending-intent fixture','site_url'=>$GLOBALS['pending_site_url'],'created_at'=>time(),'signing_public_key'=>$publicB64,'signing_key_id'=>$keyId],'',false),'Cannot create signed Cloud pairing fixture');update_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION,$credentialHash,false);update_option(OAI_Gateway_Pairing::CONNECTED_OPTION,1,false);$pairingCache->setValue(null,null);putenv('OAI_PENDING_MCP_SECRET='.rtrim(strtr(base64_encode($secret),'+/','-_'),'='));putenv('OAI_PENDING_MCP_SITE_ID='.$siteId);
 $error=pendingMcpFailure(pendingMcp($post),'MCP duplicate of a REST pending intent was accepted');
 pendingAssert(OAI_DB::count_all()===$count,'MCP duplicate changed the operation count');
 pendingAssert(OAI_DB::get($id)===$row,'MCP duplicate changed the stored row');
 pendingAssert($wpdb->get_results($wpdb->prepare('SELECT * FROM '.OAI_DB::audit_table().' WHERE operation_db_id=%d',$id),ARRAY_A)===$audits,'MCP duplicate changed audit');
 pendingAssert(get_post_field('post_content',$post)==='alpha','MCP planning changed live content');
 pendingAssert(!isset($error['data']['id'])&&!isset($error['data']['operation_id']),'MCP duplicate returned an operation identifier');
 $mcpId=pendingMcpId(pendingMcp($post,'mcp-delta','pending-mcp-delta'));
 pendingAssert($mcpId!==$id,'MCP reused another intent');
 pendingAssert(OAI_DB::count_all()===$count+1,'MCP first intent did not create exactly one row');
 pendingAssert(get_post_field('post_content',$post)==='alpha','MCP first intent wrote live content');
 $mcpCount=OAI_DB::count_all();
 pendingMcpFailure(pendingMcp($post,'mcp-delta','pending-mcp-delta-repeat'),'Repeated paired request was not rejected by the intent guard');
 pendingAssert(OAI_DB::count_all()===$mcpCount,'Repeated paired request created another operation');
 pendingMcpId(pendingMcp($post,'mcp-delta-other','pending-mcp-delta-other'));
 pendingAssert(OAI_DB::count_all()===$mcpCount+1,'MCP rejected a genuinely different payload');
 OAI_DB::update($mcpId,['status'=>'applied']);
 $mcpAfterApply=pendingMcpId(pendingMcp($post,'mcp-delta','pending-mcp-delta-after-terminal'));
 pendingAssert($mcpAfterApply!==$mcpId&&OAI_DB::count_all()===$mcpCount+2,'MCP did not allow a new intent after a terminal state');
 pendingOk(pendingPatch($post,'gamma'));
 wp_update_post(['ID'=>$post,'post_content'=>'alpha external']);pendingOk(pendingPatch($post));wp_update_post(['ID'=>$post,'post_content'=>'alpha']);
 foreach(['approved','applying','apply_failed','rollback_pending','rolling_back','rollback_failed','uncertain','unknown'] as $status){OAI_DB::update($id,['status'=>$status,'expires_at'=>gmdate('Y-m-d H:i:s',time()+3600)]);pendingError(pendingPatch($post),'oai_duplicate_pending');}
 OAI_DB::update($id,['status'=>'apply_failed','expires_at'=>'2000-01-01 00:00:00']);pendingError(pendingPatch($post),'oai_duplicate_pending');
 foreach(['rejected','rolled_back','expired','applied','proved'] as $status){OAI_DB::update($id,['status'=>$status]);$id=pendingOk(pendingPatch($post));}
 foreach(['pending','approved'] as $status){OAI_DB::update($id,['status'=>$status,'expires_at'=>'2000-01-01 00:00:00']);$id=pendingOk(pendingPatch($post));}
 // Cross-actor requests never receive another actor's operation or evidence.
 $actor=wp_insert_user(['user_login'=>'pending-'.wp_generate_uuid4(),'user_pass'=>wp_generate_password(),'role'=>'administrator']);if(is_wp_error($actor))throw new RuntimeException('Cannot create actor');
 wp_set_current_user($actor);$foreign=pendingOk(pendingPatch($post));pendingAssert($foreign!==$id,'Cross-actor result reused');wp_set_current_user(1);
 $key='wp_ai_admin_test_matrix_pending_'.str_replace('-','',wp_generate_uuid4());
 $data=pendingRow($key,'{"a":1.0,"b":[1,2]}','{"nested":{"x":true,"y":false}}');
 $canonical=pendingOk(OAI_DB::insert($data));
 $reordered=array_replace($data,['operation_id'=>OAI_Operations::new_id('TEST'),'after_data'=>'{"b":[1,2],"a":1.0}','meta_data'=>'{"nested":{"y":false,"x":true}}']);pendingError(OAI_DB::insert($reordered),'oai_duplicate_pending');
 foreach(['{"a":1,"b":[1,2]}','{"a":"1","b":[1,2]}','{"a":1.0,"b":[2,1]}'] as $after)pendingOk(OAI_DB::insert(array_replace($data,['operation_id'=>OAI_Operations::new_id('TEST'),'after_data'=>$after])));
 // A caller cannot forge the stored server fingerprint.
 $forged=$data;$forged['operation_id']=OAI_Operations::new_id('TEST');$forged['meta_data']='{"nested":{"x":true,"y":false},"_wpai_pending_intent":"forged"}';pendingError(OAI_DB::insert($forged),'oai_duplicate_pending');
 // Outer transactions must fail closed: lock release cannot precede commit.
 $wpdb->query('START TRANSACTION');try{pendingError(OAI_DB::insert($data),'oai_intent_transaction');}finally{$wpdb->query('ROLLBACK');}
 // A competing connection owns the same named lock.
 $fingerprint=json_decode(OAI_DB::get($canonical)['meta_data'],true)['_wpai_pending_intent'];
 $lock='oai_intent_'.substr(hash('sha256',DB_NAME.'|'.OAI_DB::table().'|'.$fingerprint),0,50);
 pendingAssert((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))==='1','Cannot hold fixture lock');
 $primary=$wpdb;$other=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);$other->set_prefix($primary->prefix);
 try{$wpdb=$other;pendingError(OAI_DB::insert($data),'oai_intent_busy');}finally{$wpdb=$primary;$primary->get_var($primary->prepare('SELECT RELEASE_LOCK(%s)',$lock));$lock='';$other->close();$other=null;}
 $wpdb->query('SET autocommit=0');try{pendingError(OAI_DB::insert($data),'oai_intent_transaction');}finally{$wpdb->query('SET autocommit=1');}
 // A lost lock is checked by the INSERT, not just by a preceding SELECT.
 $release=function($sql)use($lock,$fingerprint){global $wpdb;if(str_starts_with($sql,'INSERT INTO '.OAI_DB::table().' ')){$name='oai_intent_'.substr(hash('sha256',DB_NAME.'|'.OAI_DB::table().'|'.$fingerprint),0,50);$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$name));}return $sql;};
 OAI_DB::update($canonical,['status'=>'rejected']);$beforeLoss=OAI_DB::count_all();
 add_filter('query',$release);try{pendingError(OAI_DB::insert($data),'oai_intent_busy');}finally{remove_filter('query',$release);}
 pendingAssert(OAI_DB::count_all()===$beforeLoss,'Lost lock permitted an unguarded insert');
 $breakInsert=function($sql){return str_starts_with($sql,'INSERT INTO '.OAI_DB::table().' ')?'INSERT INTO '.OAI_DB::table().' (synthetic_missing_column) VALUES (1)':$sql;};
 $silent=$wpdb->suppress_errors();add_filter('query',$breakInsert);try{pendingError(OAI_DB::insert($data),'oai_intent_storage');}finally{remove_filter('query',$breakInsert);$wpdb->suppress_errors($silent);}
 pendingAssert(OAI_DB::count_all()===$beforeLoss,'Storage error created an operation');
 pendingOk(OAI_DB::insert(array_replace($data,['operation_id'=>OAI_Operations::new_id('TEST')])));
 // Six fresh WordPress processes race on a new intent, with one SQL winner.
 putenv('OAI_PENDING_POST='.$post);
 for($i=0;$i<6;$i++){$pipes=[];$process=proc_open([PHP_BINARY,$_SERVER['argv'][0],'--path='.ABSPATH,'--allow-root','--quiet','eval-file',(getenv('GITHUB_WORKSPACE')?:getcwd()).'/tests/wordpress-pending-intent-worker.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);pendingAssert(is_resource($process),'Cannot start worker');$workers[]=[$process,$pipes];}
 $wins=0;$denied=0;
 foreach($workers as [$process,$pipes]){$text=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);$out=json_decode($text,true);pendingAssert($exit===0&&is_array($out),'Worker failed: '.$errors);if(isset($out['id'])){$wins++;PendingFixture::$ids[]=(int)$out['id'];}elseif(($out['error']??'')==='oai_duplicate_pending')$denied++;}
 $workers=[];pendingAssert($wins===1&&$denied===5,'Concurrent requests created duplicate operations');
 // The same race through the MCP transport must also produce one SQL winner.
 $racePost=wp_insert_post(['post_title'=>'Disposable MCP pending race','post_type'=>'page','post_status'=>'draft','post_content'=>'alpha'],true);if(is_wp_error($racePost))throw new RuntimeException('Cannot create race post');
 $raceBefore=OAI_DB::count_all();
 putenv('OAI_PENDING_POST='.$racePost);
 for($i=0;$i<6;$i++){$pipes=[];$process=proc_open([PHP_BINARY,$_SERVER['argv'][0],'--path='.ABSPATH,'--allow-root','--quiet','eval-file',(getenv('GITHUB_WORKSPACE')?:getcwd()).'/tests/wordpress-pending-intent-worker.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);pendingAssert(is_resource($process),'Cannot start MCP worker');$mcpWorkers[]=[$process,$pipes];}
 $wins=0;$replays=0;$errors=0;$workerResults=[];
 foreach($mcpWorkers as [$process,$pipes]){$text=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);$out=json_decode($text,true);$workerResults[]=['exit'=>$exit,'stdout'=>trim($text),'stderr'=>trim($stderr)];if($exit!==0||!is_array($out)){$errors++;continue;}if(isset($out['id'])){$wins++;PendingFixture::$ids[]=(int)$out['id'];}elseif(!empty($out['replay'])&&($out['state']??'')==='succeeded')$replays++;elseif(isset($out['error']))$errors++;else $errors++;}
 $mcpWorkers=[];putenv('OAI_PENDING_MCP_SECRET');putenv('OAI_PENDING_MCP_SITE_ID');
 pendingAssert($wins===1&&$errors===5&&$replays===0,'Concurrent paired MCP requests mismatch: wins='.$wins.' errors='.$errors.' replays='.$replays.' workers='.wp_json_encode($workerResults));
 pendingAssert(OAI_DB::count_all()===$raceBefore+1,'MCP race changed the operation count by more than one');
 pendingAssert(get_post_field('post_content',$racePost)==='alpha','Concurrent MCP planning wrote live content');
 pendingAssert(get_post_field('post_content',$post)==='alpha','Concurrent planning wrote live content');
 echo 'PASS: '.PendingFixture::$checks." pending-intent checks, canonical typed payloads, actor/expiry/uncertain fences, transaction/lock loss, REST+MCP duplicate parity and 6-process single-winner creation over both transports\n";
}finally{
 foreach($workers as [$process,$pipes]){foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);if(is_resource($process)){proc_terminate($process);proc_close($process);}}
 foreach($mcpWorkers as [$process,$pipes]){foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);if(is_resource($process)){proc_terminate($process);proc_close($process);}}
 putenv('OAI_PENDING_POST');putenv('OAI_PENDING_MCP_SECRET');putenv('OAI_PENDING_MCP_SITE_ID');wp_set_current_user(1);if($pairOption!==null)delete_option($pairOption);if($activePrior===null)delete_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION);else update_option(OAI_Gateway_Pairing::ACTIVE_CREDENTIAL_OPTION,$activePrior,false);if($connectedPrior===null)delete_option(OAI_Gateway_Pairing::CONNECTED_OPTION);else update_option(OAI_Gateway_Pairing::CONNECTED_OPTION,$connectedPrior,false);$pairingCache->setValue(null,$pairingCacheBefore);if($oldHome===false)delete_option('home');else update_option('home',$oldHome,false);if($oldSiteurl===false)delete_option('siteurl');else update_option('siteurl',$oldSiteurl,false);delete_option('oai_mcp_token_hash');delete_option('oai_mcp_token_user_id');
 if($licenseActivated){if($licensePrior===null)delete_option('oai_license');else update_option('oai_license',(array)$licensePrior,false);}
 foreach(PendingFixture::$ids as $id){$wpdb->delete(OAI_DB::audit_table(),['operation_db_id'=>$id]);$wpdb->delete(OAI_DB::table(),['id'=>$id]);}
 if($racePost&&!is_wp_error($racePost))wp_delete_post($racePost,true);
 if($post)wp_delete_post($post,true);
 if($actor&&!is_wp_error($actor)){require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user($actor);}
}
