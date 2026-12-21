<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

use CloudPrint\AccessToken;
use CloudPrint\Internal\Api;
use CloudPrint\Internal\ApplicationKey;
use CloudPrint\Internal\Tokens;
use CloudPrint\Options;
use CloudPrint\Permission;
use CloudPrint\Printing\Client as PrintingClient;
use InvalidArgumentException;

final readonly class Application
{
    private Api $api;

    /** @internal */
    public function __construct(private ApplicationKey $key, private Options $options)
    {
        $this->api = new Api($options, $key);
    }

    /** @param list<Permission> $permissions */
    public function authorizationUrl(string $redirectUri, string $state, array $permissions): string
    {
        if (trim($state) === '' || trim($state) !== $state || strlen($state) > 1024 || trim($redirectUri) === '') {
            throw new InvalidArgumentException('Installation redirect URI and state are required.');
        }

        return $this->options->accountUrl . '/app/installations/new?' . http_build_query([
            'client_id' => $this->key->clientId,
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'permissions' => implode(' ', Permission::values($permissions)),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** @param list<Permission>|null $permissions */
    public function installation(string $installationId, ?array $permissions = null): PrintingClient
    {
        // The server constructs the assertion audience from the canonical UUID.
        $installationId = strtolower($installationId);
        $path = '/developer-api/v1/app-installations/' . Api::segment($installationId) . '/access-tokens';
        $body = $permissions === null ? [] : ['permissions' => Permission::values($permissions)];
        $cacheKey = hash('sha256', json_encode([
            $this->options->apiUrl . $path,
            $this->options->audienceOrigin,
            $this->key->clientId,
            $this->key->fingerprint,
            $body,
        ], JSON_THROW_ON_ERROR));

        return new PrintingClient($this->options, new Tokens(
            fn (): AccessToken => AccessToken::fromPayload($this->api->post($path, $body), $installationId),
            $this->options->tokenCache,
            $cacheKey,
            $installationId,
            $body['permissions'] ?? null,
        ));
    }

    public function managedAccounts(): ManagedAccounts
    {
        return new ManagedAccounts($this->api);
    }

    public function usage(?string $period = null): Usage
    {
        return Usage::fromPayload($this->api->get('/partner-api/v1/usage', ['period' => $period]));
    }
}
