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
if (!str_contains($handle, "$"."method!=='tools/call'") || !str_contains($handle, "$"."bootstrapTool!=='system_manifest'") || !str_contains($handle, "$"."bootstrapArgs!==array()")) {
    throw new RuntimeException('Unentitled paired sessions are not restricted to an argument-free system_manifest proof');
}
if (!str_contains($handle, 'Cloud entitlement must be verified before any MCP access')) {
    throw new RuntimeException('Bootstrap denial response is missing');
}
echo "Cloud pairing bootstrap entitlement boundary: PASS\n";
