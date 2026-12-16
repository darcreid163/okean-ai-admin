<?php
declare(strict_types=1);
namespace WPAICloudGateway;
// Namespace-local test doubles; never loaded by production or other test processes.
function dns_get_record($host,$type){return $GLOBALS['dns'];}
function curl_init($url){$GLOBALS['url']=$url;return $GLOBALS['init']?new \stdClass():false;}
function curl_setopt($ch,$key,$value){return $GLOBALS['post'];}
function curl_setopt_array($ch,$options){$GLOBALS['options']=$options;return $GLOBALS['configure'];}
function curl_exec($ch){++$GLOBALS['executed'];$write=$GLOBALS['options'][CURLOPT_WRITEFUNCTION];foreach(str_split($GLOBALS['body'],16384) as $chunk){if($write($ch,$chunk)!==strlen($chunk))return false;}return $GLOBALS['transfer'];}
function curl_getinfo($ch,$key){return $key===CURLINFO_RESPONSE_CODE?$GLOBALS['status']:$GLOBALS['type'];}
function curl_close($ch){++$GLOBALS['closed'];}
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/Transport.php';
function resetFixture():void {
 foreach(['dns'=>[['ip'=>'8.8.8.8']],'init'=>true,'post'=>true,'configure'=>true,'transfer'=>true,'executed'=>0,'closed'=>0,'status'=>200,'type'=>'application/json','body'=>'{"jsonrpc":"2.0","id":1,"result":{}}','options'=>[]] as $k=>$v)$GLOBALS[$k]=$v;
}
function callFixture():array{return (new HttpsTransport())->rpc('https://example.com',str_repeat('a',32),['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/list']);}
function check($ok,$label):void{if(!$ok)throw new \RuntimeException($label);}
$count=0;
foreach([
 ['dns',[],0,0],['dns',[['ip'=>'8.8.8.8'],['ip'=>'127.0.0.1']],0,0],
 ['init',false,0,0],['post',false,0,1],['configure',false,0,1],
 ['transfer',false,1,1],['status',302,1,1],['body',str_repeat('x',1048577),1,1],
 ['body','not-json',1,1],['body','{"jsonrpc":"2.0","id":2,"result":{}}',1,1],
 ['type','text/html',1,1],['type','application/jsonp',1,1],['type','application/json-invalid',1,1]
] as [$key,$value,$executed,$closed]){
 resetFixture();$GLOBALS[$key]=$value;$denied=false;
 try{callFixture();}catch(Fault $e){$denied=true;}
 check($denied && $GLOBALS['executed']===$executed && $GLOBALS['closed']===$closed,'Failure boundary: '.$key);++$count;
}
resetFixture();callFixture();$o=$GLOBALS['options'];
check($o[CURLOPT_RESOLVE]===['example.com:443:8.8.8.8'] && $o[CURLOPT_PROXY]==='' && $o[CURLOPT_FOLLOWLOCATION]===false && $o[CURLOPT_SSL_VERIFYPEER]===true && $o[CURLOPT_SSL_VERIFYHOST]===2 && $o[CURLOPT_PROTOCOLS]===CURLPROTO_HTTPS && $o[CURLOPT_REDIR_PROTOCOLS]===CURLPROTO_HTTPS,'Transport configuration');++$count;
resetFixture();$GLOBALS['dns']=[['ipv6'=>'2606:4700:4700::1111']];callFixture();
check($GLOBALS['options'][CURLOPT_RESOLVE]===['example.com:443:[2606:4700:4700::1111]'],'IPv6 pin');++$count;
resetFixture();$GLOBALS['body']=str_pad($GLOBALS['body'],1048576,' ');callFixture();++$count;
resetFixture();$GLOBALS['dns']=[['ipv6'=>'::ffff:127.0.0.1']];$denied=false;
try{callFixture();}catch(Fault $e){$denied=true;}
check($denied && $GLOBALS['executed']===0,'Mapped IPv6 blocked');++$count;
resetFixture();$GLOBALS['type']='Application/JSON; charset=UTF-8';callFixture();++$count;
echo "PASS mocked HTTPS transport: ".$count." checks\n";
