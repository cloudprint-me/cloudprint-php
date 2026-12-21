<?php

declare(strict_types=1);

namespace CloudPrint\Internal;

use BackedEnum;
use CloudPrint\Exception\InvalidResponse;
use DateTimeImmutable;
use Exception;
use stdClass;

/** @internal */
final readonly class Payload
{
    /** @param array<array-key, mixed> $data */
    private function __construct(private array $data)
    {
    }

    public static function object(#[\SensitiveParameter] mixed $value): self
    {
        if (!$value instanceof stdClass) {
            throw new InvalidResponse('Expected a JSON object from CloudPrint.');
        }

        return new self(get_object_vars($value));
    }

    public function has(string $key): bool
    {
        return isset($this->data[$key]);
    }

    public function string(string $key): string
    {
        $value = $this->data[$key] ?? null;

        return is_string($value) ? $value : throw $this->invalid($key);
    }

    public function nullableString(string $key): ?string
    {
        if (array_key_exists($key, $this->data) && $this->data[$key] === null) {
            return null;
        }

        return $this->string($key);
    }

    public function int(string $key): int
    {
        $value = $this->data[$key] ?? null;

        return is_int($value) ? $value : throw $this->invalid($key);
    }

    public function float(string $key): float
    {
        $value = $this->data[$key] ?? null;

        return is_float($value) || is_int($value) ? $value : throw $this->invalid($key);
    }

    public function bool(string $key): bool
    {
        $value = $this->data[$key] ?? null;

        return is_bool($value) ? $value : throw $this->invalid($key);
    }

    public function date(string $key): DateTimeImmutable
    {
        $value = $this->string($key);
        if (trim($value) === '') {
            throw $this->invalid($key);
        }
        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            throw $this->invalid($key);
        }
    }

    /**
     * @template T of BackedEnum
     * @param class-string<T> $class
     * @return T
     */
    public function enum(string $key, string $class): BackedEnum
    {
        return $class::tryFrom($this->string($key)) ?? throw $this->invalid($key);
    }

    public function nested(string $key): self
    {
        return self::object($this->data[$key] ?? null);
    }

    /** @return list<mixed> */
    private function items(string $key): array
    {
        $value = $this->data[$key] ?? null;

        return is_array($value) && array_is_list($value) ? $value : throw $this->invalid($key);
    }

    /** @return list<string> */
    public function strings(string $key): array
    {
        return array_map(
            fn (mixed $v): string => is_string($v) ? $v : throw $this->invalid($key),
            $this->items($key),
        );
    }

    /** @return list<int> */
    public function ints(string $key): array
    {
        return array_map(
            fn (mixed $v): int => is_int($v) ? $v : throw $this->invalid($key),
            $this->items($key),
        );
    }

    /**
     * @template T
     * @param callable(self): T $map
     * @return list<T>
     */
    public function map(string $key, callable $map): array
    {
        return array_map(static fn (mixed $v) => $map(self::object($v)), $this->items($key));
    }

    private function invalid(string $key): InvalidResponse
    {
        return new InvalidResponse("Invalid or missing CloudPrint field '{$key}'.");
    }
}
