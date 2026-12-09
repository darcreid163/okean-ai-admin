<?php
declare(strict_types=1);
/**
 * The Cloud plan file is the only active tariff catalogue. Historical billing
 * and licence records are intentionally outside this active configuration.
 *
 * Run from repository root: php tests/current-tariff-catalogue.php
 */
$path = dirname(__DIR__) . '/wp-ai-admin-cloud/config/plans.json';
if (!is_file($path)) {
    fwrite(STDERR, "FAIL: canonical Cloud plans.json is missing\n");
    exit(1);
}
$data = json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
$expected = array('free', 'daily', 'pro', 'business', 'businesspro');
$limits = array('free' => 50, 'daily' => 500, 'pro' => 2000, 'business' => 5000, 'businesspro' => 10000);
$names = array('free' => 'Free', 'daily' => 'Daily', 'pro' => 'Pro', 'business' => 'PRO+', 'businesspro' => 'PRO++');
$monthly = array('free' => 0, 'daily' => 899, 'pro' => 1499, 'business' => 3999, 'businesspro' => 8999);
$annual = array('daily' => 9999, 'pro' => 16999, 'business' => 46999, 'businesspro' => 105999);
$sites = array('free' => 1, 'daily' => 1, 'pro' => 1, 'business' => 5, 'businesspro' => 50);
$assert = static function ($ok, $message): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};
$actual = array_keys($data['plans'] ?? array());
sort($actual);
$sortedExpected = $expected;
sort($sortedExpected);
$assert(($data['version'] ?? null) === 'tariffs-v5-20261207-moscow', 'active catalogue version must be tariffs-v5-20261207-moscow');
$assert(($data['period'] ?? null) === 'per_plan_moscow', 'quota period mode must be Moscow calendar time');
$assert(($data['timezone'] ?? null) === 'Europe/Moscow', 'quota timezone must be Europe/Moscow');
$assert(($data['commerce']['billing_term'] ?? null) === 'calendar_month_moscow_or_calendar_year_moscow', 'subscription calendar terms must use Moscow time');
$assert(($data['default_scheme'] ?? null) === 'tariffs_v3', 'tariffs_v3 must be the only default scheme');
$assert($actual === $sortedExpected, 'active plan slugs must be exactly free, daily, pro, business, businesspro');
$assert(array_keys($data['schemes'] ?? array()) === array('tariffs_v3'), 'active scheme map must contain only tariffs_v3');
$assert(!array_key_exists('legacy_plans', $data), 'legacy plan aliases must not be present in active configuration');
$scheme = $data['schemes']['tariffs_v3'];
foreach ($expected as $slug) {
    $assert(($data['plans'][$slug] ?? null) === $limits[$slug], "wrong daily quota for {$slug}");
    $assert(($data['names'][$slug] ?? null) === $names[$slug], "wrong display name for {$slug}");
    $assert(($data['periods'][$slug] ?? null) === 'calendar_day_moscow', "wrong top-level period for {$slug}");
    $assert(($data['site_limits'][$slug] ?? null) === $sites[$slug], "wrong account paired-site limit for {$slug}");
    $assert(($scheme['plans'][$slug] ?? null) === $limits[$slug], "wrong scheme quota for {$slug}");
    $assert(($scheme['names'][$slug] ?? null) === $names[$slug], "wrong scheme display name for {$slug}");
    $assert(($scheme['periods'][$slug] ?? null) === 'calendar_day_moscow', "wrong scheme period for {$slug}");
    $assert(($scheme['prices_rub_month'][$slug] ?? null) === $monthly[$slug], "wrong monthly price for {$slug}");
    $assert(($scheme['quota_status'][$slug] ?? null) === 'approved', "quota is not approved for {$slug}");
}
$assert(($scheme['prices_rub_year'] ?? null) === $annual, 'annual prices must match the approved catalogue exactly');
$products = $data['commerce']['products'] ?? array();
$assert(count($products) === 9, 'exactly nine current Free/month/year products must be configured');
$seen = array();
foreach ($products as $product) {
    $slug = $product['plan'] ?? '';
    $assert(in_array($slug, $expected, true), 'checkout product references a retired/unknown plan slug');
    $period = $product['period'] ?? '';
    $assert(in_array($period, array('lifetime', 'month', 'year'), true), 'checkout product has an unsupported period');
    $key = $slug . ':' . $period;
    $assert(!isset($seen[$key]), "duplicate checkout product mapping {$key}");
    $seen[$key] = true;
    $assert(($product['sites'] ?? null) === $sites[$slug], "wrong paired-site limit for {$key}");
    if ($period === 'lifetime') {
        $assert($slug === 'free' && ($product['price_rub'] ?? null) === 0, 'only Free may be lifetime/free');
    } elseif ($period === 'month') {
        $assert(($product['price_rub'] ?? null) === $monthly[$slug], "wrong checkout monthly price for {$key}");
    } else {
        $assert(isset($annual[$slug]) && ($product['price_rub'] ?? null) === $annual[$slug], "wrong checkout annual price for {$key}");
    }
}
foreach (array('free:lifetime', 'daily:month', 'daily:year', 'pro:month', 'pro:year', 'business:month', 'business:year', 'businesspro:month', 'businesspro:year') as $key) {
    $assert(isset($seen[$key]), "missing current checkout mapping {$key}");
}
$assert(($data['automatic_money_debits'] ?? true) === false, 'automatic money debits must remain disabled');
$paymentsSource = (string) file_get_contents(dirname(__DIR__) . '/wp-ai-admin-cloud/src/WooCommercePayments.php');
$assert(strpos($paymentsSource, '$offer[\'sites\']') !== false && strpos($paymentsSource, "'activation_limit'=>") !== false, 'purchased site allowance must also cap per-key activations independently');

// Native verifies the server signature and contract shape; it must not ship
// its own plan catalogue, plan-to-limit mapping or standalone Free fallback.
$nativeFiles = array(
    dirname(__DIR__) . '/includes/class-oai-quota.php',
    dirname(__DIR__) . '/includes/class-oai-cloud-usage.php',
    dirname(__DIR__) . '/includes/class-oai-control-plane.php',
    dirname(__DIR__) . '/includes/class-oai-license.php',
);
foreach ($nativeFiles as $nativeFile) {
    $assert(is_file($nativeFile), 'Native entitlement source file is missing');
    $source = (string) file_get_contents($nativeFile);
    $assert(!preg_match('/\\b(?:PLAN_LIMITS|PLAN_LABELS|plan_limits|local_plan|LOCAL_PLAN|LOCAL_MODE)\\b/', $source),
        'Native still contains a local tariff/plan authority in ' . basename($nativeFile));
}
$nativeQuota = (string) file_get_contents(dirname(__DIR__) . '/includes/class-oai-quota.php');
$assert(str_contains($nativeQuota, "'source'=>'cloud'"), 'Native quota projection must identify Cloud as its source');
$assert(str_contains($nativeQuota, "'not_paired'"), 'Unpaired Native site must fail closed instead of assigning Free');
echo "PASS: single active tariffs-v5 catalogue, exact five slugs, Moscow-time quotas, approved prices and checkout mappings\n";
