<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Payload;

final readonly class AgentUpdate
{
    private function __construct(
        public UpdateStatus $status,
        public ?string $currentVersion,
        public ?string $latestVersion,
        public ?string $latestUpdateVersion,
        public ?string $latestCommit,
        public ?string $minimumSupportedVersion,
        public string $channel,
        public bool $required,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            status: $data->enum('status', UpdateStatus::class),
            currentVersion: $data->has('current_version') ? $data->string('current_version') : null,
            latestVersion: $data->has('latest_version') ? $data->string('latest_version') : null,
            latestUpdateVersion: $data->has('latest_update_version') ? $data->string('latest_update_version') : null,
            latestCommit: $data->has('latest_commit') ? $data->string('latest_commit') : null,
            minimumSupportedVersion: $data->has('minimum_supported_version')
                ? $data->string('minimum_supported_version')
                : null,
            channel: $data->string('channel'),
            required: $data->bool('required'),
        );
    }
}
