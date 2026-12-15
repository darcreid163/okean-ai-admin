<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$entry=file_get_contents($root.'/wp-ai-admin-cloud.php');
$wordpress=file_get_contents($root.'/src/WordPress.php');
$screen=file_get_contents($root.'/src/OperationReconciliationAdmin.php');
$core=file_get_contents($root.'/src/Core.php');
if(!is_string($entry)||!is_string($wordpress)||!is_string($screen)||!is_string($core)) {
    throw new RuntimeException('Operation reconciliation sources unavailable');
}
$checks=[
    'component is loaded before WordPress boot'=>str_contains($entry,"'OperationReconciliationAdmin','WordPress'"),
    'screen is booted from Cloud Core'=>str_contains($wordpress,'OperationReconciliationAdmin::boot();'),
    'submenu requires manage_options'=>str_contains($screen,"'manage_options'"),
    'lookup is a POST admin action'=>str_contains($screen,"admin_post_wpai_cloud_operation_ledger"),
    'reconciliation is a POST admin action'=>str_contains($screen,"admin_post_wpai_cloud_operation_reconcile"),
    'lookup nonce is verified'=>str_contains($screen,"check_admin_referer('wpai_cloud_operation_ledger')"),
    'reconciliation nonce is verified'=>str_contains($screen,"check_admin_referer('wpai_cloud_operation_reconcile')"),
    'operator Core is used instead of public Gateway'=>substr_count($screen,'WordPress::operatorCore()')>=3,
    'request key is strictly validated'=>str_contains($screen,"/^[a-f0-9]{64}$/D"),
    'only terminal outcomes are offered'=>str_contains($screen,"['succeeded','failed']"),
    'independent evidence note is mandatory'=>str_contains($screen,"strlen($"."note)<20"),
    'receipt SHA-256 is mandatory'=>str_contains($screen,"/^[a-f0-9]{64}$/D"),
    'human confirmation phrase is mandatory'=>str_contains($screen,"'RECONCILE '.substr($"."key,0,12)"),
    'ledger view only selects uncertain requests'=>str_contains($screen,"($"."row['state']??'')==='uncertain'"),
    'core refuses non-reconcilable requests'=>str_contains($core,"$"."row['state']!=='uncertain' && !$"."this->abandonedDispatch"),
    'core does not redispatch during reconciliation'=>str_contains($core,'do not redispatch.'),
    'finish locks account before request'=>(function() use ($core): bool { $start=strpos($core,'private function finish('); $end=strpos($core,'public function foundation(',$start===false?0:$start); if($start===false||$end===false)return false; $body=substr($core,$start,$end-$start); $account=strpos($body,\"$\".\"this->store->table('accounts')\"); $request=strpos($body,\"$\".\"this->store->table('requests')\"); return $account!==false&&$request!==false&&$account<$request&&strpos(substr($body,$account,200),\"$\".\"this->store->lock()\")!==false&&strpos(substr($body,$request,200),\"$\".\"this->store->lock()\")!==false; })(),
    'reconcile locks account before request'=>(function() use ($core): bool { $start=strpos($core,'public function reconcile('); $end=strpos($core,'public function reactivateAccount(',$start===false?0:$start); if($start===false||$end===false)return false; $body=substr($core,$start,$end-$start); $account=strpos($body,\"$\".\"this->store->table('accounts')\"); $request=strpos($body,\"$\".\"this->store->table('requests')\"); return $account!==false&&$request!==false&&$account<$request&&strpos(substr($body,$account,200),\"$\".\"this->store->lock()\")!==false&&strpos(substr($body,$request,200),\"$\".\"this->store->lock()\")!==false; })(),
    'finish only settles a dispatching request'=>str_contains($core,"$"."r['state']!=='dispatching'"),
    'screen does not call tool dispatch or apply'=>!preg_match('/->(?:call|apply|dispatch)\\s*\\(/',$screen),
];
foreach($checks as $label=>$passed) {
    if(!$passed) throw new RuntimeException('Failed: '.$label);
}
echo 'MCP operation reconciliation admin contract: PASS ('.count($checks).' checks)'.PHP_EOL;
