<?php

declare(strict_types=1);

namespace CloudPrint\Downloads;

use CloudPrint\Internal\Payload;

final readonly class Installer
{
    private function __construct(
        public string $filename,
        public string $platform,
        public string $architecture,
        public string $format,
        public int $sizeBytes,
        public string $sha256,
        public ?bool $supportsBrowserLaunch,
        public ?bool $compatibilityAlias,
        public string $downloadUrl,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            filename: $data->string('filename'),
            platform: $data->string('platform'),
            architecture: $data->string('architecture'),
            format: $data->string('format'),
            sizeBytes: $data->int('size_bytes'),
            sha256: $data->string('sha256'),
            supportsBrowserLaunch: $data->has('supports_browser_launch')
                ? $data->bool('supports_browser_launch')
                : null,
            compatibilityAlias: $data->has('compatibility_alias') ? $data->bool('compatibility_alias') : null,
            downloadUrl: $data->string('download_url'),
        );
    }
}
