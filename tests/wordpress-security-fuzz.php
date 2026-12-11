<?php
/** Disposable WordPress runner for the negative-only Native security fuzz suite. */
if (!defined('ABSPATH')) exit;
if (!class_exists('OAI_Security_Fuzz')) {
    throw new RuntimeException('Native security fuzz class is unavailable');
}
wp_set_current_user(1);
if (!current_user_can('manage_options')) {
    throw new RuntimeException('Disposable WordPress administrator required');
}
$iterations=10;
$result=OAI_Security_Fuzz::run($iterations);
$summary=is_array($result['summary']??null)?$result['summary']:array();
$pass=(int)($summary['PASS']??0);
$fail=(int)($summary['FAIL']??-1);
$total=(int)($summary['total']??0);
if (($result['status']??'')!=='PASS'
    || (int)($result['iterations']??0)!==$iterations
    || $fail!==0
    || $pass!==$total
    || $total<1
    || ($result['safe_mode']??'')!=='negative_checks_no_live_writes') {
    throw new RuntimeException('Native security fuzz failed: '.wp_json_encode($summary));
}
echo 'PASS Native security fuzz: '.$pass.' PASS / '.$fail.' FAIL across '.$iterations.' iterations; negative checks only'.PHP_EOL;
