<?php

namespace Laravel\Ai\Gateway\LaravelCloud;

use Illuminate\Support\Collection;
use InvalidArgumentException;
use Laravel\Ai\Contracts\Gateway\EmbeddingGateway;
use Laravel\Ai\Contracts\Providers\EmbeddingProvider;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Files\ProviderDocument;
use Laravel\Ai\Files\ProviderImage;
use Laravel\Ai\Files\RemoteDocument;
use Laravel\Ai\Files\RemoteImage;
use Laravel\Ai\Gateway\OpenResponses\OpenResponsesGateway;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Providers\Provider;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Usage;
use Laravel\Ai\Responses\EmbeddingsResponse;

class LaravelCloudOpenResponsesGateway extends OpenResponsesGateway implements EmbeddingGateway
{
    use Concerns\HandlesLaravelCloudErrors;
    use Concerns\ResolvesLaravelCloudUrl;

    /**
     * {@inheritdoc}
     */
    public function generateEmbeddings(
        EmbeddingProvider $provider,
        string $model,
        array $inputs,
        int $dimensions,
        int $timeout = 30,
        array $providerOptions = [],
    ): EmbeddingsResponse {
        $response = $this->withErrorHandling(
            $provider->name(),
            fn () => $this->client($provider, $timeout)->post('embeddings', array_merge($providerOptions, [
                'model' => $model,
                'input' => $inputs,
                'dimensions' => $dimensions,
            ])),
        );

        $data = $response->json();

        return (new EmbeddingsResponse(
            (new Collection($data['data'] ?? []))->sortBy('index')->pluck('embedding')->values()->all(),
            new Usage($data['usage']['prompt_tokens'] ?? 0),
            new Meta($provider->name(), $model),
        ))->withRawResponse($response);
    }

    /**
     * Get the base URL for the gateway's Open Responses endpoint.
     */
    protected function baseUrl(Provider $provider): string
    {
        return $this->gatewayUrl($provider).'/v1/openai/v1';
    }

    /**
     * Determine if the gateway should receive full conversation history, which it always does since it does not store responses.
     */
    protected function isStateless(Provider $provider): bool
    {
        return true;
    }

    /**
     * Resolve the Open Responses options, overridden by the options set for the Laravel provider itself.
     *
     * @return array<string, mixed>|null
     */
    protected function resolveProviderOptions(?TextGenerationOptions $options, Provider $provider): ?array
    {
        if (! $options instanceof TextGenerationOptions) {
            return null;
        }

        return [
            ...($options->providerOptions(Lab::OpenResponses) ?? []),
            ...($options->providerOptions(Lab::LaravelCloud) ?? []),
        ];
    }

    /**
     * Map the given attachments, rejecting provider files and remote URLs.
     */
    protected function mapAttachments(Collection $attachments, Provider $provider): array
    {
        $attachments->each(function ($attachment): void {
            if ($attachment instanceof ProviderImage || $attachment instanceof ProviderDocument) {
                throw new InvalidArgumentException('The Laravel Cloud AI gateway does not support provider file IDs. Attach the file contents instead.');
            }

            if ($attachment instanceof RemoteImage || $attachment instanceof RemoteDocument) {
                throw new InvalidArgumentException('The Laravel Cloud AI gateway does not support remote file URLs. Attach the file contents instead.');
            }
        });

        return parent::mapAttachments($attachments, $provider);
    }

    /**
     * Map an assistant message, replaying only the state an Open Responses model produced.
     */
    protected function mapAssistantMessage(AssistantMessage|Message $message, array &$input, Provider $provider): void
    {
        if ($message instanceof AssistantMessage
            && filled($message->replayBlocks)
            && ! LaravelCloudGateway::hasOnlyOpenResponsesItems($message->replayBlocks)) {
            $message = new AssistantMessage($message->content, $message->toolCalls);
        }

        parent::mapAssistantMessage($message, $input, $provider);
    }
}
