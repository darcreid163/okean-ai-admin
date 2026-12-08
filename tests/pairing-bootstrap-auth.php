<?php
declare(strict_types=1);

$source = file_get_contents(__DIR__ . '/../includes/class-oai-mcp.php');
if (!is_string($source)) {
    throw new RuntimeException('Native MCP source unavailable');
}
$authStart = strpos($source, 'private static function auth()');
$authEnd = strpos($source, 'public static function central_gateway_dispatch_authorized()', $authStart ?: 0);
if ($authStart === false || $authEnd === false) {
    throw new RuntimeException('MCP authentication boundary not found');
}
$auth = substr($source, $authStart, $authEnd - $authStart);
$header = strpos($auth, "$"."auth='';");
$paired = strpos($auth, "OAI_Gateway_Pairing::authenticate");
$refresh = strpos($auth, "OAI_Cloud_Usage::status(true,false)");
$entitlement = $paired === false ? false : strpos($auth, "OAI_License::can('mcp')", $paired);
if ($header === false || $paired === false || $refresh === false || $entitlement === false || !($header < $paired && $paired < $entitlement && $entitlement < $refresh)) {
    throw new RuntimeException('Paired Gateway credentials must be identified before entitlement; missing entitlement must trigger a bounded refresh');
}
if (substr_count($auth, "OAI_License::can('mcp')") < 2) {
    throw new RuntimeException('Cloud entitlement must be rechecked after the one-time refresh');
}
if (!str_contains($auth, "self::$"."auth_context['bootstrap_only']=true")) {
    throw new RuntimeException('Missing fail-closed bootstrap-only state');
}
$handleStart = strpos($source, 'public static function handle($req)');
$handleEnd = strpos($source, 'private static function resources()', $handleStart ?: 0);
$handle = substr($source, $handleStart, $handleEnd - $handleStart);
foreach (["'initialize'","'notifications/initialized'","'ping'","'tools/list'"] as $method) {
    if (!str_contains($handle, $method)) {
        throw new RuntimeException('Bootstrap MCP handshake method is not allowed: '.$method);
    }
}
if (!str_contains($handle, '$bootstrapProtocolAllowed') || !str_contains($handle, '$bootstrapToolAllowed')) {
    throw new RuntimeException('Bootstrap protocol and proof-tool permissions must be checked separately');
}
if (!str_contains($handle, "\$bootstrapTool==='system_manifest'") || !str_contains($handle, '$bootstrapArgs===array()')) {
    throw new RuntimeException('Bootstrap proof must be exactly system_manifest with no arguments');
}
if (!str_contains($handle, "strtolower((string)(\$tool['name']??''))==='system_manifest'")) {
    throw new RuntimeException('Bootstrap tools/list must expose only system_manifest');
}
if (!str_contains($handle, 'Cloud entitlement must be verified before MCP access')) {
    throw new RuntimeException('Bootstrap denial response is missing');
}
if (!str_contains($handle, "new WP_REST_Response(null,202") || !str_contains($handle, "notifications/initialized must be sent as a JSON-RPC notification without an id")) {
    throw new RuntimeException('MCP notifications/initialized must return HTTP 202 without a JSON-RPC body');
}
$initializeStart=strpos($handle,"if($"."method==='initialize')");
$toolsListStart=strpos($handle,"if($"."method==='tools/list')");
$resourcesStart=strpos($handle,"if($"."method==='resources/list')");
if($initializeStart===false||$toolsListStart===false||$resourcesStart===false)throw new RuntimeException('MCP handshake/discovery handlers not found');
$initializeHandler=substr($handle,$initializeStart,$toolsListStart-$initializeStart);
$toolsListHandler=substr($handle,$toolsListStart,$resourcesStart-$toolsListStart);
if(str_contains($initializeHandler,'refresh_paired_cloud_entitlements')||str_contains($toolsListHandler,'refresh_paired_cloud_entitlements')) {
    throw new RuntimeException('MCP handshake/discovery must not repeat the bounded Cloud entitlement refresh');
}
if(!str_contains($toolsListHandler,"OAI_License::can('mcp')")) {
    throw new RuntimeException('Bootstrap discovery must recheck the cached signed entitlement before exposing full tools');
}
echo "Cloud pairing bootstrap MCP handshake boundary: PASS\n";
