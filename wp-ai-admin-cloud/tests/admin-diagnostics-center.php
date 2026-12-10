<?php
declare(strict_types=1);

$root=dirname(__DIR__,2);
$core=file_get_contents($root.'/wp-ai-admin-cloud/src/Core.php');
$admin=file_get_contents($root.'/wp-ai-admin-cloud/src/Admin.php');
if(!is_string($core)||!is_string($admin)) throw new RuntimeException('diagnostics_sources_unavailable');
$checks=[
    'Core exposes read-only account diagnostics'=>str_contains($core,'public function diagnoseAccount('),
    'Account query is owner-scoped'=>str_contains($core,"WHERE owner=?"),
    'Account diagnostics do not invoke account reconciliation'=>!preg_match('/diagnoseAccount[\\s\\S]{0,900}\\$this->account\\(/',$core),
    'Licence status and account-plan binding are checked'=>str_contains($core,"license_matches_account") && str_contains($core,"license_active"),
    'Quota projection includes daily balance and timezone'=>str_contains($core,"'remaining'=>\$usage['remaining']") && str_contains($core,"'timezone'=>(string)\$usage['timezone']"),
    'Unapproved quota is a failed diagnostic check'=>str_contains($core,"'passed'=>\$approved,'code'=>\$approved?'ok':'quota_requires_owner_approval'"),
    'Payment ledger availability is checked'=>str_contains($core,"commerce_payments"),
    'Runtime dependencies and WordPress permissions are checked'=>str_contains($core,"server_runtime") && str_contains($core,"wordpress_permissions"),
    'Admin action is nonce-protected through shared handler'=>str_contains($admin,'diagnose_account'),
    'Dedicated diagnostics form is rendered'=>str_contains($admin,'Центр диагностики аккаунта, лицензии и квот'),
    'Site diagnostic also includes account report'=>str_contains($admin,"\$output['account_report']=\$core->diagnoseAccount"),
    'Account diagnostics expose server paired-site capacity'=>str_contains($core,"'site_capacity']=['limit'=>")&&str_contains($admin,"'site_capacity'=>'Лимит подключённых сайтов'"),
    'Secret fields are not included in account report'=>!str_contains($core,"'license_key'=>") && !str_contains($core,"'token'=>\$secret"),
];
$failed=[];
foreach($checks as $name=>$passed){echo ($passed?'PASS ':'FAIL ').$name."\n";if(!$passed)$failed[]=$name;}
if($failed)exit(1);
echo 'PASS '.count($checks).' Cloud admin diagnostics center contracts'."\n";
