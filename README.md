<a href="https://cloudprint.me/"><img src="https://raw.githubusercontent.com/cloudprint-me/.github/main/assets/logo.svg" alt="CloudPrint" width="56" height="56"></a>

# CloudPrint PHP SDK

[![CI](https://github.com/cloudprint-me/cloudprint-php/actions/workflows/ci.yml/badge.svg?branch=main&event=push)](https://github.com/cloudprint-me/cloudprint-php/actions/workflows/ci.yml?query=branch%3Amain) [![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](https://github.com/cloudprint-me/cloudprint-php/blob/main/LICENSE)
[![Coverage 97.45%](https://img.shields.io/badge/coverage-97.45%25-blue)](https://github.com/cloudprint-me/cloudprint-php/actions/workflows/ci.yml?query=branch%3Amain)

Print PDFs, labels and receipts on a local printer from a PHP server. CloudPrint Agent runs on the computer connected to the printer.

[Documentation](https://cloudprint.me/docs/) · [API reference](https://cloudprint.me/docs/api/v1/) · [Account](https://my.cloudprint.me/) · [Examples](https://github.com/cloudprint-me/cloudprint-php/tree/main/examples)

![Your PHP app sends a job to the CloudPrint API. CloudPrint Agent delivers it to the printer.](https://raw.githubusercontent.com/cloudprint-me/.github/main/assets/print-flow.jpg)

## Install

Use PHP 8.2 or later in the 8.x series, OpenSSL and Composer. Run these commands from your application directory with an existing `composer.json`. If you already unpacked the SDK, skip the clone and point Composer to that directory.

```sh
git clone --depth 1 https://github.com/cloudprint-me/cloudprint-php.git ../cloudprint-php
composer config repositories.cloudprint path ../cloudprint-php
composer require cloudprint/cloudprint-php:@dev
```

## List your printers

1. [Connect CloudPrint Agent](https://cloudprint.me/docs/getting-started/) on a computer that can already print to your printer.
2. [Create an Account API Client](https://cloudprint.me/docs/api/authentication/) with `printers:read`. Set `CLOUDPRINT_CLIENT_ID` and `CLOUDPRINT_CLIENT_SECRET` on your server. Keep credentials out of source control and logs.
3. Save this as `printers.php` next to `vendor/` and run `php printers.php`. It only lists printers.

![Install CloudPrint Agent, link the computer to your account and select a printer.](https://raw.githubusercontent.com/cloudprint-me/.github/main/assets/agent-setup.jpg)

```php
<?php

use CloudPrint\Client;
use CloudPrint\Permission;

require __DIR__ . '/vendor/autoload.php';

$client = Client::account(
    clientId: getenv('CLOUDPRINT_CLIENT_ID') ?: '',
    clientSecret: getenv('CLOUDPRINT_CLIENT_SECRET') ?: '',
    scopes: [Permission::PrintersRead],
);

foreach ($client->printers()->all(limit: 50) as $printer) {
    printf("%s  %s  %s\n", $printer->id, $printer->name, $printer->status->value);
}
```

## Print a PDF

Grant `documents:write` and `print_jobs:write`. Set `CLOUDPRINT_PRINTER_ID` to an ID from the list and `CLOUDPRINT_FILE` to the absolute path of a small PDF. Generate and save a unique `CLOUDPRINT_IDEMPOTENCY_KEY` for this print request.

Run the [printing example](https://github.com/cloudprint-me/cloudprint-php/blob/main/examples/printing.php) from the SDK checkout. Composer also checks the development tools when resolving dependencies there. Enable DOM, SimpleXML, XML, XMLWriter, tokenizer and mbstring for the CLI. If you installed the ZIP, use the [standalone PHP example](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/printing.md#print-a-pdf-and-check-its-status) in your application instead.

**Check the file and printer before using `--send`.** This command submits one real print job.

```sh
cd ../cloudprint-php
composer install --no-dev
php examples/printing.php pdf --send
```

Save the returned job ID. With `print_jobs:read`, call `$client->printJobs()->get($jobId)` in your application. From the checkout, you can also set `CLOUDPRINT_JOB_ID` and run `php examples/printing.php status`. A `printed` status means the operating system accepted the job. It cannot confirm physical output.

After a timeout, retry with the **same key, printer, file and options**. Use a new key only for a new job. On HTTP 429, respect `Retry-After`. See [errors and retries](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/reference.md#configuration-and-failures) and the [example error handler](https://github.com/cloudprint-me/cloudprint-php/blob/main/examples/common.php).

## More examples

- [Print large PDFs, ZPL labels and documents from URLs](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/printing.md#large-pdfs-zpl-and-urls).
- [Connect existing customer accounts](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/platform.md) through the [Developer Platform](https://cloudprint.me/docs/developer-platform/) or [try the PHP example](https://github.com/cloudprint-me/cloudprint-php/blob/main/examples/platform.php).
- [Provision Managed Accounts and invite computers](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/platform.md#managed-accounts).
- [Browse client methods, authentication options and pagination](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/reference.md).

[Issues](https://github.com/cloudprint-me/cloudprint-php/issues) · [Security](https://github.com/cloudprint-me/.github/blob/main/SECURITY.md) · [MIT license](https://github.com/cloudprint-me/cloudprint-php/blob/main/LICENSE)
