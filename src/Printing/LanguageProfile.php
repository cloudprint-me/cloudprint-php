<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Payload;

final readonly class LanguageProfile
{
    /**
     * @param list<string> $supportedCommands
     * @param list<string> $compressionModes
     */
    private function __construct(
        public RawLanguage $language,
        public ?string $version,
        public array $supportedCommands,
        public ?int $maxBitmapWidthDots,
        public ?int $maxBitmapHeightDots,
        public array $compressionModes,
        public ?string $codepage,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            language: $data->enum('language', RawLanguage::class),
            version: $data->has('version') ? $data->string('version') : null,
            supportedCommands: $data->strings('supported_commands'),
            maxBitmapWidthDots: $data->has('max_bitmap_width_dots') ? $data->int('max_bitmap_width_dots') : null,
            maxBitmapHeightDots: $data->has('max_bitmap_height_dots') ? $data->int('max_bitmap_height_dots') : null,
            compressionModes: $data->strings('compression_modes'),
            codepage: $data->has('codepage') ? $data->string('codepage') : null,
        );
    }
}
