<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Payload;

final readonly class UploadedDocument
{
    private function __construct(
        public string $id,
        public string $originalFilename,
        public string $mimeType,
        public DocumentFormat $documentFormat,
        public ?RawLanguage $documentRawLanguage,
        public int $sizeBytes,
    ) {
    }

    /** @internal */
    public static function fromPayload(Payload $data): self
    {
        return new self(
            id: $data->string('document_id'),
            originalFilename: $data->string('original_filename'),
            mimeType: $data->string('mime_type'),
            documentFormat: $data->enum('document_format', DocumentFormat::class),
            documentRawLanguage: $data->has('document_raw_language')
                ? $data->enum('document_raw_language', RawLanguage::class)
                : null,
            sizeBytes: $data->int('size_bytes'),
        );
    }
}
