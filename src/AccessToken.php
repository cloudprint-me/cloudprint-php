<?php

declare(strict_types=1);

namespace CloudPrint;

use CloudPrint\Exception\InvalidResponse;
use CloudPrint\Internal\BearerToken;
use CloudPrint\Internal\Payload;

final readonly class AccessToken
{
    /** @param list<string> $permissions */
    private function __construct(
        #[\SensitiveParameter] private string $value,
        public int $expiresAt,
        public array $permissions,
        public ?string $installationId,
        public ?string $accountId,
    ) {
    }

    /** @internal */
    public static function fromPayload(#[\SensitiveParameter] Payload $data, ?string $installationId): self
    {
        $token = $data->string('access_token');
        $ttl = $data->int('expires_in');
        $now = time();
        if (
            strcasecmp($data->string('token_type'), 'Bearer') !== 0 || !BearerToken::isValid($token)
            || $ttl < 1 || $ttl > PHP_INT_MAX - $now
        ) {
            throw new InvalidResponse('Invalid CloudPrint bearer token response.');
        }

        if ($installationId !== null && $installationId !== $data->string('installation_id')) {
            throw new InvalidResponse('CloudPrint issued a token for a different installation.');
        }

        return new self(
            $token,
            $now + $ttl,
            $installationId !== null ? $data->strings('permissions') : explode(' ', $data->string('scope')),
            $installationId,
            $installationId !== null ? $data->string('account_id') : null,
        );
    }

    public function value(): string
    {
        return $this->value;
    }

    /** @return array<string, int> */
    public function __debugInfo(): array
    {
        return ['expiresAt' => $this->expiresAt];
    }
}
