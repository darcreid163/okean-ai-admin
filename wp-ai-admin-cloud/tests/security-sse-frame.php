<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Sse.php';
use WPAICloudGateway\Sse;
$cases=[
 ['message','{"ok":true}',"event: message\ndata: {\"ok\":true}\n\n"],
 ['endpoint','https://example.test/messages?session_id=test',"event: endpoint\ndata: https://example.test/messages?session_id=test\n\n"],
 ['message',"a\nevent: injected\n\ndata: x","event: message\ndata: a\ndata: event: injected\ndata: \ndata: data: x\n\n"],
 ['message',"a\r\nid: 123\rretry: 0","event: message\ndata: a\ndata: id: 123\ndata: retry: 0\n\n"],
 ['message',"","event: message\ndata: \n\n"],
 ['message',"a\n","event: message\ndata: a\ndata: \n\n"],
 ['message',': comment',"event: message\ndata: : comment\n\n"],
 ['message','Привет',"event: message\ndata: Привет\n\n"],
];
foreach($cases as $i=>[$event,$data,$expected]){
 if(Sse::frame($event,$data)!==$expected)throw new RuntimeException('SSE framing case '.($i+1).' failed');
}
echo "PASS SSE frame: ".count($cases)." checks\n";

require_once __DIR__.'/../src/Security.php';
$checks=0;
try {
 Sse::frame("message\nevent: injected",'x');
 throw new RuntimeException('Invalid event accepted');
} catch (\WPAICloudGateway\Fault $e) {
 if($e->reason!=='invalid_sse_event'||$e->status!==500)throw $e;
 $checks++;
}
$file=tempnam(sys_get_temp_dir(),'wpai-sse-');
if($file===false)throw new RuntimeException('Cannot create SSE fixture');
try {
 foreach([0,131071,131072,131073,1048576] as $size){
  $payload=str_repeat('x',$size);
  if(file_put_contents($file,$payload)!==$size)throw new RuntimeException('Fixture write failed');
  try {
   $actual=Sse::readRequest($file);
   if($size>131072||$actual!==$payload)throw new RuntimeException('SSE request boundary failed: '.$size);
  } catch (\WPAICloudGateway\Fault $e) {
   if($size<=131072||$e->reason!=='request_too_large'||$e->status!==413)throw $e;
  }
  $checks++;
 }
} finally { unlink($file); }
echo "PASS SSE request/event boundaries: ".$checks." checks\n";
