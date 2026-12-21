<?php

declare(strict_types=1);

use CloudPrint\Client;
use CloudPrint\Permission;
use CloudPrint\Printing\RawLanguage;

require __DIR__ . '/common.php';

$action = $argv[1] ?? '';
if (!in_array($action, ['printers', 'status', 'pdf', 'zpl', 'url'], true)) {
    echo "Usage: php examples/printing.php printers|status|pdf|zpl|url [--send]\n";
    exit(1);
}
if (in_array($action, ['pdf', 'zpl', 'url'], true) && ($argv[2] ?? '') !== '--send') {
    fwrite(STDERR, "Printing requires --send. No request sent.\n");
    exit(1);
}

runExample(static function () use ($action): void {
    $client = Client::account(
        clientId: requiredEnv('CLOUDPRINT_CLIENT_ID'),
        clientSecret: requiredEnv('CLOUDPRINT_CLIENT_SECRET'),
        scopes: match ($action) {
            'printers' => [Permission::PrintersRead],
            'status' => [Permission::PrintJobsRead],
            default => [Permission::DocumentsWrite, Permission::PrintJobsWrite],
        },
    );
    if ($action === 'printers') {
        foreach ($client->printers()->all(limit: 50) as $printer) {
            printf("%s  %s  %s\n", $printer->id, $printer->name, $printer->status->value);
        }
        return;
    }

    $jobs = $client->printJobs();
    if ($action === 'status') {
        $job = $jobs->get(requiredEnv('CLOUDPRINT_JOB_ID'));
    } else {
        $printer = requiredEnv('CLOUDPRINT_PRINTER_ID');
        $key = requiredEnv('CLOUDPRINT_IDEMPOTENCY_KEY');
        if ($action === 'url') {
            $url = requiredEnv('CLOUDPRINT_PDF_URL');
            if (!filter_var($url, FILTER_VALIDATE_URL) || !str_starts_with($url, 'https://')) {
                throw new InvalidArgumentException('Use a public HTTPS URL for CLOUDPRINT_PDF_URL.');
            }
            $job = $jobs->fromUrl($printer, $url, $key);
        } else {
            $job = $jobs->fromFile(
                $printer,
                requiredEnv('CLOUDPRINT_FILE'),
                $key,
                language: $action === 'zpl' ? RawLanguage::Zpl : null,
            );
        }
    }
    printf("%s  %s\n", $job->id, $job->status->value);
});
