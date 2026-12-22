<?php

namespace Laravel\Ai\Gateway\LaravelCloud;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\UploadedFile;
use Laravel\Ai\Contracts\Gateway\ClassificationGateway;
use Laravel\Ai\Contracts\Providers\ClassificationProvider;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Files\File;
use Laravel\Ai\Gateway\Concerns\AnswersQuestions;
use Laravel\Ai\Gateway\Concerns\CreatesClient;
use Laravel\Ai\Gateway\Concerns\HandlesFailoverErrors;
use Laravel\Ai\Gateway\Concerns\ResolvesInlineImages;

class LaravelCloudClassificationGateway implements ClassificationGateway
{
    use AnswersQuestions;
    use Concerns\HandlesLaravelCloudErrors {
        Concerns\HandlesLaravelCloudErrors::isInvalidApiKey insteadof HandlesFailoverErrors;
        Concerns\HandlesLaravelCloudErrors::overloadedStatusCodes insteadof HandlesFailoverErrors;
    }
    use Concerns\ResolvesLaravelCloudUrl;
    use CreatesClient;
    use HandlesFailoverErrors;
    use ResolvesInlineImages;

    /**
     * Build the request payload, sending image attachments before the state and naming each named image in the state.
     *
     * @param  string|array<string, mixed>  $state
     * @param  array<int|string, File|UploadedFile>  $attachments
     */
    protected function payload(string $model, string|array $state, array $questions, array $attachments): array
    {
        $labels = [];

        foreach (array_keys($attachments) as $index => $name) {
            if (is_string($name)) {
                $labels[] = 'Image '.($index + 1).": {$name}";
            }
        }

        $payload = [
            'model' => $model,
            'state' => $labels === [] ? $state : [...(is_array($state) && array_is_list($state) ? $state : [$state]), ...$labels],
            'questions' => array_map($this->mapQuestion(...), $questions),
        ];

        if ($attachments !== []) {
            $payload['images'] = array_values(array_map($this->mapImage(...), $attachments));
        }

        return $payload;
    }

    /**
     * Map an image to a base64 Clef image.
     */
    protected function mapImage(File|UploadedFile $attachment): array
    {
        [$image, $content, $mime] = $this->resolveInlineImage($attachment, 'Laravel Cloud decisions', [
            'image/jpeg' => 'JPEG', 'image/png' => 'PNG', 'image/webp' => 'WebP',
        ]);

        return array_merge($image->providerOptions(Lab::LaravelCloud), [
            'content_type' => $mime,
            'base64' => base64_encode($content),
        ]);
    }

    /**
     * Get the path of the endpoint that answers questions.
     */
    protected function classificationEndpoint(): string
    {
        return 'v1/cloudflare/v1/evaluate';
    }

    /**
     * Get an HTTP client for the gateway.
     */
    protected function client(ClassificationProvider $provider, int $timeout = 30): PendingRequest
    {
        $key = $provider->providerCredentials()['key'] ?? null;

        return $this->createClient(
            $this->gatewayUrl($provider),
            filled($key) ? ['Authorization' => 'Bearer '.$key] : [],
            $provider->additionalConfiguration()['headers'] ?? [],
            $timeout,
        );
    }
}
