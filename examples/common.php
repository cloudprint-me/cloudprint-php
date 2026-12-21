<?php

declare(strict_types=1);

use CloudPrint\Exception\ApiException;
use CloudPrint\Exception\CloudPrintException;
use CloudPrint\Exception\TransportException;

function requiredEnv(string $name): string
{
    $value = getenv($name);
    if ($value === false || trim($value) === '') {
        throw new InvalidArgumentException("Set $name before running this example.");
    }

    return $value;
}

/** @param Closure(): void $example */
function runExample(Closure $example): void
{
    if (PHP_SAPI !== 'cli') {
        exit(1);
    }
    require __DIR__ . '/../vendor/autoload.php';

    try {
        $example();
        return;
    } catch (ApiException $error) {
        fprintf(STDERR, "CloudPrint returned HTTP %d.\n", $error->status);
        if ($error->status === 429) {
            fwrite(STDERR, "Check Retry-After before sending another request.\n");
        }
    } catch (TransportException) {
        fwrite(STDERR, "Request interrupted. Check the outcome before retrying with the same idempotency key.\n");
    } catch (CloudPrintException) {
        fwrite(STDERR, "Check the application key and the API response.\n");
    } catch (InvalidArgumentException $error) {
        fwrite(STDERR, $error->getMessage() . "\n");
    }
    exit(1);
}
