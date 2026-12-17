<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/../src/WordPress.php';

(static function (): void {
    $assert=static function(bool $value,string $message):void{
        if (!$value) throw new RuntimeException($message);
    };
    $store=new WPAICloudGateway\Store(new PDO('sqlite::memory:'),'cabinet_test_');
    $store->migrate();
    $core=fixtureCore($store,new FakeTransport(),50);
    $now=time();
    $freeOwner='cabinet-free';
    $paidOwner='cabinet-paid';
    $core->ensureAccount($freeOwner);
    $core->ensureAccount($paidOwner);
    $site=$core->connect($paidOwner,'https://cabinet-paid.example.com','cabinet-paid-fixture-token',$now);
    $issued=$core->issueLicense('cabinet-operator',null,'pro',$now,WPAICloudGateway\QuotaPolicy::TARGET,['duration_days'=>30]);
    $core->activateLicense($paidOwner,(string)$issued['license_key'],$site['id'],$now);
    $free=$core->cabinetPlan($freeOwner,$now);
    $paid=$core->cabinetPlan($paidOwner,$now);
    $expected=['active_sites','expires_at','label','limit','next_period_at','period_kind','plan','remaining','reserved','site_limit','used'];
    $keys=array_keys($free);sort($keys);
    $assert($keys===$expected,'Account projection must not disclose private identifiers or key data');
    $assert($free['plan']==='free'&&$free['limit']===50&&$free['remaining']===50&&$free['expires_at']===null,'Free plan, quota or unlimited duration mismatch');
    $assert($free['active_sites']===0&&$paid['active_sites']===1,'Site counts were not isolated per account');
    $assert($paid['plan']==='pro'&&$paid['expires_at']===$issued['expires_at']&&$paid['remaining']===$paid['limit'],'Paid cabinet does not match the activated licence');
    $assert($free['next_period_at']===$paid['next_period_at']&&$free['next_period_at']>$now,'Expected a Moscow daily quota window');
    $assert($core->usage($paidOwner,$now)['used']===0&&$core->usage($freeOwner,$now)['used']===0,'Reading account info must not use quota');
    if (!function_exists('esc_html')) {
        function esc_html(string $value):string {return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    }
    if (!function_exists('number_format_i18n')) {
        function number_format_i18n($value):string {return number_format($value,0,'.',' ');}
    }
    if (!function_exists('wp_date')) {
        function wp_date(string $format,int $stamp,DateTimeZone $zone):string {return (new DateTimeImmutable('@'.$stamp))->setTimezone($zone)->format($format);}
    }
    $render=new ReflectionMethod(WPAICloudGateway\WordPress::class,'cabinetPlanMarkup');
    $freeHtml=$render->invoke(null,$free);
    $paidHtml=$render->invoke(null,$paid);
    $assert(str_contains($freeHtml,'Текущий тариф')&&str_contains($freeHtml,'Бессрочно')&&str_contains($freeHtml,'50'),'Free dashboard markup is incomplete');
    $assert(str_contains($paidHtml,'МСК')&&!str_contains($paidHtml,'Бессрочно')&&!str_contains($paidHtml,(string)$issued['license_key']),'Paid dashboard date or privacy mismatch');
    $assert(!str_contains($render->invoke(null,array_replace($free,['label'=>'<example heading>'])),'<example heading>'),'Plan label must be escaped as text');
    echo "PASS: cabinet plan read model and finite/unlimited display; per-account isolation and no quota charge
";
})();
