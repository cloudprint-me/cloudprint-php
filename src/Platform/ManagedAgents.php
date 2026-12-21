<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

use CloudPrint\Internal\Api;
use CloudPrint\Page;

final readonly class ManagedAgents
{
    /** @internal */
    public function __construct(private Api $api, private string $path)
    {
    }

    /** @return \Generator<int, ManagedAgent> */
    public function all(?int $limit = null): \Generator
    {
        return Page::iterate(fn (?string $cursor): Page => $this->list($limit, $cursor));
    }

    /** @return Page<ManagedAgent> */
    public function list(?int $limit = null, ?string $cursor = null): Page
    {
        $response = $this->api->get($this->path, ['limit' => $limit, 'cursor' => $cursor]);

        return Page::fromPayload($response, 'data', ManagedAgent::fromPayload(...));
    }

    public function revoke(string $agentId): void
    {
        $this->api->delete($this->path . '/' . Api::segment($agentId));
    }
}
