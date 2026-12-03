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
$public=strpos($wordpress,'private static function core(): Core');
$publicGuard=strpos($wordpress,'if (!self::ready())', $public===false?0:$public);
if($public===false||$publicGuard<$public)throw new RuntimeException('Public Gateway core must retain the readiness gate');
$actions=strpos($admin,"$"."operatorActions=['license_issue','license_activate','license_reissue','license_revoke','license_suspend','license_reactivate','quota_reset']");
if($actions===false||strpos($admin,"!WordPress::configured()")<$actions)throw new RuntimeException('Non-operator Gateway actions must remain gated while disabled');
$disabled=strpos($admin,'if (!WordPress::configured())');
$next=strpos($admin,'try {', $disabled===false?0:$disabled);
$segment=$disabled===false||$next===false?'':substr($admin,$disabled,$next-$disabled);
if($segment===''||str_contains($segment,'return;'))throw new RuntimeException('Disabled Gateway must not hide operator licence/quota controls');
echo "Cloud admin operator bootstrap contract: PASS\\n";
