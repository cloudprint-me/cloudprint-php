<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Api;
use CloudPrint\Page;

final readonly class Agents
{
    /** @internal */
    public function __construct(private Api $api)
    {
    }

    /** @return \Generator<int, Agent> */
    public function all(?int $limit = null): \Generator
    {
        return Page::iterate(fn (?string $cursor): Page => $this->list($limit, $cursor));
    }

    /** @return Page<Agent> */
    public function list(?int $limit = null, ?string $cursor = null): Page
    {
        $response = $this->api->get('/api/v1/agents', ['limit' => $limit, 'cursor' => $cursor]);

        return Page::fromPayload($response, 'agents', Agent::fromPayload(...));
    }
}
