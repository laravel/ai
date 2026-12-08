<?php

namespace Laravel\Ai\Gateway\Anthropic\Concerns;

use Illuminate\Support\Arr;
use InvalidArgumentException;
use Laravel\Ai\Attributes\CacheInstructions;
use Laravel\Ai\Attributes\CacheMessages;
use Laravel\Ai\Attributes\CacheToolDefinitions;
use Laravel\Ai\Gateway\Anthropic\AnthropicSchemaSanitizer;
use Laravel\Ai\Gateway\StepContext;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Providers\Provider;
use Laravel\Ai\ToolChoice;

trait BuildsTextRequests
{
    /**
     * Build the request body for the Anthropic Messages API.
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
        $body = [
            'model' => $model,
            'messages' => $this->mapMessages($messages),
            'max_tokens' => $options?->maxTokens ?? 64_000,
        ];

        $providerOptions = $this->resolveProviderOptions($options, $provider) ?? [];

        if (filled($instructions)) {
            $body['system'] = $instructions;
        }

        $mappedTools = filled($tools) ? $this->mapTools($tools, $provider) : [];

        if (filled($schema) && $this->supportsNativeStructuredOutput($provider)) {
            $body['output_config'] = [
                'format' => [
                    'type' => 'json_schema',
                    'schema' => AnthropicSchemaSanitizer::sanitize(
                        (new ObjectSchema($schema))->toSchema()
                    ),
                ],
            ];

            if (filled($mappedTools)) {
                $body['tools'] = $mappedTools;
                $body['tool_choice'] = $this->resolveToolChoice(null, $tools, $providerOptions, $options?->toolChoice);
            }
        } else {
            if (filled($schema)) {
                $mappedTools[] = $this->buildStructuredOutputTool($schema);
            }

            if (filled($mappedTools)) {
                $body['tools'] = $mappedTools;
                $body['tool_choice'] = $this->resolveToolChoice($schema, $tools, $providerOptions, $options?->toolChoice);
            }
        }

        if ($this->supportsSamplingParameters($model)) {
            $body = array_merge($body, Arr::whereNotNull([
                'temperature' => $options?->temperature,
                'top_p' => $options?->temperature === null ? $options?->topP : null,
            ]));
        }

        if (isset($body['output_config'], $providerOptions['output_config'])) {
            $providerOptions['output_config'] = array_merge($body['output_config'], $providerOptions['output_config']);
        }

        return $this->applyPromptCacheBreakpoints(array_merge($body, $providerOptions), $options);
    }

    /**
     * Resolve the provider options the agent and prompt set for this provider.
     *
     * @return array<string, mixed>|null
     */
    protected function resolveProviderOptions(?TextGenerationOptions $options, Provider $provider): ?array
    {
        return $options?->providerOptions($provider->driver());
    }

    /**
     * Run the step in the code execution container the previous step used.
     */
    protected function withContainer(array $body, StepContext $stepContext): array
    {
        if (blank($stepContext->continuationToken)) {
            return $body;
        }

        if (is_array($body['container'] ?? null)) {
            $body['container']['id'] ??= $stepContext->continuationToken;
        } else {
            $body['container'] ??= $stepContext->continuationToken;
        }

        return $body;
    }

    /**
     * Stream each function tool's input as Claude writes it, rather than once each parameter is complete.
     */
    protected function withEagerInputStreaming(array $body): array
    {
        foreach ($body['tools'] ?? [] as $index => $tool) {
            if (! isset($tool['type'])) {
                $body['tools'][$index]['eager_input_streaming'] = true;
            }
        }

        return $body;
    }

    /**
     * Stamp the requested cache breakpoints onto the final request body.
     */
    protected function applyPromptCacheBreakpoints(array $body, ?TextGenerationOptions $options): array
    {
        $this->ensureValidPromptCacheOrder($body, $options);

        if (($cacheMessages = $this->messagesCache($body, $options)) instanceof CacheMessages) {
            $body['cache_control'] = $this->cacheControl($cacheMessages->ttl);
        }

        if (isset($body['system']) && $options?->cacheInstructions instanceof CacheInstructions) {
            $system = is_string($body['system'])
                ? [['type' => 'text', 'text' => $body['system']]]
                : $body['system'];

            $system[array_key_last($system)]['cache_control'] = $this->cacheControl($options->cacheInstructions->ttl);

            $body['system'] = $system;
        }

        if (isset($body['tools']) && $options?->cacheToolDefinitions instanceof CacheToolDefinitions) {
            $index = array_key_last(array_filter($body['tools'], fn (array $tool): bool => ! ($tool['defer_loading'] ?? false)));

            $body['tools'][$index]['cache_control'] = $this->cacheControl($options->cacheToolDefinitions->ttl);
        }

        return $body;
    }

    /**
     * Ensure longer-lived cache breakpoints precede shorter-lived breakpoints.
     */
    protected function ensureValidPromptCacheOrder(array $body, ?TextGenerationOptions $options): void
    {
        if ($options?->cacheInstructions?->ttl === '1h'
            && $options->cacheToolDefinitions instanceof CacheToolDefinitions
            && $options->cacheToolDefinitions->ttl !== '1h') {
            throw new InvalidArgumentException('A one-hour instructions cache requires the tool definitions cache to also use a one-hour TTL.');
        }

        if (! $this->hasShortLivedCacheBreakpoint($options)) {
            return;
        }

        if ($this->messagesCache($body, $options)?->ttl === '1h') {
            throw new InvalidArgumentException('A one-hour messages cache requires the instructions and tool definitions caches to also use a one-hour TTL.');
        }

        if (($body['cache_control']['ttl'] ?? null) === '1h') {
            throw new InvalidArgumentException('A one-hour automatic cache requires all explicit cache breakpoints to also use a one-hour TTL.');
        }
    }

    /**
     * Determine if the instructions or tool definitions cache uses a TTL shorter than one hour.
     */
    protected function hasShortLivedCacheBreakpoint(?TextGenerationOptions $options): bool
    {
        return ($options?->cacheInstructions instanceof CacheInstructions && $options->cacheInstructions->ttl !== '1h')
            || ($options?->cacheToolDefinitions instanceof CacheToolDefinitions && $options->cacheToolDefinitions->ttl !== '1h');
    }

    /**
     * Get the messages cache, unless a top-level cache control from provider options replaces it.
     */
    protected function messagesCache(array $body, ?TextGenerationOptions $options): ?CacheMessages
    {
        return isset($body['cache_control']) ? null : $options?->cacheMessages;
    }

    /**
     * Build the cache control block for the given TTL.
     *
     * @return array<string, string>
     */
    protected function cacheControl(?string $ttl): array
    {
        return array_filter(['type' => 'ephemeral', 'ttl' => $ttl]);
    }

    /**
     * Determine if the model accepts temperature and top_p.
     */
    protected function supportsSamplingParameters(string $model): bool
    {
        return (bool) preg_match('/^claude-(3-|(opus|sonnet|haiku)-4(-[0-6])?(-\d{8})?$)/', $model);
    }

    /**
     * Determine the tool_choice strategy for the request.
     */
    protected function resolveToolChoice(?array $schema, array $tools, array $providerOptions, ?ToolChoice $toolChoice = null): array
    {
        $thinking = isset($providerOptions['thinking']);

        if (filled($schema)) {
            if ($thinking) {
                return ['type' => 'auto'];
            }

            return filled($tools)
                ? ['type' => 'any']
                : ['type' => 'tool', 'name' => 'output_structured_data'];
        }

        if (! $toolChoice instanceof ToolChoice) {
            return ['type' => 'auto'];
        }

        if ($thinking && in_array($toolChoice->mode, [ToolChoice::required, ToolChoice::tool], true)) {
            throw new InvalidArgumentException(
                'Anthropic cannot force tool use while extended thinking is enabled. Use ToolChoice::auto or ToolChoice::none, or disable thinking.'
            );
        }

        return match ($toolChoice->mode) {
            ToolChoice::auto => ['type' => 'auto'],
            ToolChoice::none => ['type' => 'none'],
            ToolChoice::required => ['type' => 'any'],
            ToolChoice::tool => ['type' => 'tool', 'name' => $toolChoice->toolName],
        };
    }

    /**
     * Determine if the provider supports native structured output via output_config.
     */
    protected function supportsNativeStructuredOutput(Provider $provider): bool
    {
        $config = $provider->additionalConfiguration();

        if (array_key_exists('use_native_structured_output', $config)) {
            return (bool) $config['use_native_structured_output'];
        }

        return true;
    }

    /**
     * Build the synthetic tool definition for structured output.
     */
    protected function buildStructuredOutputTool(array $schema): array
    {
        $schemaArray = (new ObjectSchema($schema))->toSchema();

        return [
            'name' => 'output_structured_data',
            'description' => 'Output the structured data matching the required schema.',
            'input_schema' => [
                'type' => 'object',
                'properties' => (object) ($schemaArray['properties'] ?? []),
                'required' => $schemaArray['required'] ?? [],
            ],
        ];
    }
}
