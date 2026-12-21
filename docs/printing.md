# Printing from PHP

[Connect a printer](https://cloudprint.me/docs/getting-started/) and [create an Account API Client](https://cloudprint.me/docs/api/authentication/). Store the client ID and secret on your server. To print for a customer, [connect a Developer Application](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/platform.md) and obtain an installation client.

## Run the examples

[Install `cloudprint/sdk`](https://github.com/cloudprint-me/cloudprint-php/blob/main/README.md#install) in your application. For a single PDF, use the [standalone example](#print-a-pdf-and-check-its-status) below.

To run the CLI examples, copy the [examples directory](https://github.com/cloudprint-me/cloudprint-php/tree/main/examples) next to your application's `vendor/` directory. The [printing example](https://github.com/cloudprint-me/cloudprint-php/blob/main/examples/printing.php) uses the account credentials from the [quick start](https://github.com/cloudprint-me/cloudprint-php/blob/main/README.md#list-your-printers). Run each command from the application directory after setting the inputs in the last column.

| Command | Additional environment variables |
| --- | --- |
| `php examples/printing.php printers` | None |
| `php examples/printing.php status` | `CLOUDPRINT_JOB_ID` |
| `php examples/printing.php pdf --send` | `CLOUDPRINT_FILE` pointing to a local PDF |
| `php examples/printing.php zpl --send` | `CLOUDPRINT_FILE` pointing to a local ZPL label |
| `php examples/printing.php url --send` | `CLOUDPRINT_PDF_URL` |

Grant `printers:read` for discovery, `print_jobs:read` for status checks and both `documents:write` and `print_jobs:write` for printing.

All three print commands require `--send`, `CLOUDPRINT_PRINTER_ID` and `CLOUDPRINT_IDEMPOTENCY_KEY`. Each sends a real job. Verify the destination and document before running them. [Error handling](https://github.com/cloudprint-me/cloudprint-php/blob/main/examples/common.php) is shared by both examples.

For the [Developer Application example](https://github.com/cloudprint-me/cloudprint-php/blob/main/examples/platform.php), set `CLOUDPRINT_APP_CLIENT_ID`, `CLOUDPRINT_KEY_ID` and `CLOUDPRINT_PRIVATE_KEY_FILE`. Run `php examples/platform.php installation` with an approved `CLOUDPRINT_INSTALLATION_ID` to list printers, or `php examples/platform.php managed` with a `CLOUDPRINT_CUSTOMER_ID` to look up a managed account.

## Print a PDF and check its status

Grant `documents:write`, `print_jobs:write` and `print_jobs:read`. Set `CLOUDPRINT_PRINTER_ID`, place `invoice.pdf` beside your script and persist a unique `CLOUDPRINT_IDEMPOTENCY_KEY` for this order. Save this as `invoice.php` in your Composer project. Check the destination before running `php invoice.php --send`. This prints **one copy**.

```php
<?php

use CloudPrint\Client;
use CloudPrint\Permission;

require __DIR__ . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--send') {
    exit(1);
}

$client = Client::account(
    clientId: getenv('CLOUDPRINT_CLIENT_ID') ?: '',
    clientSecret: getenv('CLOUDPRINT_CLIENT_SECRET') ?: '',
    scopes: [Permission::DocumentsWrite, Permission::PrintJobsWrite, Permission::PrintJobsRead],
);

$printerId = getenv('CLOUDPRINT_PRINTER_ID') ?: throw new RuntimeException('Choose a printer first.');
$key = getenv('CLOUDPRINT_IDEMPOTENCY_KEY') ?: throw new RuntimeException('Set the order key first.');
$job = $client->printJobs()->fromFile(
    printerId: $printerId,
    file: __DIR__ . '/invoice.pdf',
    idempotencyKey: $key,
);
printf("%s  %s\n", $job->id, $job->status->value);
```

Save `$job->id`. Later, fetch the current status with `$client->printJobs()->get($job->id)`. The method `$job->status->isTerminal()` covers `printed`, `failed` and `cancelled`. A `printed` result confirms handoff to the operating system's print queue. Physical output can still fail.

Use a unique idempotency key for each intended print. Persist it before submitting and reuse it with the **same payload** after a timeout. Use a new key for an intentional reprint. Keys must contain 1–128 visible ASCII characters without spaces. Managed Accounts allows up to 200.

## Large PDFs, ZPL and URLs

`fromFile()` sends a small local file in one Base64 request. For large files, upload once using multipart and store the returned document ID. Reuse that ID if a print request needs to be retried.

For multiple copies in a single job, pass `options: new \CloudPrint\Printing\PrintOptions(copies: 2)`.

The next snippets show three independent submissions. Each sends a real job when run. Use the printing client above and supply your own printer IDs, document data and stable operation IDs. Run only the example you intend to print.

```php
$document = $client->documents()->upload('/srv/invoices/batch.pdf');
$batch = $client->printJobs()->create($printerId, $document->id, idempotencyKey: "batch-$batchId");
```

For a RAW label, supply the ZPL bytes in `$zpl` and choose a printer that supports ZPL.

```php
use CloudPrint\Printing\PrintIntent;
use CloudPrint\Printing\PrintOptions;
use CloudPrint\Printing\RawLanguage;

$label = $client->printJobs()->fromBase64(
    printerId: $labelPrinterId,
    base64: base64_encode($zpl),
    idempotencyKey: "label-$shipmentId",
    options: new PrintOptions(intent: PrintIntent::ShippingLabel, mediaWidthMm: 58, mediaHeightMm: 40, dpi: 203),
    filename: 'label.zpl',
    language: RawLanguage::Zpl,
);
```

For a hosted PDF, set `$publicHttpsUrl` to a public HTTPS URL without embedded credentials.

```php
$receipt = $client->printJobs()->fromUrl($printerId, $publicHttpsUrl, idempotencyKey: "receipt-$receiptId");
```

Omit `language` for PDF. RAW accepts `Zpl`, `Tspl`, `Cpcl` and `Escpos`. Use `$client->documents()->uploadStream($stream, $filename, $language)` with a readable PSR-7 stream. The SDK rewinds seekable streams. Position other streams at the start before calling. CloudPrint must be able to fetch a URL over public HTTPS. The printer must support the requested media, resolution, color, duplex, scale, orientation, margins and offsets. Check `$printer->capabilities`, `$printer->endpoint` and `$printer->statusEvidence` before choosing settings.
