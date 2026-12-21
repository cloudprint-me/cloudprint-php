<?php

declare(strict_types=1);

$report = simplexml_load_file(__DIR__ . '/../build/coverage.xml');
if ($report === false || !isset($report['lines-covered']) || (int) $report['lines-valid'] <= 0) {
    fwrite(STDERR, "Missing or empty Cobertura coverage report.\n");
    exit(1);
}

$covered = (int) $report['lines-covered'];
$total = (int) $report['lines-valid'];
printf("Line coverage: %.2f%% (%d/%d)\n", 100 * $covered / $total, $covered, $total);

if (100 * $covered < 85 * $total) {
    fwrite(STDERR, "Line coverage must be at least 85%.\n");
    exit(1);
}
