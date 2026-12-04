<?php
declare(strict_types=1);

$surface = file_get_contents(__DIR__ . '/../src/Surface.php');
$admin = file_get_contents(__DIR__ . '/../src/Admin.php');
if (!is_string($surface) || !is_string($admin)) {
    throw new RuntimeException('Cloud diagnostic sources unavailable');
}
$checks = [
    [$surface, 'connection_surface_failure incident=%s type=%s code=%s location=%s'],
    [$surface, 'Код обращения: <code>'],
    [$admin, 'admin_action_failure incident=%s action=%s type=%s code=%s location=%s'],
    [$admin, "'incident'=>\$incident"],
];
foreach ($checks as [$source, $needle]) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('Missing safe diagnostic contract: ' . $needle);
    }
}
foreach ([$surface, $admin] as $source) {
    if (str_contains($source, '$e->getMessage()') || str_contains($source, '$e->getTraceAsString()')) {
        throw new RuntimeException('Diagnostics must not expose exception messages or stack traces');
    }
}
echo "Cloud safe incident diagnostics: PASS\\n";
