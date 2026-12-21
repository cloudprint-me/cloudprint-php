<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Payload;

final readonly class PrinterCapabilities
{
    /**
     * @param list<LanguageProfile> $languageProfiles
     * @param list<int> $supportedDpi
     * @param list<MediaSize> $supportedMediaSizes
     * @param list<string> $supportedFeedTypes
     */
    private function __construct(
        public string $backend,
        public array $languageProfiles,
        public bool $supportsCustomMedia,
        public bool $supportsOrientation,
        public bool $supportsCopies,
        public bool $supportsDuplex,
        public bool $supportsColor,
        public bool $supportsScaling,
        public bool $supportsOffsets,
        public bool $supportsPrintableArea,
        public array $supportedDpi,
        public array $supportedMediaSizes,
        public array $supportedFeedTypes,
        public ?int $darknessMin,
        public ?int $darknessMax,
        public ?int $speedMin,
        public ?int $speedMax,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            backend: $data->string('backend'),
            languageProfiles: $data->map('language_profiles', LanguageProfile::fromPayload(...)),
            supportsCustomMedia: $data->bool('supports_custom_media'),
            supportsOrientation: $data->bool('supports_orientation'),
            supportsCopies: $data->bool('supports_copies'),
            supportsDuplex: $data->bool('supports_duplex'),
            supportsColor: $data->bool('supports_color'),
            supportsScaling: $data->bool('supports_scaling'),
            supportsOffsets: $data->bool('supports_offsets'),
            supportsPrintableArea: $data->bool('supports_printable_area'),
            supportedDpi: $data->ints('supported_dpi'),
            supportedMediaSizes: $data->map('supported_media_sizes', MediaSize::fromPayload(...)),
            supportedFeedTypes: $data->strings('supported_feed_types'),
            darknessMin: $data->has('darkness_min') ? $data->int('darkness_min') : null,
            darknessMax: $data->has('darkness_max') ? $data->int('darkness_max') : null,
            speedMin: $data->has('speed_min') ? $data->int('speed_min') : null,
            speedMax: $data->has('speed_max') ? $data->int('speed_max') : null,
        );
    }
}
