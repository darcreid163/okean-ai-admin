<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
use WPAICloudGateway\Security;
use WPAICloudGateway\Fault;
$count=0;
function check(bool $ok,string $label):void {
 global $count; ++$count;
 if(!$ok)throw new RuntimeException($label);
}
foreach(['127.0.0.1','10.0.0.1','172.16.0.1','192.168.0.1','169.254.169.254','100.64.0.1','0.0.0.0','224.0.0.1','240.0.0.1','198.18.0.1','192.0.2.1','::1','::','fc00::1','fe80::1','::ffff:127.0.0.1','64:ff9b::a00:1','2002::1','2001:db8::1','ff02::1'] as $ip)
 check(!Security::publicIp($ip),'Nonpublic address accepted: '.$ip);
foreach(['8.8.8.8','1.1.1.1','2606:4700:4700::1111'] as $ip)
 check(Security::publicIp($ip),'Public address rejected');
foreach(['http://example.com','https://127.0.0.1','https://[::1]','https://example.com:8443','https://user@example.com','https://example.com/?x=1','https://example.com/#x','https://example.com/../admin','https://example.com/%2e%2e','https://localhost'] as $url){
 $denied=false;try{Security::home($url);}catch(Fault $e){$denied=true;}
 check($denied,'Invalid site URL accepted');
}
check(Security::home('https://EXAMPLE.COM/shop/')==='https://example.com/shop','Canonical site URL');
foreach([[],['8.8.8.8','127.0.0.1'],array_fill(0,33,'8.8.8.8'),['invalid']] as $ips){
 $denied=false;try{Security::requirePublicAddresses($ips);}catch(Fault $e){$denied=true;}
 check($denied,'Unsafe DNS result accepted');
}
check(Security::requirePublicAddresses(['8.8.8.8','8.8.8.8'])===['8.8.8.8'],'DNS deduplication');
foreach(['https://example.com:444','https://user:pass@example.com','https://example.com./','https://example.com/a%2fb','https://example.com/a//b','https://example.com/a/./b','https://example.com/a\\\\b','https://2130706433','https://0x7f000001','https://0177.0.0.1'] as $url){
 $denied=false;try{Security::home($url);}catch(Fault $e){$denied=true;}
 check($denied,'Ambiguous URL accepted');
}
foreach(['192.0.0.1','192.88.99.1','198.19.255.255','198.51.100.1','203.0.113.1','255.255.255.255','2001::1','3fff::1'] as $ip)
 check(!Security::publicIp($ip),'Special-use address accepted');
echo "PASS network boundary: ".$count." checks\n";
