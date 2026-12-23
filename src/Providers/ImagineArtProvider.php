<?php

namespace Laravel\Ai\Providers;

use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Ai\Contracts\Gateway\ImageGateway;
use Laravel\Ai\Contracts\Providers\ImageProvider;
use Laravel\Ai\Gateway\ImagineArt\ImagineArtImageGateway;

class ImagineArtProvider extends Provider implements ImageProvider
{
    use Concerns\GeneratesImages;
    use Concerns\HasImageGateway;

    public function __construct(
        protected array $config,
        protected Dispatcher $events) {}

    /**
     * Get the provider's image gateway.
     */
    public function imageGateway(): ImageGateway
    {
        return $this->imageGateway ??= new ImagineArtImageGateway;
    }

    /**
     * Get the name of the default image model.
     */
    public function defaultImageModel(): string
    {
        return $this->config['models']['image']['default'] ?? 'imagineart-2.0';
    }

    /**
     * Get the default / normalized image options for the provider.
     */
    public function defaultImageOptions(?string $size = null, ?string $quality = null): array
    {
        return array_filter([
            'aspect_ratio' => match ($size) {
                '1024x1024' => '1:1',
                '1024x1536' => '2:3',
                '1536x1024' => '3:2',
                null => null,
                default => str_contains($size, ':') ? $size : null,
            },
        ]);
    }
}
