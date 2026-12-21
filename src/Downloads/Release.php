<?php

declare(strict_types=1);

namespace CloudPrint\Downloads;

use CloudPrint\Internal\Payload;
use DateTimeImmutable;

final readonly class Release
{
    /**
     * @param list<Installer> $installers
     */
    private function __construct(
        public string $version,
        public string $channel,
        public ?DateTimeImmutable $publishedAt,
        public array $installers,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            version: $data->string('version'),
            channel: $data->string('channel'),
            publishedAt: $data->has('published_at') ? $data->date('published_at') : null,
            installers: $data->map('installers', Installer::fromPayload(...)),
        );
    }
}
