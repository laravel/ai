<?php

use Illuminate\Support\Facades\Http;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\ReasoningEnd;
use Laravel\Ai\Streaming\Events\ReasoningStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextStart;
use Tests\Fixtures\Agents\AssistantAgent;
use Tests\Fixtures\Agents\MultiStepToolAgent;
use Tests\Fixtures\Agents\ToolUsingAgent;

test('prompt reads the thinking off the response', function (): void {
    Http::fake(['*' => Http::response([
        'model' => 'deepseek-r1:8b',
        'message' => [
            'role' => 'assistant',
            'thinking' => 'Let me think...',
            'content' => 'Hello',
        ],
        'done_reason' => 'stop',
        'done' => true,
        'prompt_eval_count' => 1,
        'eval_count' => 1,
    ])]);

    $response = (new AssistantAgent)->prompt('Hi', provider: 'ollama');

    expect($response->reasoning)->toBe('Let me think...')
        ->and($response->text)->toBe('Hello');
});

test('streaming emits reasoning events before the text', function (): void {
    Http::fake(['*' => Http::response($this->ndjsonPayload([
        ['model' => 'deepseek-r1:8b', 'message' => ['role' => 'assistant', 'thinking' => 'Let me '], 'done' => false],
        ['model' => 'deepseek-r1:8b', 'message' => ['role' => 'assistant', 'thinking' => 'think...'], 'done' => false],
        $this->chatChunk('Hello'),
        $this->chatChunk('', done: true, doneReason: 'stop', usage: ['prompt_eval_count' => 1, 'eval_count' => 1]),
    ]))]);

    $events = $this->collectStreamEvents();

    expect($events[1])->toBeInstanceOf(ReasoningStart::class)
        ->and($events[2])->toBeInstanceOf(ReasoningDelta::class)->delta->toBe('Let me ')
        ->and($events[3])->toBeInstanceOf(ReasoningDelta::class)->delta->toBe('think...')
        ->and($events[4])->toBeInstanceOf(ReasoningEnd::class)
        ->and($events[5])->toBeInstanceOf(TextStart::class)
        ->and($events[6])->toBeInstanceOf(TextDelta::class)->delta->toBe('Hello')
        ->and(ReasoningDelta::combine($events))->toBe('Let me think...');
});

test('prompt sends a tool step\'s thinking back with its tool call', function (): void {
    Http::fake(['*' => Http::sequence([
        Http::response([
            'model' => 'qwen3.5:9b',
            'message' => [
                'role' => 'assistant',
                'thinking' => 'I should generate a number first.',
                'content' => '',
                'tool_calls' => [['function' => ['name' => 'FixedNumberGenerator', 'arguments' => (object) []]]],
            ],
            'done_reason' => 'stop',
            'done' => true,
            'prompt_eval_count' => 10,
            'eval_count' => 5,
        ]),
        $this->fakeTextResponse('The number is 72019'),
    ])]);

    (new ToolUsingAgent(fixed: true))->prompt('Generate a number', provider: 'ollama');

    $followUp = json_decode((string) Http::recorded()[1][0]->body(), true);
    $assistant = collect($followUp['messages'])->firstWhere('role', 'assistant');

    expect($assistant)->toBe([
        'role' => 'assistant',
        'content' => '',
        'tool_calls' => [['function' => ['name' => 'FixedNumberGenerator', 'arguments' => []]]],
        'thinking' => 'I should generate a number first.',
    ]);
});

test('prompt sends no thinking back for a tool step that did not think', function (): void {
    Http::fake(['*' => Http::sequence([
        $this->fakeToolCallResponse(),
        $this->fakeTextResponse('The number is 72019'),
    ])]);

    (new ToolUsingAgent(fixed: true))->prompt('Generate a number', provider: 'ollama');

    $followUp = json_decode((string) Http::recorded()[1][0]->body(), true);
    $assistant = collect($followUp['messages'])->firstWhere('role', 'assistant');

    expect($assistant)->not->toHaveKey('thinking');
});

test('stream sends a tool step\'s thinking back with its tool call', function (): void {
    Http::fake(['*' => Http::sequence([
        Http::response($this->ndjsonPayload([
            ['model' => 'qwen3.5:9b', 'message' => ['role' => 'assistant', 'thinking' => 'I should generate '], 'done' => false],
            ['model' => 'qwen3.5:9b', 'message' => ['role' => 'assistant', 'thinking' => 'a number first.'], 'done' => false],
            $this->chatChunkWithToolCalls([['function' => ['name' => 'FixedNumberGenerator', 'arguments' => (object) []]]]),
        ])),
        Http::response($this->ndjsonPayload([
            $this->chatChunk('The number is 72019'),
            $this->chatChunk('', done: true, doneReason: 'stop', usage: ['prompt_eval_count' => 1, 'eval_count' => 1]),
        ])),
    ])]);

    $this->collectStreamEvents(new MultiStepToolAgent);

    $followUp = json_decode((string) Http::recorded()[1][0]->body(), true);
    $assistant = collect($followUp['messages'])->firstWhere('role', 'assistant');

    expect($assistant['thinking'] ?? null)->toBe('I should generate a number first.');
});
