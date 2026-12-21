<?php

declare(strict_types=1);

namespace CloudPrint\Downloads;

use CloudPrint\Internal\Api;
use Psr\Http\Message\StreamInterface;

final readonly class Downloads
{
    /** @internal */
    public function __construct(private Api $api)
    {
    }

    public function releases(): ReleaseCatalog
    {
        return ReleaseCatalog::fromPayload($this->api->get('/agent-download-api/v1/releases'));
    }

    public function download(string $filename): StreamInterface
    {
        return $this->api->send(
            'GET',
            '/agent-download-api/v1/installers/' . Api::segment($filename),
            ['Accept' => 'application/octet-stream'],
        )->getBody();
    }
}
