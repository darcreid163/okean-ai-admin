<?php
declare(strict_types=1);
// Disposable cross-origin browser fixture. Never load this in WordPress.
header('Cache-Control: no-store');
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/fixture-ready'){echo 'ready';exit;}
if($path==='/fixture-site-consent'){
    $referer=(string)($_SERVER['HTTP_REFERER']??'');$parts=parse_url($referer);
    $expected=parse_url(getenv('WPAI_BROWSER_CENTRAL_ORIGIN'));
    if(!is_array($parts)||!is_array($expected)||strtolower((string)($parts['scheme']??''))!==strtolower((string)($expected['scheme']??''))||strtolower((string)($parts['host']??''))!==strtolower((string)($expected['host']??''))){http_response_code(403);exit('cloud-origin-required');}
    $state=$_GET['state']??'';
    if(!is_string($state)||!preg_match('/^[A-Za-z0-9_-]{43}$/D',$state)){http_response_code(400);exit('invalid-state');}
    $callback=getenv('WPAI_BROWSER_CENTRAL_ORIGIN').'/wpai-cloud/pair/callback?'.http_build_query(['state'=>$state,'code'=>str_repeat('c',43)],'','&',PHP_QUERY_RFC3986);
    header('Referrer-Policy: no-referrer');header('Location: '.$callback,true,303);exit;
}
if($path==='/oauth-client/callback'){header('Content-Type: application/json');echo json_encode(['query'=>$_GET,'method'=>$_SERVER['REQUEST_METHOD'],'referer'=>$_SERVER['HTTP_REFERER']??null]);exit;}
http_response_code(404);
