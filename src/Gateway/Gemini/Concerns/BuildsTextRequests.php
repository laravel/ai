<?php

namespace Laravel\Ai\Gateway\Gemini\Concerns;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\ProviderDocument;
use Laravel\Ai\Files\ProviderImage;
use Laravel\Ai\Gateway\Concerns\MapsToolResultAttachments;
use Laravel\Ai\Gateway\StepContext;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Providers\Provider;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\ToolChoice;

trait BuildsTextRequests
{
    use MapsToolResultAttachments;

    /**
     * The request keys Gemini expects beside the generation config rather than within it.
     *
     * @var array<int, string>
     */
    private const TOP_LEVEL_INTERACTION_KEYS = [
        'agent', 'agent_config', 'background', 'environment', 'labels',
        'previous_interaction_id', 'response_format', 'safety_settings',
        'service_tier', 'store', 'user_metadata', 'webhook_config',
    ];

    /**
     * Build the request body for the current text generation step.
     */
    protected function buildStepBody(
        Provider $provider,
        string $model,
        ?string $instructions,
        array $messages,
        array $tools,
        ?array $schema,
        ?TextGenerationOptions $options,
        StepContext $stepContext,
    ): array {
        if (! $previousInteractionId = $stepContext->continuationToken) {
            return $this->buildTextRequestBody($provider, $model, $instructions, $messages, $tools, $schema, $options);
        }

        return [
            ...$this->assembleRequestBody($model, $this->extractToolResultsInput($messages, $model), $instructions, $tools, $schema, $options, $provider),
            'previous_interaction_id' => $previousInteractionId,
        ];
    }

    /**
     * Extract function result steps from the trailing tool result message for a continuation request.
     */
    protected function extractToolResultsInput(array $messages, string $model): array
    {
        $lastMessage = end($messages);

        return $lastMessage instanceof ToolResultMessage
            ? $this->buildFunctionResultSteps($lastMessage->toolResults->all(), $model)
            : [];
    }

    /**
     * Determine if Gemini will retain the interaction described by the given request body.
     */
    protected function storesInteraction(array $body): bool
    {
        return $body['store'] === true;
    }

    /**
     * Build the request body for the Gemini Interactions API.
     */
    protected function buildTextRequestBody(
        Provider $provider,
        string $model,
        ?string $instructions,
        array $messages,
        array $tools,
        ?array $schema,
        ?TextGenerationOptions $options,
    ): array {
        $input = $this->mapMessagesToInput($messages, $model);

        return $this->assembleRequestBody($model, $input, $instructions, $tools, $schema, $options, $provider);
    }

    /**
     * Assemble the Gemini request body from the given components.
     */
    private function assembleRequestBody(
        string $model,
        array $input,
        ?string $instructions,
        array $tools,
        ?array $schema,
        ?TextGenerationOptions $options,
        Provider $provider,
    ): array {
        $body = [
            'model' => $model,
            'input' => $input,
            // Conversation history is replayed from our own store, so Gemini need not retain it...
            'store' => false,
        ];

        if (filled($instructions)) {
            $body['system_instruction'] = $instructions;
        }

        if (filled($tools)) {
            $body['tools'] = $this->mapTools($tools, $provider);
        }

        if (filled($schema)) {
            $body['response_format'] = [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => $this->buildResponseSchema($schema),
            ];
        }

        $generationConfig = Arr::whereNotNull([
            'max_output_tokens' => $options?->maxTokens,
            'temperature' => $options?->temperature,
            'top_p' => $options?->topP,
        ]);

        if ($options?->toolChoice instanceof ToolChoice) {
            $generationConfig['tool_choice'] = $this->toolChoiceConfig($options->toolChoice);
        }

        $providerOptions = $options?->providerOptions($provider->driver()) ?? [];

        foreach (['generation_config', 'generationConfig'] as $key) {
            if (is_array($providerOptions[$key] ?? null)) {
                $providerOptions = array_merge(
                    Arr::except($providerOptions, $key),
                    $providerOptions[$key],
                );
            }
        }

        foreach ($providerOptions as $key => $value) {
            if (in_array($snakeKey = Str::snake($key), self::TOP_LEVEL_INTERACTION_KEYS, true)) {
                $body[$snakeKey] = $value;
                unset($providerOptions[$key]);
            }
        }

        if (filled($providerOptions)) {
            $generationConfig = array_merge($generationConfig, $providerOptions);
        }

        if (filled($generationConfig)) {
            $body['generation_config'] = $generationConfig;
        }

        return $body;
    }

    /**
     * Build function result steps from tool results for the Gemini API.
     *
     * @param  array<ToolResult>  $toolResults
     */
    protected function buildFunctionResultSteps(array $toolResults, string $model): array
    {
        return array_values(array_map(fn ($result): array => array_filter([
            'type' => 'function_result',
            'name' => $result->name,
            'call_id' => $result->id,
            'result' => $result->attachments === [] || ! $this->takesFunctionResultFiles($model)
                ? [['type' => 'text', 'text' => $result->text()]]
                : $this->mapToolResultParts(
                    $result,
                    fn (string $text): array => ['type' => 'text', 'text' => $text],
                    $this->mapFunctionResultAttachment(...),
                ),
        ], fn ($value): bool => $value !== null), $toolResults));
    }

    /**
     * Determine whether the given model takes files in function results, which Gemini limits to Gemini 3 and later.
     */
    protected function takesFunctionResultFiles(string $model): bool
    {
        return preg_match('/gemini-[12][.-]/', $model) !== 1;
    }

    /**
     * Map a file a tool returned to a Gemini function result content block, sending a plain text document as text.
     */
    protected function mapFunctionResultAttachment(Image|Document $file): array
    {
        if ($file instanceof ProviderImage || $file instanceof ProviderDocument) {
            return $this->mapAttachment($file);
        }

        $mime = $file->mimeType();
        $type = strtolower(trim((string) strtok((string) $mime, ';')));

        if ($file instanceof Document && str_starts_with($type, 'text/') && $type !== 'text/csv') {
            $content = $file->content();

            if (! mb_check_encoding($content, 'UTF-8')) {
                throw new InvalidArgumentException('Gemini function results only take text documents encoded as UTF-8.');
            }

            return ['type' => 'text', 'text' => $content];
        }

        if ($file instanceof Image && ! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            throw new InvalidArgumentException('Gemini function results can\'t include ['.($mime ?? 'unknown').'] images.');
        }

        if ($file instanceof Document && ! $this->isFunctionResultDocumentType($mime)) {
            throw new InvalidArgumentException('Gemini function results can\'t include ['.($mime ?? 'unknown').'] documents.');
        }

        return $this->mapAttachment($file);
    }

    /**
     * Determine whether Gemini function results take documents of the given type: PDFs, CSV, and office documents.
     */
    protected function isFunctionResultDocumentType(?string $mime): bool
    {
        if ($mime === null || str_contains($mime, ';')) {
            return false;
        }

        return in_array($mime, [
            'application/pdf',
            'text/csv',
            'application/msword',
            'application/vnd.ms-excel',
            'application/vnd.ms-powerpoint',
        ], true)
            || str_starts_with($mime, 'application/vnd.openxmlformats-officedocument.')
            || str_starts_with($mime, 'application/vnd.oasis.opendocument.');
    }

    /**
     * Build the response schema for structured output.
     */
    protected function buildResponseSchema(array $schema): array
    {
        return (new ObjectSchema($schema))->toSchema();
    }

    /**
     * Map a tool choice to the Gemini tool choice configuration.
     */
    protected function toolChoiceConfig(ToolChoice $choice): string|array
    {
        return match ($choice->mode) {
            ToolChoice::auto => 'auto',
            ToolChoice::none => 'none',
            ToolChoice::required => 'any',
            ToolChoice::tool => [
                'allowed_tools' => [
                    'mode' => 'any',
                    'tools' => [$choice->toolName],
                ],
            ],
        };
    }
}
