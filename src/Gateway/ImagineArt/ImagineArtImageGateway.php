<?php

namespace Laravel\Ai\Gateway\ImagineArt;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Laravel\Ai\Contracts\Gateway\ImageGateway;
use Laravel\Ai\Contracts\Providers\ImageProvider;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\RemoteImage;
use Laravel\Ai\Gateway\Concerns\HandlesFailoverErrors;
use Laravel\Ai\Responses\Data\GeneratedImage;
use Laravel\Ai\Responses\Data\ImageUsage;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\ImageResponse;
use RuntimeException;

class ImagineArtImageGateway implements ImageGateway
{
    use Concerns\CreatesImagineArtClient;
    use HandlesFailoverErrors;

    /**
     * Generate an image.
     *
     * @param  array<Image>  $attachments
     * @param  'low'|'medium'|'high'|null  $quality
     * @param  array<string, mixed>  $providerOptions
     */
    public function generateImage(
        ImageProvider $provider,
        string $model,
        string $prompt,
        array $attachments = [],
        ?string $size = null,
        ?string $quality = null,
        ?int $timeout = null,
        array $providerOptions = [],
    ): ImageResponse {
        $input = array_merge($provider->defaultImageOptions($size, $quality), $providerOptions, [
            'prompt' => $prompt,
        ]);

        if ($attachments !== []) {
            $input['image_urls'] = collect($attachments)->map(function (Image $attachment): string {
                if (! $attachment instanceof RemoteImage) {
                    throw new InvalidArgumentException(
                        'ImagineArt edit models take image URLs. Attach images with Image::fromUrl().'
                    );
                }

                return $attachment->url;
            })->all();
        }

        $deadline = time() + ($timeout ?? 600);
        $pollInterval = (int) ($provider->additionalConfiguration()['poll_interval'] ?? 3);

        $response = $this->withErrorHandling(
            $provider->name(),
            fn () => $this->client($provider, 30)->post('image/generate', [
                'model' => $model,
                'input' => $input,
            ])
        );

        $generation = $response->json('data') ?? [];

        while (! in_array($generation['status'] ?? null, ['completed', 'failed'], true)) {
            if (empty($generation['id'])) {
                throw new RuntimeException('ImagineArt did not return a generation ID.');
            }

            if (time() >= $deadline) {
                throw new RuntimeException(
                    "ImagineArt generation [{$generation['id']}] did not finish before the timeout."
                );
            }

            if ($pollInterval > 0) {
                sleep($pollInterval);
            }

            $response = $this->withErrorHandling(
                $provider->name(),
                fn () => $this->client($provider, 30)->get("generations/{$generation['id']}/status")
            );

            $generation = $response->json('data') ?? [];
        }

        if ($generation['status'] === 'failed') {
            $detail = $generation['error'] ?? 'no error detail returned';

            throw new RuntimeException(
                "ImagineArt generation [{$generation['id']}] failed: ".(is_string($detail) ? $detail : json_encode($detail))
            );
        }

        $images = collect($generation['images'] ?? [])
            ->map(fn ($image): ?string => is_string($image) ? $image : ($image['url'] ?? $image['image_url'] ?? null))
            ->filter()
            ->map(function (string $url): GeneratedImage {
                $download = Http::timeout(60)->get($url)->throw();

                return new GeneratedImage(
                    base64_encode($download->body()),
                    $download->header('Content-Type') ?: 'image/png',
                );
            });

        if ($images->isEmpty()) {
            throw new RuntimeException('ImagineArt completed the generation without returning any images.');
        }

        return (new ImageResponse(
            $images,
            new ImageUsage,
            new Meta($provider->name(), $model),
        ))->withRawResponse($response);
    }
}
