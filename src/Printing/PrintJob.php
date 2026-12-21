<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Payload;
use DateTimeImmutable;

final readonly class PrintJob
{
    private function __construct(
        public string $id,
        public string $documentId,
        public string $documentMimeType,
        public DocumentFormat $documentFormat,
        public ?RawLanguage $documentRawLanguage,
        public string $printerId,
        public PrintJobStatus $status,
        public int $copies,
        public PrintIntent $intent,
        public ColorMode $colorMode,
        public DuplexMode $duplexMode,
        public ?float $mediaWidthMm,
        public ?float $mediaHeightMm,
        public ?int $dpi,
        public ScaleMode $scaleMode,
        public Orientation $orientation,
        public float $offsetXMm,
        public float $offsetYMm,
        public float $marginTopMm,
        public float $marginRightMm,
        public float $marginBottomMm,
        public float $marginLeftMm,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $reservedAt,
        public ?DateTimeImmutable $startedAt,
        public ?DateTimeImmutable $completedAt,
        public ?string $failureReason,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            id: $data->string('print_job_id'),
            documentId: $data->string('document_id'),
            documentMimeType: $data->string('document_mime_type'),
            documentFormat: $data->enum('document_format', DocumentFormat::class),
            documentRawLanguage: $data->has('document_raw_language')
                ? $data->enum('document_raw_language', RawLanguage::class)
                : null,
            printerId: $data->string('printer_id'),
            status: $data->enum('status', PrintJobStatus::class),
            copies: $data->int('copies'),
            intent: $data->enum('intent', PrintIntent::class),
            colorMode: $data->enum('color_mode', ColorMode::class),
            duplexMode: $data->enum('duplex_mode', DuplexMode::class),
            mediaWidthMm: $data->has('media_width_mm') ? $data->float('media_width_mm') : null,
            mediaHeightMm: $data->has('media_height_mm') ? $data->float('media_height_mm') : null,
            dpi: $data->has('dpi') ? $data->int('dpi') : null,
            scaleMode: $data->enum('scale_mode', ScaleMode::class),
            orientation: $data->enum('orientation', Orientation::class),
            offsetXMm: $data->float('offset_x_mm'),
            offsetYMm: $data->float('offset_y_mm'),
            marginTopMm: $data->float('margin_top_mm'),
            marginRightMm: $data->float('margin_right_mm'),
            marginBottomMm: $data->float('margin_bottom_mm'),
            marginLeftMm: $data->float('margin_left_mm'),
            createdAt: $data->date('created_at'),
            reservedAt: $data->has('reserved_at') ? $data->date('reserved_at') : null,
            startedAt: $data->has('started_at') ? $data->date('started_at') : null,
            completedAt: $data->has('completed_at') ? $data->date('completed_at') : null,
            failureReason: $data->has('failure_reason') ? $data->string('failure_reason') : null,
        );
    }
}
