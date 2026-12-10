<?php
declare(strict_types=1);

$diagnostics=file_get_contents(__DIR__.'/../src/Diagnostics.php');
$wordpress=file_get_contents(__DIR__.'/../src/WordPress.php');
$bootstrap=file_get_contents(__DIR__.'/../wp-ai-admin-cloud.php');
$admin=file_get_contents(__DIR__.'/../src/Admin.php');
require_once __DIR__.'/../src/Time.php';
require_once __DIR__.'/../src/Diagnostics.php';
if(!is_string($diagnostics)||!is_string($wordpress)||!is_string($bootstrap)||!is_string($admin))throw new RuntimeException('Diagnostics source unavailable');
$checks=[
    str_contains($diagnostics,'incident_id'),
    str_contains($diagnostics,'correlation_id'),
    str_contains($diagnostics,'RETENTION_DAYS = 30'),
    str_contains($diagnostics,'MAX_ROWS = 100000'),
    str_contains($diagnostics,'add_submenu_page'),
    str_contains($diagnostics,'function shutdown'),
    str_contains($diagnostics,'fatal_error'),
    str_contains($diagnostics,'Time::format(time())'),
    str_contains($diagnostics,'if ($value===\'\') return \'\''),
    str_contains($diagnostics,"defined('WPAI_CLOUD_DIR')"),
    str_contains($diagnostics,'basename($normalized)===\'Diagnostics.php\''),
    !str_contains($diagnostics,'WP_CONTENT_DIR'),
    str_contains($wordpress,'Diagnostics::boot()'),
    str_contains($wordpress,"'gateway_service_unavailable'"),
    str_contains($wordpress,'Diagnostics::record'),
    str_contains($bootstrap,"'Diagnostics','Security'"),
    str_contains($admin,"Diagnostics::record('info','admin','admin_action_started'"),
    str_contains($admin,"Diagnostics::record('notice','admin','admin_action_succeeded'"),
    str_contains($admin,"'admin_action_rejected'"),
    str_contains($admin,"'admin_action_failed'"),
];
foreach($checks as $i=>$ok)if(!$ok)throw new RuntimeException('Cloud diagnostics contract failed at check '.($i+1));
if(\WPAICloudGateway\Time::ZONE!=='Europe/Moscow')throw new RuntimeException('Cloud display timezone is not Moscow');
if(\WPAICloudGateway\Time::format('2026-11-06T00:00:00Z')!=='2026-11-06 03:00:00')throw new RuntimeException('Cloud ISO timestamp was not converted to Moscow time');
if(\WPAICloudGateway\Time::format('2026-10-31 21:00:00')!=='2026-11-01 00:00:00')throw new RuntimeException('Cloud SQL timestamp was not treated as UTC before Moscow conversion');
$token=new \ReflectionMethod(\WPAICloudGateway\Diagnostics::class,'token');
if($token->invoke(null,'',80)!=='')throw new RuntimeException('Empty optional diagnostic code must remain empty');
if($token->invoke(null,'PHP_Fatal-1',80)!=='php_fatal-1')throw new RuntimeException('Diagnostic token normalization regressed');
foreach(['getMessage()','getTraceAsString()','REQUEST_BODY','Authorization: Bearer','DB_PASSWORD'] as $forbidden){
    if(str_contains($diagnostics,$forbidden)||str_contains($admin,$forbidden))throw new RuntimeException('Diagnostics must not persist sensitive runtime data: '.$forbidden);
}
echo "Cloud diagnostics module contract: PASS\\n";
