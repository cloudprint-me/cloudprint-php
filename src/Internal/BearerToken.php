<?php

declare(strict_types=1);

namespace CloudPrint\Internal;

use InvalidArgumentException;

/** @internal */
final readonly class BearerToken
{
    public function __construct(#[\SensitiveParameter] private string $value)
    {
        if (!self::isValid($value)) {
            throw new InvalidArgumentException('Expected a bare access token without the Bearer prefix.');
        }
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return preg_match('#^[a-zA-Z0-9._~+/-]+=*$#D', $value) === 1;
    }

    public function value(): string
    {
        return $this->value;
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }
}
