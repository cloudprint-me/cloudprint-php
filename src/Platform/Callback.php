<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

use InvalidArgumentException;

final class Callback
{
    private function __construct()
    {
    }

    /**
     * Returns the installation ID, or null if the user declined.
     * @param array<array-key, mixed> $query
     */
    public static function installation(array $query, #[\SensitiveParameter] string $expectedState): ?string
    {
        self::verifyState($query, $expectedState);

        return match ($query['setup_action'] ?? null) {
            'installed', 'permissions_updated' => self::id($query['installation_id'] ?? null),
            'cancelled' => null,
            default => throw new InvalidArgumentException('Unknown CloudPrint installation result.'),
        };
    }

    /**
     * Returns the agent ID, or null if the invitation expired.
     * @param array<array-key, mixed> $query
     */
    public static function onboarding(array $query, #[\SensitiveParameter] string $expectedState): ?string
    {
        self::verifyState($query, $expectedState);

        return match ($query['result'] ?? null) {
            'ready' => self::id($query['agent_id'] ?? null),
            'expired' => null,
            default => throw new InvalidArgumentException('Unknown CloudPrint onboarding result.'),
        };
    }

    /** @param array<array-key, mixed> $query */
    private static function verifyState(array $query, #[\SensitiveParameter] string $expectedState): void
    {
        $state = $query['state'] ?? null;
        if ($expectedState === '' || !is_string($state) || !hash_equals($expectedState, $state)) {
            throw new InvalidArgumentException('Invalid CloudPrint callback state.');
        }
    }

    private static function id(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $value)) {
            throw new InvalidArgumentException('Missing or invalid CloudPrint callback ID.');
        }

        return strtolower($value);
    }
}
