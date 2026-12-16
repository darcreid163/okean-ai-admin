<?php
declare(strict_types=1);
define('ABSPATH', __DIR__);
require dirname(__DIR__).'/includes/class-oai-operations.php';
$cases=[
 [[],[],false,[],[],[]],
 [[],['a'=>1],true,['a'=>1],[],[]],
 [['a'=>1],[],true,[],['a'=>1],[]],
 [['a'=>1],['a'=>2],true,[],[],['a'=>['before'=>1,'after'=>2]]],
 ['old','new',true,[],[],['value'=>['before'=>'old','after'=>'new']]],
 [false,false,false,[],[],[]],
];
foreach($cases as [$before,$after,$flag,$added,$removed,$changed]){
 $diff=OAI_Operations::diff($before,$after);
 if($diff!==['has_changes'=>$flag,'added'=>$added,'removed'=>$removed,'changed'=>$changed])throw new RuntimeException('Unexpected operation diff');
}
echo "PASS operation diff contract: ".count($cases)." cases\n";
