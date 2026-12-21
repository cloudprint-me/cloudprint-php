<?php

declare(strict_types=1);

namespace CloudPrint\Internal;

use CloudPrint\Exception\ApiException;
use CloudPrint\Exception\InvalidResponse;
use CloudPrint\Exception\TransportException;
use CloudPrint\Options;
use GuzzleHttp\Psr7\Request;
use InvalidArgumentException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/** @internal */
final readonly class Api
{
    public function __construct(
        private Options $options,
        private Tokens|ApplicationKey|BearerToken|null $auth = null,
    ) {
    }

    public static function segment(string $id): string
    {
        if (trim($id) === '' || $id === '.' || $id === '..' || strpbrk($id, "/\\\0") !== false) {
            throw new InvalidArgumentException('Expected a single, non-empty resource identifier.');
        }

        return rawurlencode($id);
    }

    /** @param array<string, string|int|null> $query */
    public function get(string $path, array $query = []): Payload
    {
        $params = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return $this->json($this->send('GET', $path . ($params === '' ? '' : '?' . $params)));
    }

    /** @param array<string, mixed>|null $body */
    public function post(string $path, #[\SensitiveParameter] ?array $body = null, ?string $key = null): Payload
    {
        $headers = [];
        if ($key !== null) {
            $maxLength = str_starts_with($path, '/partner-api/v1/') ? 200 : 128;
            if (strlen($key) > $maxLength || !preg_match('/^[\x21-\x7E]+$/D', $key)) {
                throw new InvalidArgumentException(
                    "Idempotency-Key must contain 1 to $maxLength visible ASCII characters.",
                );
            }
            $headers['Idempotency-Key'] = $key;
        }
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }

        return $this->json($this->send(
            'POST',
            $path,
            $headers,
            $body === null ? null : json_encode((object) $body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ));
    }

    public function delete(string $path): void
    {
        $this->send('DELETE', $path);
    }

    public function json(#[\SensitiveParameter] ResponseInterface $response): Payload
    {
        try {
            $body = (string) $response->getBody();
        } catch (RuntimeException) {
            throw new InvalidResponse('Could not read the CloudPrint response.');
        }

        return Payload::object(json_decode($body));
    }

    /** @param array<string, string> $headers */
    public function send(
        string $method,
        string $path,
        array $headers = [],
        #[\SensitiveParameter] string|StreamInterface|null $body = null,
    ): ResponseInterface {
        if ($this->options->requestId !== null) {
            $headers['X-Request-Id'] = $this->options->requestId;
        }
        $headers['Accept'] ??= 'application/json';
        $headers['User-Agent'] = 'CloudPrint-PHP';
        $request = new Request($method, $this->options->apiUrl . $path, $headers, $body);

        for ($attempt = 0;; ++$attempt) {
            if ($this->auth instanceof Tokens) {
                $token = $this->auth->get();
                $request = $request->withHeader('Authorization', 'Bearer ' . $token->value());
            } elseif ($this->auth instanceof BearerToken) {
                $request = $request->withHeader('Authorization', 'Bearer ' . $this->auth->value());
            } elseif ($this->auth instanceof ApplicationKey) {
                $audiencePath = str_starts_with($path, '/partner-api/v1/') ? '/partner-api/v1' : $path;
                $assertion = $this->auth->sign($this->options->audienceOrigin . $audiencePath);
                $request = $request->withHeader('Authorization', 'Bearer ' . $assertion);
            }

            try {
                $response = $this->options->httpClient->sendRequest($request);
            } catch (ClientExceptionInterface) {
                // Transport exceptions can hold the entire authenticated request.
                throw new TransportException('CloudPrint request failed. The outcome may be unknown.');
            }
            $status = $response->getStatusCode();
            $this->options->logger?->debug('CloudPrint HTTP response', [
                'method' => $method,
                'status' => $status,
                'request_id' => $response->getHeaderLine('X-Request-Id'),
            ]);
            if ($status >= 200 && $status < 300) {
                return $response;
            }
            if ($status === 401 && $this->auth instanceof Tokens) {
                $this->auth->invalidate($token);
                if ($attempt === 0 && self::rewindForRetry($request->getBody(), $body !== null)) {
                    continue;
                }
            }
            throw ApiException::fromResponse($response);
        }
    }

    private static function rewindForRetry(StreamInterface $stream, bool $hasBody): bool
    {
        if (!$stream->isSeekable()) {
            return false;
        }
        try {
            $stream->rewind();

            // A closed multipart stream can still report itself as seekable.
            return !$hasBody || !$stream->eof();
        } catch (RuntimeException) {
            return false;
        }
    }
}
