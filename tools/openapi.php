<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$snapshot = $root . '/tests/Fixtures/openapi.json';
$target = $root . '/src/Internal/PrintLimits.php';
$mode = $argv[1] ?? '';
if (!in_array($mode, ['check', 'sync'], true) || $argc > 3) {
    fwrite(STDERR, "Usage: php tools/openapi.php check|sync [local-openapi.json]\n");
    exit(1);
}

$path = realpath($argv[2] ?? $snapshot);
if ($path === false || !is_file($path)) {
    throw new RuntimeException('Expected a local OpenAPI file.');
}
$json = file_get_contents($path);
$spec = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
$schemas = $spec['components']['schemas'] ?? [];
$requests = ['CreatePrintJobRequest', 'CreatePrintJobFromBase64Request', 'CreatePrintJobFromUrlRequest'];
$groups = [
    'COPIES' => ['copies'],
    'DPI' => ['dpi'],
    'MEDIA' => ['media_width_mm', 'media_height_mm'],
    'OFFSET' => ['offset_x_mm', 'offset_y_mm'],
    'MARGIN' => ['margin_top_mm', 'margin_right_mm', 'margin_bottom_mm', 'margin_left_mm'],
];

$code = <<<'CODE'
<?php

declare(strict_types=1);

namespace CloudPrint\Internal;

/** @internal Generated from the OpenAPI snapshot by tools/openapi.php. */
final class PrintLimits
{
CODE;

foreach ($groups as $name => $fields) {
    $bounds = null;
    foreach ($requests as $request) {
        foreach ($fields as $field) {
            $property = $schemas[$request]['properties'][$field] ?? [];
            $min = $property['minimum'] ?? null;
            $max = $property['maximum'] ?? null;
            if (!is_int($min) || !is_int($max) || $min > $max) {
                throw new RuntimeException("Invalid range for $request.$field.");
            }
            $bounds ??= [$min, $max];
            if ($bounds !== [$min, $max]) {
                throw new RuntimeException("Inconsistent range for $request.$field.");
            }
        }
    }
    $code .= "\n    public const $name = [$min, $max];";
}
$code .= "\n}\n";

if ($mode === 'sync') {
    if ($path !== $snapshot && file_put_contents($snapshot, $json) !== strlen($json)) {
        throw new RuntimeException('Could not write the OpenAPI snapshot.');
    }
    if (file_put_contents($target, $code) !== strlen($code)) {
        throw new RuntimeException('Could not write the generated print limits.');
    }
} elseif ($json !== file_get_contents($snapshot) || $code !== file_get_contents($target)) {
    fwrite(STDERR, "OpenAPI drift detected. Run php tools/openapi.php sync [local-openapi.json].\n");
    exit(1);
}
