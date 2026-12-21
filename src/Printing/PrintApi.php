<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Api;

readonly class PrintApi
{
    /** @internal */
    public function __construct(private Api $api)
    {
    }

    public function me(): AccountContext
    {
        return AccountContext::fromPayload($this->api->get('/api/v1/me'));
    }

    public function agents(): Agents
    {
        return new Agents($this->api);
    }

    public function printers(): Printers
    {
        return new Printers($this->api);
    }

    public function documents(): Documents
    {
        return new Documents($this->api);
    }

    public function printJobs(): PrintJobs
    {
        return new PrintJobs($this->api);
    }
}
