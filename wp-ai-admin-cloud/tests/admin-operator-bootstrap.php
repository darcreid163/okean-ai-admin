<?php
declare(strict_types=1);

$wordpress=file_get_contents(__DIR__.'/../src/WordPress.php');
$admin=file_get_contents(__DIR__.'/../src/Admin.php');
if(!is_string($wordpress)||!is_string($admin))throw new RuntimeException('Cloud admin bootstrap sources unavailable');
$operator=strpos($wordpress,'public static function operatorCore(): Core');
$guard=strpos($wordpress,"if (!current_user_can('manage_options'))", $operator===false?0:$operator);
$keys=strpos($wordpress,'Settings::prepareKeys();',$operator===false?0:$operator);
$migrate=strpos($wordpress,'self::migrate();',$operator===false?0:$operator);
if($operator===false||$guard<$operator||$keys<$operator||$migrate<$operator)throw new RuntimeException('Admin operator bootstrap must be capability-gated and preserve/prepare keys before migration');
$ownerStart=strpos($wordpress,'public static function operatorOwner(): string');
$ownerEnd=strpos($wordpress,'public static function authenticateHeader', $ownerStart===false?0:$ownerStart);
$ownerBody=$ownerStart===false||$ownerEnd===false?'':substr($wordpress,$ownerStart,$ownerEnd-$ownerStart);
if($ownerBody===''||!str_contains($ownerBody,"current_user_can('manage_options')")||!str_contains($ownerBody,'operatorCore()->ensureAccount')||str_contains($ownerBody,'self::owner()')||str_contains($ownerBody,'self::core()'))throw new RuntimeException('Operator owner resolution must use the admin-only Core, not the public Gateway readiness gate');
$storeStart=strpos($wordpress,'public static function operatorStore(): Store');
$storeEnd=strpos($wordpress,'public static function diagnoseSiteCredential', $storeStart===false?0:$storeStart);
$storeBody=$storeStart===false||$storeEnd===false?'':substr($wordpress,$storeStart,$storeEnd-$storeStart);
if($storeBody===''||!str_contains($storeBody,'self::operatorCore()')||str_contains($storeBody,'self::core()'))throw new RuntimeException('Operator store must use the admin-only Core');
if(substr_count($wordpress,"class_exists('WPAICloud\\\\WordPress',false)")<3)throw new RuntimeException('Prototype conflict guard must use the exact PHP class name');
$public=strpos($wordpress,'private static function core(): Core');
$publicGuard=strpos($wordpress,'if (!self::ready())', $public===false?0:$public);
if($public===false||$publicGuard<$public)throw new RuntimeException('Public Gateway core must retain the readiness gate');
$actions=strpos($admin,"$"."operatorActions=['license_issue','license_activate','license_reissue','license_revoke','license_suspend','license_reactivate','quota_reset']");
if($actions===false||strpos($admin,"!WordPress::configured()")<$actions)throw new RuntimeException('Non-operator Gateway actions must remain gated while disabled');
$operatorGate=strpos($admin,'if (!in_array($action,$operatorActions,true) && !WordPress::configured())');
if($operatorGate===false||$actions===false||$operatorGate<$actions)throw new RuntimeException('Disabled Gateway must keep operator licence/quota actions outside the public Gateway readiness gate');
if(!str_contains($admin,'WordPress::operatorCore()')||!str_contains($admin,'WordPress::operatorOwner()'))throw new RuntimeException('Operator controls must resolve their owner through the admin-only Core');
echo "Cloud admin operator bootstrap contract: PASS\\n";
