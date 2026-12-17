<?php
declare(strict_types=1);
// Standalone transport primitive test; no production hosts or credentials.
$port=(int)($argv[1]??0);
$ca=$argv[2]??'';
if($port<1024||$port>65535||!is_file($ca))throw new RuntimeException('Invalid fixture');
function probe(int $port,string $ca,string $host,string $path,bool $trusted=true):array {
 $ch=curl_init("https://".$host.":".$port.$path);
 if($ch===false)throw new RuntimeException('curl init');
 try {
 if(!curl_setopt_array($ch,[CURLOPT_RESOLVE=>[$host.':'.$port.':127.0.0.1'],CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CAINFO=>$trusted?$ca:'/etc/ssl/certs/ca-certificates.crt',CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>5]))throw new RuntimeException('curl options');
 $body=curl_exec($ch);return [$body,curl_getinfo($ch,CURLINFO_RESPONSE_CODE),curl_errno($ch)];
 }finally{curl_close($ch);}
}
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
[$body,$status,$err]=probe($port,$ca,'fixture.test','/');
check($body==='fixture'&&$status===200&&$err===0,'Trusted TLS');
[$body,$status,$err]=probe($port,$ca,'wrong.test','/');
check($body===false&&$err!==0,'Hostname mismatch');
[$body,$status,$err]=probe($port,$ca,'fixture.test','/redirect');
check($status===302&&$err===0,'Redirect not followed');
[$body,$status,$err]=probe($port,$ca,'fixture.test','/',false);
// libcurl defines peer verification failure as error 60; PHP may not export the modern name.
$peerVerificationError=60;
check($body===false&&$status===0&&$err===$peerVerificationError,'Untrusted certificate');
echo "PASS real curl loopback: 4 checks\n";
