<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';require dirname(__DIR__).'/src/OAuth.php';
use WPAICloudGateway\{Fault,OAuth,Security};
$checks=0;
function check(bool $ok,string $message): void { global $checks;$checks++;if(!$ok)throw new RuntimeException($message); }
function rejects(callable $fn,string $reason): void { try{$fn();}catch(Fault $e){check($e->reason===$reason,'Expected '.$reason.', got '.$e->reason);return;}throw new RuntimeException('Missing rejection '.$reason); }
$now=1791199800;$database=tempnam(sys_get_temp_dir(),'wpai-oauth-');$store=fixtureStore($database);$store->migrate();
if(getenv('TEST_MYSQL_DSN'))foreach(['oauth_access','oauth_refresh','oauth_grants','oauth_codes','oauth_clients','oauth_rate','audit','requests','tokens','sites','balances','accounts','rate'] as $table)$store->execute('DELETE FROM '.$store->table($table));
$transport=new FakeTransport();$core=fixtureCore($store,$transport);$core->ensureAccount('1');$core->ensureAccount('2');
$site=$core->connect('1','https://oauth.example.com','fixture-oauth-administrator-token',$now);
$other=$core->connect('2','https://other-oauth.example.com','fixture-oauth-administrator-token-2',$now);
$url='https://wpaiadmin.ru/mcp';$oauth=new OAuth($store,$core,$url);
$chat=$oauth->register(['client_name'=>'ChatGPT','redirect_uris'=>['https://chatgpt.com/oauth/callback']],$now);
$qwen=$oauth->register(['client_name'=>'Qwen Code','redirect_uris'=>['http://127.0.0.1:7777/oauth/callback']],$now);
check($chat['client_id']!==$qwen['client_id'] && !isset($chat['client_secret']),'Public clients not independent');
foreach(['http://evil.example.com/cb','https://u:p@example.com/cb','https://example.com/cb#x',"https://example.com/cb\n"] as $bad)rejects(fn()=>$oauth->register(['redirect_uris'=>[$bad]],$now),'invalid_redirect_uri');
rejects(fn()=>$oauth->register(['redirect_uris'=>['https://example.com/cb'],'token_endpoint_auth_method'=>'client_secret_basic'],$now),'unsupported_client_auth_method');
rejects(fn()=>$oauth->register(['redirect_uris'=>['https://example.com/cb'],'grant_types'=>'bad'],$now),'invalid_client_metadata');
rejects(fn()=>$oauth->register(['redirect_uris'=>['https://example.com/cb'],'grant_types'=>['authorization_code','client_credentials']],$now),'unsupported_client_grant');
$verifier=str_repeat('v',64);$challenge=Security::b64(hash('sha256',$verifier,true));
$query=['client_id'=>$chat['client_id'],'redirect_uri'=>$chat['redirect_uris'][0],'response_type'=>'code','resource'=>$url,'scope'=>'mcp:read mcp:write','code_challenge'=>$challenge,'code_challenge_method'=>'S256','state'=>'bound-state'];
$auth=$oauth->authorization($query);
$offline=$query;$offline['scope']='mcp:read offline_access';rejects(fn()=>$oauth->authorization($offline),'invalid_scope');
foreach([['resource','https://other.example.com/mcp','invalid_target'],['redirect_uri','https://evil.example.com/cb','invalid_redirect_uri'],['code_challenge_method','plain','pkce_s256_required'],['scope','mcp:write','invalid_scope'],['state','','state_required']] as [$key,$value,$reason]){ $bad=$query;$bad[$key]=$value;rejects(fn()=>$oauth->authorization($bad),$reason); }
rejects(fn()=>$oauth->approve('1',$auth,[$other['id']],$now),'invalid_site_consent');
rejects(fn()=>$oauth->approve('1',$auth,[],$now),'invalid_site_consent');
$code=$oauth->approve('1',$auth,[$site['id']],$now);
$exchange=['grant_type'=>'authorization_code','code'=>$code,'client_id'=>$chat['client_id'],'redirect_uri'=>$query['redirect_uri'],'resource'=>$url,'code_verifier'=>$verifier];
$eligible=fn($id)=>$id==='1';
foreach([['code_verifier',str_repeat('w',64)],['resource','https://evil.example.com/mcp'],['redirect_uri','https://chatgpt.com/wrong'],['client_id',$qwen['client_id']]] as [$key,$value]){$bad=$exchange;$bad[$key]=$value;rejects(fn()=>$oauth->exchange($bad,$now,$eligible),'invalid_grant');}
rejects(fn()=>$oauth->exchange($exchange,$now,fn($id)=>false),'access_denied');
$token=$oauth->exchange($exchange,$now,$eligible);$actor=$core->authenticate($token['access_token'],$now);$oauth->binding($actor,$now);
check($actor['site_ids']===[$site['id']] && $actor['scopes']===['mcp:read','mcp:write'],'Consent scope/site widened');
check($token['resource']===$url && isset($token['refresh_token']) && is_string($token['refresh_token']),'Initial OAuth grant did not issue a refresh credential');
check(($token['refresh_token_expires_in']??0)===2592000,'Refresh credential must have a bounded thirty-day lifetime');
check($token['expires_in']===43200,'OAuth access session must last exactly twelve hours');
check($core->authenticate($token['access_token'],$now+43199)['owner']==='1','Twelve-hour session expired too early');
rejects(fn()=>$core->authenticate($token['access_token'],$now+43200),'invalid_or_expired_token');
rejects(fn()=>$oauth->exchange($exchange,$now,$eligible),'invalid_grant');
rejects(fn()=>$core->catalog($actor,$other['id'],$now),'scope_or_site_denied');
// Authenticate the second owner independently and prove isolation in both directions.
$codeOwner2=$oauth->approve('2',$auth,[$other['id']],$now);
$exchangeOwner2=$exchange;$exchangeOwner2['code']=$codeOwner2;
$tokenOwner2=$oauth->exchange($exchangeOwner2,$now,fn($id)=>$id==='2');
$actorOwner2=$core->authenticate($tokenOwner2['access_token'],$now);
check($actorOwner2['owner']==='2' && $actorOwner2['site_ids']===[$other['id']],
    'Second owner received another tenant identity or site consent');
rejects(fn()=>$core->catalog($actorOwner2,$site['id'],$now),'scope_or_site_denied');
rejects(fn()=>$core->call($actorOwner2,$site['id'],'wp_get_site',[],'cross-tenant-owner2-to-owner1',$now),
    'scope_or_site_denied');
rejects(fn()=>$core->call($actor,$other['id'],'wp_get_site',[],'cross-tenant-owner1-to-owner2',$now),
    'scope_or_site_denied');
check($core->usage('1',$now)['used']===0 && $core->usage('2',$now)['used']===0,
    'Denied cross-tenant calls consumed billable quota');
$wrongAudience=new OAuth($store,$core,'https://other.example.com/mcp');rejects(fn()=>$wrongAudience->binding($actor,$now),'invalid_or_expired_token');
$queryQ=$query;$queryQ['client_id']=$qwen['client_id'];$queryQ['redirect_uri']=$qwen['redirect_uris'][0];
$codeQ=$oauth->approve('1',$oauth->authorization($queryQ),[$site['id']],$now);
$exchangeQ=$exchange;$exchangeQ['client_id']=$qwen['client_id'];$exchangeQ['redirect_uri']=$qwen['redirect_uris'][0];$exchangeQ['code']=$codeQ;
$tokenQ=$oauth->exchange($exchangeQ,$now,$eligible);$actorQ=$core->authenticate($tokenQ['access_token'],$now);
$first=$core->call($actor,$site['id'],'wp_get_site',[],'shared-ai-action',$now);$again=$core->call($actorQ,$site['id'],'wp_get_site',[],'shared-ai-action',$now);
check(Security::canonical($first)===Security::canonical($again) && $transport->executions===1 && $core->usage('1',$now)['used']===1,'Two AI clients duplicated one logical action');
$refreshAttempt=['grant_type'=>'refresh_token','refresh_token'=>'legacy-refresh-token','client_id'=>$qwen['client_id'],'resource'=>$url];
rejects(fn()=>$oauth->exchange($refreshAttempt,$now+1,$eligible),'invalid_grant');
$unsupported=['grant_type'=>'client_credentials','client_id'=>$qwen['client_id']];
rejects(fn()=>$oauth->exchange($unsupported,$now+1,$eligible),'unsupported_grant_type');
check((int)$store->row('SELECT COUNT(*) AS n FROM '.$store->table('oauth_refresh').' WHERE hash=?',[hash('sha256',$token['refresh_token'])])['n']===1,'Refresh credential was not stored as a hash');
check($core->authenticate($token['access_token'],$now+2)['owner']==='1','One provider replay revoked another provider grant');
$oauth->revoke($token['access_token'],$chat['client_id']);rejects(fn()=>$core->authenticate($token['access_token'],$now+3),'invalid_or_expired_token');
$readQuery=$query;$readQuery['scope']='mcp:read';$readCode=$oauth->approve('1',$oauth->authorization($readQuery),[$site['id']],$now);
$readExchange=$exchange;$readExchange['code']=$readCode;$readToken=$oauth->exchange($readExchange,$now,$eligible);
check(isset($readToken['refresh_token']),'Read-only grant did not receive a refresh credential');
$readActor=$core->authenticate($readToken['access_token'],$now);
rejects(fn()=>$core->call($readActor,$site['id'],'operation_apply',[],'read-only-write',$now),'scope_or_site_denied');
$expired=$oauth->approve('1',$auth,[$site['id']],$now);$expiredExchange=$exchange;$expiredExchange['code']=$expired;
rejects(fn()=>$oauth->exchange($expiredExchange,$now+300,$eligible),'invalid_grant');
$oauth->rate('fixture-ip',$now,2);$oauth->rate('fixture-ip',$now,2);rejects(fn()=>$oauth->rate('fixture-ip',$now,2),'oauth_rate_limit');
check((int)$store->row('SELECT COUNT(*) AS n FROM '.$store->table('oauth_refresh'))['n']>=3,'Refresh credential ledger missing OAuth grants');
check(!str_contains(Security::canonical($store->rows('SELECT * FROM '.$store->table('oauth_codes'))),$codeQ),'Plaintext authorization code');
$refreshCode=$oauth->approve('1',$auth,[$site['id']],$now);
$refreshExchange=$exchange;$refreshExchange['code']=$refreshCode;
$refreshOriginal=$oauth->exchange($refreshExchange,$now,$eligible);
$refreshRequest=['grant_type'=>'refresh_token','refresh_token'=>$refreshOriginal['refresh_token'],'client_id'=>$chat['client_id'],'resource'=>$url];
$rotated=$oauth->exchange($refreshRequest,$now+43200,$eligible);
check($rotated['access_token']!==$refreshOriginal['access_token'] && $rotated['refresh_token']!==$refreshOriginal['refresh_token'],'Refresh did not rotate both credentials');
check($core->authenticate($rotated['access_token'],$now+43200)['owner']==='1','Rotated access token did not restore the session');
rejects(fn()=>$oauth->exchange($refreshRequest,$now+43201,$eligible),'invalid_grant');
rejects(fn()=>$core->authenticate($rotated['access_token'],$now+43202),'invalid_or_expired_token');
$parallelCode=$oauth->approve('1',$auth,[$site['id']],$now);$parallel=$exchange;$parallel['code']=$parallelCode;
$before=(int)$store->row('SELECT COUNT(*) AS n FROM '.$store->table('tokens'))['n'];
putenv('CLOUD_OAUTH_EXCHANGE='.json_encode($parallel));
$extensionDir=(string)ini_get('extension_dir');
// Windows distributes php.ini with a relative extension_dir. Worker processes
// change cwd, so resolve it once against the PHP binary they are launched with.
if($extensionDir!==''&&!preg_match('#^(?:[A-Za-z]:[\\\\/]|/)#',$extensionDir))$extensionDir=dirname(PHP_BINARY).DIRECTORY_SEPARATOR.$extensionDir;
$command=[PHP_BINARY,'-n','-d','extension_dir='.$extensionDir];
$modules=['pdo','pdo_sqlite','sodium'];if(getenv('TEST_MYSQL_DSN'))array_push($modules,'mysqlnd','pdo_mysql');
foreach($modules as $module) foreach([$module.'.'.PHP_SHLIB_SUFFIX,'php_'.$module.'.'.PHP_SHLIB_SUFFIX] as $file) if(is_file($extensionDir.'/'.$file)){array_push($command,'-d','extension='.$file);break;}
array_push($command,__DIR__.'/oauth-worker.php',$database,(string)$now);$workers=[];
for($i=0;$i<10;$i++){$pipes=[];$handle=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);$workers[]=[$handle,$pipes];}
$success=0;$denied=0;
foreach($workers as [$handle,$pipes]){$out=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($handle);check($exit===0,'Concurrent code worker failed '.$err);if($out==='success')$success++;elseif($out==='invalid_grant')$denied++;else throw new RuntimeException('Unexpected worker outcome');}
putenv('CLOUD_OAUTH_EXCHANGE');check($success===1&&$denied===9,'Authorization code exchanged more than once');
check((int)$store->row('SELECT COUNT(*) AS n FROM '.$store->table('tokens'))['n']===$before+1,'Duplicate authorization minted extra tokens');
echo 'PASS '.$checks.' OAuth assertions; PKCE/audience/site consent/rotating refresh/replay revocation/shared AI quota; driver='.(getenv('TEST_MYSQL_DSN')?'mysql':'sqlite')."\n";
if(!getenv('TEST_MYSQL_DSN'))foreach([$database,$database.'-shm',$database.'-wal'] as $file)if(file_exists($file))unlink($file);
