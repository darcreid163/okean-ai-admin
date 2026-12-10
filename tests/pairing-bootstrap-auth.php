<?php
declare(strict_types=1);

$source=file_get_contents(__DIR__.'/../includes/class-oai-mcp.php');
if(!is_string($source))throw new RuntimeException('Native MCP source unavailable');
$authStart=strpos($source,'private static function auth()');
$authEnd=strpos($source,'/** True only while handling a request authenticated by the paired Cloud Gateway credential. */',$authStart?:0);
if($authStart===false||$authEnd===false)throw new RuntimeException('MCP authentication boundary not found');
$auth=substr($source,$authStart,$authEnd-$authStart);
foreach(["OAI_Gateway_Pairing::authenticate","'quota_authority'=>'central_gateway'","OAI_Rate_Limit::check('mcp'"] as $required) {
    if(!str_contains($auth,$required))throw new RuntimeException('Missing Cloud-only Native auth contract: '.$required);
}
foreach(['OAI_License::can','OAI_Cloud_Usage::status','bootstrap_only','token_hash','application password','securitySchemes'] as $forbidden) {
    if(str_contains($auth,$forbidden))throw new RuntimeException('Local auth/entitlement fallback remains: '.$forbidden);
}
if(strpos($auth,"$"."auth=''")>strpos($auth,'OAI_Gateway_Pairing::authenticate'))throw new RuntimeException('Authorization header must be read before pairing credential validation');
if(!str_contains($source,"self::$"."auth_context=array('user_id'=>(int)$paired['user']->ID,'client_id'=>$paired['client_id'],'scope'=>$paired['scope'],'quota_authority'=>'central_gateway')")) {
    throw new RuntimeException('Authenticated Native context must be marked as Cloud-authorized');
}
if(!str_contains($source,'public static function central_gateway_dispatch_authorized()')
    ||!str_contains($source,"OAI_Gateway_Pairing::is_connected()")) {
    throw new RuntimeException('Local executor must require an active Cloud pairing');
}
if(str_contains($source,'bootstrap_only')||str_contains($source,'bootstrapToolAllowed')||str_contains($source,'bootstrapProtocolAllowed')) {
    throw new RuntimeException('Legacy bootstrap-only local authorization path must be removed');
}
if(!str_contains($source,"if($"."method==='tools/list')")||!str_contains($source,"array('tools'=>self::tools())")) {
    throw new RuntimeException('Authenticated Cloud pairing must expose the full server-authorized tool catalogue');
}
echo "Cloud-only Native MCP authorization boundary: PASS\n";
