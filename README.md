<a href="https://cloudprint.me/"><img src="https://raw.githubusercontent.com/cloudprint-me/.github/main/assets/logo.svg" alt="CloudPrint" width="56" height="56"></a>

# CloudPrint PHP SDK

Print PDFs, ZPL labels and receipts on local printers from your PHP application.

[![CI](https://github.com/cloudprint-me/cloudprint-php/actions/workflows/ci.yml/badge.svg?branch=main&event=push)](https://github.com/cloudprint-me/cloudprint-php/actions/workflows/ci.yml?query=branch%3Amain) [![Packagist](https://img.shields.io/packagist/v/cloudprint/sdk)](https://packagist.org/packages/cloudprint/sdk) [![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](https://github.com/cloudprint-me/cloudprint-php/blob/main/LICENSE)
[![Coverage 97.45%](https://img.shields.io/badge/coverage-97.45%25-blue)](https://github.com/cloudprint-me/cloudprint-php/actions/workflows/ci.yml?query=branch%3Amain)

<a name="install"></a>

## Installation

Requires PHP 8.2+ and OpenSSL.

```sh
composer require cloudprint/sdk
```

<a name="list-your-printers"></a>

## Quick start

[Create an Account API Client](https://cloudprint.me/docs/api/authentication/) with `printers:read` and set the two environment variables below.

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

foreach ($client->printers()->all() as $printer) {
    printf("%s  %s  %s\n", $printer->id, $printer->name, $printer->status->value);
}
```

Save this as `printers.php` next to `vendor/` and run `php printers.php` to list printers.

## Printing

[Connect CloudPrint Agent](https://cloudprint.me/docs/getting-started/) on the computer with your printer. The [PDF example](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/printing.md#print-a-pdf-and-check-its-status) submits a real print job only when you pass `--send`.

## Resources

- [Large PDFs, ZPL labels and URLs](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/printing.md#large-pdfs-zpl-and-urls) · [CLI examples](https://github.com/cloudprint-me/cloudprint-php/tree/main/examples)
- [PHP reference](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/reference.md) · [API reference](https://cloudprint.me/docs/api/v1/) · [Errors and retries](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/reference.md#configuration-and-failures)
- [Developer Platform](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/platform.md) · [Managed Accounts](https://github.com/cloudprint-me/cloudprint-php/blob/main/docs/platform.md#managed-accounts)

[Issues](https://github.com/cloudprint-me/cloudprint-php/issues) · [Security](https://github.com/cloudprint-me/.github/blob/main/SECURITY.md) · [MIT license](https://github.com/cloudprint-me/cloudprint-php/blob/main/LICENSE)
