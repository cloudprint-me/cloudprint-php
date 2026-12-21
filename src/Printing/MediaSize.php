<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Payload;

final readonly class MediaSize
{
    private function __construct(
        public float $widthMm,
        public float $heightMm,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            widthMm: $data->float('width_mm'),
            heightMm: $data->float('height_mm'),
        );
    }
}
