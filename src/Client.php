<?php

declare(strict_types=1);

namespace CloudPrint;

use Closure;
use CloudPrint\Downloads\Downloads;
use CloudPrint\Internal\Api;
use CloudPrint\Internal\ApplicationKey;
use CloudPrint\Internal\BearerToken;
use CloudPrint\Internal\Tokens;
use CloudPrint\Platform\Application;
use CloudPrint\Printing\Client as PrintingClient;
use CloudPrint\Printing\PrintApi;
use InvalidArgumentException;

final class Client
{
    private function __construct()
    {
    }

    /** @param list<Permission>|null $scopes */
    public static function account(
        string $clientId,
        #[\SensitiveParameter] string $clientSecret,
        ?array $scopes = null,
        Options $options = new Options(),
    ): PrintingClient {
        if (trim($clientId) === '' || $clientSecret === '') {
            throw new InvalidArgumentException('Account client ID and secret are required.');
        }

        $form = [
            'grant_type' => 'client_credentials',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ];
        $requested = $scopes === null ? null : Permission::values($scopes);
        if ($requested !== null) {
            $form['scope'] = implode(' ', $requested);
        }
        $body = http_build_query($form, '', '&');
        $api = new Api($options);
        $tokens = new Tokens(
            static fn (): AccessToken => AccessToken::fromPayload($api->json($api->send(
                'POST',
                '/oauth/token',
                ['Content-Type' => 'application/x-www-form-urlencoded'],
                $body,
            )), null),
            $options->tokenCache,
            hash('sha256', $options->apiUrl . '/oauth/token?' . $body),
            requested: $requested,
        );

        return new PrintingClient($options, $tokens);
    }

    public static function bearer(#[\SensitiveParameter] string $token, Options $options = new Options()): PrintApi
    {
        return new PrintApi(new Api($options, new BearerToken($token)));
    }

    public static function application(
        string $clientId,
        string $keyId,
        #[\SensitiveParameter] string $privateKey,
        Options $options = new Options(),
    ): Application {
        return new Application(new ApplicationKey($clientId, $keyId, $privateKey), $options);
    }

    /** @param Closure(string): string $signer Sign the JWS input with RS256 and return the raw signature bytes. */
    public static function applicationWithSigner(
        string $clientId,
        string $keyId,
        string $publicKey,
        #[\SensitiveParameter] Closure $signer,
        Options $options = new Options(),
    ): Application {
        return new Application(new ApplicationKey($clientId, $keyId, $publicKey, $signer), $options);
    }

    public static function downloads(Options $options = new Options()): Downloads
    {
        return new Downloads(new Api($options));
    }
}
