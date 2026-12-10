<?php
if(getenv('OAI_DISPOSABLE_WP_TEST')!=='1'||!getenv('OAI_PENDING_POST')||(strpos(home_url(),'localhost')===false&&strpos(home_url(),'.test')===false))throw new RuntimeException('Disposable worker only');
wp_set_current_user(1);
if(getenv('OAI_PENDING_MCP_SECRET')){
 require_once dirname(__DIR__).'/wp-ai-admin-cloud/src/Security.php';
 $encoded=(string)getenv('OAI_PENDING_MCP_SECRET');
 $secret=base64_decode(strtr($encoded,'-_','+/').str_repeat('=',(4-strlen($encoded)%4)%4),true);
 if($secret===false||strlen($secret)!==SODIUM_CRYPTO_SIGN_SECRETKEYBYTES){echo wp_json_encode(['error'=>'invalid_test_signing_key']);exit;}
 $signer=new \\WPAICloudGateway\\Signer($secret);
 $body=['jsonrpc'=>'2.0','id'=>'pending-worker-'.wp_generate_password(8,false,false),'method'=>'tools/call','params'=>['name'=>'content.patch','arguments'=>['post_id'=>(int)getenv('OAI_PENDING_POST'),'field'=>'post_content','old_content'=>'alpha','new_content'=>'concurrent']]];
 $raw=\\WPAICloudGateway\\Security::canonical($body);
 $assertion=$signer->siteAuthorization('1',untrailingslashit(home_url('/')),(string)getenv('OAI_PENDING_MCP_SITE_ID'),'mcp:write',$body,time(),'dispatch');
 $request=new WP_REST_Request('POST','/okean-ai/mcp');$request->set_header('content-type','application/json');$request->set_body($raw);$_SERVER['HTTP_AUTHORIZATION']='Bearer '.$assertion;
 $response=OAI_MCP::handle($request);
 if(is_wp_error($response)){echo wp_json_encode(['error'=>$response->get_error_code(),'status'=>absint($response->get_error_data()['status']??0)]);exit;}
 if(!is_object($response)||!method_exists($response,'get_data')){echo wp_json_encode(['error'=>'invalid_mcp_response']);exit;}
 $data=$response->get_data();
 if(isset($data['error'])){$status=absint($data['error']['data']['status']??0);echo wp_json_encode($status===409?['error'=>'oai_duplicate_pending']:['error'=>'rpc_error','status'=>$status,'message'=>(string)($data['error']['message']??'')]);exit;}
 $payload=json_decode((string)($data['result']['content'][0]['text']??''),true);
 if(is_array($payload)&&!empty($payload['_oai_quota_replay'])){echo wp_json_encode(['replay'=>true,'state'=>(string)($payload['state']??'')]);exit;}
 $id=absint($payload['id']??0);
 if(!$id&&!empty($payload['operation_id'])){$id=absint($GLOBALS['wpdb']->get_var($GLOBALS['wpdb']->prepare('SELECT id FROM '.OAI_DB::table().' WHERE operation_id=%s',(string)$payload['operation_id'])));}
 echo wp_json_encode($id>0?['id'=>$id]:['error'=>'unresolvable_operation']);
 exit;
}
$r=new WP_REST_Request('POST','/okean-ai/v1/content/patch');
foreach(['post_id'=>(int)getenv('OAI_PENDING_POST'),'field'=>'post_content','old_content'=>'alpha','new_content'=>'concurrent'] as $k=>$v)$r->set_param($k,$v);
$out=OAI_REST::content_patch($r);
echo wp_json_encode(is_wp_error($out)?['error'=>$out->get_error_code()]:['id'=>(int)$out['id']]);
