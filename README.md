<a href="https://cloudprint.me/"><img src="https://raw.githubusercontent.com/cloudprint-me/.github/main/assets/logo.svg" alt="CloudPrint" width="56" height="56"></a>

# CloudPrint PHP SDK

[![Packagist](https://img.shields.io/packagist/v/cloudprint/sdk)](https://packagist.org/packages/cloudprint/sdk) [![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/) [![CI](https://github.com/cloudprint-me/cloudprint-php/actions/workflows/ci.yml/badge.svg?branch=main&event=push)](https://github.com/cloudprint-me/cloudprint-php/actions/workflows/ci.yml) [![License](https://img.shields.io/badge/license-MIT-blue.svg)](https://github.com/cloudprint-me/cloudprint-php/blob/main/LICENSE)
[![Coverage 97.45%](https://img.shields.io/badge/coverage-97.45%25-blue)](https://github.com/cloudprint-me/cloudprint-php/actions/workflows/ci.yml?query=branch%3Amain)

The official PHP SDK for [CloudPrint](https://cloudprint.me/).

Print PDFs, shipping labels and receipts on local printers from your PHP application.

[Documentation](https://cloudprint.me/docs/) · [API Reference](https://cloudprint.me/docs/api/v1/) · [Examples](https://github.com/cloudprint-me/cloudprint-php/tree/main/examples)

## Install

Requires PHP 8.2 or later and OpenSSL.

```bash
composer require cloudprint/sdk
```

## Getting started

[Connect a printer](https://cloudprint.me/docs/getting-started/) using CloudPrint Agent and [create an Account API Client](https://cloudprint.me/docs/api/authentication/) in your CloudPrint account.

Store your client ID and secret in the `CLOUDPRINT_CLIENT_ID` and `CLOUDPRINT_CLIENT_SECRET` environment variables on your server.

Grant only the permissions you need. The examples below use four scopes.

| Scope | Purpose |
| --- | --- |
| `printers:read` | List printers |
| `documents:write` | Upload documents |
| `print_jobs:write` | Submit print jobs |
| `print_jobs:read` | Check job status |

```php
<?php

use CloudPrint\Client;
use CloudPrint\Permission;

require __DIR__ . '/vendor/autoload.php';

$client = Client::account(
    clientId: getenv('CLOUDPRINT_CLIENT_ID') ?: '',
    clientSecret: getenv('CLOUDPRINT_CLIENT_SECRET') ?: '',
    scopes: [
        Permission::PrintersRead,
        Permission::DocumentsWrite,
        Permission::PrintJobsWrite,
        Permission::PrintJobsRead,
    ],
);
```

The SDK handles authentication and token renewal automatically. To list printers only, grant `printers:read` and use `scopes: [Permission::PrintersRead]`.

## Usage

### List your printers

```php
foreach ($client->printers()->all() as $printer) {
    printf("%s — %s (%s)\n", $printer->id, $printer->name, $printer->status->value);
}
```

Choose a printer from the list and assign its ID to `$printerId`.

**Each of the next four examples submits a real print job.** Check the printer and document first. Run only the example you need and replace its sample key with a unique key for your request.

### Print a PDF

Place a small `invoice.pdf` next to your PHP script.

```php
$job = $client->printJobs()->fromFile(
    printerId: $printerId,
    file: __DIR__ . '/invoice.pdf',
    idempotencyKey: 'invoice-1042',
);

echo $job->id;
```

### Print from a URL

Set `$pdfUrl` to the public HTTPS URL of your PDF. CloudPrint must be able to download it without signing in.

```php
$job = $client->printJobs()->fromUrl(
    printerId: $printerId,
    url: $pdfUrl,
    idempotencyKey: 'invoice-1043',
);
```

### Print a shipping label

Place your carrier's `label.zpl` next to the script. From the list, choose a printer that supports ZPL and assign its ID to `$labelPrinterId`.

```php
use CloudPrint\Printing\RawLanguage;

$job = $client->printJobs()->fromFile(
    printerId: $labelPrinterId,
    file: __DIR__ . '/label.zpl',
    idempotencyKey: 'label-1042',
    language: RawLanguage::Zpl,
);
```

CloudPrint supports ZPL, TSPL, CPCL and ESC/POS.

### Configure print options

Print two copies of `invoice.pdf` in one job.

```php
use CloudPrint\Printing\PrintOptions;

$job = $client->printJobs()->fromFile(
    printerId: $printerId,
    file: __DIR__ . '/invoice.pdf',
    idempotencyKey: 'invoice-1044',
    options: new PrintOptions(copies: 2),
);
```

You can also configure paper size, orientation, resolution, duplex printing, margins and scaling. [Explore print options](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/printing.md#large-pdfs-zpl-and-urls).

### Check job status

Keep the returned `$job->id` with your order. Use it as `$jobId` to check progress later.

```php
$job = $client->printJobs()->get($jobId);

echo $job->status->value;
```

| Status | Description |
| --- | --- |
| `pending` | Waiting for CloudPrint Agent |
| `reserved` | An agent has claimed the job |
| `printing` | The agent is submitting the job to the printer |
| `printed` | The operating system's print queue accepted the job |
| `failed` | Printing failed |
| `cancelled` | The job was cancelled |

A `printed` status does not guarantee physical output.

## Error handling

An `ApiException` includes the HTTP status and the request ID when available.

```php
use CloudPrint\Exception\ApiException;

try {
    $job = $client->printJobs()->get($jobId);
} catch (ApiException $e) {
    error_log(sprintf(
        'CloudPrint HTTP %d (request ID %s)',
        $e->status,
        $e->requestId ?? 'unavailable',
    ));

    throw $e;
}
```

### Preventing duplicate prints

Store the idempotency key before submitting a job. If the request times out, retry with the **same key, printer, document and options**. Use a new key for an intentional reprint.

[Errors and retries](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/reference.md#configuration-and-failures)

## Developer Platform

Print on behalf of your customers with a Developer Application.

- [Developer Platform](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/platform.md) — Connect to a customer's existing CloudPrint account.
- [Managed Accounts](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/platform.md#managed-accounts) — Create accounts and invite customers to connect their computers.

## Documentation

- [Getting started](https://cloudprint.me/docs/getting-started/)
- [Authentication](https://cloudprint.me/docs/api/authentication/)
- [PHP SDK reference](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/reference.md)
- [Printing guide](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/printing.md)
- [API reference](https://cloudprint.me/docs/api/v1/)
- [Code examples](https://github.com/cloudprint-me/cloudprint-php/tree/main/examples)

## Support

[Open an issue](https://github.com/cloudprint-me/cloudprint-php/issues) to report a bug or request a feature.

To report a vulnerability, follow the [security policy](https://github.com/cloudprint-me/.github/blob/main/SECURITY.md).

## License

[MIT](https://github.com/cloudprint-me/cloudprint-php/blob/main/LICENSE)
