<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Payload;
use DateTimeImmutable;

final readonly class Printer
{
    private function __construct(
        public string $id,
        public string $agentId,
        public string $localIdentifier,
        public string $name,
        public PrinterStatus $status,
        public ?DateTimeImmutable $lastSeenAt,
        public ?string $agentName,
        public ?string $agentHostname,
        public ?AgentStatus $agentStatus,
        public ?DateTimeImmutable $agentLastSeenAt,
        public PrinterCapabilities $capabilities,
        public PrinterEndpoint $endpoint,
        public PrinterStatusEvidence $statusEvidence,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            id: $data->string('printer_id'),
            agentId: $data->string('agent_id'),
            localIdentifier: $data->string('local_identifier'),
            name: $data->string('name'),
            status: $data->enum('status', PrinterStatus::class),
            lastSeenAt: $data->has('last_seen_at') ? $data->date('last_seen_at') : null,
            agentName: $data->has('agent_name') ? $data->string('agent_name') : null,
            agentHostname: $data->has('agent_hostname') ? $data->string('agent_hostname') : null,
            agentStatus: $data->has('agent_status') ? $data->enum('agent_status', AgentStatus::class) : null,
            agentLastSeenAt: $data->has('agent_last_seen_at') ? $data->date('agent_last_seen_at') : null,
            capabilities: PrinterCapabilities::fromPayload($data->nested('capabilities')),
            endpoint: PrinterEndpoint::fromPayload($data->nested('endpoint')),
            statusEvidence: PrinterStatusEvidence::fromPayload($data->nested('status_evidence')),
        );
    }
}
