<?php
/**
 * Canonical monorepo security boundary: one Native candidate + one current Cloud.
 * This is a SOURCE gate, not the Native-only release export gate.
 */
declare(strict_types=1);
$root=dirname(__DIR__);$issues=[];$php=static fn(string $f)=>is_file($root.'/'.$f)?file_get_contents($root.'/'.$f):'';
$n=$php('okean-ai-admin.php');$c=$php('wp-ai-admin-cloud/wp-ai-admin-cloud.php');
$nativeOauth=$php('includes/class-oai-mcp-oauth.php');$pairDiagnostics=$php('includes/class-oai-pairing-diagnostics.php');$cloudOauth=$php('wp-ai-admin-cloud/src/OAuth.php');$nativeMcp=$php('includes/class-oai-mcp.php');$nativeAdmin=$php('includes/class-oai-admin.php');$nativeRest=$php('includes/class-oai-rest.php');
if(is_file($root.'/includes/class-oai-mcp-oauth.php')||str_contains($n,'class-oai-mcp-oauth.php')||str_contains($n,'OAI_MCP_OAuth'))$issues[]='Native local OAuth implementation and routes must be absent';
if(!str_contains($n,"class-oai-pairing-diagnostics.php")||!str_contains($n,'OAI_Pairing_Diagnostics::boot()'))$issues[]='Read-only Native pairing diagnostics must be loaded';
$pairing=$php('includes/class-oai-gateway-pairing.php');
if(!str_contains($pairing,'if(count($candidates)!==1)return array(null,null)')||!str_contains($pairing,'never guess'))$issues[]='Ambiguous legacy pairing credentials must fail closed instead of selecting newest';
if(!str_contains($pairing,'Once an explicit active pointer exists')||!str_contains($pairing,'self::$connected=(bool)$valid'))$issues[]='Native pairing must fail closed when an explicit active credential pointer is stale or invalid';
if(!str_contains($pairDiagnostics,'function snapshot()')||!str_contains($pairDiagnostics,'duplicate_site_account_count')||!str_contains($pairDiagnostics,'signing_key_valid'))$issues[]='Pairing diagnostics must report duplicate site/account credentials and integrity metadata';
if(str_contains($pairDiagnostics,'public static function revoke')||str_contains($pairDiagnostics,'delete_option(')||str_contains($pairDiagnostics,'update_option('))$issues[]='Pairing diagnostics must remain strictly read-only';
if(str_contains($nativeMcp,'OAI_MCP_OAuth')||str_contains($nativeMcp,'OAI_License::can')||str_contains($nativeMcp,'run_metered')||str_contains($nativeMcp,'securitySchemes'))$issues[]='Native MCP must accept only Cloud pairing and must not enforce local quota/licence/OAuth';
if(str_contains($nativeAdmin,'OAI_MCP_OAuth')||str_contains($nativeAdmin,'oai_mcp_toggle')||str_contains($nativeAdmin,'oai_disconnect_all')||str_contains($nativeAdmin,'ensure_token'))$issues[]='Native admin must not expose local OAuth, bearer tokens or access toggles';
if(str_contains($nativeRest,'oai_bearer_token_hash')||str_contains($nativeRest,'application_password_user')||!str_contains($nativeRest,'central_gateway_dispatch_authorized'))$issues[]='Native REST must accept only Cloud Gateway dispatch or human wp-admin cookie';
if(!str_contains($nativeMcp,'OAI_AI_Lifecycle_Control::is_enabled_for_principal')||!str_contains($nativeMcp,'OAI_AI_Lifecycle_Control::perform')||!str_contains($nativeMcp,'OAI_Test_Automation::perform')||!str_contains($nativeMcp,'human_approval_required'))$issues[]='MCP lifecycle must default to human approval and allow AI Lifecycle Control only for the enabled owner principal';
if(!str_contains($nativeMcp,'Human wp-admin')||!str_contains($nativeMcp,'administrator-enabled AI Lifecycle Control'))$issues[]='MCP lifecycle descriptions must explain the human-default and opt-in AI Lifecycle Control modes';
if(!str_contains($nativeAdmin,'https://wpaiadmin.ru/wpai-cloud/connect')||!str_contains($nativeAdmin,'Подключить сайт к WP AI Admin'))$issues[]='Native dashboard must provide a Cloud Core site-pairing button';
if(!str_contains($nativeAdmin,'oai_license_key')||!str_contains($nativeAdmin,'oai_cloud_license_activate'))$issues[]='Native dashboard must retain the manual purchased licence-key activation form';
if(!str_contains($nativeAdmin,'OAI_Gateway_Pairing::is_connected()'))$issues[]='Licence activation UI must be available to paired sites even when the last usage projection is stale';
if(!str_contains($nativeMcp,"register_rest_route('wpai-ai','/mcp'"))$issues[]='Native internal executor route must use /wp-json/wpai-ai/mcp';
$cloudTransport=$php('wp-ai-admin-cloud/src/Transport.php');if(!str_contains($cloudTransport,"'/wp-json/wpai-ai/mcp'"))$issues[]='Cloud dispatch must target the renamed Native executor route';
if(str_contains($nativeMcp,"register_rest_route('okean-ai','/mcp'"))$issues[]='Legacy Native MCP route must be retired';
if(str_contains($cloudOauth,'offline_access')||!str_contains($cloudOauth,'refresh_token')||!str_contains($cloudOauth,'hash(\'sha256\',$refresh)')||!str_contains($cloudOauth,'refresh_token_reuse'))$issues[]='Cloud OAuth must use hash-only rotating refresh credentials, replay revocation and no offline_access scope';
if(!str_contains($n,"define('OAI_VERSION','2.1.21')"))$issues[]='Native must be 2.1.21 Cloud-only authorization candidate';
if(!str_contains($c,"define('WPAI_CLOUD_VERSION', '0.3.13-dev')"))$issues[]='Unreleased Cloud candidate must be 0.3.13-dev; archived 0.3.11 remains immutable';
if(!is_file($root.'/wp-ai-admin-cloud/config/plans.json'))$issues[]='Cloud quota policy missing';
if(is_dir($root.'/wp-ai-cloud'))$issues[]='duplicate legacy gateway directory';
if(is_dir($root.'/releases'))$issues[]='committed release binaries directory';
$required=['wp-ai-admin-cloud/src/QuotaPolicy.php','wp-ai-admin-cloud/src/BatchAccounting.php','wp-ai-admin-cloud/src/OAuth.php','wp-ai-admin-cloud/src/Core.php','wp-ai-admin-cloud/tests/quota-migration-v4.php','wp-ai-admin-cloud/tests/batch-accounting-v2.php','tests/repository-boundary.php'];
foreach($required as $f)if(!is_file($root.'/'.$f))$issues[]='required path absent: '.$f;
$extensions=['.zip','.sql','.sqlite','.pem','.p12','.pfx','.bak','.key','.env'];
$patterns=[
    '/-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----/',
    '/(?:ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{35,}/',
    '/github_pat_[A-Za-z0-9_]{20,}/',
    '/(?:sk_live|rk_live)_[A-Za-z0-9]{12,}/',
];
$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));
foreach($it as $file){
    if(!$file->isFile())continue;
    $path=str_replace('\\','/',substr($file->getPathname(),strlen($root)+1));
    if(str_starts_with($path,'.git/'))continue;
    foreach($extensions as $ext)if(str_ends_with(strtolower($path),$ext))$issues[]='forbidden public file type: '.$path;
    if($file->getSize()>3000000)continue;
    $content=file_get_contents($file->getPathname());if($content===false)continue;
    foreach($patterns as $i=>$pattern)if(preg_match($pattern,$content))$issues[]='credential-like pattern '.$i.' in '.$path;
}
// Arbitrary PHP cannot be sandboxed with a deny-list of function names.
if(!defined('ABSPATH'))define('ABSPATH',$root.'/');
require_once $root.'/includes/class-oai-security.php';
$blocked=['functions.php','FUNCTIONS.PHP','template.phtml','archive.phar','payload.php.txt','legacy.inc','cgi-bin\\\\run.cgi','scripts\\\\run.sh'];
foreach($blocked as $path){
    if(!OAI_Security::has_executable_extension($path))$issues[]='server-executable file extension allowed: '.$path;
    $guard=OAI_Security::php_guard($path,"<?php \$fn='system'; \$fn('id');");
    if(!empty($guard['ok']))$issues[]='file guard accepted executable target: '.$path;
}
foreach(['style.css','theme.json','readme.md'] as $path){
    if(OAI_Security::has_executable_extension($path))$issues[]='safe file extension rejected: '.$path;
    $guard=OAI_Security::php_guard($path,'body{color:red}');
    if(empty($guard['ok']))$issues[]='file guard rejected non-executable target: '.$path;
}
if($issues){fwrite(STDERR,"MONOREPO SECURITY GATE FAILED\n".implode("\n",$issues)."\n");exit(1);}
echo "PASS: Native 2.1.21 Cloud-only auth / Cloud 0.3.13-dev candidate; local OAuth absent; executable file targets denied; no old gateway, archive or secret signatures\n";
