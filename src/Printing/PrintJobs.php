<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Api;
use CloudPrint\Page;

final readonly class PrintJobs
{
    private const PATH = '/api/v1/print-jobs';

    /** @internal */
    public function __construct(private Api $api)
    {
    }

    public function create(
        string $printerId,
        string $documentId,
        ?string $idempotencyKey = null,
        PrintOptions $options = new PrintOptions(),
    ): PrintJob {
        return PrintJob::fromPayload($this->api->post(self::PATH, [
            'printer_id' => $printerId,
            'document_id' => $documentId,
            ...$options->payload(),
        ], $idempotencyKey));
    }

    public function fromFile(
        string $printerId,
        string $file,
        ?string $idempotencyKey = null,
        PrintOptions $options = new PrintOptions(),
        ?RawLanguage $language = null,
    ): PrintJob {
        // A single request preserves document identity when a caller retries a print.
        $stream = Documents::openFile($file);
        try {
            $encoded = base64_encode($stream->getContents());
        } finally {
            $stream->close();
        }

        return $this->fromBase64($printerId, $encoded, $idempotencyKey, $options, basename($file), $language);
    }

    public function fromBase64(
        string $printerId,
        #[\SensitiveParameter] string $base64,
        ?string $idempotencyKey = null,
        PrintOptions $options = new PrintOptions(),
        ?string $filename = null,
        ?RawLanguage $language = null,
    ): PrintJob {
        return $this->submit(
            'from-base64',
            ['document_base64' => $base64],
            $printerId,
            $idempotencyKey,
            $options,
            $filename,
            $language,
        );
    }

    public function fromUrl(
        string $printerId,
        #[\SensitiveParameter] string $url,
        ?string $idempotencyKey = null,
        PrintOptions $options = new PrintOptions(),
        ?string $filename = null,
        ?RawLanguage $language = null,
    ): PrintJob {
        return $this->submit(
            'from-url',
            ['document_url' => $url],
            $printerId,
            $idempotencyKey,
            $options,
            $filename,
            $language,
        );
    }

    public function get(string $printJobId): PrintJob
    {
        return PrintJob::fromPayload($this->api->get(self::PATH . '/' . Api::segment($printJobId)));
    }

    /** @return \Generator<int, PrintJob> */
    public function all(?int $limit = null): \Generator
    {
        return Page::iterate(fn (?string $cursor): Page => $this->list($limit, $cursor));
    }

    /** @return Page<PrintJob> */
    public function list(?int $limit = null, ?string $cursor = null): Page
    {
        $response = $this->api->get(self::PATH, ['limit' => $limit, 'cursor' => $cursor]);

        return Page::fromPayload($response, 'print_jobs', PrintJob::fromPayload(...));
    }

    /** @param array<string, string> $source */
    private function submit(
        string $route,
        #[\SensitiveParameter] array $source,
        string $printerId,
        ?string $idempotencyKey,
        PrintOptions $options,
        ?string $filename,
        ?RawLanguage $language,
    ): PrintJob {
        $body = [
            ...$source,
            'printer_id' => $printerId,
            'document_format' => $language === null ? 'pdf' : 'raw',
            ...$options->payload(),
        ];
        if ($filename !== null) {
            $body['document_filename'] = $filename;
        }
        if ($language !== null) {
            $body['document_raw_language'] = $language->value;
        }

        return PrintJob::fromPayload($this->api->post(self::PATH . '/' . $route, $body, $idempotencyKey));
    }
}
