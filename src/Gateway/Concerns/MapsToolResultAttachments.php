<?php

namespace Laravel\Ai\Gateway\Concerns;

use Closure;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\LocalDocument;
use Laravel\Ai\Files\LocalImage;
use Laravel\Ai\Files\ProviderImage;
use Laravel\Ai\Files\RemoteImage;
use Laravel\Ai\Files\StoredDocument;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Responses\Data\ToolResult;
use RuntimeException;

trait MapsToolResultAttachments
{
    /**
     * Map a tool result to its text part followed by a part per file, noting each file the provider can't receive.
     *
     * @param  Closure(string): array  $text
     * @param  Closure(Image|Document): array  $attachment
     * @return array<int, array>
     */
    protected function mapToolResultParts(ToolResult $toolResult, Closure $text, Closure $attachment): array
    {
        $parts = [];
        $notes = [];

        foreach ($toolResult->attachments as $file) {
            try {
                $this->ensureToolResultFileExists($file);

                $parts[] = $attachment($file);
            } catch (InvalidArgumentException) {
                $notes[] = $toolResult->attachmentNote($file);
            } catch (RuntimeException|HttpClientException $e) {
                // A stored conversation replays its files every turn, so one that has since gone missing must not fail the turn...
                report($e);

                $notes[] = $toolResult->attachmentNote($file);
            }
        }

        $body = implode("\n", array_filter(
            [$toolResult->resultText(), ...$notes],
            fn (string $value) => $value !== '',
        ));

        return [...($body === '' ? [] : [$text($body)]), ...$parts];
    }

    /**
     * Throw for a local or stored file that no longer exists, since gateways read their paths directly.
     */
    protected function ensureToolResultFileExists(Image|Document $file): void
    {
        if (($file instanceof LocalImage || $file instanceof LocalDocument) && ! is_file($file->path)) {
            throw new RuntimeException("File does not exist at path [{$file->path}].");
        }

        if (($file instanceof StoredImage || $file instanceof StoredDocument) && ! Storage::disk($file->disk)->exists($file->path)) {
            throw new RuntimeException("File [{$file->path}] does not exist on disk [{$file->disk}].");
        }
    }

    /**
     * Throw for an image the provider can't take in tool results; an image sent by reference is only checked when it declares a type.
     *
     * @param  list<string>  $mimeTypes
     */
    protected function ensureToolResultImageType(Image|Document $file, array $mimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp']): void
    {
        if (! $file instanceof Image) {
            return;
        }

        $isReference = $file instanceof RemoteImage || $file instanceof ProviderImage;
        $mime = $isReference ? $file->mime : $file->mimeType();

        if ($isReference && $mime === null) {
            return;
        }

        if (! in_array($mime, $mimeTypes, true)) {
            throw new InvalidArgumentException('Images in tool results can\'t be ['.($mime ?? 'unknown').'].');
        }
    }
}
