<?php
declare(strict_types=1);

$source = file_get_contents(__DIR__ . '/../src/Surface.php');
if (!is_string($source)) {
    throw new RuntimeException('Cloud Surface source unavailable');
}
$required = [
    "connection_surface_failure incident=%s type=%s code=%s location=%s",
    "wpai-'.str_replace('-','',wp_generate_uuid4())",
    "basename($e->getFile()).':'.$e->getLine()",
    "Сервис подключения временно недоступен.",
    "Код обращения: <code>",
];
foreach ($required as $needle) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('Missing safe connection diagnostic contract: ' . $needle);
    }
}
if (str_contains($source, '$e->getMessage()') || str_contains($source, '$e->getTraceAsString()')) {
    throw new RuntimeException('Connection diagnostics must not log exception messages or stack traces');
}
echo "Cloud connection surface safe diagnostics: PASS\n";
