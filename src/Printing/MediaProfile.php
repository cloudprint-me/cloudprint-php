<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Payload;

final readonly class MediaProfile
{
    private function __construct(
        public float $widthMm,
        public float $heightMm,
        public int $dpi,
        public Orientation $orientation,
        public ?string $feedType,
        public ?int $darkness,
        public ?int $speed,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            widthMm: $data->float('width_mm'),
            heightMm: $data->float('height_mm'),
            dpi: $data->int('dpi'),
            orientation: $data->enum('orientation', Orientation::class),
            feedType: $data->has('feed_type') ? $data->string('feed_type') : null,
            darkness: $data->has('darkness') ? $data->int('darkness') : null,
            speed: $data->has('speed') ? $data->int('speed') : null,
        );
    }
}
