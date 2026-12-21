<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Payload;

final readonly class PrinterStatusEvidence
{
    /**
     * @param list<string> $reasons
     */
    private function __construct(
        public string $source,
        public array $reasons,
        public ?bool $acceptingJobs,
        public ?int $queuedJobs,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            source: $data->string('source'),
            reasons: $data->strings('reasons'),
            acceptingJobs: $data->has('accepting_jobs') ? $data->bool('accepting_jobs') : null,
            queuedJobs: $data->has('queued_jobs') ? $data->int('queued_jobs') : null,
        );
    }
}
