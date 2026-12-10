<?php
/**
 * Regression tests for durable AI Lifecycle Control authorization.
 * Run: php tests/ai-lifecycle-principal.php
 */
define('ABSPATH', __DIR__);
define('OAI_BUILD_ID', 'lifecycle-test-build');
define('ARRAY_A', 'ARRAY_A');

function absint($v){return abs((int)$v);}
function user_can($id,$cap){return $cap==='manage_options' && in_array((int)$id,array(7,8),true);}
function get_option($key,$default=false){return $GLOBALS['test_options'][$key]??$default;}
function update_option($key,$value,$autoload=null){$GLOBALS['test_options'][$key]=$value;return true;}
function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
function wp_salt($scheme='auth'){return 'test-site-auth-salt';}
function home_url($path='/'){return ($GLOBALS['test_home']??'https://example.test').$path;}
function site_url($path='/'){return 'https://example.test/wp'.$path;}
function get_current_blog_id(){return 1;}
function untrailingslashit($value){return rtrim((string)$value,'/');}
function sanitize_key($value){return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$value));}
function is_wp_error($value){return $value instanceof WP_Error;}

class WP_Error {
 private $code; private $message; private $data;
 public function __construct($code,$message='',$data=array()){$this->code=$code;$this->message=$message;$this->data=$data;}
 public function get_error_code(){return $this->code;}
 public function get_error_message(){return $this->message;}
 public function get_error_data(){return $this->data;}
}
class WP_REST_Request {
 private $route; private $params=array();
 public function __construct($method,$route){$this->route=$route;}
 public function set_url_params($params){$this->params=$params;}
 public function get_route(){return $this->route;}
}
class WP_REST_Response {
 private $data;
 public function __construct($data,$status=200,$headers=array()){$this->data=$data;}
 public function get_data(){return $this->data;}
}
class OAI_License {
 public static function can($feature){return true;}
}
class TestWpdb {
 public $creator_ids=array(7);
 public $approval=null;
 public function prepare($sql,...$args){return $sql;}
 public function get_col($sql){return $this->creator_ids;}
 public function get_row($sql,$format){return $this->approval;}
}
$GLOBALS['wpdb']=new TestWpdb();

class OAI_DB {
 public static $row;
 public static function get($id){return self::$row;}
 public static function audit_table(){return 'wp_oai_audit_log';}
}
class OAI_Audit {
 public static function log($event,$row=array(),$details=array()){
  if($event==='ai_lifecycle_approve'){
   $GLOBALS['wpdb']->approval=array(
    'actor'=>$details['principal_user_id'],
    'details'=>json_encode($details),
   );
  }
 }
}
class OAI_REST {
 public static function sandbox_action($req){
  $action=basename($req->get_route());
  if(!OAI_AI_Lifecycle_Control::request_authorized(42,$action))return new WP_Error('request_context_missing');
  if($action==='approve')OAI_DB::$row['status']='approved';
  if($action==='apply')OAI_DB::$row['status']='applied';
  if($action==='rollback')OAI_DB::$row['status']='rolled_back';
  return array('ok'=>true);
 }
}
class OAI_Test_Automation {
 public static $active=false;
 public static $configured=false;
 public static $calls=array();
 public static function is_active(){return self::$active;}
 public static function has_session(){return self::$configured;}
 public static function perform($id,$action,$client_id,$user_id){
  self::$calls[]=array('id'=>(int)$id,'action'=>(string)$action,'client_id'=>(string)$client_id,'user_id'=>(int)$user_id);
  if(!self::$active)return new WP_Error('oai_test_inactive','Configured test session is no longer active');
  return array('ok'=>true,'mode'=>'test_automation','action'=>(string)$action);
 }
}

require dirname(__DIR__).'/includes/class-oai-ai-lifecycle-control.php';

function check($condition,$message){
 if(!$condition){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}
 echo "PASS: {$message}\n";
}

$GLOBALS['test_options']=array();
OAI_DB::$row=array(
 'id'=>42,
 'operation_id'=>'op_lifecycle_42',
 'status'=>'pending',
 'type'=>'post_content',
 'target'=>'page:99',
 'before_data'=>'"before"',
 'after_data'=>'"after"',
 'diff_data'=>'{"changed":true}',
 'rollback_data'=>'{"restore":"before"}',
 'workspace_id'=>'',
 'expires_at'=>'2099-01-01 00:00:00',
 'meta_data'=>'{}',
);
check(!is_wp_error(OAI_AI_Lifecycle_Control::enable(7)),'administrator can enable lifecycle control');
check(OAI_AI_Lifecycle_Control::is_enabled_for_principal(7),'enabled AI lifecycle is available to its configured administrator');
check(!OAI_AI_Lifecycle_Control::is_enabled_for_principal(8),'enabled AI lifecycle is not available to a different administrator');
require dirname(__DIR__).'/includes/class-oai-mcp.php';
$description_method=new ReflectionMethod('OAI_MCP','lifecycle_tool_description');
$description_method->setAccessible(true);
$enabled_approve_description=$description_method->invoke(null,'approve',7);
$enabled_apply_description=$description_method->invoke(null,'apply',7);
check(strpos($enabled_approve_description,'may approve operations')!==false,'MCP operation.approve metadata advertises enabled AI lifecycle');
check(strpos($enabled_apply_description,'may apply operations')!==false,'MCP operation.apply metadata advertises enabled AI lifecycle');
$other_admin_description=$description_method->invoke(null,'approve',8);
check(strpos($other_admin_description,'different site administrator')!==false,'MCP metadata does not grant lifecycle capability to another administrator');

$approved=OAI_AI_Lifecycle_Control::perform(42,'approve','gateway_client_first',7);
check(!is_wp_error($approved),'operation creator can approve from first MCP client');
check(isset($GLOBALS['wpdb']->approval['details']),'approval stores the approved snapshot hash in audit');

$applied=OAI_AI_Lifecycle_Control::perform(42,'apply','gateway_client_after_reconnect',7);
check(!is_wp_error($applied),'same administrator can apply after MCP client/token rotation');

$rolled_back=OAI_AI_Lifecycle_Control::perform(42,'rollback','gateway_client_after_second_reconnect',7);
check(!is_wp_error($rolled_back),'same administrator can rollback after another MCP client rotation');

OAI_DB::$row['status']='approved';
OAI_DB::$row['after_data']='"tampered"';
$changed=OAI_AI_Lifecycle_Control::perform(42,'apply','gateway_client_third',7);
check(is_wp_error($changed) && $changed->get_error_code()==='oai_ai_lifecycle_approval_mismatch','changed approved snapshot is denied');

OAI_DB::$row['after_data']='"after"';
$wrong_user=OAI_AI_Lifecycle_Control::perform(42,'apply','gateway_client_other_user',8);
check(is_wp_error($wrong_user) && $wrong_user->get_error_code()==='oai_ai_lifecycle_owner','different administrator is denied');

$GLOBALS['test_home']='https://other.example.test';
$wrong_site=OAI_AI_Lifecycle_Control::perform(42,'apply','gateway_client_other_site',7);
check(is_wp_error($wrong_site) && $wrong_site->get_error_code()==='oai_ai_lifecycle_approval_mismatch','approval cannot be replayed on another site context');

$GLOBALS['test_home']='https://example.test';
$GLOBALS['wpdb']->creator_ids=array();
$unknown_creator=OAI_AI_Lifecycle_Control::perform(42,'apply','gateway_client_unknown_creator',7);
check(is_wp_error($unknown_creator) && $unknown_creator->get_error_code()==='oai_ai_lifecycle_operation_owner','operation without verifiable creator is denied');

// Reject is non-mutating: historical rows without creator evidence must remain
// closable, matching OAI_REST's preserved reject contract.
OAI_DB::$row['status']='pending';
$legacy_reject=OAI_AI_Lifecycle_Control::perform(42,'reject','gateway_client_legacy_reject',7);
check(!is_wp_error($legacy_reject),'operation without verifiable creator can still be rejected');

// Rollback is the recovery path for pre-upgrade rows, so missing creator
// evidence must not lock a previously applied change in place.
OAI_DB::$row['status']='applied';
$legacy_rollback=OAI_AI_Lifecycle_Control::perform(42,'rollback','gateway_client_legacy_rollback',7);
check(!is_wp_error($legacy_rollback),'operation without verifiable creator can still be rolled back');

// Reconciling an interrupted write is also recovery, not a new authorization.
OAI_DB::$row['status']='applying';
$legacy_recovery=OAI_AI_Lifecycle_Control::perform(42,'apply','gateway_client_legacy_recovery',7);
check(!is_wp_error($legacy_recovery),'operation without verifiable creator can still reconcile an interrupted apply');

// Exercise the actual MCP tools/call dispatch, not only the lifecycle helper.
// The enabled administrator setting must reach BOTH operation.approve and
// operation.apply; neither tool may fall back to the human-only denial path.
$GLOBALS['wpdb']->creator_ids=array(7);
$GLOBALS['wpdb']->approval=null;
$GLOBALS['test_home']='https://example.test';
OAI_DB::$row=array(
 'id'=>42,
 'operation_id'=>'op_lifecycle_mcp_dispatch',
 'status'=>'pending',
 'type'=>'post_content',
 'target'=>'page:99',
 'before_data'=>'"before"',
 'after_data'=>'"after"',
 'diff_data'=>'{"changed":true}',
 'rollback_data'=>'{"restore":"before"}',
 'workspace_id'=>'',
 'expires_at'=>'2099-01-01 00:00:00',
 'meta_data'=>'{}',
);
check(!is_wp_error(OAI_AI_Lifecycle_Control::enable(7)),'re-enable AI lifecycle before MCP dispatch test');
$context=new ReflectionProperty('OAI_MCP','auth_context');
$context->setAccessible(true);
$context->setValue(null,array('client_id'=>'gateway_client_dispatch','user_id'=>7,'scope'=>'mcp:write'));
$dispatch=new ReflectionMethod('OAI_MCP','call_tool');
$dispatch->setAccessible(true);
$approve_response=$dispatch->invoke(null,'mcp-approve',array('name'=>'operation.approve','arguments'=>array('id'=>42)));
check($approve_response instanceof WP_REST_Response,'operation.approve returned an MCP response');
$approve_payload=$approve_response->get_data();
$approve_text=$approve_payload['result']['content'][0]['text']??'';
$approve_result=json_decode((string)$approve_text,true);
check(is_array($approve_result)&&!empty($approve_result['ok']),'operation.approve MCP dispatch reached enabled AI lifecycle');
check(OAI_DB::$row['status']==='approved','operation.approve MCP dispatch persisted approved state');
$apply_response=$dispatch->invoke(null,'mcp-apply',array('name'=>'operation.apply','arguments'=>array('id'=>42)));
check($apply_response instanceof WP_REST_Response,'operation.apply returned an MCP response');
$apply_payload=$apply_response->get_data();
$apply_text=$apply_payload['result']['content'][0]['text']??'';
$apply_result=json_decode((string)$apply_text,true);
check(is_array($apply_result)&&!empty($apply_result['ok']),'operation.apply MCP dispatch reached enabled AI lifecycle');
check(OAI_DB::$row['status']==='applied','operation.apply MCP dispatch persisted applied state');
check(!OAI_AI_Lifecycle_Control::request_authorized(42,'apply'),'MCP dispatch cleared the temporary authorization context');

// When both settings are active, the narrower temporary Test Automation
// session must take precedence over the broader administrator lifecycle flag.
OAI_Test_Automation::$active=true;
OAI_Test_Automation::$configured=true;
OAI_Test_Automation::$calls=array();
OAI_DB::$row=array(
 'id'=>43,
 'operation_id'=>'op_scoped_test_automation_precedence',
 'status'=>'pending',
 'type'=>'post_content',
 'target'=>'page:99',
 'before_data'=>'"before"',
 'after_data'=>'"after"',
 'diff_data'=>'{"changed":true}',
 'rollback_data'=>'{"restore":"before"}',
 'workspace_id'=>'',
 'expires_at'=>'2099-01-01 00:00:00',
 'meta_data'=>'{}',
);
$scoped_approve=$dispatch->invoke(null,'mcp-approve-scoped',array('name'=>'operation.approve','arguments'=>array('id'=>43)));
$scoped_apply=$dispatch->invoke(null,'mcp-apply-scoped',array('name'=>'operation.apply','arguments'=>array('id'=>43)));
check(count(OAI_Test_Automation::$calls)===2,'active Test Automation receives both approve and apply before broad lifecycle');
check(OAI_Test_Automation::$calls[0]['action']==='approve'&&OAI_Test_Automation::$calls[1]['action']==='apply','Test Automation receives the exact requested lifecycle actions');
check(OAI_DB::$row['status']==='pending','broad AI Lifecycle Control cannot bypass the active scoped Test Automation session');

// An expired configured test session must fail closed even if the
// broader administrator AI Lifecycle Control setting remains enabled.
OAI_Test_Automation::$active=false;
OAI_Test_Automation::$configured=true;
OAI_DB::$row=array(
 'id'=>44,
 'operation_id'=>'op_expired_test_automation_precedence',
 'status'=>'pending',
 'type'=>'post_content',
 'target'=>'page:99',
 'before_data'=>'"before"',
 'after_data'=>'"after"',
 'diff_data'=>'{"changed":true}',
 'rollback_data'=>'{"restore":"before"}',
 'workspace_id'=>'',
 'expires_at'=>'2099-01-01 00:00:00',
 'meta_data'=>'{}',
);
$expired_response=$dispatch->invoke(null,'mcp-approve-expired',array('name'=>'operation.approve','arguments'=>array('id'=>44)));
$expired_payload=$expired_response instanceof WP_REST_Response?$expired_response->get_data():array();
check(isset($expired_payload['error'])&&strpos((string)($expired_payload['error']['message']??''),'no longer active')!==false,'expired configured Test Automation session fails closed');
check(OAI_DB::$row['status']==='pending','expired test session cannot fall through to broad AI Lifecycle Control');

echo "All lifecycle principal regression tests passed.\n";
