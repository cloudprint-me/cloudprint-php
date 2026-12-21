<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Payload;
use DateTimeImmutable;

final readonly class Agent
{
    private function __construct(
        public string $id,
        public string $name,
        public AgentStatus $status,
        public ?string $agentInstanceId,
        public ?string $hostname,
        public ?string $version,
        public string $buildFlavor,
        public AgentUpdate $update,
        public ?DateTimeImmutable $lastSeenAt,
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
            buildFlavor: $data->string('build_flavor'),
            update: AgentUpdate::fromPayload($data->nested('update')),
            lastSeenAt: $data->has('last_seen_at') ? $data->date('last_seen_at') : null,
        );
    }
}
