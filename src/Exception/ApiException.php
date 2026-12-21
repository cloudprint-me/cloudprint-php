<?php

declare(strict_types=1);

namespace CloudPrint\Exception;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final class ApiException extends CloudPrintException
{
    /** @param array<array-key, mixed> $details */
    private function __construct(
        public readonly int $status,
        public readonly ?string $requestId,
        public readonly ?string $error,
        public readonly ?string $errorCode,
        public readonly ?string $description,
        public readonly ?string $hint,
        public readonly array $details,
        public readonly ?string $retryAfter,
    ) {
        parent::__construct("CloudPrint returned HTTP {$status}.", $status);
    }

    /** @internal */
    public static function fromResponse(#[\SensitiveParameter] ResponseInterface $response): self
    {
        try {
            $data = json_decode((string) $response->getBody(), true);
        } catch (RuntimeException) {
            // The status and headers are still available when a stream fails.
            $data = [];
        }
        $data = is_array($data) ? $data : [];
        $string = static fn (string $key): ?string => is_string($data[$key] ?? null) ? $data[$key] : null;
        $requestId = $response->getHeaderLine('X-Request-Id');
        $retryAfter = $response->getHeaderLine('Retry-After');

        return new self(
            $response->getStatusCode(),
            $requestId === '' ? null : $requestId,
            $string('error'),
            $string('error_code'),
            $string('error_description') ?? $string('message'),
            $string('hint'),
            is_array($data['details'] ?? null) ? $data['details'] : [],
            $retryAfter === '' ? null : $retryAfter,
        );
    }
}
