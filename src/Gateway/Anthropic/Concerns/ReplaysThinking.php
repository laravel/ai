<?php

namespace Laravel\Ai\Gateway\Anthropic\Concerns;

use Illuminate\Support\Arr;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Providers\Provider;
use Laravel\Ai\Responses\Data\ToolCall;
use stdClass;

trait ReplaysThinking
{
    /**
     * Replay the thinking stored on earlier tool calls while the request before it is unchanged, and fingerprint the request.
     *
     * @param  array<int, Message>  $messages
     * @return array{0: array<string, mixed>, 1: string}
     */
    protected function replayStoredThinking(array $body, array $messages, Provider $provider): array
    {
        $stored = collect($messages)
            ->filter(fn (mixed $message): bool => $message instanceof AssistantMessage && blank($message->replayBlocks))
            ->map(fn (AssistantMessage $message): ?ToolCall => $message->toolCalls->first())
            ->filter(fn (?ToolCall $toolCall): bool => filled($toolCall?->thinkingBlocks))
            ->keyBy('id');

        // Anthropic binds a thinking block to the system prompt, the tools and every earlier message...
        $hash = hash_init('xxh128');

        hash_update($hash, $this->canonicalJson([$provider->name(), $body['system'] ?? null, $body['tools'] ?? null]));

        foreach ($body['messages'] as $index => $message) {
            $toolCall = $stored->get(collect($message['content'])->firstWhere('type', 'tool_use')['id'] ?? '');

            if ($toolCall !== null && $toolCall->thinkingFingerprint === hash_final(hash_copy($hash))) {
                $message['content'] = [...$toolCall->thinkingBlocks, ...$message['content']];
            }

            hash_update($hash, $this->canonicalJson($body['messages'][$index] = $message));
        }

        return [$body, hash_final($hash)];
    }

    /**
     * Keep the thinking the step led with on its first tool call, with the fingerprint of the request it answered.
     */
    protected function rememberThinking(StepResponse $response, string $fingerprint): StepResponse
    {
        $thinking = collect($response->replayBlocks)
            ->takeWhile(fn (array $block): bool => in_array($block['type'] ?? '', ['thinking', 'redacted_thinking'], true))
            ->all();

        if ($thinking !== [] && $response->toolCalls !== []) {
            $response->toolCalls[0]->thinkingBlocks = $thinking;
            $response->toolCalls[0]->thinkingFingerprint = $fingerprint;
        }

        return $response;
    }

    /**
     * Drop the caller Anthropic reports on a tool call Claude made itself, which a step rebuilt from storage does not carry.
     */
    protected function withoutDefaultCaller(array $content): array
    {
        return array_map(function (array $block): array {
            $isDefault = ($block['type'] ?? '') === 'tool_use' && ($block['caller'] ?? null) === ['type' => 'direct'];

            return $isDefault ? Arr::except($block, 'caller') : $block;
        }, $content);
    }

    /**
     * Encode the value the way Anthropic compares it, ignoring key order and cache breakpoints.
     */
    protected function canonicalJson(mixed $value): string
    {
        return (string) json_encode($this->canonical($value));
    }

    /**
     * Sort the value's keys and drop its cache breakpoints, at every depth.
     */
    protected function canonical(mixed $value): mixed
    {
        if (! is_array($value) && ! $value instanceof stdClass) {
            return $value;
        }

        $items = (array) $value;

        unset($items['cache_control']);

        ksort($items);

        $items = array_map($this->canonical(...), $items);

        return is_object($value) ? (object) $items : $items;
    }
}
