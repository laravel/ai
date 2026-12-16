<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Exceptions\StreamErrorException;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\ProviderToolEvent;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\TextStart;
use Laravel\Ai\Streaming\Events\ToolCall as ToolCallEvent;
use Tests\Fixtures\Agents\ProviderOptionsWithToolsAgent;

beforeEach(function (): void {
    config(['ai.providers.groq' => [
        ...config('ai.providers.groq'),
        'key' => 'test-key',
    ]]);
});

test('streaming emits text events', function (): void {
    Http::fake([
        'api.groq.com/*' => Http::response(
            body: $this->ssePayload([
                $this->chatChunk(['role' => 'assistant', 'content' => 'Hello']),
                $this->chatChunk(['content' => ' world']),
                $this->chatChunkFinish('stop', ['prompt_tokens' => 10, 'completion_tokens' => 5]),
                '[DONE]',
            ]),
            status: 200,
            headers: ['Content-Type' => 'text/event-stream'],
        ),
    ]);

    $events = $this->collectStreamEvents();

    expect($events[0])->toBeInstanceOf(StreamStart::class)
        ->and($events[1])->toBeInstanceOf(TextStart::class)
        ->and($events[2])->toBeInstanceOf(TextDelta::class)->delta->toBe('Hello')
        ->and($events[3])->toBeInstanceOf(TextDelta::class)->delta->toBe(' world')
        ->and($events[count($events) - 2])->toBeInstanceOf(TextEnd::class)
        ->and($events[count($events) - 1])->toBeInstanceOf(StreamEnd::class);
});

test('streaming emits provider tool events for executed built-in tools', function (): void {
    $running = ['name' => 'python', 'index' => 0, 'type' => 'function', 'arguments' => 'print(1 + 1)'];
    $finished = [...$running, 'output' => "2\n", 'code_results' => [['text' => '2']]];

    Http::fake([
        'api.groq.com/*' => Http::response(
            body: $this->ssePayload([
                $this->chatChunk(['executed_tools' => [$running]]),
                $this->chatChunk(['executed_tools' => [$finished]]),
                $this->chatChunk(['content' => '2']),
                $this->chatChunkFinish('stop', ['prompt_tokens' => 10, 'completion_tokens' => 5]),
                '[DONE]',
            ]),
            status: 200,
            headers: ['Content-Type' => 'text/event-stream'],
        ),
    ]);

    $events = array_values(array_filter($this->collectStreamEvents(), fn ($event) => $event instanceof ProviderToolEvent));

    expect($events)->toHaveCount(2)
        ->and($events[0]->type)->toBe('python')
        ->and($events[0]->status)->toBe('in_progress')
        ->and($events[1]->status)->toBe('completed')
        ->and($events[1]->data)->toBe($finished)
        ->and($events[1]->provider)->toBe('groq');
});

test('streaming handles tool calls', function (): void {
    Http::fake([
        'api.groq.com/*' => Http::sequence([
            Http::response(
                body: $this->ssePayload([
                    $this->chatChunkToolCallStart(0, 'call_1', 'FixedNumberGenerator'),
                    $this->chatChunkToolCallDelta(0, '{}'),
                    $this->chatChunkFinish('tool_calls', ['prompt_tokens' => 10, 'completion_tokens' => 5]),
                    '[DONE]',
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
            Http::response(
                body: $this->ssePayload([
                    $this->chatChunk(['role' => 'assistant', 'content' => 'The number is 72019']),
                    $this->chatChunkFinish('stop', ['prompt_tokens' => 20, 'completion_tokens' => 10]),
                    '[DONE]',
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]),
    ]);

    $events = $this->collectStreamEvents(agent: new ProviderOptionsWithToolsAgent);

    $toolCallEvents = array_values(array_filter($events, fn ($e): bool => $e instanceof ToolCallEvent));

    expect($toolCallEvents)->not->toBeEmpty()
        ->and($toolCallEvents[0]->toolCall->name)->toBe('FixedNumberGenerator')
        ->and($toolCallEvents[0]->toolCall->id)->toBe('call_1');
});

test('streaming tool call loop emits a single accumulated stream end', function (): void {
    Http::fake([
        'api.groq.com/*' => Http::sequence([
            Http::response(
                body: $this->ssePayload([
                    $this->chatChunkToolCallStart(0, 'call_1', 'FixedNumberGenerator'),
                    $this->chatChunkToolCallDelta(0, '{}'),
                    $this->chatChunkFinish('tool_calls', ['prompt_tokens' => 10, 'completion_tokens' => 5]),
                    '[DONE]',
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
            Http::response(
                body: $this->ssePayload([
                    $this->chatChunk(['role' => 'assistant', 'content' => 'The number is 72019']),
                    $this->chatChunkFinish('stop', ['prompt_tokens' => 20, 'completion_tokens' => 10]),
                    '[DONE]',
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]),
    ]);

    $events = $this->collectStreamEvents(agent: new ProviderOptionsWithToolsAgent);

    $streamEnds = array_values(array_filter($events, fn ($e): bool => $e instanceof StreamEnd));

    expect($streamEnds)->toHaveCount(1)
        ->and($streamEnds[0]->reason)->toBe(FinishReason::Stop->value)
        ->and($streamEnds[0]->usage->inputTokens)->toBe(30)
        ->and($streamEnds[0]->usage->outputTokens)->toBe(15);
});

test('streaming emits the tool input as it arrives, before the tool call', function (): void {
    Http::fake([
        'api.groq.com/*' => Http::sequence([
            Http::response(
                body: $this->ssePayload([
                    $this->chatChunkToolCallStart(0, 'call_1', 'FixedNumberGenerator'),
                    $this->chatChunkToolCallDelta(0, ''),
                    $this->chatChunkToolCallDelta(0, '{"sta'),
                    $this->chatChunkToolCallDelta(0, 'rt":1}'),
                    $this->chatChunkFinish('tool_calls', ['prompt_tokens' => 10, 'completion_tokens' => 5]),
                    '[DONE]',
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
            Http::response(
                body: $this->ssePayload([
                    $this->chatChunk(['role' => 'assistant', 'content' => 'The number is 72019']),
                    $this->chatChunkFinish('stop', ['prompt_tokens' => 20, 'completion_tokens' => 10]),
                    '[DONE]',
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]),
    ]);

    $events = $this->collectStreamEvents(agent: new ProviderOptionsWithToolsAgent);

    expect(toolInputEvents($events))->toBe([
        ['start', 'call_1', 'FixedNumberGenerator'],
        ['delta', 'call_1', '{"sta'],
        ['delta', 'call_1', 'rt":1}'],
        ['call', 'call_1', ['start' => 1]],
    ]);
});

test('streaming error event stops stream', function (): void {
    Http::fake([
        'api.groq.com/*' => Http::response(
            body: $this->ssePayload([
                ['error' => ['code' => 'rate_limit_exceeded', 'message' => 'Rate limit exceeded']],
            ]),
            status: 200,
            headers: ['Content-Type' => 'text/event-stream'],
        ),
    ]);

    $error = null;

    try {
        $this->collectStreamEvents();
    } catch (StreamErrorException $exception) {
        $error = $exception->error;
    }

    expect($error)->toBeInstanceOf(Error::class)
        ->and($error->type)->toBe('rate_limit_exceeded')
        ->and($error->message)->toBe('Rate limit exceeded');
});

test('streaming captures usage from final chunk', function (): void {
    Http::fake([
        'api.groq.com/*' => Http::response(
            body: $this->ssePayload([
                $this->chatChunk(['role' => 'assistant', 'content' => 'Hello']),
                $this->chatChunkFinish('stop', ['prompt_tokens' => 42, 'completion_tokens' => 10]),
                '[DONE]',
            ]),
            status: 200,
            headers: ['Content-Type' => 'text/event-stream'],
        ),
    ]);

    $events = $this->collectStreamEvents();

    $streamEnd = array_values(array_filter($events, fn ($e): bool => $e instanceof StreamEnd))[0];

    expect($streamEnd->usage->inputTokens)->toBe(42)
        ->and($streamEnd->usage->outputTokens)->toBe(10);
});

test('streaming captures reasoning tokens', function (): void {
    Http::fake([
        'api.groq.com/*' => Http::response(
            body: $this->ssePayload([
                $this->chatChunk(['role' => 'assistant', 'content' => 'The answer is 4.']),
                $this->chatChunkFinish('stop', [
                    'prompt_tokens' => 100,
                    'completion_tokens' => 50,
                    'total_tokens' => 150,
                    'completion_tokens_details' => [
                        'reasoning_tokens' => 20,
                    ],
                ]),
                '[DONE]',
            ]),
            status: 200,
            headers: ['Content-Type' => 'text/event-stream'],
        ),
    ]);

    $events = $this->collectStreamEvents();

    $streamEnd = array_values(array_filter($events, fn ($e): bool => $e instanceof StreamEnd))[0];

    expect($streamEnd->usage->inputTokens)->toBe(100)
        ->and($streamEnd->usage->outputTokens)->toBe(50)
        ->and($streamEnd->usage->reasoningTokens)->toBe(20);
});

test('streaming finish reason maps correctly', function (string $apiReason, $expected): void {
    Http::fake([
        'api.groq.com/*' => Http::response(
            body: $this->ssePayload([
                $this->chatChunk(['role' => 'assistant', 'content' => 'Hello']),
                $this->chatChunkFinish($apiReason, ['prompt_tokens' => 10, 'completion_tokens' => 5]),
                '[DONE]',
            ]),
            status: 200,
            headers: ['Content-Type' => 'text/event-stream'],
        ),
    ]);

    $events = $this->collectStreamEvents();

    $streamEnd = array_values(array_filter($events, fn ($e): bool => $e instanceof StreamEnd))[0];

    expect($streamEnd->reason)->toBe($expected->value);
})->with([
    'stop maps to Stop' => ['stop', FinishReason::Stop],
    'tool_calls maps to ToolCalls' => ['tool_calls', FinishReason::ToolCalls],
    'length maps to Length' => ['length', FinishReason::Length],
    'content_filter maps to ContentFilter' => ['content_filter', FinishReason::ContentFilter],
    'unknown maps to Unknown' => ['unknown_reason', FinishReason::Unknown],
]);

test('streaming without a finish reason throws', function (): void {
    Http::fake([
        'api.groq.com/*' => Http::response(
            body: $this->ssePayload([
                ['id' => 'chatcmpl-1', 'object' => 'chat.completion.chunk', 'model' => 'llama-3.3-70b-versatile', 'choices' => [['index' => 0, 'delta' => ['role' => 'assistant', 'content' => 'Partial'], 'finish_reason' => null]]],
            ]),
            status: 200,
            headers: ['Content-Type' => 'text/event-stream'],
        ),
    ]);

    $this->collectStreamEvents();
})->throws(StreamErrorException::class, 'The provider ended the stream without completing the step.');

test('streamed steps expose the raw provider usage', function (array $finalChunks): void {
    Event::fake([StepCompleted::class]);

    Http::fake([
        '*' => Http::response($this->ssePayload([
            ['id' => 'chatcmpl-123', 'object' => 'chat.completion.chunk', 'model' => 'llama-3.3-70b-versatile', 'choices' => [['index' => 0, 'delta' => ['role' => 'assistant', 'content' => 'Hi'], 'finish_reason' => null]]],
            ...$finalChunks,
        ]), 200, ['Content-Type' => 'text/event-stream']),
    ]);

    $this->collectStreamEvents();

    $usage = Event::dispatched(StepCompleted::class)->first()[0]->response->usage;

    expect($usage->inputTokens)->toBe(15)
        ->and($usage->raw)->toBe(['prompt_tokens' => 15, 'completion_tokens' => 3, 'queue_time' => 0.02, 'total_time' => 0.11]);
})->with([
    'usage-only final chunk' => [[
        ['id' => 'chatcmpl-123', 'object' => 'chat.completion.chunk', 'model' => 'llama-3.3-70b-versatile', 'choices' => [['index' => 0, 'delta' => [], 'finish_reason' => 'stop']]],
        ['id' => 'chatcmpl-123', 'object' => 'chat.completion.chunk', 'model' => 'llama-3.3-70b-versatile', 'choices' => [], 'usage' => ['prompt_tokens' => 15, 'completion_tokens' => 3, 'queue_time' => 0.02, 'total_time' => 0.11]],
    ]],
    'usage on finish chunk' => [[
        ['id' => 'chatcmpl-123', 'object' => 'chat.completion.chunk', 'model' => 'llama-3.3-70b-versatile', 'choices' => [['index' => 0, 'delta' => [], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 15, 'completion_tokens' => 3, 'queue_time' => 0.02, 'total_time' => 0.11]],
    ]],
]);

test('an empty usage chunk does not replace usage already received', function (): void {
    Event::fake([StepCompleted::class]);

    Http::fake([
        '*' => Http::response($this->ssePayload([
            ['id' => 'chatcmpl-123', 'object' => 'chat.completion.chunk', 'model' => 'llama-3.3-70b-versatile', 'choices' => [['index' => 0, 'delta' => ['role' => 'assistant', 'content' => 'Hi'], 'finish_reason' => null]]],
            ['id' => 'chatcmpl-123', 'object' => 'chat.completion.chunk', 'model' => 'llama-3.3-70b-versatile', 'choices' => [['index' => 0, 'delta' => [], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 15, 'completion_tokens' => 3, 'queue_time' => 0.02, 'total_time' => 0.11]],
            ['id' => 'chatcmpl-123', 'object' => 'chat.completion.chunk', 'model' => 'llama-3.3-70b-versatile', 'choices' => [], 'usage' => []],
        ]), 200, ['Content-Type' => 'text/event-stream']),
    ]);

    $this->collectStreamEvents();

    $usage = Event::dispatched(StepCompleted::class)->first()[0]->response->usage;

    expect($usage->inputTokens)->toBe(15)
        ->and($usage->raw)->toBe(['prompt_tokens' => 15, 'completion_tokens' => 3, 'queue_time' => 0.02, 'total_time' => 0.11]);
});

test('streamed steps without a usage payload have no raw usage', function (mixed $usage): void {
    Event::fake([StepCompleted::class]);

    Http::fake([
        '*' => Http::response($this->ssePayload([
            ['id' => 'chatcmpl-123', 'object' => 'chat.completion.chunk', 'model' => 'llama-3.3-70b-versatile', 'choices' => [['index' => 0, 'delta' => ['role' => 'assistant', 'content' => 'Hi'], 'finish_reason' => null]]],
            ['id' => 'chatcmpl-123', 'object' => 'chat.completion.chunk', 'model' => 'llama-3.3-70b-versatile', 'choices' => [['index' => 0, 'delta' => [], 'finish_reason' => 'stop']], 'usage' => $usage],
        ]), 200, ['Content-Type' => 'text/event-stream']),
    ]);

    $this->collectStreamEvents();

    $usage = Event::dispatched(StepCompleted::class)->first()[0]->response->usage;

    expect($usage->inputTokens)->toBe(0)
        ->and($usage->raw)->toBeNull();
})->with([
    'null usage' => [null],
    'non-array usage' => ['unavailable'],
    'empty usage' => [[]],
]);
