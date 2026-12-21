# PHP client reference

## Bring your own access token

If your service already manages an access token, pass its raw value to `Client::bearer()`. This client uses only the Print API. It never uses the token cache, requests a refresh or retries a 401. On expiry, obtain a replacement and create a new client.

```php
use CloudPrint\Client;

$client = Client::bearer(getenv('CLOUDPRINT_ACCESS_TOKEN') ?: '');
$account = $client->me();
```

## Resource guide

`CloudPrint\Client::account()` and `$app->installation()` both return a `CloudPrint\Printing\Client`. These clients expose `accessToken()` for SDK-issued tokens. Type shared printing functions against `CloudPrint\Printing\PrintApi` to also support caller-owned bearer tokens.

| Resource | Methods |
| --- | --- |
| `$client` | `me()`, `agents()`, `printers()`, `documents()`, `printJobs()` |
| `$client->agents()`, `$client->printers()` | `list()`, `all()` |
| `$client->documents()` | `upload()`, `uploadStream()` |
| `$client->printJobs()` | `create()`, `fromFile()`, `fromBase64()`, `fromUrl()`, `get()`, `list()`, `all()` |
| `$app` | `authorizationUrl()`, `installation()`, `managedAccounts()`, `usage(period: '2026-10')` |
| `$accounts` | `create()`, `get()`, `list(externalCustomerId: $customerId)`, `all()`, `suspend()`, `resume()`, `close()` |
| `$accounts->invitations($relationshipId)` | `create()`, `get()`, `list()`, `all()`, `revoke()` |
| `$accounts->agents($relationshipId)` | `list()`, `all()`, `revoke()` |
| `Client::downloads()` | `releases()`, `download($filename)` returning a PSR-7 stream, no credentials required |

### Pagination

`all(limit: 50)` returns a lazy generator. The limit controls page size. Use `break` to stop without fetching another page. A repeated cursor raises `InvalidResponse`. To store a checkpoint or resume from a cursor, call `list()` manually.

List methods return an iterable `Page` with `items` and `nextCursor`. Each call fetches one page. An exact customer lookup takes no cursor.

```php
$cursor = null;
do {
    $page = $client->printJobs()->list(limit: 50, cursor: $cursor);
    foreach ($page as $job) {
        printf("%s %s\n", $job->id, $job->status->value);
    }
    $cursor = $page->nextCursor;
} while ($cursor !== null);
```

## Configuration and failures

Pass `options: new \CloudPrint\Options(...)` to any factory. Supply a PSR-18 `httpClient`, a PSR-16 `tokenCache`, a PSR-3 `logger`, a `requestId` or custom HTTPS origins `apiUrl` and `accountUrl`. The default Guzzle client has a 5-second connect timeout and a 60-second total timeout. Use a trusted client with redirects disabled. The built-in logging records only method, status and request ID.

Set origins only in trusted server configuration. Never take them from end users. A gateway configured through `apiUrl` receives credentials, JWTs and access tokens.

Overriding `apiUrl` changes HTTP routing only. The Developer Application JWT audience (`aud`) defaults to `https://public-api.cloudprint.me` plus the Managed Accounts or installation token path. For a separate environment, set `audienceOrigin` to its trusted HTTPS origin and use the corresponding keys. The SDK appends the path.

Tokens are reused in memory and renewed shortly before expiry. Enable shared caching only in a private, trusted store. The SDK separates credentials, installations, origins and permissions. Pass an explicit list of scopes or permissions for least privilege. The SDK checks that the returned set matches your request regardless of order. Omitting the list requests the full granted set.

```php
use CloudPrint\Exception\ApiException;

try {
    $job = $client->printJobs()->get($jobId);
} catch (ApiException $error) {
    $logger->warning('CloudPrint API error', [
        'status' => $error->status,
        'code' => $error->errorCode ?? $error->error,
        'request_id' => $error->requestId,
    ]);
    throw $error;
}
```

The SDK refreshes a rejected SDK-issued token once on HTTP 401 when the request body can be rewound. A `TransportException` means the outcome may be unknown. Retry a write only when you can reuse the same idempotency key and payload. Respect `retryAfter` on 429. Use bounded backoff on 503. Investigate 409 conflicts and correct 422 input before resubmitting. `InvalidResponse` signals an unreadable API response. SDK exceptions extend `CloudPrintException`. Invalid local arguments throw `InvalidArgumentException`.

See [API errors](https://cloudprint.me/docs/api/v1/errors/) and [idempotency](https://cloudprint.me/docs/api/v1/idempotency/) for recovery guidance.
