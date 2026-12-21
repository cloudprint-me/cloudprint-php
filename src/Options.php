<?php

declare(strict_types=1);

namespace CloudPrint;

use GuzzleHttp\Client as GuzzleClient;
use InvalidArgumentException;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

final readonly class Options
{
    public const DEFAULT_API_URL = 'https://public-api.cloudprint.me';

    public string $audienceOrigin;
    public ClientInterface $httpClient;

    public function __construct(
        public string $apiUrl = self::DEFAULT_API_URL,
        public string $accountUrl = 'https://my.cloudprint.me',
        ?ClientInterface $httpClient = null,
        public ?CacheInterface $tokenCache = null,
        public ?LoggerInterface $logger = null,
        public ?string $requestId = null,
        string $audienceOrigin = self::DEFAULT_API_URL,
    ) {
        $this->audienceOrigin = str_ends_with($audienceOrigin, '/')
            ? substr($audienceOrigin, 0, -1)
            : $audienceOrigin;
        foreach ([$apiUrl, $accountUrl, $this->audienceOrigin] as $origin) {
            if (
                !filter_var($origin, FILTER_VALIDATE_URL)
                || !preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]+)?$~D', $origin)
            ) {
                throw new InvalidArgumentException('Use an HTTPS origin without a path or trailing slash.');
            }
        }
        if ($requestId !== null && !preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $requestId)) {
            throw new InvalidArgumentException('Invalid X-Request-Id.');
        }

        $this->httpClient = $httpClient ?? new GuzzleClient([
            'connect_timeout' => 5,
            'timeout' => 60,
            'allow_redirects' => false,
        ]);
    }
}
