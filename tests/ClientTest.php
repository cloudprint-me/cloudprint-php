<?php

declare(strict_types=1);

namespace CloudPrint\Tests;

use CloudPrint\Client;
use CloudPrint\Exception\ApiException;
use CloudPrint\Exception\InvalidResponse;
use CloudPrint\Exception\SigningException;
use CloudPrint\Exception\TransportException;
use CloudPrint\Options;
use CloudPrint\Permission;
use CloudPrint\Platform\Callback;
use CloudPrint\Platform\Onboarding;
use CloudPrint\Printing\PrintJobStatus;
use CloudPrint\Printing\PrintOptions;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\PumpStream;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\StreamDecoratorTrait;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\SimpleCache\CacheInterface;

final class ClientTest extends TestCase
{
    private const CANONICAL_API = 'https://public-api.cloudprint.me';
    private const ID = '0198b5c4-5ca1-7000-8000-000000000001';
    private const OTHER_ID = '0198b5c4-5ca1-7000-8000-000000000002';
    private array $history = [];

    public function testRefreshesOnceAndPreservesBodyAndKeyOnUnauthorized(): void
    {
        $options = $this->options([
            self::token('old'),
            new Response(401),
            self::token('new'),
            self::json(['error' => 'invalid_token'], 401),
        ]);
        $jobs = Client::account('shop', 'secret', options: $options)->printJobs();
        try {
            $jobs->fromBase64('printer', 'YWJj', 'order-1');
            self::fail('Expected final authorization error.');
        } catch (ApiException $error) {
            self::assertSame('invalid_token', $error->error);
        }

        $first = $this->history[1]['request'];
        $retry = $this->history[3]['request'];
        self::assertSame('Bearer old', $first->getHeaderLine('Authorization'));
        self::assertSame('Bearer new', $retry->getHeaderLine('Authorization'));
        self::assertSame('order-1', $retry->getHeaderLine('Idempotency-Key'));
        self::assertSame((string) $first->getBody(), (string) $retry->getBody());
        self::assertCount(4, $this->history);
    }

    public function testMultipartReplaySendsEveryByteAgain(): void
    {
        $bodies = [];
        $consume = static function (RequestInterface $request) use (&$bodies): Response {
            $bodies[] = $request->getBody()->getContents();
            if (count($bodies) === 1) {
                return new Response(401);
            }
            return self::json([
                'document_id' => 'file',
                'original_filename' => 'invoice.pdf',
                'document_format' => 'pdf',
                'document_raw_language' => null,
                'mime_type' => 'application/pdf',
                'size_bytes' => 456,
            ], 201);
        };
        $options = $this->options([self::token('old'), $consume, self::token('new'), $consume]);
        $document = Client::account('shop', 'secret', options: $options)->documents()->upload(__FILE__);
        self::assertNull($document->documentRawLanguage);
        self::assertStringContainsString(file_get_contents(__FILE__), $bodies[0]);
        self::assertSame($bodies[0], $bodies[1]);
    }

    public function testRejectedTokenIsNotReusedWhenCacheDeletionFails(): void
    {
        $stale = Client::account('shop', 'secret', options: $this->options([self::token('stale')]))
            ->accessToken();
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willReturn($stale);
        $cache->method('delete')->willReturn(false);
        $options = $this->options([
            new Response(401),
            static function (RequestInterface $request): Response {
                self::assertSame('/oauth/token', $request->getUri()->getPath());
                return self::token('replacement');
            },
            static function (RequestInterface $request): Response {
                self::assertSame('Bearer replacement', $request->getHeaderLine('Authorization'));
                return self::json(['printers' => [], 'next_cursor' => null]);
            },
        ], $cache);
        $client = Client::account('shop', 'secret', options: $options);
        self::assertCount(0, $client->printers()->list());
    }

    public function testInstallationIdMatchesTheCanonicalTokenAudience(): void
    {
        $options = $this->options([self::token('token', self::ID)]);
        $app = Client::application('app', 'key', self::privateKey(), $options);
        $client = $app->installation(strtoupper(self::ID));
        self::assertSame(self::ID, $client->accessToken()->installationId);
        $path = '/developer-api/v1/app-installations/' . self::ID . '/access-tokens';
        self::assertSame($path, $this->history[0]['request']->getUri()->getPath());
    }

    public static function origins(): iterable
    {
        $gateway = 'https://gateway.example.test';
        yield 'default' => [null, self::CANONICAL_API];
        yield 'canonical with port' => [self::CANONICAL_API . ':443', self::CANONICAL_API];
        yield 'canonical mixed case' => ['https://PUBLIC-api.cloudprint.me', self::CANONICAL_API];
        yield 'custom port' => [self::CANONICAL_API . ':8443', self::CANONICAL_API . ':8443'];
        yield 'gateway' => [$gateway, $gateway];
        yield 'gateway with default port' => [$gateway . ':443', $gateway];
        yield 'gateway with custom port' => [$gateway . ':8443', $gateway . ':8443'];
        yield 'gateway mixed case' => ['https://Gateway.example.test:8443', $gateway . ':8443'];
    }

    #[DataProvider('origins')]
    public function testApplicationAudiencesPreserveHttpOrigin(?string $origin, string $httpOrigin): void
    {
        $http = $this->options([self::json(['data' => [], 'next_cursor' => null]), self::token('token', self::ID)]);
        $pem = self::privateKey();
        $key = new Key(openssl_pkey_get_details(openssl_pkey_get_private($pem))['key'], 'RS256');
        $options = $origin === null ? $http : new Options(apiUrl: $origin, httpClient: $http->httpClient);
        $app = Client::application('app', 'kid', $pem, $options);
        $app->managedAccounts()->list();
        $app->installation(self::ID)->accessToken();

        $tokenPath = '/developer-api/v1/app-installations/' . self::ID . '/access-tokens';
        self::assertSame($httpOrigin . '/partner-api/v1/accounts', (string) $this->history[0]['request']->getUri());
        self::assertSame($httpOrigin . $tokenPath, (string) $this->history[1]['request']->getUri());
        $audiences = [];
        foreach ($this->history as ['request' => $request]) {
            $audiences[] = JWT::decode(substr($request->getHeaderLine('Authorization'), 7), $key)->aud;
        }
        self::assertSame([
            self::CANONICAL_API . '/partner-api/v1',
            self::CANONICAL_API . $tokenPath,
        ], $audiences);
    }

    public function testExplicitAudienceChangesBothSignedPathsWithoutReroutingRequests(): void
    {
        $gateway = 'https://gateway.example.test:8443';
        $receiver = 'https://receiver.example.test:9443';
        $http = $this->options([self::json(['data' => [], 'next_cursor' => null]), self::token('token', self::ID)]);
        $options = new Options(
            apiUrl: $gateway,
            accountUrl: 'https://account.example.test',
            httpClient: $http->httpClient,
            audienceOrigin: $receiver . '/',
        );
        $pem = self::privateKey();
        $public = openssl_pkey_get_details(openssl_pkey_get_private($pem))['key'];
        $signer = static fn (string $input): string => JWT::sign($input, $pem, 'RS256');
        $app = Client::applicationWithSigner('app', 'kid', $public, $signer, $options);
        $url = $app->authorizationUrl('https://shop.example.test/callback', 'state', [Permission::PrintersRead]);
        self::assertStringStartsWith('https://account.example.test/app/installations/new?', $url);
        $app->managedAccounts()->list();
        $app->installation(strtoupper(self::ID))->accessToken();

        $tokenPath = '/developer-api/v1/app-installations/' . self::ID . '/access-tokens';
        $requests = [];
        foreach ($this->history as ['request' => $request]) {
            $jwt = substr($request->getHeaderLine('Authorization'), 7);
            $requests[] = [(string) $request->getUri(), JWT::decode($jwt, new Key($public, 'RS256'))->aud];
        }
        self::assertSame([
            [$gateway . '/partner-api/v1/accounts', $receiver . '/partner-api/v1'],
            [$gateway . $tokenPath, $receiver . $tokenPath],
        ], $requests);
    }

    public function testAudienceSeparatesInstallationTokensButKeepsOAuthCacheShared(): void
    {
        $store = [];
        $cache = $this->sharedCache($store);
        $http = $this->options([
            self::token('default', self::ID),
            self::token('separate', self::ID),
            self::token('account'),
        ])->httpClient;
        $gateway = 'https://gateway.example.test:8443';
        $default = new Options($gateway, httpClient: $http, tokenCache: $cache);
        $separate = new Options(
            $gateway,
            httpClient: $http,
            tokenCache: $cache,
            audienceOrigin: 'https://receiver.example.test',
        );
        $pem = self::privateKey();
        $first = Client::application('app', 'kid', $pem, $default);
        $second = Client::application('app', 'kid', $pem, $separate);
        self::assertSame('default', $first->installation(self::ID)->accessToken()->value());
        self::assertSame('separate', $second->installation(self::ID)->accessToken()->value());
        self::assertSame('default', $first->installation(self::ID)->accessToken()->value());
        self::assertSame('separate', $second->installation(self::ID)->accessToken()->value());
        foreach ([$default, $separate] as $options) {
            self::assertSame('account', Client::account('shop', 'secret', options: $options)->accessToken()->value());
        }
        self::assertSame($gateway . '/oauth/token', (string) $this->history[2]['request']->getUri());
        self::assertCount(3, $this->history);
    }

    public function testLateUnauthorizedResponseKeepsANewerSharedToken(): void
    {
        $issuer = $this->options([self::token('old'), self::token('new')]);
        $old = Client::account('shop', 'secret', options: $issuer)->accessToken();
        $new = Client::account('shop', 'secret', options: $issuer)->accessToken();
        $store = $old;
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willReturnCallback(static function () use (&$store) {
            return $store;
        });
        $cache->method('delete')->willReturnCallback(static function () use (&$store) {
            $store = null;
            return true;
        });
        $options = $this->options([
            static function () use (&$store, $new): Response {
                $store = $new;
                return new Response(401);
            },
            static function (RequestInterface $request): Response {
                self::assertSame('Bearer new', $request->getHeaderLine('Authorization'));
                return self::json(['printers' => [], 'next_cursor' => null]);
            },
        ], $cache);
        $client = Client::account('shop', 'secret', options: $options);
        self::assertCount(0, $client->printers()->list());
        self::assertSame($new, $store);
    }

    public function testExternalSignerOnlySignsSdkAssertionsAndUsesItsOwnCacheContext(): void
    {
        $pem = self::privateKey();
        $public = openssl_pkey_get_details(openssl_pkey_get_private($pem))['key'];
        $store = [];
        $cache = $this->sharedCache($store);
        $http = $this->options([
            self::token('local', self::ID),
            self::token('external', self::ID),
            self::json(['data' => [], 'next_cursor' => null]),
        ]);
        $options = new Options('https://gateway.example.test:8443', httpClient: $http->httpClient, tokenCache: $cache);
        $local = Client::application('app', 'kid', $pem, $options);
        self::assertSame('local', $local->installation(self::ID)->accessToken()->value());
        $signer = static fn (string $input): string => JWT::sign($input, $pem, 'RS256');
        $app = Client::applicationWithSigner('app', 'kid', $public, $signer, $options);
        self::assertSame('external', $app->installation(self::ID)->accessToken()->value());
        self::assertSame('external', $app->installation(self::ID)->accessToken()->value());
        self::assertCount(0, $app->managedAccounts()->list());

        $ids = [];
        foreach (array_slice($this->history, 1) as ['request' => $request]) {
            self::assertStringStartsWith($options->apiUrl . '/', (string) $request->getUri());
            $header = new \stdClass();
            $jwt = substr($request->getHeaderLine('Authorization'), 7);
            $claims = JWT::decode($jwt, new Key($public, 'RS256'), $header);
            self::assertSame('kid', $header->kid);
            self::assertSame('app', $claims->iss);
            self::assertSame('app', $claims->sub);
            self::assertSame(120, $claims->exp - $claims->iat);
            $ids[$claims->aud] = $claims->jti;
        }
        self::assertSame([
            self::CANONICAL_API . '/developer-api/v1/app-installations/' . self::ID . '/access-tokens',
            self::CANONICAL_API . '/partner-api/v1',
        ], array_keys($ids));
        self::assertCount(2, array_unique($ids));
    }

    public function testSignerFailureCannotDiscloseProviderErrorsOrSendUnsignedRequests(): void
    {
        $pem = self::privateKey();
        $public = openssl_pkey_get_details(openssl_pkey_get_private($pem))['key'];
        $other = self::privateKey();
        $options = $this->options([]);
        $signers = [
            static fn () => throw new \RuntimeException('provider-secret'),
            static fn (string $input) => JWT::sign($input, $other, 'RS256'),
            static fn () => '',
            static function (string &$input) use ($pem): string {
                $input = 'different.signing-input';
                return JWT::sign($input, $pem, 'RS256');
            },
        ];
        foreach ($signers as $signer) {
            try {
                Client::applicationWithSigner('app', 'kid', $public, $signer, $options)->managedAccounts()->list();
                self::fail('Expected the signature to be rejected.');
            } catch (SigningException $error) {
                self::assertNull($error->getPrevious());
                self::assertStringNotContainsString('provider-secret', (string) $error);
            }
        }
        self::assertSame([], $this->history);
    }

    public function testCachedTokenForAnotherInstallationIsIgnoredEvenDuringRefresh(): void
    {
        $pem = self::privateKey();
        $issuer = $this->options([self::token('foreign', self::OTHER_ID)]);
        $wrong = Client::application('app', 'kid', $pem, $issuer)->installation(self::OTHER_ID)->accessToken();
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willReturn($wrong);
        $options = $this->options([
            self::token('first', self::ID),
            new Response(401),
            self::token('second', self::ID),
            self::json(['printers' => [], 'next_cursor' => null]),
        ], $cache);
        $client = Client::application('app', 'kid', $pem, $options)->installation(self::ID);
        self::assertCount(0, $client->printers()->list());
        self::assertSame('Bearer first', $this->history[2]['request']->getHeaderLine('Authorization'));
        self::assertSame('Bearer second', $this->history[4]['request']->getHeaderLine('Authorization'));
    }

    public function testCallerOwnedBearerNeverTouchesTheCacheOrReplaysAWriteOnUnauthorized(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        foreach (['get', 'set', 'delete'] as $method) {
            $cache->expects(self::never())->method($method);
        }
        $options = $this->options([new Response(401), self::json(['printers' => [], 'next_cursor' => null])], $cache);
        $first = Client::bearer('first+/==', $options);
        $second = Client::bearer('second', $options);
        try {
            $first->printJobs()->create('printer', 'document', 'order-1');
            self::fail('Expected an authentication error.');
        } catch (ApiException $error) {
            self::assertSame(401, $error->status);
            self::assertCount(1, $this->history);
        }
        self::assertCount(0, $second->printers()->list());
        $write = $this->history[0]['request'];
        self::assertSame('Bearer first+/==', $write->getHeaderLine('Authorization'));
        self::assertSame('order-1', $write->getHeaderLine('Idempotency-Key'));
        self::assertSame('Bearer second', $this->history[1]['request']->getHeaderLine('Authorization'));
    }

    public function testManagedInvitationRejectsAKeyWithSpacesBeforeSending(): void
    {
        $options = $this->options([new Response(422)]);
        $app = Client::application('app', 'key', self::privateKey(), $options);
        $setup = new Onboarding('https://shop.example.com/callback', 'state');
        $this->expectException(InvalidArgumentException::class);
        $app->managedAccounts()->invitations(self::ID)->create($setup, 'desk 1');
    }

    public static function invalidIssuedInvitations(): iterable
    {
        yield 'used invitation' => ['claimed', 'https://connect.example.test/setup#token=private'];
        yield 'missing link' => ['pending', ''];
    }

    #[DataProvider('invalidIssuedInvitations')]
    public function testIssuingAnInvitationRequiresAPendingLink(string $status, string $url): void
    {
        $options = $this->options([self::json([
            'agent_enrollment_id' => self::OTHER_ID,
            'expires_at' => '2027-01-01T10:00:00Z',
            'status' => $status,
            'agent_onboarding_url' => $url,
        ], 201)]);
        $app = Client::application('app', 'key', self::privateKey(), $options);
        $setup = new Onboarding('https://shop.example.test/callback', 'state');
        try {
            $app->managedAccounts()->invitations(self::ID)->create($setup, 'desk-1');
            self::fail('Expected an invalid invitation response.');
        } catch (InvalidResponse $error) {
            self::assertStringNotContainsString('private', $error->getMessage());
            self::assertCount(1, $this->history);
        }
    }

    public function testNonSeekableStreamDoesNotRetryAnEmptyBody(): void
    {
        $options = $this->options([self::token('old'), new Response(401)]);
        $stream = new NoSeekStream(Utils::streamFor('one-shot'));
        try {
            Client::account('shop', 'secret', options: $options)
                ->documents()->uploadStream($stream, 'invoice.pdf');
            self::fail('Expected an authentication failure.');
        } catch (ApiException $error) {
            self::assertSame(401, $error->status);
            self::assertCount(2, $this->history);
        }
    }

    public static function lostUploadBodies(): iterable
    {
        yield 'transport closed the body' => [true];
        yield 'rewind failed' => [false];
    }

    #[DataProvider('lostUploadBodies')]
    public function testCannotReplayAnUploadAfterTheBodyIsLost(bool $close): void
    {
        $stream = new class (Utils::streamFor('label-data')) implements StreamInterface {
            use StreamDecoratorTrait;

            private StreamInterface $stream;
            public bool $lost = false;

            public function rewind(): void
            {
                if ($this->lost) {
                    throw new \RuntimeException('private stream details');
                }
                $this->stream->rewind();
            }
        };
        $options = $this->options([
            self::token('old'),
            static function (RequestInterface $request) use ($close, $stream): Response {
                self::assertStringContainsString('label-data', $request->getBody()->getContents());
                if ($close) {
                    $request->getBody()->close();
                } else {
                    $stream->lost = true;
                }
                return new Response(401, ['X-Request-Id' => 'first']);
            },
            self::token('new'),
            new Response(422),
        ]);
        try {
            Client::account('shop', 'secret', options: $options)->documents()->uploadStream($stream, 'label.pdf');
            self::fail('Expected the original authentication failure.');
        } catch (ApiException $error) {
            self::assertSame(401, $error->status);
            self::assertSame('first', $error->requestId);
            self::assertNull($error->getPrevious());
            self::assertCount(2, $this->history);
        }
    }

    public static function invalidTokenResponses(): iterable
    {
        yield 'control byte' => ["secret\x00token", 600];
        yield 'overflow' => ['secret', PHP_INT_MAX];
    }

    #[DataProvider('invalidTokenResponses')]
    public function testMalformedTokensAreRejectedBeforeCachingOrSending(string $token, int $ttl): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects(self::never())->method('set');
        $options = $this->options([self::token($token, ttl: $ttl)], $cache);
        try {
            Client::account('shop', 'secret', options: $options)->printers()->list();
            self::fail('Expected an invalid token response.');
        } catch (InvalidResponse $error) {
            self::assertStringNotContainsString('secret', $error->getMessage());
            self::assertCount(1, $this->history);
        }
    }

    public function testZeroRetryAfterAndRequestIdSurviveAnEmptyResponse(): void
    {
        $options = $this->options([new Response(429, ['Retry-After' => '0', 'X-Request-Id' => '0'])]);
        try {
            Client::downloads($options)->releases();
            self::fail('Expected a rate limit error.');
        } catch (ApiException $error) {
            self::assertSame('0', $error->requestId);
            self::assertSame('0', $error->retryAfter);
            self::assertNull($error->errorCode);
        }
    }

    public function testRedirectIsNotFollowedWithCredentials(): void
    {
        $options = $this->options([new Response(307, ['Location' => 'https://other.example.com'])]);
        try {
            Client::account('shop', 'secret', options: $options)->accessToken();
            self::fail('Expected a redirect error.');
        } catch (ApiException $error) {
            self::assertSame(307, $error->status);
            self::assertCount(1, $this->history);
        }
    }

    public function testSharedCacheSeparatesCredentialsOriginsInstallationsAndPermissions(): void
    {
        $store = [];
        $cache = $this->sharedCache($store);
        $options = $this->options([
            self::token('one'),
            self::token('two'),
            self::token('three'),
            self::token('four', self::ID),
            self::token('five', self::OTHER_ID),
            self::token('six', self::OTHER_ID),
        ], $cache);
        $other = new Options('https://other.example.com', httpClient: $options->httpClient, tokenCache: $cache);
        foreach (['one', 'one'] as $expected) {
            $token = Client::account('shop', 'first', options: $options)->accessToken();
            self::assertSame($expected, $token->value());
        }
        self::assertSame('two', Client::account('shop', 'second', options: $options)->accessToken()->value());
        self::assertSame('three', Client::account('shop', 'first', options: $other)->accessToken()->value());

        $app = Client::application('app', 'key', self::privateKey(), $options);
        self::assertSame('four', $app->installation(self::ID)->accessToken()->value());
        self::assertSame('{}', (string) $this->history[3]['request']->getBody());
        self::assertSame('five', $app->installation(self::OTHER_ID)->accessToken()->value());
        $limited = $app->installation(self::OTHER_ID, [Permission::PrintersRead]);
        self::assertSame('six', $limited->accessToken()->value());
        self::assertSame('four', $app->installation(strtoupper(self::ID))->accessToken()->value());
        self::assertCount(6, $store);
    }

    public function testMismatchedInstallationCannotReachPrintApi(): void
    {
        $options = $this->options([self::token('bearer', 'wrong')]);
        $app = Client::application('app', 'key', self::privateKey(), $options);
        $this->expectException(InvalidResponse::class);
        $app->installation('right')->printers()->list();
    }

    public static function invalidGrants(): iterable
    {
        yield 'extra account scope' => [null, ['printers:read', 'print_jobs:write']];
        yield 'extra installation permission' => [self::ID, ['printers:read', 'print_jobs:write']];
        yield 'empty installation grant' => [self::ID, []];
        $requested = [Permission::PrintersRead, Permission::PrintJobsWrite];
        yield 'partial account scope' => [null, ['printers:read'], $requested];
        yield 'partial installation grant' => [self::ID, ['printers:read'], $requested];
        yield 'duplicate installation grant' => [self::ID, ['printers:read', 'printers:read'], $requested];
    }

    #[DataProvider('invalidGrants')]
    public function testInvalidGrantsAreNeverCachedOrUsed(
        ?string $installation,
        array $granted,
        array $requested = [Permission::PrintersRead],
    ): void {
        $store = [];
        $options = $this->options([
            self::token('wrong', $installation, permissions: $granted),
            self::json(['printers' => [], 'next_cursor' => null]),
        ], $this->sharedCache($store));
        $client = $installation === null
            ? Client::account('shop', 'secret', $requested, $options)
            : Client::application('app', 'kid', self::privateKey(), $options)->installation($installation, $requested);
        try {
            $client->printers()->list();
            self::fail('Expected the invalid grant to be rejected.');
        } catch (InvalidResponse) {
            self::assertSame([], $store);
            self::assertCount(1, $this->history);
        }
    }

    public function testPartialCachedGrantIsReplacedEvenWhenTheServerReordersPermissions(): void
    {
        $issuer = $this->options([self::token('partial')]);
        $partial = Client::account('shop', 'secret', options: $issuer)->accessToken();
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willReturn($partial);
        $options = $this->options([self::token('full', permissions: ['print_jobs:write', 'printers:read'])], $cache);
        $client = Client::account('shop', 'secret', [Permission::PrintersRead, Permission::PrintJobsWrite], $options);
        self::assertSame('full', $client->accessToken()->value());
    }

    public function testCachedBroaderScopeCannotOverrideTheRequestedScope(): void
    {
        $issuer = $this->options([self::token('broad', permissions: ['printers:read', 'print_jobs:write'])]);
        $broad = Client::account('shop', 'secret', options: $issuer)->accessToken();
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willReturn($broad);
        $options = $this->options([self::token('limited')], $cache);
        $client = Client::account('shop', 'secret', [Permission::PrintersRead], $options);
        self::assertSame('limited', $client->accessToken()->value());
    }

    public function testExpiredTokenIsNeitherCachedNorSentToThePrintApi(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects(self::never())->method('set');
        $options = $this->options([self::token('expired', ttl: 0)], $cache);

        $this->expectException(InvalidResponse::class);
        Client::account('shop', 'secret', options: $options)->printers()->list();
    }

    public function testNearExpiryTokenIsNotReused(): void
    {
        $options = $this->options([self::token('first', ttl: 5), self::token('second')]);
        $client = Client::account('shop', 'secret', options: $options);
        self::assertSame('first', $client->accessToken()->value());
        self::assertSame('second', $client->accessToken()->value());
    }

    public function testConsentAndCallback(): void
    {
        $app = Client::application('app', 'kid', self::privateKey());
        $return = 'https://shop.example.com/callback?store=1&lang=en';
        $url = $app->authorizationUrl($return, 'a+b', [Permission::AgentsRead, Permission::PrintersRead]);
        self::assertStringStartsWith('https://my.cloudprint.me/app/installations/new?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $params);
        self::assertSame([
            'client_id' => 'app',
            'redirect_uri' => $return,
            'state' => 'a+b',
            'permissions' => 'agents:read printers:read',
        ], $params);
        foreach (['installed', 'permissions_updated'] as $action) {
            self::assertSame(self::ID, Callback::installation([
                'state' => 'x',
                'setup_action' => $action,
                'installation_id' => strtoupper(self::ID),
            ], 'x'));
        }
        self::assertNull(Callback::installation(['state' => 'x', 'setup_action' => 'cancelled'], 'x'));
        $ready = ['state' => 'x', 'result' => 'ready', 'agent_id' => strtoupper(self::ID)];
        self::assertSame(self::ID, Callback::onboarding($ready, 'x'));
        self::assertNull(Callback::onboarding(['state' => 'x', 'result' => 'expired'], 'x'));
    }

    public static function invalidAccountContexts(): iterable
    {
        $account = [
            'account_id' => self::ID,
            'account_name' => 'Shop',
            'authorization_mode' => 'client_credentials',
            'installation_id' => null,
            'client_app_id' => self::OTHER_ID,
            'client_app_name' => 'Orders',
        ];
        yield 'missing scopes' => [$account];
        yield 'account with installation' => [[
            'installation_id' => self::OTHER_ID,
            'scopes' => ['printers:read'],
        ] + $account];
        $installation = [
            'account_id' => self::ID,
            'account_name' => 'Shop',
            'authorization_mode' => 'app_installation',
            'application_id' => self::OTHER_ID,
            'application_name' => 'Orders',
        ];
        yield 'missing installation' => [$installation + ['permissions' => ['printers:read']]];
        yield 'null installation' => [$installation + ['installation_id' => null, 'permissions' => ['printers:read']]];
        yield 'missing permissions' => [$installation + ['installation_id' => self::ID]];
    }

    #[DataProvider('invalidAccountContexts')]
    public function testMeRejectsAnIncompleteOrContradictoryIdentity(array $data): void
    {
        $this->expectException(InvalidResponse::class);
        Client::bearer('access', $this->options([self::json($data)]))->me();
    }

    public static function invalidInputs(): iterable
    {
        yield 'empty token' => [static fn () => Client::bearer('')];
        yield 'token header' => [static fn () => Client::bearer('Bearer token')];
        yield 'token newline' => [static fn () => Client::bearer("token\n")];
        yield 'missing key id' => [static fn () => Client::application('app', '', self::privateKey())];
        yield 'invalid public key' => [
            static fn () => Client::applicationWithSigner('app', 'kid', 'invalid', static fn () => ''),
        ];
        yield 'empty secret' => [static fn () => Client::account('shop', '')];
        yield 'invalid private key' => [static fn () => Client::application('app', 'kid', 'invalid')];
        yield 'origin' => [static fn () => new Options('http://public-api.example.com')];
        $invalidAudiences = [
            'empty' => '',
            'http' => 'http://receiver.example.test',
            'userinfo' => 'https://user@receiver.example.test',
            'path' => 'https://receiver.example.test/partner-api/v1',
            'double slash' => 'https://receiver.example.test//',
            'query' => 'https://receiver.example.test?key=value',
            'fragment' => 'https://receiver.example.test#fragment',
            'port' => 'https://receiver.example.test:65536',
        ];
        foreach ($invalidAudiences as $case => $origin) {
            yield "audience $case" => [static fn () => new Options(audienceOrigin: $origin)];
        }
        yield 'path' => [static fn () => Client::downloads()->download('../file')];
        yield 'copies' => [static fn () => new PrintOptions(copies: 0)];
        yield 'oversized media' => [static fn () => new PrintOptions(mediaWidthMm: 58, mediaHeightMm: 2001)];
        yield 'invalid dpi' => [static fn () => new PrintOptions(dpi: 71)];
        yield 'non-finite offset' => [static fn () => new PrintOptions(offsetXMm: NAN)];
        yield 'negative margin' => [static fn () => new PrintOptions(marginLeftMm: -0.5)];
        yield 'incomplete media' => [static fn () => new PrintOptions(mediaWidthMm: 58)];
        yield 'no permissions' => [static fn () => Client::account('shop', 'secret', [])];
        yield 'invalid state' => [static fn () => Callback::installation(['state' => 'other'], 'correct')];
        yield 'oversized setup state' => [static fn () => new Onboarding('https://shop.test', str_repeat('x', 513))];
        yield 'control in setup state' => [static fn () => new Onboarding('https://shop.test', "state\n")];
        yield 'reserved return parameter' => [static fn () => new Onboarding('https://shop.test/?result=x', 's')];
        yield 'unknown result' => [static fn () => Callback::onboarding(['state' => 'x', 'result' => 'other'], 'x')];
        yield 'missing id' => [static fn () => Callback::onboarding(['state' => 'x', 'result' => 'ready'], 'x')];
        yield 'blank key' => [static fn () => Client::account('shop', 'secret')->printJobs()->create('a', 'b', '')];
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputsBeforeSending(callable $run): void
    {
        $this->expectException(InvalidArgumentException::class);
        $run();
    }

    public static function failures(): iterable
    {
        foreach ([403, 409, 422, 429, 503] as $status) {
            yield (string) $status => [$status];
        }
    }

    #[DataProvider('failures')]
    public function testPreservesApiDiagnosticsWithoutSilentResubmission(int $status): void
    {
        $options = $this->options([
            self::token('token'),
            new Response($status, ['Retry-After' => '10', 'X-Request-Id' => 'request'], json_encode([
                'error' => 'failed',
                'error_code' => 'print.failed',
                'message' => 'details',
                'details' => ['reason' => 'unsupported'],
            ])),
        ]);
        try {
            Client::account('shop', 'secret', options: $options)->printJobs()->create('p', 'd', 'original');
            self::fail('Expected an API exception.');
        } catch (ApiException $e) {
            self::assertSame($status, $e->status);
            self::assertSame('request', $e->requestId);
            self::assertSame('10', $e->retryAfter);
            self::assertSame('print.failed', $e->errorCode);
            self::assertSame('unsupported', $e->details['reason']);
            self::assertCount(2, $this->history);
        }
    }

    public function testInvalidOAuthCredentialsAreNotRetried(): void
    {
        $options = $this->options([self::json(['error' => 'invalid_client', 'error_description' => 'reason'], 401)]);
        try {
            Client::account('shop', 'secret', options: $options)->accessToken();
            self::fail('Expected invalid credentials.');
        } catch (ApiException $error) {
            self::assertSame('invalid_client', $error->error);
            self::assertSame('reason', $error->description);
            self::assertCount(1, $this->history);
        }
    }

    public function testTransportFailureDoesNotExposeTheRequest(): void
    {
        $options = $this->options([new ConnectException('secret', new Request('POST', '/oauth/token'))]);
        try {
            Client::account('shop', 'secret', options: $options)->accessToken();
            self::fail('Expected a transport error.');
        } catch (TransportException $error) {
            self::assertStringNotContainsString('secret', $error->getMessage());
            self::assertNull($error->getPrevious());
        }
    }

    public function testInvalidPayloadRaisesInvalidResponse(): void
    {
        $this->expectException(InvalidResponse::class);
        Client::downloads($this->options([new Response(200, [], '<html>')]))->releases();
    }

    public function testUnreadableTokenResponseCannotExposeStreamDiagnostics(): void
    {
        $body = new PumpStream(static fn () => throw new \RuntimeException('private stream details'));
        $options = $this->options([new Response(200, [], $body)]);
        try {
            Client::account('shop', 'secret', options: $options)->printers()->list();
            self::fail('Expected an unreadable token response.');
        } catch (InvalidResponse $error) {
            self::assertStringNotContainsString('private', $error->getMessage());
            self::assertNull($error->getPrevious());
            self::assertCount(1, $this->history);
        }
    }

    public function testUnreadableErrorBodyPreservesStatusAndHeaders(): void
    {
        $body = new PumpStream(static fn () => throw new \RuntimeException('private stream details'));
        $headers = ['Retry-After' => '5', 'X-Request-Id' => 'request'];
        $options = $this->options([new Response(503, $headers, $body)]);
        try {
            Client::bearer('token', $options)->printJobs()->create('printer', 'document', 'order');
            self::fail('Expected an API exception.');
        } catch (ApiException $error) {
            self::assertSame(503, $error->status);
            self::assertSame('request', $error->requestId);
            self::assertSame('5', $error->retryAfter);
            self::assertNull($error->getPrevious());
            self::assertCount(1, $this->history);
        }
    }

    public static function invalidPages(): iterable
    {
        yield 'missing cursor' => ['{"printers":[]}'];
        yield 'object instead of list' => ['{"printers":{},"next_cursor":null}'];
        yield 'empty cursor repeats first page' => ['{"printers":[],"next_cursor":""}'];
    }

    public function testAllIsLazyAndStopsWhenTheCallerBreaks(): void
    {
        $agent = ['agent_id' => 'desk', 'name' => 'Desk', 'status' => 'online'];
        $options = $this->options([self::json(['data' => [$agent], 'next_cursor' => 'more'])]);
        $accounts = Client::application('app', 'kid', self::privateKey(), $options)->managedAccounts();
        $agents = $accounts->agents('shop')->all(limit: 1);
        self::assertSame([], $this->history);
        foreach ($agents as $item) {
            self::assertSame('desk', $item->id);
            break;
        }
        self::assertCount(1, $this->history);
        $target = $this->history[0]['request']->getRequestTarget();
        self::assertSame('/partner-api/v1/accounts/shop/agents?limit=1', $target);
    }

    public function testAllKeepsDistinctKeysAndFollowsOpaqueCursorsAcrossEmptyPages(): void
    {
        $agent = ['name' => 'Desk', 'status' => 'online'];
        $options = $this->options([
            self::json(['data' => [$agent + ['agent_id' => 'one']], 'next_cursor' => '0']),
            self::json(['data' => [], 'next_cursor' => 'a/+ =']),
            self::json(['data' => [$agent + ['agent_id' => 'two']], 'next_cursor' => null]),
        ]);
        $accounts = Client::application('app', 'kid', self::privateKey(), $options)->managedAccounts();
        $agents = iterator_to_array($accounts->agents('shop')->all(limit: 1));
        self::assertSame(['one', 'two'], array_column($agents, 'id'));
        self::assertSame('limit=1&cursor=0', $this->history[1]['request']->getUri()->getQuery());
        self::assertSame('limit=1&cursor=a%2F%2B%20%3D', $this->history[2]['request']->getUri()->getQuery());
    }

    public function testAllRejectsCyclicCursorsBeforeFetchingAPageTwice(): void
    {
        $options = $this->options([
            self::json(['printers' => [], 'next_cursor' => 'a']),
            self::json(['printers' => [], 'next_cursor' => 'b']),
            self::json(['printers' => [], 'next_cursor' => 'a']),
        ]);
        $this->expectException(InvalidResponse::class);
        iterator_to_array(Client::bearer('token', $options)->printers()->all());
    }

    public function testAllStopsOnAnEmptyFinalPageForEachResource(): void
    {
        $options = $this->options(array_map(
            static fn ($field) => self::json([$field => [], 'next_cursor' => null]),
            ['agents', 'printers', 'print_jobs', 'data', 'data', 'data'],
        ));
        $client = Client::bearer('token', $options);
        $accounts = Client::application('app', 'kid', self::privateKey(), $options)->managedAccounts();
        $resources = [
            $client->agents(), $client->printers(), $client->printJobs(),
            $accounts, $accounts->invitations('shop'), $accounts->agents('shop'),
        ];
        foreach ($resources as $resource) {
            self::assertSame([], iterator_to_array($resource->all()));
        }
        self::assertCount(6, $this->history);
    }

    #[DataProvider('invalidPages')]
    public function testMalformedPagesCannotSilentlyTruncateTheList(string $json): void
    {
        $options = $this->options([self::token('token'), new Response(200, [], $json)]);
        $this->expectException(InvalidResponse::class);
        Client::account('shop', 'secret', options: $options)->printers()->list();
    }

    public function testTerminalJobStates(): void
    {
        self::assertSame(
            ['printed', 'failed', 'cancelled'],
            array_values(array_map(
                static fn ($value) => $value->value,
                array_filter(PrintJobStatus::cases(), static fn ($value) => $value->isTerminal()),
            )),
        );
    }

    private function sharedCache(array &$store): CacheInterface
    {
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willReturnCallback(static function ($key) use (&$store) {
            return $store[$key] ?? null;
        });
        $cache->method('set')->willReturnCallback(static function ($key, $value, $ttl) use (&$store) {
            self::assertGreaterThan(0, $ttl);
            self::assertLessThan(600, $ttl);
            $store[$key] = $value;
            return true;
        });

        return $cache;
    }

    private function options(array $queue, ?CacheInterface $cache = null): Options
    {
        $stack = HandlerStack::create(new MockHandler($queue));
        $stack->push(Middleware::history($this->history));

        return new Options(httpClient: new GuzzleClient(['handler' => $stack]), tokenCache: $cache);
    }

    private static function json(array $data, int $status = 200): Response
    {
        return new Response($status, [], json_encode($data, JSON_THROW_ON_ERROR));
    }

    private static function token(
        string $token,
        ?string $installation = null,
        int $ttl = 600,
        array $permissions = ['printers:read'],
    ): Response {
        $grant = $installation === null
            ? ['scope' => implode(' ', $permissions)]
            : ['installation_id' => $installation, 'account_id' => 'account', 'permissions' => $permissions];
        return self::json([
            'token_type' => 'Bearer',
            'access_token' => $token,
            'expires_in' => $ttl,
            ...$grant,
        ]);
    }

    private static function privateKey(): string
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem);

        return $pem;
    }
}
