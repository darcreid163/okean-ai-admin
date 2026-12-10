<?php
declare(strict_types=1);
/**
 * Plan-specific paired-site capacity contract.
 * Runs on SQLite and MySQL using disposable, isolated Gateway tables.
 */
require __DIR__.'/bootstrap.php';
if (!function_exists('get_option')) { function get_option($key,$default=false) { return $default; } }
require_once dirname(__DIR__).'/src/Settings.php';

use WPAICloudGateway\Core;
use WPAICloudGateway\Fault;
use WPAICloudGateway\Licenses;
use WPAICloudGateway\QuotaPolicy;
use WPAICloudGateway\Signer;
use WPAICloudGateway\Store;
use WPAICloudGateway\Vault;

$checks=0;
function siteLimitCheck(bool $ok,string $message): void { global $checks; ++$checks; if(!$ok) throw new RuntimeException($message); }
function siteLimitRejects(callable $fn,string $reason): void {
    try { $fn(); }
    catch (Fault $e) { siteLimitCheck($e->reason===$reason,'Expected '.$reason.', got '.$e->reason); return; }
    throw new RuntimeException('Expected refusal: '.$reason);
}

$mysql=(string)getenv('TEST_MYSQL_DSN')!=='';
$database=tempnam(sys_get_temp_dir(),'wpai-site-limits-');
if($database===false) throw new RuntimeException('No disposable database');
$prefix='sitecap_'.bin2hex(random_bytes(5)).'_';
$pdo=new PDO($mysql?(string)getenv('TEST_MYSQL_DSN'):'sqlite:'.$database,getenv('TEST_MYSQL_USER')?:null,getenv('TEST_MYSQL_PASSWORD')?:null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$store=new Store($pdo,$prefix);
$store->migrate();
try {
    $policy=json_decode(file_get_contents(dirname(__DIR__).'/config/plans.json'),true,32,JSON_THROW_ON_ERROR);
    QuotaPolicy::validate($policy);
    $transport=new FakeTransport();
    $pair=sodium_crypto_sign_keypair();
    $core=new Core($store,new Vault(str_repeat('s',32)),$transport,$policy,new Signer(sodium_crypto_sign_secretkey($pair)));
    $now=1790942400;
    $limits=['free'=>1,'daily'=>1,'pro'=>1,'business'=>5,'businesspro'=>50];

    foreach($limits as $plan=>$limit) {
        $owner='site-limit-'.$plan;
        $core->ensureAccount($owner);
        $core->setPlan('site-limit-admin',$owner,$plan,$now,QuotaPolicy::TARGET);
        $licenseRow=$store->row('SELECT activation_limit FROM '.$store->table('licenses').' WHERE owner=? AND status=?',[$owner,Licenses::ACTIVE]);
        siteLimitCheck((int)$licenseRow['activation_limit']===1,$plan.' paired-site allowance leaked into per-key activation slots');
        $licenseDiagnostic=$core->diagnoseAccount($owner,$now);
        siteLimitCheck(is_int($licenseDiagnostic['license']['activation_count']??null),$plan.' licence diagnostics did not read the canonical activation counter');
        $connected=[];
        for($i=0;$i<$limit;$i++) {
            $connected[]=$core->connect($owner,'https://'.$owner.'-'.$i.'.example.com','fixture-site-limit-token-'.$plan.'-'.$i,$now+$i*60);
        }
        siteLimitCheck(count($core->sites($owner))===$limit,$plan.' did not admit exactly '.$limit.' sites');
        $repeat=$core->connect($owner,$connected[0]['home'],'fixture-site-limit-token-'.$plan.'-0',$now+$limit*60+1);
        siteLimitCheck($repeat['id']===$connected[0]['id'],'Active reconnect consumed a slot for '.$plan);
        siteLimitRejects(fn()=>$core->connect($owner,'https://'.$owner.'-overflow.example.com','fixture-site-limit-overflow-'.$plan,$now+$limit*60+2),'site_plan_limit_reached');
        $core->disconnect($owner,$connected[0]['id'],$now+$limit*60+3);
        $replacement=$core->connect($owner,'https://'.$owner.'-replacement.example.com','fixture-site-limit-replacement-'.$plan,$now+$limit*60+4);
        siteLimitCheck($replacement['status']==='active'&&count($core->sites($owner))===$limit,$plan.' disconnect did not free one slot');
    }

    // Upgrade increases capacity immediately; downgrade retains existing sites,
    // reports over-limit state and blocks only additional registrations.
    $owner='site-limit-upgrade-downgrade';
    $core->ensureAccount($owner);
    $first=$core->connect($owner,'https://upgrade-first.example.com','fixture-upgrade-first-site-token',$now);
    $core->setPlan('site-limit-admin',$owner,'business',$now+1,QuotaPolicy::TARGET);
    $paid=[];
    for($i=1;$i<5;$i++) $paid[]=$core->connect($owner,'https://upgrade-'.$i.'.example.com','fixture-upgrade-site-token-'.$i,$now+1+$i);
    siteLimitCheck(count($core->sites($owner))===5,'Upgrade to PRO+ did not immediately allow five sites');
    $core->setPlan('site-limit-admin',$owner,'free',$now+10,QuotaPolicy::TARGET);
    $repeat=$core->connect($owner,$first['home'],'fixture-upgrade-first-site-token',$now+11);
    siteLimitCheck($repeat['id']===$first['id'],'Downgrade broke an existing active reconnect');
    $over=$core->usage($owner,$now+12);
    siteLimitCheck($over['site_limit']===1&&$over['active_sites']===5&&$over['sites_over_limit']===true,'Downgrade did not report retained over-limit sites');
    // Diagnostics must retain the independent site-capacity result even if
    // an incompatible quota assignment makes the usage projection fail closed.
    $diagnosticPolicy=$policy;
    $diagnosticPolicy['incompatible_plans'][QuotaPolicy::TARGET.'|free']=true;
    $diagnosticCore=new Core($store,new Vault(str_repeat('s',32)),$transport,$diagnosticPolicy,new Signer(sodium_crypto_sign_secretkey($pair)));
    $diagnostic=$diagnosticCore->diagnoseAccount($owner,$now+12);
    siteLimitCheck(($diagnostic['checks']['quota_policy']['code']??'')==='plan_unavailable','Diagnostic did not expose incompatible quota policy');
    siteLimitCheck(($diagnostic['site_capacity']['limit']??null)===1&&($diagnostic['site_capacity']['active_sites']??null)===5&&($diagnostic['site_capacity']['over_limit']??false)===true,'Quota failure hid independent paired-site capacity diagnostics');
    siteLimitRejects(fn()=>$core->connect($owner,'https://downgrade-overflow.example.com','fixture-downgrade-overflow-token',$now+13),'site_plan_limit_reached');
    $core->disconnect($owner,$paid[0]['id'],$now+14);
    siteLimitRejects(fn()=>$core->connect($owner,'https://downgrade-still-over.example.com','fixture-downgrade-still-over-token',$now+15),'site_plan_limit_reached');
    foreach(array_slice($paid,1) as $index=>$site) $core->disconnect($owner,$site['id'],$now+16+$index);
    $core->disconnect($owner,$first['id'],$now+20);
    $afterDisconnect=$core->connect($owner,'https://downgrade-replacement.example.com','fixture-downgrade-replacement-token',$now+21);
    siteLimitCheck($afterDisconnect['status']==='active'&&count($core->sites($owner))===1,'New connection was not admitted after account returned under the downgraded limit');

    // Revoked paid entitlement resolves to FREE site capacity without deleting
    // already connected sites or silently restoring a paid allowance.
    $revokedOwner='site-limit-revoked';
    $core->ensureAccount($revokedOwner);
    $core->setPlan('site-limit-admin',$revokedOwner,'business',$now+20,QuotaPolicy::TARGET);
    $revokedSite=$core->connect($revokedOwner,'https://revoked-entitlement.example.com','fixture-revoked-entitlement-token',$now+21);
    $license=$store->row('SELECT license_id FROM '.$store->table('accounts').' WHERE owner=?',[$revokedOwner]);
    $core->revokeLicense('site-limit-admin',(string)$license['license_id'],$now+22);
    $fallback=$core->usage($revokedOwner,$now+23);
    siteLimitCheck($fallback['plan']==='free'&&$fallback['site_limit']===1,'Revoked entitlement did not fall back to FREE site capacity');
    siteLimitRejects(fn()=>$core->connect($revokedOwner,'https://revoked-entitlement-extra.example.com','fixture-revoked-entitlement-extra-token',$now+24),'site_plan_limit_reached');
    siteLimitCheck(count($core->sites($revokedOwner))===1,'Revocation unexpectedly disconnected an existing site');

    // An expired paid entitlement also falls back to FREE before admission.
    $expiredOwner='site-limit-expired';
    $core->ensureAccount($expiredOwner);
    $core->issueLicense('site-limit-admin',$expiredOwner,'business',$now+30,QuotaPolicy::TARGET,['duration_days'=>1]);
    $expiredSite=$core->connect($expiredOwner,'https://expired-entitlement.example.com','fixture-expired-entitlement-token',$now+31);
    $expired=$core->usage($expiredOwner,$now+31+86401);
    siteLimitCheck($expired['plan']==='free'&&$expired['site_limit']===1,'Expired entitlement did not fall back to FREE site capacity');
    siteLimitRejects(fn()=>$core->connect($expiredOwner,'https://expired-entitlement-extra.example.com','fixture-expired-entitlement-extra-token',$now+31+86402),'site_plan_limit_reached');
    siteLimitCheck(count($core->sites($expiredOwner))===1,'Expiry unexpectedly disconnected an existing site');

    // Concurrent admission must serialize on the locked account row. Ten
    // independent processes compete for the five PRO+ slots; exactly five win.
    $raceOwner='site-limit-concurrent';
    $core->ensureAccount($raceOwner);
    $core->setPlan('site-limit-admin',$raceOwner,'business',$now+50,QuotaPolicy::TARGET);
    $workers=[];
    for($i=0;$i<10;$i++) {
        $command=[PHP_BINARY,__DIR__.'/plan-site-limits-worker.php',$database,$prefix,$raceOwner,'https://site-limit-race-'.$i.'.example.com','fixture-site-limit-race-token-'.$i,(string)($now+60+$i)];
        $pipes=[];
        $handle=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($handle)) throw new RuntimeException('Could not start concurrent site worker');
        fclose($pipes[0]);
        $workers[]=[$handle,$pipes];
    }
    $accepted=0; $denied=0;
    foreach($workers as [$handle,$pipes]) {
        $out=trim(stream_get_contents($pipes[1]));
        $err=stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit=proc_close($handle);
        if($exit!==0) throw new RuntimeException('Concurrent site worker failed: '.$out.' '.$err);
        if($out==='success') ++$accepted;
        elseif($out==='site_plan_limit_reached') ++$denied;
        else throw new RuntimeException('Unexpected concurrent site result: '.$out);
    }
    siteLimitCheck($accepted===5&&$denied===5,'Concurrent PRO+ admission exceeded or underfilled the five-site limit');
    siteLimitCheck(count($core->sites($raceOwner))===5,'Concurrent site rows do not match the plan limit');

    // Disabled accounts fail closed before a new site can be paired.
    $disabledOwner='site-limit-disabled';
    $core->ensureAccount($disabledOwner);
    $store->execute('UPDATE '.$store->table('accounts').' SET disabled=1 WHERE owner=?',[$disabledOwner]);
    siteLimitRejects(fn()=>$core->connect($disabledOwner,'https://disabled-account.example.com','fixture-disabled-account-token',$now+40),'account_unavailable');

    echo 'PASS plan-specific site limits: '.$checks." checks\n";
} finally {
    foreach(['license_events','license_activations','licenses','oauth_access','oauth_refresh','oauth_grants','oauth_codes','oauth_clients','oauth_rate','batch_steps','requests','tokens','sites','balances','accounts','rate','audit'] as $table) {
        try { $store->execute('DROP TABLE IF EXISTS '.$store->table($table)); } catch (Throwable $e) {}
    }
    if(!$mysql&&is_file($database)) @unlink($database);
}
