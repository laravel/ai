<?php

namespace Laravel\Ai\Gateway\OpenAiCompatible\Concerns;

use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Ai\Contracts\Files\StorableFile;
use Laravel\Ai\Files\Audio;
use Laravel\Ai\Files\Base64Image;
use Laravel\Ai\Files\File;
use Laravel\Ai\Files\LocalImage;
use Laravel\Ai\Files\RemoteImage;
use Laravel\Ai\Files\StoredImage;

trait MapsAttachments
{
    /**
     * Map the given Laravel attachments to Chat Completions content parts.
     */
    protected function mapAttachments(Collection $attachments): array
    {
        return $attachments->map(function ($attachment): array {
            if (! $attachment instanceof File && ! $attachment instanceof UploadedFile) {
                throw new InvalidArgumentException(
                    'Unsupported attachment type ['.$attachment::class.']'
                );
            }

            return match (true) {
                $attachment instanceof Base64Image => [
                    'type' => 'image_url',
                    'image_url' => ['url' => 'data:'.$attachment->mime.';base64,'.$attachment->base64],
                ],
                $attachment instanceof RemoteImage => [
                    'type' => 'image_url',
                    'image_url' => ['url' => $attachment->url],
                ],
                $attachment instanceof LocalImage => [
                    'type' => 'image_url',
                    'image_url' => ['url' => 'data:'.($attachment->mimeType() ?? 'image/png').';base64,'.base64_encode(file_get_contents($attachment->path))],
                ],
                $attachment instanceof StoredImage => [
                    'type' => 'image_url',
                    'image_url' => ['url' => 'data:'.($attachment->mimeType() ?? 'image/png').';base64,'.base64_encode(
                        (string) Storage::disk($attachment->disk)->get($attachment->path)
                    )],
                ],
                $attachment instanceof Audio && $attachment instanceof StorableFile && $this->supportsAudioAttachments() => $this->mapAudio(
                    $attachment->content(), $attachment->mimeType()
                ),
                $attachment instanceof UploadedFile && $this->isImage($attachment) => [
                    'type' => 'image_url',
                    'image_url' => ['url' => 'data:'.$attachment->getClientMimeType().';base64,'.base64_encode($attachment->get())],
                ],
                $attachment instanceof UploadedFile && $this->isAudio($attachment) && $this->supportsAudioAttachments() => $this->mapAudio(
                    $attachment->get(), $attachment->getClientMimeType()
                ),
                default => throw new InvalidArgumentException(
                    Str::of(class_basename($this))->before('Gateway').' does not support document attachments. '.($this->supportsAudioAttachments()
                        ? 'Only image and audio attachments are supported.'
                        : 'Only image attachments are supported.')
                ),
            };
        })->all();
    }

    /**
     * Determine if the provider accepts audio attachments as input_audio content parts.
     */
    protected function supportsAudioAttachments(): bool
    {
        return true;
    }

    /**
     * Map raw audio content to a Chat Completions input_audio content part.
     */
    protected function mapAudio(string $content, ?string $mimeType): array
    {
        $mimeType = Str::of((string) $mimeType)->before(';')->trim()->lower()->value();

        if (! str_starts_with($mimeType, 'audio/')) {
            $mimeType = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($content);
        }

        return [
            'type' => 'input_audio',
            'input_audio' => [
                'data' => base64_encode($content),
                'format' => $this->audioFormat($mimeType),
            ],
        ];
    }

    /**
     * Map an audio MIME type to a Chat Completions input_audio format.
     *
     * @throws InvalidArgumentException if the MIME type is not an audio type.
     */
    protected function audioFormat(string $mimeType): string
    {
        return match ($mimeType) {
            'audio/mpeg', 'audio/mp3' => 'mp3',
            'audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave' => 'wav',
            'audio/mp4', 'audio/m4a', 'audio/x-m4a' => 'm4a',
            'audio/flac', 'audio/x-flac' => 'flac',
            'audio/aiff', 'audio/x-aiff' => 'aiff',
            default => str_starts_with($mimeType, 'audio/')
                ? Str::after($mimeType, '/')
                : throw new InvalidArgumentException("Unable to determine the audio format of [{$mimeType}] content."),
        };
    }

    /**
     * Determine if the given uploaded file is an image.
     */
    protected function isImage(UploadedFile $attachment): bool
    {
        return in_array($attachment->getClientMimeType(), [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp',
        ],
            true);
    }

    /**
     * Determine if the given uploaded file is an audio file.
     */
    protected function isAudio(UploadedFile $attachment): bool
    {
        return str_starts_with($attachment->getClientMimeType(), 'audio/');
    }
}
