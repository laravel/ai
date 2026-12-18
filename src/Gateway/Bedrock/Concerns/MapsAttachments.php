<?php

namespace Laravel\Ai\Gateway\Bedrock\Concerns;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Laravel\Ai\Files\Base64Document;
use Laravel\Ai\Files\Base64Image;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\File;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\LocalDocument;
use Laravel\Ai\Files\LocalImage;
use Laravel\Ai\Files\ProviderDocument;
use Laravel\Ai\Files\ProviderImage;
use Laravel\Ai\Files\RemoteDocument;
use Laravel\Ai\Files\RemoteImage;
use Laravel\Ai\Files\S3Document;
use Laravel\Ai\Files\StoredDocument;
use Laravel\Ai\Files\StoredImage;

trait MapsAttachments
{
    /**
     * Map the given Laravel attachments to Bedrock content blocks.
     */
    protected function mapAttachments(Collection $attachments): array
    {
        return $attachments->map(fn (File|UploadedFile $attachment) => match (true) {
            $attachment instanceof Base64Document,
            $attachment instanceof LocalDocument,
            $attachment instanceof S3Document,
            $attachment instanceof StoredDocument => $this->buildDocumentBlock($attachment),
            $attachment instanceof Base64Image => $this->buildImageBlock($attachment, $attachment->content()),
            $attachment instanceof LocalImage => $this->buildImageBlock($attachment, file_get_contents($attachment->path)),
            $attachment instanceof StoredImage => $this->buildImageBlock(
                $attachment,
                Storage::disk($attachment->disk)->get($attachment->path),
            ),
            $attachment instanceof RemoteDocument,
            $attachment instanceof RemoteImage => throw new InvalidArgumentException(
                'Remote attachments are not supported by Bedrock; download the file and pass it as a Base64, Local, or Stored attachment.'
            ),
            $attachment instanceof ProviderDocument,
            $attachment instanceof ProviderImage => throw new InvalidArgumentException(
                'Provider-stored attachments are not supported by Bedrock.'
            ),
            default => throw new InvalidArgumentException('Unsupported attachment type ['.$attachment::class.'].'),
        })->all();
    }

    /**
     * Build a Bedrock document content block.
     */
    protected function buildDocumentBlock(Document $document): array
    {
        $source = match (true) {
            $document instanceof S3Document => [
                's3Location' => array_filter([
                    'uri' => $document->url,
                    'bucketOwner' => $document->bucketOwner,
                ]),
            ],
            default => ['bytes' => $document->content()],
        };

        return [
            'document' => array_filter([
                'format' => $this->getDocumentFormat($document),
                'name' => $this->getDocumentName($document),
                'source' => $source,
            ]),
        ];
    }

    /**
     * Build a Bedrock image content block.
     */
    protected function buildImageBlock(Image $image, string $bytes): array
    {
        return [
            'image' => [
                'format' => $this->getImageFormat($image),
                'source' => [
                    'bytes' => $bytes,
                ],
            ],
        ];
    }

    /**
     * Map a Document's MIME type to a Bedrock document format.
     */
    protected function getDocumentFormat(Document $document): ?string
    {
        $mime = strtolower(trim(strtok($document->mimeType() ?? '', ';')));

        if ($mime === '' || $mime === '0') {
            return null;
        }

        return match ($mime) {
            'application/pdf' => 'pdf',
            'text/csv' => 'csv',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'text/html' => 'html',
            'text/markdown', 'text/x-markdown' => 'md',
            'text/plain' => 'txt',
            default => null,
        };
    }

    /**
     * Build a document name from Bedrock's allowed characters, at most 200 long.
     */
    protected function getDocumentName(Document $document): string
    {
        $name = $document->name() ?? 'document';
        $name = pathinfo($name, PATHINFO_FILENAME) ?: $name;
        $name = preg_replace('/[^A-Za-z0-9\-\(\)\[\] ]+/', '-', $name);

        return rtrim(substr(trim((string) preg_replace('/\s+/', ' ', (string) $name)), 0, 200)) ?: 'document';
    }

    /**
     * Number every repeat of a document name in message order ("report", "report (2)"), as Bedrock rejects duplicates.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array<string, mixed>>
     */
    protected function ensureUniqueDocumentNames(array $messages): array
    {
        $used = [];

        foreach ($messages as $m => $message) {
            foreach ($message['content'] ?? [] as $b => $block) {
                if (isset($block['document']['name'])) {
                    $messages[$m]['content'][$b]['document']['name'] = $this->uniqueDocumentName($block['document']['name'], $used);
                }

                foreach ($block['toolResult']['content'] ?? [] as $c => $part) {
                    if (isset($part['document']['name'])) {
                        $messages[$m]['content'][$b]['toolResult']['content'][$c]['document']['name'] = $this->uniqueDocumentName($part['document']['name'], $used);
                    }
                }
            }
        }

        return $messages;
    }

    /**
     * Number the given document name past every name already used, and mark the result as used.
     *
     * @param  array<string, true>  $used
     */
    protected function uniqueDocumentName(string $base, array &$used): string
    {
        $name = $base;

        for ($suffix = 2; isset($used[strtolower($name)]); $suffix++) {
            $name = rtrim(substr($base, 0, 200 - strlen(" ({$suffix})")))." ({$suffix})";
        }

        $used[strtolower($name)] = true;

        return $name;
    }

    /**
     * Map an Image's MIME type to a Bedrock image format.
     *
     * Bedrock supports JPEG, PNG, GIF, and WebP images.
     *
     * @throws InvalidArgumentException if the MIME type cannot be determined or is unsupported.
     */
    protected function getImageFormat(Image $image): string
    {
        $mime = $image->mimeType();

        if (! $mime) {
            throw new InvalidArgumentException('Unable to determine MIME type for image ['.$image->name().'].');
        }

        return match (strtolower(trim($mime))) {
            'image/jpeg', 'image/jpg' => 'jpeg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            default => throw new InvalidArgumentException('Unsupported image MIME type ['.$mime.'].'),
        };
    }
}
