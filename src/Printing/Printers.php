<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Api;
use CloudPrint\Page;

final readonly class Printers
{
    /** @internal */
    public function __construct(private Api $api)
    {
    }

    /** @return \Generator<int, Printer> */
    public function all(?int $limit = null): \Generator
    {
        return Page::iterate(fn (?string $cursor): Page => $this->list($limit, $cursor));
    }

    /** @return Page<Printer> */
    public function list(?int $limit = null, ?string $cursor = null): Page
    {
        $response = $this->api->get('/api/v1/printers', ['limit' => $limit, 'cursor' => $cursor]);

        return Page::fromPayload($response, 'printers', Printer::fromPayload(...));
    }
}
