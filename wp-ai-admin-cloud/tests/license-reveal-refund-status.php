<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/src/WooCommercePayments.php';

use WPAICloudGateway\WooCommercePayments;

$checks = [
    'settled' => true,
    'partially_refunded' => true,
    'processing' => false,
    'refunded' => false,
    'failed' => false,
    'cancelled' => false,
    '' => false,
];

foreach ($checks as $status => $expected) {
    $actual = WooCommercePayments::canRevealForPaymentStatus($status);
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected reveal eligibility for payment status: '.$status);
    }
}

echo 'PASS '.count($checks).' licence reveal payment-status assertions'.PHP_EOL;
