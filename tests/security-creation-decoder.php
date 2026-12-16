<?php
declare(strict_types=1);
define('ABSPATH', dirname(__DIR__).'/');
require ABSPATH.'includes/class-oai-creation-intent.php';
final class DecoderProbe {
 public static int $wakeups=0;
 public function __wakeup(){self::$wakeups++;}
}
function check($condition,string $label):void{
 if(!$condition){fwrite(STDERR,"FAIL: ".$label."\n");exit(1);}
 echo "PASS: ".$label."\n";
}
$fingerprint=str_repeat('a',64);
$record=OAI_Creation_Intent::record($fingerprint,['id'=>42,'nested'=>['ok'=>true,'empty'=>null]]);
$decoded=OAI_Creation_Intent::decode_stored(serialize($record));
check($decoded===$record,'valid reservation roundtrip');
check(OAI_Creation_Intent::classify($decoded,$fingerprint)==='same','same fingerprint');
check(OAI_Creation_Intent::classify($decoded,str_repeat('b',64))==='conflict','changed fingerprint');
check(OAI_Creation_Intent::classify(OAI_Creation_Intent::decode_stored(serialize(['id'=>42])),$fingerprint)==='legacy_unverifiable','legacy reservation remains unverifiable');
foreach(['object'=>serialize(new DecoderProbe()),'nested object'=>serialize(['x'=>new DecoderProbe()]),'malformed'=>'a:2:{','scalar'=>serialize(42),'oversized'=>serialize(['x'=>str_repeat('x',65536)])] as $label=>$raw){
 check(OAI_Creation_Intent::decode_stored($raw)===null,$label.' rejected');
}
$deep=[];for($i=0;$i<140;$i++)$deep=['x'=>$deep];
check(OAI_Creation_Intent::decode_stored(serialize($deep))===null,'deep input rejected');
$cycle=[];$cycle['self']=&$cycle;
check(OAI_Creation_Intent::decode_stored(serialize($cycle))===null,'cyclic input rejected');
$levels=[['leaf'=>true]];
for($i=1;$i<=20;$i++)$levels[$i]=['a'=>&$levels[$i-1],'b'=>&$levels[$i-1]];
check(OAI_Creation_Intent::decode_stored(serialize($levels[20]))===null,'expanded reference graph exceeds work budget');
check(DecoderProbe::$wakeups===0,'no object wakeup');
check(OAI_Creation_Intent::classify(null,$fingerprint)==='unreadable','invalid record never classified same');
