<?php

declare(strict_types=1);

namespace CloudPrint\Downloads;

use CloudPrint\Internal\Payload;

final readonly class ReleaseCatalog
{
    /**
     * @param list<Release> $releases
     */
    private function __construct(
        public bool $available,
        public ?string $channel,
        public array $releases,
        public ?string $unavailableReason,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            available: $data->bool('available'),
            channel: $data->has('channel') ? $data->string('channel') : null,
            releases: $data->map('releases', Release::fromPayload(...)),
            unavailableReason: $data->has('unavailable_reason') ? $data->string('unavailable_reason') : null,
        );
    }
}
