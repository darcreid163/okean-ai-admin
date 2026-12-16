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
