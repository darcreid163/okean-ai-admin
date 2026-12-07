<?php
declare(strict_types=1);

$diagnostics=file_get_contents(__DIR__.'/../src/Diagnostics.php');
$wordpress=file_get_contents(__DIR__.'/../src/WordPress.php');
$bootstrap=file_get_contents(__DIR__.'/../wp-ai-admin-cloud.php');
if(!is_string($diagnostics)||!is_string($wordpress)||!is_string($bootstrap))throw new RuntimeException('Diagnostics source unavailable');
$checks=[
    str_contains($diagnostics,'incident_id'),
    str_contains($diagnostics,'correlation_id'),
    str_contains($diagnostics,'RETENTION_DAYS = 30'),
    str_contains($diagnostics,'MAX_ROWS = 100000'),
    str_contains($diagnostics,'add_submenu_page'),
    str_contains($diagnostics,'function shutdown'),
    str_contains($diagnostics,'fatal_error'),
    str_contains($wordpress,'Diagnostics::boot()'),
    str_contains($wordpress,"'gateway_service_unavailable'"),
    str_contains($wordpress,'Diagnostics::record'),
    str_contains($bootstrap,"'Diagnostics','Security'"),
];
foreach($checks as $i=>$ok)if(!$ok)throw new RuntimeException('Cloud diagnostics contract failed at check '.($i+1));
foreach(['getMessage()','getTraceAsString()','REQUEST_BODY','Authorization: Bearer','DB_PASSWORD'] as $forbidden){
    if(str_contains($diagnostics,$forbidden))throw new RuntimeException('Diagnostics must not persist sensitive runtime data: '.$forbidden);
}
echo "Cloud diagnostics module contract: PASS\\n";
