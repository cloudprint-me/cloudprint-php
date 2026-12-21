<?php

declare(strict_types=1);

namespace CloudPrint\Tests;

use CloudPrint\Client;
use CloudPrint\Options;
use CloudPrint\Permission;
use CloudPrint\Platform\Onboarding;
use CloudPrint\Printing\PrintIntent;
use CloudPrint\Printing\PrintOptions;
use CloudPrint\Printing\RawLanguage;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;

final class OpenApiTest extends TestCase
{
    private const API = 'https://public-api.example.com';
    private const CALLBACK = 'https://shop.example.com/callback';
    private const ACCOUNT_SCOPE = 'agents:read printers:read documents:write print_jobs:write print_jobs:read';

    private array $schemas;
    private array $operations = [];
    private array $calls = [];
    private array $assertions = [];
    private Key $publicKey;

    public function testAllPublicOperationsThroughTheClient(): void
    {
        $path = getenv('CLOUDPRINT_OPENAPI') ?: __DIR__ . '/Fixtures/openapi.json';
        $spec = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $this->schemas = $spec['components']['schemas'];
        foreach ($spec['paths'] as $template => $methods) {
            foreach ($methods as $method => $operation) {
                $actions = [''];
                foreach ($operation['parameters'] ?? [] as $parameter) {
                    if (($parameter['name'] ?? '') === 'action') {
                        $actions = $parameter['schema']['enum'];
                    }
                }
                foreach ($actions as $action) {
                    $url = strtr($template, [
                        '{installationId}' => 'installation',
                        '{relationshipId}' => 'relationship',
                        '{agentId}' => 'agent',
                        '{enrollmentId}' => 'enrollment',
                        '{printJobId}' => 'job',
                        '{action}' => $action,
                        '{filename}' => 'CloudPrint%20Setup.exe',
                    ]);
                    $this->operations[strtoupper($method) . ' ' . $url] = $operation;
                }
            }
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $this->publicKey = new Key(openssl_pkey_get_details($key)['key'], 'RS256');
        $http = $this->createStub(ClientInterface::class);
        $http->method('sendRequest')->willReturnCallback($this->respond(...));
        $options = new Options(self::API, 'https://my.example.com', $http, requestId: 'order-42');
        $client = Client::account('shop', 'a +&=', Permission::cases(), $options);

        $owner = $client->me();
        self::assertSame('account', $owner->accountId);
        self::assertNull($owner->installationId);
        self::assertSame(explode(' ', self::ACCOUNT_SCOPE), $owner->scopes);
        $printers = $client->printers()->list(5, 'a/+ =');
        self::assertCount(1, $printers);
        self::assertSame('cursor', $printers->nextCursor);
        self::assertSame(RawLanguage::Tspl, $printers->items[0]->capabilities->languageProfiles[0]->language);
        self::assertTrue($printers->items[0]->endpoint->systemPrintAvailable);
        self::assertSame('up_to_date', $client->agents()->list(5, 'a/+ =')->items[0]->update->status->value);

        $file = Utils::streamFor('^XA^XZ');
        $document = $client->documents()->uploadStream($file, 'label.zpl', RawLanguage::Zpl);
        self::assertSame('document', $document->id);
        $print = new PrintOptions(
            copies: 2,
            intent: PrintIntent::ShippingLabel,
            mediaWidthMm: 58,
            mediaHeightMm: 40,
            dpi: 203,
            offsetXMm: -0.5,
        );
        $jobs = $client->printJobs();
        $job = $jobs->create('printer', $document->id, 'key', $print);
        self::assertSame('job', $job->id);
        self::assertFalse($jobs->get($job->id)->status->isTerminal());
        self::assertCount(1, $jobs->list(5, 'a/+ ='));
        $jobs->fromBase64('printer', base64_encode('^XA^XZ'), 'key-b64', $print, 'label.zpl', RawLanguage::Zpl);
        $jobs->fromUrl('printer', 'https://files.example.com/a.pdf', 'key-url', $print, 'a.pdf');
        $jobs->fromFile('printer', __FILE__, 'key-local', $print);

        $app = Client::application('app', 'kid', $pem, $options);
        $installation = $app->installation('installation', [Permission::PrintersRead]);
        self::assertSame('account', $installation->accessToken()->accountId);
        $context = $installation->me();
        self::assertSame('installation', $context->installationId);
        self::assertSame(['printers:read'], $context->permissions);
        self::assertCount(1, $installation->printers()->list(5, 'a/+ ='));

        $accounts = $app->managedAccounts();
        $setup = new Onboarding(self::CALLBACK, 'opaque');
        $created = $accounts->create('shop/1', 'Shop', $setup, 'setup', [Permission::PrintersRead]);
        self::assertSame('https://connect.example.com/setup#token=secret', $created->onboardingUrl());
        self::assertStringNotContainsString('secret', json_encode($created));
        self::assertCount(1, $accounts->list(5, externalCustomerId: 'shop/1'));
        self::assertCount(1, $accounts->list(5, 'a/+ ='));
        self::assertTrue($accounts->get('relationship')->isReadyToPrint());

        $invitations = $accounts->invitations('relationship');
        $new = $invitations->create(new Onboarding(self::CALLBACK, 'second'), 'invite', 'Desk', 'old');
        self::assertSame('enrollment', $new->id);
        self::assertSame('pending', $invitations->get($new->id)->status->value);
        self::assertCount(1, $invitations->list(5, 'a/+ ='));
        $invitations->revoke($new->id);
        $agents = $accounts->agents('relationship');
        self::assertCount(1, $agents->list(5, 'a/+ ='));
        $agents->revoke('agent');
        $accounts->suspend('relationship');
        $accounts->resume('relationship');
        $accounts->close('relationship');
        self::assertSame('2026-10', $app->usage('2026-10')->period);

        $downloads = Client::downloads($options);
        self::assertSame('file', $downloads->releases()->releases[0]->installers[0]->filename);
        self::assertSame("binary\0", (string) $downloads->download('CloudPrint Setup.exe'));

        self::assertEqualsCanonicalizing(array_keys($this->operations), array_keys($this->calls));
        self::assertSame(1, $this->calls['POST /oauth/token']);
    }

    private function respond(RequestInterface $request): Response
    {
        $path = $request->getUri()->getPath();
        $route = $request->getMethod() . ' ' . $path;
        self::assertArrayHasKey($route, $this->operations);
        self::assertStringStartsWith(self::API . '/', (string) $request->getUri());
        self::assertSame('order-42', $request->getHeaderLine('X-Request-Id'));
        $this->calls[$route] = ($this->calls[$route] ?? 0) + 1;
        $operation = $this->operations[$route];
        $auth = $request->getHeaderLine('Authorization');
        if (str_starts_with($path, '/api/v1/')) {
            $expected = count($this->assertions) === 0 ? 'oauth' : 'installation-token';
            self::assertSame('Bearer ' . $expected, $auth);
        } elseif (str_starts_with($path, '/partner-api/') || str_starts_with($path, '/developer-api/')) {
            $audience = str_starts_with($path, '/partner-api/') ? '/partner-api/v1' : $path;
            $this->assertSigned($auth, 'https://public-api.cloudprint.me' . $audience);
        } else {
            self::assertSame('', $auth);
        }

        parse_str($request->getUri()->getQuery(), $params);
        if (str_starts_with($operation['operationId'], 'list') && !str_contains($path, 'releases')) {
            $filter = isset($params['external_customer_id']) ? ['external_customer_id' => 'shop/1'] : [
                'cursor' => 'a/+ =',
            ];
            self::assertSame(['limit' => '5'] + $filter, $params);
        } elseif ($path === '/partner-api/v1/usage') {
            self::assertSame(['period' => '2026-10'], $params);
        }

        if (isset($operation['requestBody'])) {
            $this->assertBody($request, $operation['requestBody']['content']);
        }

        foreach ($operation['responses'] as $code => $response) {
            if ($code === 204) {
                return new Response(204);
            }
            if ($code === 200 || $code === 201) {
                if (isset($response['content']['application/octet-stream'])) {
                    return new Response(200, [], "binary\0");
                }
                $data = $this->sample($response['content']['application/json']['schema']);
                if ($path === '/oauth/token') {
                    $data['access_token'] = 'oauth';
                    $data['token_type'] = 'Bearer';
                } elseif ($path === '/api/v1/me' && $auth === 'Bearer oauth') {
                    $data['authorization_mode'] = 'client_credentials';
                    $data['installation_id'] = null;
                    $data['scopes'] = explode(' ', self::ACCOUNT_SCOPE);
                    unset($data['application_id'], $data['application_name'], $data['permissions']);
                } elseif ($path === '/api/v1/me') {
                    $data['authorization_mode'] = 'app_installation';
                    $data['permissions'] = ['printers:read'];
                    unset($data['client_app_id'], $data['client_app_name'], $data['scopes']);
                }

                return new Response($code, [], json_encode($data, JSON_THROW_ON_ERROR));
            }
        }
        self::fail('No supported success response in ' . $route);
    }

    private function assertSigned(string $auth, string $audience): void
    {
        self::assertStringStartsWith('Bearer ', $auth);
        $header = new \stdClass();
        $claims = JWT::decode(substr($auth, 7), $this->publicKey, $header);
        self::assertSame('kid', $header->kid);
        self::assertSame('app', $claims->iss);
        self::assertSame('app', $claims->sub);
        self::assertSame($audience, $claims->aud);
        self::assertLessThanOrEqual(300, $claims->exp - $claims->iat);
        self::assertNotContains($claims->jti, $this->assertions);
        $this->assertions[] = $claims->jti;
    }

    private function assertBody(RequestInterface $request, array $content): void
    {
        $type = array_key_first($content);
        self::assertStringStartsWith($type, $request->getHeaderLine('Content-Type'));
        $body = (string) $request->getBody();
        if ($type === 'multipart/form-data') {
            self::assertStringContainsString('name="file"; filename="label.zpl"', $body);
            self::assertStringContainsString('^XA^XZ', $body);
            self::assertMatchesRegularExpression('/name="document_raw_language"[^\r]*\r\n(?:.+\r\n)*\r\nzpl/', $body);
            return;
        }
        if ($type === 'application/x-www-form-urlencoded') {
            parse_str($body, $params);
            self::assertSame([
                'grant_type' => 'client_credentials',
                'client_id' => 'shop',
                'client_secret' => 'a +&=',
                'scope' => self::ACCOUNT_SCOPE,
            ], $params);
            return;
        }

        $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        $schema = $this->schemas[basename($content[$type]['schema']['$ref'])];
        self::assertSame([], array_diff($schema['required'] ?? [], array_keys($data)));
        self::assertSame([], array_diff_key($data, $schema['properties']));
        $key = $request->getHeaderLine('Idempotency-Key');
        if (str_starts_with($request->getUri()->getPath(), '/developer-api/')) {
            self::assertSame(['permissions' => ['printers:read']], $data);
        } elseif (isset($data['agent_onboarding'])) {
            self::assertSame(self::CALLBACK, $data['agent_onboarding']['return_uri']);
            if ($key === 'invite') {
                self::assertSame('old', $data['replaces_enrollment_id']);
                self::assertSame('second', $data['agent_onboarding']['state']);
            } else {
                self::assertSame('setup', $key);
                self::assertSame('shop/1', $data['external_customer_id']);
                self::assertSame(['printers:read'], $data['permissions']);
            }
        } else {
            self::assertSame(2, $data['copies']);
            self::assertSame('shipping_label', $data['intent']);
            self::assertSame(-0.5, $data['offset_x_mm']);
            self::assertSame('printer', $data['printer_id']);
            match ($key) {
                'key' => self::assertSame('document', $data['document_id']),
                'key-b64' => self::assertSame('zpl', $data['document_raw_language']),
                'key-url' => self::assertSame('https://files.example.com/a.pdf', $data['document_url']),
                'key-local' => self::assertSame(base64_encode(file_get_contents(__FILE__)), $data['document_base64']),
                default => self::fail('Unexpected idempotency key'),
            };
        }
    }

    private function sample(array $schema, string $field = ''): mixed
    {
        if (isset($schema['$ref'])) {
            return $this->sample($this->schemas[basename($schema['$ref'])]);
        }
        if (isset($schema['allOf'])) {
            return array_merge(...array_map($this->sample(...), $schema['allOf']));
        }
        if (isset($schema['items'])) {
            if ($field === 'permissions' && isset($schema['items']['enum'])) {
                self::assertContains('printers:read', $schema['items']['enum']);
                return ['printers:read'];
            }
            return [$this->sample($schema['items'])];
        }
        if (isset($schema['properties'])) {
            $result = [];
            foreach ($schema['properties'] as $name => $property) {
                $result[$name] = $this->sample($property, $name);
            }
            return $result;
        }
        if (($schema['format'] ?? '') === 'date-time') {
            return '2026-10-12T12:00:00Z';
        }

        return match ($field) {
            'access_token' => 'installation-token',
            'scope' => self::ACCOUNT_SCOPE,
            'installation_id' => 'installation',
            'account_id' => 'account',
            'print_job_id' => 'job',
            'document_id' => 'document',
            'agent_enrollment_id' => 'enrollment',
            'agent_onboarding_url' => 'https://connect.example.com/setup#token=secret',
            'period' => '2026-10',
            'expires_in' => 900,
            'filename' => 'file',
            'next_cursor' => 'cursor',
            default => in_array('active', $schema['enum'] ?? [], true) ? 'active' :
                ($schema['enum'][0] ?? match ((array) $schema['type']) {
                    ['integer'], ['integer', 'null'] => 1,
                    ['number'], ['number', 'null'] => 1.5,
                    ['boolean'], ['boolean', 'null'] => true,
                    default => 'text',
                }),
        };
    }
}
