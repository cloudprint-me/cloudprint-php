<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

use CloudPrint\Internal\Payload;
use DateTimeImmutable;

final readonly class Usage
{
    private function __construct(
        public string $period,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public int $managedAccounts,
        public int $activeAgents,
        public int $printJobs,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            period: $data->string('period'),
            startsAt: $data->date('starts_at'),
            endsAt: $data->date('ends_at'),
            managedAccounts: $data->int('managed_accounts'),
            activeAgents: $data->int('active_agents'),
            printJobs: $data->int('print_jobs'),
        );
    }
}
