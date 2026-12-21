<?php

declare(strict_types=1);

namespace CloudPrint\Platform;

use CloudPrint\Internal\Payload;
use CloudPrint\Printing\AgentStatus;
use DateTimeImmutable;

final readonly class ManagedAgent
{
    private function __construct(
        public string $id,
        public string $name,
        public AgentStatus $status,
        public ?string $agentInstanceId,
        public ?string $hostname,
        public ?string $version,
        public ?DateTimeImmutable $lastSeenAt,
        public ?DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $revokedAt,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            id: $data->string('agent_id'),
            name: $data->string('name'),
            status: $data->enum('status', AgentStatus::class),
            agentInstanceId: $data->has('agent_instance_id') ? $data->string('agent_instance_id') : null,
            hostname: $data->has('hostname') ? $data->string('hostname') : null,
            version: $data->has('version') ? $data->string('version') : null,
            lastSeenAt: $data->has('last_seen_at') ? $data->date('last_seen_at') : null,
            createdAt: $data->has('created_at') ? $data->date('created_at') : null,
            revokedAt: $data->has('revoked_at') ? $data->date('revoked_at') : null,
        );
    }
}
