<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/src/Time.php';
require_once dirname(__DIR__).'/src/WooCommercePayments.php';
$calendarTerm = new \\ReflectionMethod(\\WPAICloudGateway\\WooCommercePayments::class, 'addCalendarTerm');
$calendarTerm->setAccessible(true);
$moscowZone = new \\DateTimeZone('Europe/Moscow');
$monthStart = (new \\DateTimeImmutable('2026-01-31 12:34:56', $moscowZone))->getTimestamp();
$monthEnd = $calendarTerm->invoke(null, $monthStart, 1);
if (\\WPAICloudGateway\\Time::format($monthEnd) !== '2026-02-28 12:34:56') {
    throw new RuntimeException('Paid license month was not calculated in Moscow local time');
}

$bootstrap = file_get_contents(dirname(__DIR__) . '/wp-ai-admin-cloud.php');
if (!is_string($bootstrap)) {
    fwrite(STDERR, "Cannot read Cloud Core bootstrap.\n");
    exit(1);
}

$checks = [
    'HPOS declaration is registered on before_woocommerce_init' =>
        strpos($bootstrap, "add_action('before_woocommerce_init'") !== false,
    'FeaturesUtil is guarded for WooCommerce-absent installs' =>
        strpos($bootstrap, 'class_exists(') !== false && strpos($bootstrap, 'FeaturesUtil::class') !== false,
    'custom_order_tables compatibility is explicitly declared' =>
        strpos($bootstrap, "declare_compatibility('custom_order_tables', __FILE__, true)") !== false,
];

$failed = false;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failed = $failed || !$passed;
}
exit($failed ? 1 : 0);
