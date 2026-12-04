<?php
declare(strict_types=1);
/**
 * Commercial tariff site ceilings are enforced by Cloud, not by Native.
 * Exercises all active catalogue plans against the same connection path.
 */
require __DIR__.'/bootstrap.php';

use WPAICloudGateway\{Core,Fault,QuotaPolicy};

$checks=0;
function siteLimitCheck(bool $ok,string $message): void { global $checks; $checks++; if(!$ok) throw new RuntimeException($message); }

$database=sys_get_temp_dir().'/wpai-plan-site-limits-'.bin2hex(random_bytes(8)).'.sqlite';
$store=fixtureStore($database); $store->migrate();
$transport=new FakeTransport();
$core=fixtureCore($store,$transport);
$expected=['free'=>1,'daily'=>1,'pro'=>1,'business'=>5,'businesspro'=>50];
$now=1790942400;

foreach($expected as $plan=>$limit) {
    $owner='site-limit-'.$plan;
    $core->ensureAccount($owner);
    $store->execute('UPDATE '.$store->table('accounts').' SET plan=?,quota_scheme=? WHERE owner=?',[$plan,QuotaPolicy::TARGET,$owner]);
    siteLimitCheck(QuotaPolicy::siteLimit(json_decode(file_get_contents(dirname(__DIR__).'/config/plans.json'),true),['plan'=>$plan])===$limit,'Catalogue site limit mismatch for '.$plan);
    for($i=0;$i<$limit;$i++) {
        $now+=3600; // keep the per-owner proof throttle out of this boundary test
        $core->connect($owner,sprintf('https://%s-%02d.example.com',$plan,$i),sprintf('fixture-site-token-%s-%08d',$plan,$i),$now);
    }
    $now+=3600;
    try {
        $core->connect($owner,'https://'.$plan.'-overflow.example.com','fixture-site-token-overflow-'.$plan.'-1234567890',$now);
        throw new RuntimeException('Plan '.$plan.' exceeded its '.$limit.'-site allowance');
    } catch (Fault $e) {
        $expectedReason=$limit<Core::MAX_SITES?'plan_site_limit_reached':'pilot_site_count_limit';
        siteLimitCheck($e->reason===$expectedReason,'Wrong overflow rejection for '.$plan.': '.$e->reason);
    }
}

echo 'PASS '.$checks.' commercial tariff site-limit assertions; driver='.(getenv('TEST_MYSQL_DSN')?'mysql':'sqlite').PHP_EOL;
