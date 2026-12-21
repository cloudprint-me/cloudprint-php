<?php

declare(strict_types=1);

namespace CloudPrint\Printing;

use CloudPrint\Internal\Api;
use GuzzleHttp\Psr7\MultipartStream;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;
use Psr\Http\Message\StreamInterface;

final readonly class Documents
{
    /** @internal */
    public function __construct(private Api $api)
    {
    }

    public function upload(string $file, ?RawLanguage $language = null): UploadedDocument
    {
        $stream = self::openFile($file);
        try {
            return $this->uploadStream($stream, basename($file), $language);
        } finally {
            $stream->close();
        }
    }

    public function uploadStream(
        #[\SensitiveParameter] StreamInterface $stream,
        string $filename,
        ?RawLanguage $language = null,
    ): UploadedDocument {
        if ($filename === '' || preg_match('~[\x00-\x1f"/\\\\]~', $filename)) {
            throw new InvalidArgumentException('Provide a filename without path components or quotes.');
        }
        if (!$stream->isReadable()) {
            throw new InvalidArgumentException('The document stream must be readable.');
        }
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $parts = [
            [
                'name' => 'file',
                'filename' => $filename,
                'contents' => $stream,
                'headers' => ['Content-Type' => $language === null ? 'application/pdf' : 'application/octet-stream'],
            ],
            ['name' => 'document_format', 'contents' => $language === null ? 'pdf' : 'raw'],
        ];
        if ($language !== null) {
            $parts[] = ['name' => 'document_raw_language', 'contents' => $language->value];
        }

        $body = new MultipartStream($parts);
        $response = $this->api->send(
            'POST',
            '/api/v1/documents',
            ['Content-Type' => 'multipart/form-data; boundary=' . $body->getBoundary()],
            $body,
        );

        return UploadedDocument::fromPayload($this->api->json($response));
    }

    /** @internal */
    public static function openFile(string $file): StreamInterface
    {
        if (str_contains($file, '://') || !is_file($file) || !is_readable($file)) {
            throw new InvalidArgumentException('Expected a readable local file.');
        }

        return Utils::streamFor(Utils::tryFopen($file, 'rb'));
    }
}
