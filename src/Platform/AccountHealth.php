<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

use CloudPrint\Internal\Payload;
use DateTimeImmutable;

final readonly class AccountHealth
{
    private function __construct(
        public int $agentCount,
        public int $onlineAgentCount,
        public int $printerCount,
        public int $onlinePrinterCount,
        public ?DateTimeImmutable $lastSeenAt,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            agentCount: $data->int('agent_count'),
            onlineAgentCount: $data->int('online_agent_count'),
            printerCount: $data->int('printer_count'),
            onlinePrinterCount: $data->int('online_printer_count'),
            lastSeenAt: $data->has('last_seen_at') ? $data->date('last_seen_at') : null,
        );
    }
}
