<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Events\StepFailed;
use Laravel\Ai\Exceptions\StreamErrorException;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Streaming\Events\Citation as CitationEvent;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\ProviderToolEvent;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\ReasoningEnd;
use Laravel\Ai\Streaming\Events\ReasoningStart;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\TextStart;
use Laravel\Ai\Streaming\Events\ToolCall as ToolCallEvent;
use Laravel\Ai\Streaming\Events\ToolResult as ToolResultEvent;
use Tests\Fixtures\Agents\ProviderOptionsWithToolsAgent;

describe('text streaming', function (): void {
    test('streaming emits text events', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Hello']),
                    $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => ' world']),
                    $this->contentBlockStop(0),
                    $this->messageDelta('end_turn', 10),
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
            ->and($events[4])->toBeInstanceOf(TextEnd::class)
            ->and($events[5])->toBeInstanceOf(StreamEnd::class);
    });

    test('streaming reports the text blocks of one step as a single message', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'First']),
                    $this->contentBlockStop(0),
                    $this->contentBlockStart(1, ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search']),
                    $this->contentBlockStop(1),
                    $this->contentBlockStart(2, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(2, ['type' => 'text_delta', 'text' => 'Second']),
                    $this->contentBlockStop(2),
                    $this->messageDelta('end_turn', 10),
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $events = $this->collectStreamEvents();

        $textStarts = array_values(array_filter($events, fn ($e): bool => $e instanceof TextStart));
        $textEnds = array_values(array_filter($events, fn ($e): bool => $e instanceof TextEnd));
        $textDeltas = array_values(array_filter($events, fn ($e): bool => $e instanceof TextDelta));

        // A web search closes the text block and reopens it mid-answer. Reporting each block as
        // its own message made an AG-UI client draw one answer as several, so the step opens and
        // closes exactly one message, and closes it only once the last block has been sent...
        expect($textStarts)->toHaveCount(1)
            ->and($textEnds)->toHaveCount(1)
            ->and($textDeltas)->toHaveCount(2)
            ->and($textEnds[0]->messageId)->toBe($textStarts[0]->messageId)
            ->and($textDeltas[0]->messageId)->toBe($textStarts[0]->messageId)
            ->and($textDeltas[1]->messageId)->toBe($textStarts[0]->messageId)
            ->and($textDeltas[0]->delta)->toBe('First')
            ->and($textDeltas[1]->delta)->toBe("\n\nSecond")
            ->and(array_search($textEnds[0], $events, true))->toBeGreaterThan(array_search($textDeltas[1], $events, true));
    });

    test("streaming keeps a thinking block out of the message the step's text belongs to", function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'First']),
                    $this->contentBlockStop(0),
                    $this->contentBlockStart(1, ['type' => 'thinking', 'thinking' => '']),
                    $this->contentBlockDelta(1, ['type' => 'thinking_delta', 'thinking' => 'Pondering']),
                    $this->contentBlockStop(1),
                    $this->contentBlockStart(2, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(2, ['type' => 'text_delta', 'text' => 'Second']),
                    $this->contentBlockStop(2),
                    $this->messageDelta('end_turn', 10),
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $events = $this->collectStreamEvents();

        $textStarts = array_values(array_filter($events, fn ($e): bool => $e instanceof TextStart));
        $textEnds = array_values(array_filter($events, fn ($e): bool => $e instanceof TextEnd));
        $textDeltas = array_values(array_filter($events, fn ($e): bool => $e instanceof TextDelta));
        $reasoningStarts = array_values(array_filter($events, fn ($e): bool => $e instanceof ReasoningStart));
        $reasoningEnds = array_values(array_filter($events, fn ($e): bool => $e instanceof ReasoningEnd));
        $reasoningDeltas = array_values(array_filter($events, fn ($e): bool => $e instanceof ReasoningDelta));

        // Text spans that a thinking block interrupts still belong to one message, and the
        // thinking carries its own ID so the two never merge into each other...
        expect($textStarts)->toHaveCount(1)
            ->and($textEnds)->toHaveCount(1)
            ->and($reasoningStarts)->toHaveCount(1)
            ->and($reasoningEnds)->toHaveCount(1)
            ->and($textDeltas[0]->messageId)->toBe($textStarts[0]->messageId)
            ->and($textDeltas[1]->messageId)->toBe($textStarts[0]->messageId)
            ->and($reasoningDeltas[0]->reasoningId)->not->toBe($textStarts[0]->messageId)
            ->and(TextDelta::combine($events))->toBe('FirstSecond')
            ->and($reasoningDeltas[0]->delta)->toBe('Pondering');
    });
});

describe('tool calls', function (): void {
    test('streaming handles tool calls', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence([
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'FixedNumberGenerator', 'input' => '']),
                        $this->contentBlockDelta(0, ['type' => 'input_json_delta', 'partial_json' => '{}']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('tool_use', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'The number is 72019']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('end_turn', 10),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
            ]),
        ]);

        $events = $this->collectStreamEvents(agent: new ProviderOptionsWithToolsAgent);

        $toolCallEvents = array_values(array_filter($events, fn ($e): bool => $e instanceof ToolCallEvent));

        expect($toolCallEvents)->not->toBeEmpty()
            ->and($toolCallEvents[0]->toolCall)->name->toBe('FixedNumberGenerator')->id->toBe('toolu_1');
    });

    test('streaming emits the tool input as it arrives, before the tool call', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence([
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'FixedNumberGenerator', 'input' => '']),
                        // Anthropic opens a tool input with an empty fragment, which carries no delta...
                        $this->contentBlockDelta(0, ['type' => 'input_json_delta', 'partial_json' => '']),
                        $this->contentBlockDelta(0, ['type' => 'input_json_delta', 'partial_json' => '{"sta']),
                        $this->contentBlockDelta(0, ['type' => 'input_json_delta', 'partial_json' => 'rt":1}']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('tool_use', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'The number is 72019']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('end_turn', 10),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
            ]),
        ]);

        $events = $this->collectStreamEvents(agent: new ProviderOptionsWithToolsAgent);

        expect(toolInputEvents($events))->toBe([
            ['start', 'toolu_1', 'FixedNumberGenerator'],
            ['delta', 'toolu_1', '{"sta'],
            ['delta', 'toolu_1', 'rt":1}'],
            ['call', 'toolu_1', ['start' => 1]],
        ]);
    });

    test('streaming fails a tool call the length limit cut off instead of calling it', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'FixedNumberGenerator', 'input' => '']),
                    $this->contentBlockDelta(0, ['type' => 'input_json_delta', 'partial_json' => '{"sta']),
                    $this->contentBlockStop(0),
                    $this->messageDelta('max_tokens', 5),
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $events = $this->collectStreamEvents(agent: new ProviderOptionsWithToolsAgent);

        expect(toolInputEvents($events))->toBe([
            ['start', 'toolu_1', 'FixedNumberGenerator'],
            ['delta', 'toolu_1', '{"sta'],
            ['error', 'toolu_1', '{"sta'],
        ]);
    });

    test('streaming fails a tool call whose input is malformed instead of running it', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence([
                Http::response($this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'FixedNumberGenerator', 'input' => '']),
                    $this->contentBlockDelta(0, ['type' => 'input_json_delta', 'partial_json' => '{"sta']),
                    $this->contentBlockStop(0),
                    $this->messageDelta('tool_use', 5),
                ])),
                Http::response($this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Sorry']),
                    $this->contentBlockStop(0),
                    $this->messageDelta('end_turn', 10),
                ])),
            ]),
        ]);

        $events = $this->collectStreamEvents(agent: new ProviderOptionsWithToolsAgent);

        $result = collect($events)->whereInstanceOf(ToolResultEvent::class)->sole();

        expect($result->successful)->toBeFalse()
            ->and($result->error)->toContain('not a valid JSON object');
    });

    test('streaming reuses the code execution container on the follow up request', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence([
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'FixedNumberGenerator', 'input' => '']),
                        $this->contentBlockDelta(0, ['type' => 'input_json_delta', 'partial_json' => '{}']),
                        $this->contentBlockStop(0),
                        [
                            'type' => 'message_delta',
                            'delta' => ['stop_reason' => 'tool_use', 'container' => ['id' => 'container_123', 'expires_at' => '2026-11-08T11:00:00Z']],
                            'usage' => ['output_tokens' => 5],
                        ],
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'The number is 72019']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('end_turn', 10),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
            ]),
        ]);

        $this->collectStreamEvents(agent: new ProviderOptionsWithToolsAgent);

        $recorded = Http::recorded();

        expect($recorded)->toHaveCount(2)
            ->and($recorded[0][0]->data())->not->toHaveKey('container')
            ->and($recorded[1][0]->data()['container'])->toBe('container_123');
    });

    test('streaming runs tool calls when the message ends with end_turn', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence([
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Let me generate two numbers.']),
                        $this->contentBlockStop(0),
                        $this->contentBlockStart(1, ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'FixedNumberGenerator', 'input' => '']),
                        $this->contentBlockDelta(1, ['type' => 'input_json_delta', 'partial_json' => '{}']),
                        $this->contentBlockStop(1),
                        $this->contentBlockStart(2, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(2, ['type' => 'text_delta', 'text' => 'And another one.']),
                        $this->contentBlockStop(2),
                        $this->contentBlockStart(3, ['type' => 'tool_use', 'id' => 'toolu_2', 'name' => 'FixedNumberGenerator', 'input' => '']),
                        $this->contentBlockDelta(3, ['type' => 'input_json_delta', 'partial_json' => '{}']),
                        $this->contentBlockStop(3),
                        $this->messageDelta('end_turn', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Both numbers are 72019']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('end_turn', 10),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
            ]),
        ]);

        $events = $this->collectStreamEvents(agent: new ProviderOptionsWithToolsAgent);

        $toolResultEvents = array_values(array_filter($events, fn ($e): bool => $e instanceof ToolResultEvent));

        expect(Http::recorded())->toHaveCount(2)
            ->and($toolResultEvents)->toHaveCount(2)
            ->and($toolResultEvents[0]->toolResult)->id->toBe('toolu_1')
            ->and($toolResultEvents[1]->toolResult)->id->toBe('toolu_2')
            ->and(TextDelta::combine($events))->toEndWith('Both numbers are 72019');
    });
});

describe('thinking blocks', function (): void {
    test('streaming handles thinking blocks', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'thinking', 'thinking' => '']),
                    $this->contentBlockDelta(0, ['type' => 'thinking_delta', 'thinking' => 'Let me think...']),
                    $this->contentBlockStop(0),
                    $this->contentBlockStart(1, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(1, ['type' => 'text_delta', 'text' => 'Answer']),
                    $this->contentBlockStop(1),
                    $this->messageDelta('end_turn', 15),
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $events = $this->collectStreamEvents();

        expect($events)->toContainStreamEventTypes([
            ReasoningStart::class,
            ReasoningDelta::class,
            ReasoningEnd::class,
        ]);

        $reasoningDelta = array_values(array_filter($events, fn ($e): bool => $e instanceof ReasoningDelta))[0];
        expect($reasoningDelta->delta)->toBe('Let me think...');
    });

    test('streaming handles server tool use', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search']),
                    $this->contentBlockStop(0),
                    $this->contentBlockStart(1, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(1, ['type' => 'text_delta', 'text' => 'Result']),
                    $this->contentBlockStop(1),
                    $this->messageDelta('end_turn', 10),
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $events = $this->collectStreamEvents();

        $providerEvents = array_values(array_filter($events, fn ($e): bool => $e instanceof ProviderToolEvent));

        expect($providerEvents)->toHaveCount(2)
            ->and($providerEvents[0])->status->toBe('started')->itemId->toBe('srvtoolu_1')
            ->and($providerEvents[0]->provider)->toBe('anthropic')
            ->and($providerEvents[1]->status)->toBe('completed');
    });

    test('streaming handles provider tool results', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'web_search_tool_result', 'tool_use_id' => 'srvtoolu_1', 'content' => []]),
                    $this->contentBlockStop(0),
                    $this->contentBlockStart(1, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(1, ['type' => 'text_delta', 'text' => 'Found it']),
                    $this->contentBlockStop(1),
                    $this->messageDelta('end_turn', 10),
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $events = $this->collectStreamEvents();

        $providerEvents = array_values(array_filter($events, fn ($e): bool => $e instanceof ProviderToolEvent));

        expect($providerEvents)->not->toBeEmpty()
            ->and($providerEvents[0])->status->toBe('result_received')->type->toBe('web_search_tool_result');
    });

});

describe('pause_turn', function (): void {
    test('streaming pause_turn triggers follow-up stream with assistant replayed', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence([
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'server_tool_use', 'id' => 'srvtoolu_pause', 'name' => 'web_search']),
                        $this->contentBlockDelta(0, ['type' => 'input_json_delta', 'partial_json' => '{"query":"laravel ai"}']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('pause_turn', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Resumed']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('end_turn', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
            ]),
        ]);

        $events = $this->collectStreamEvents();

        $recorded = Http::recorded();
        expect($recorded)->toHaveCount(2);

        $followUpBody = $recorded[1][0]->data();
        $lastMessage = end($followUpBody['messages']);

        expect($lastMessage['role'])->toBe('assistant')
            ->and($lastMessage['content'][0]['type'])->toBe('server_tool_use')
            ->and($lastMessage['content'][0]['input'])->toBeInstanceOf(stdClass::class)
            ->and($lastMessage['content'][0]['input']->query)->toBe('laravel ai');

        $textDeltas = array_values(array_filter($events, fn ($e): bool => $e instanceof TextDelta));
        expect($textDeltas)->not->toBeEmpty()
            ->and($textDeltas[0]->delta)->toBe('Resumed');
    });

    test('streaming replays text blocks around a server tool without the separator', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence([
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'First']),
                        $this->contentBlockStop(0),
                        $this->contentBlockStart(1, ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search']),
                        $this->contentBlockStop(1),
                        $this->contentBlockStart(2, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(2, ['type' => 'text_delta', 'text' => 'Second']),
                        $this->contentBlockStop(2),
                        $this->messageDelta('pause_turn', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->messageDelta('end_turn', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
            ]),
        ]);

        $events = $this->collectStreamEvents();

        $followUpBody = Http::recorded()[1][0]->data();
        $replayed = end($followUpBody['messages'])['content'];

        expect([$replayed[0]['text'], $replayed[2]['text']])->toBe(['First', 'Second'])
            ->and(TextDelta::combine($events))->toBe("First\n\nSecond");
    });

    test('streaming does not separate text after a server tool when the model already ended the line', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => "First\n"]),
                    $this->contentBlockStop(0),
                    $this->contentBlockStart(1, ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search']),
                    $this->contentBlockStop(1),
                    $this->contentBlockStart(2, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(2, ['type' => 'text_delta', 'text' => 'Second']),
                    $this->contentBlockStop(2),
                    $this->messageDelta('end_turn', 10),
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $textDeltas = array_values(array_filter($this->collectStreamEvents(), fn ($e): bool => $e instanceof TextDelta));

        expect(array_map(fn (TextDelta $e): string => $e->delta, $textDeltas))->toBe(["First\n", 'Second']);
    });

    test('streaming continues a paused step that ran no tools without a separator', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence([
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'The latest figures show that']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('pause_turn', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => ' revenue grew.']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('end_turn', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
            ]),
        ]);

        $events = $this->collectStreamEvents();

        $textDeltas = array_values(array_filter($events, fn ($e): bool => $e instanceof TextDelta));

        expect(implode('', array_map(fn (TextDelta $e): string => $e->delta, $textDeltas)))->toBe('The latest figures show that revenue grew.')
            ->and(TextDelta::combine($events))->toBe('The latest figures show that revenue grew.');
    });

    test('streaming separates text resumed after a paused server tool', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence([
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Let me check.']),
                        $this->contentBlockStop(0),
                        $this->contentBlockStart(1, ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search']),
                        $this->contentBlockStop(1),
                        $this->messageDelta('pause_turn', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Revenue grew.']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('end_turn', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
            ]),
        ]);

        $events = $this->collectStreamEvents();

        $textDeltas = array_values(array_filter($events, fn ($e): bool => $e instanceof TextDelta));

        expect(implode('', array_map(fn (TextDelta $e): string => $e->delta, $textDeltas)))->toBe("Let me check.\n\nRevenue grew.")
            ->and(TextDelta::combine($events))->toBe("Let me check.\n\nRevenue grew.");
    });

    test('streaming separates text resumed after a turn paused twice', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence([
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Let me check.']),
                        $this->contentBlockStop(0),
                        $this->contentBlockStart(1, ['type' => 'server_tool_use', 'id' => 'srvtoolu_1', 'name' => 'web_search']),
                        $this->contentBlockStop(1),
                        $this->messageDelta('pause_turn', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'web_search_tool_result', 'tool_use_id' => 'srvtoolu_1', 'content' => []]),
                        $this->contentBlockStop(0),
                        $this->contentBlockStart(1, ['type' => 'server_tool_use', 'id' => 'srvtoolu_2', 'name' => 'web_search']),
                        $this->contentBlockStop(1),
                        $this->messageDelta('pause_turn', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
                Http::response(
                    body: $this->ssePayload([
                        $this->messageStart(),
                        $this->contentBlockStart(0, ['type' => 'web_search_tool_result', 'tool_use_id' => 'srvtoolu_2', 'content' => []]),
                        $this->contentBlockStop(0),
                        $this->contentBlockStart(1, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(1, ['type' => 'text_delta', 'text' => 'Revenue grew.']),
                        $this->contentBlockStop(1),
                        $this->messageDelta('end_turn', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
            ]),
        ]);

        $events = $this->collectStreamEvents();

        $textDeltas = array_values(array_filter($events, fn ($e): bool => $e instanceof TextDelta));

        expect(implode('', array_map(fn (TextDelta $e): string => $e->delta, $textDeltas)))->toBe("Let me check.\n\nRevenue grew.")
            ->and(TextDelta::combine($events))->toBe("Let me check.\n\nRevenue grew.");
    });
});

describe('error handling', function (): void {
    test('streaming error event stops stream', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Server overloaded']],
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $error = null;

        try {
            $this->collectStreamEvents();
        } catch (StreamErrorException $streamErrorException) {
            $error = $streamErrorException->error;
        }

        expect($error)->toBeInstanceOf(Error::class)->type->toBe('overloaded_error')->message->toBe('Server overloaded');
    });

    test('streaming error keeps the usage reported before it', function (): void {
        Event::fake([StepFailed::class]);

        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Partial']),
                    ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Server overloaded']],
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $error = null;

        try {
            $this->collectStreamEvents();
        } catch (StreamErrorException $streamErrorException) {
            $error = $streamErrorException->error;
        }

        $failed = Event::dispatched(StepFailed::class)->first()[0];

        expect($error->usage)->toEqual(new TextUsage(10, 0))
            ->and($error->toArray()['usage'])->toBe([
                'input_tokens' => 10,
                'output_tokens' => 0,
                'cache_read_input_tokens' => null,
                'cache_write_input_tokens' => null,
                'reasoning_tokens' => null,
            ])
            ->and($failed->usage)->toBe($error->usage);
    });

    test('streaming error after a message delta keeps its cumulative usage', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Partial']),
                    $this->messageDelta('end_turn', 12),
                    ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Server overloaded']],
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $error = null;

        try {
            $this->collectStreamEvents();
        } catch (StreamErrorException $streamErrorException) {
            $error = $streamErrorException->error;
        }

        expect($error->usage)->toEqual(new TextUsage(10, 12));
    });

    test('streaming error before any usage reports none', function (): void {
        Event::fake([StepFailed::class]);

        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Server overloaded']],
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        try {
            $this->collectStreamEvents();
        } catch (StreamErrorException) {
            //
        }

        expect(Event::dispatched(StepFailed::class)->first()[0]->usage)->toBeNull();
    });
});

describe('usage tracking', function (): void {
    test('streaming captures input tokens from message start', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    [
                        'type' => 'message_start',
                        'message' => [
                            'id' => 'msg_1',
                            'model' => 'claude-sonnet-4-6',
                            'role' => 'assistant',
                            'content' => [],
                            'usage' => [
                                'input_tokens' => 42,
                                'output_tokens' => 0,
                                'cache_creation_input_tokens' => 100,
                                'cache_read_input_tokens' => 50,
                            ],
                        ],
                    ],
                    $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Hello']),
                    $this->contentBlockStop(0),
                    $this->messageDelta('end_turn', 10, thinkingTokens: 6),
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $events = $this->collectStreamEvents();

        $streamEnd = array_values(array_filter($events, fn ($e): bool => $e instanceof StreamEnd))[0];

        expect($streamEnd->usage)
            ->inputTokens->toBe(192)
            ->outputTokens->toBe(10)
            ->cacheWriteInputTokens->toBe(100)
            ->cacheReadInputTokens->toBe(50)
            ->reasoningTokens->toBe(6);
    });

    test('streaming prefers the cumulative usage reported on message delta', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    [
                        'type' => 'message_start',
                        'message' => [
                            'id' => 'msg_1',
                            'model' => 'claude-sonnet-4-6',
                            'role' => 'assistant',
                            'content' => [],
                            'usage' => [
                                'input_tokens' => 2679,
                                'output_tokens' => 3,
                                'cache_creation_input_tokens' => 0,
                                'cache_read_input_tokens' => 0,
                            ],
                        ],
                    ],
                    $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Hello']),
                    $this->contentBlockStop(0),
                    [
                        'type' => 'message_delta',
                        'delta' => ['stop_reason' => 'end_turn'],
                        'usage' => [
                            'input_tokens' => 10682,
                            'output_tokens' => 510,
                            'cache_creation_input_tokens' => 25,
                            'cache_read_input_tokens' => 75,
                        ],
                    ],
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $events = $this->collectStreamEvents();

        $streamEnd = array_values(array_filter($events, fn ($e): bool => $e instanceof StreamEnd))[0];

        expect($streamEnd->usage)
            ->inputTokens->toBe(10782)
            ->outputTokens->toBe(510)
            ->cacheWriteInputTokens->toBe(25)
            ->cacheReadInputTokens->toBe(75);
    });

    test('streaming tool loop emits a single stream end with accumulated usage', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence([
                Http::response(
                    body: $this->ssePayload([
                        [
                            'type' => 'message_start',
                            'message' => [
                                'id' => 'msg_1',
                                'model' => 'claude-sonnet-4-6',
                                'role' => 'assistant',
                                'content' => [],
                                'usage' => [
                                    'input_tokens' => 10,
                                    'output_tokens' => 0,
                                    'cache_creation_input_tokens' => 3,
                                    'cache_read_input_tokens' => 2,
                                ],
                            ],
                        ],
                        $this->contentBlockStart(0, ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'FixedNumberGenerator', 'input' => '']),
                        $this->contentBlockDelta(0, ['type' => 'input_json_delta', 'partial_json' => '{}']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('tool_use', 5),
                    ]),
                    status: 200,
                    headers: ['Content-Type' => 'text/event-stream'],
                ),
                Http::response(
                    body: $this->ssePayload([
                        [
                            'type' => 'message_start',
                            'message' => [
                                'id' => 'msg_2',
                                'model' => 'claude-sonnet-4-6',
                                'role' => 'assistant',
                                'content' => [],
                                'usage' => [
                                    'input_tokens' => 20,
                                    'output_tokens' => 0,
                                    'cache_creation_input_tokens' => 7,
                                    'cache_read_input_tokens' => 8,
                                ],
                            ],
                        ],
                        $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                        $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'The number is 72019']),
                        $this->contentBlockStop(0),
                        $this->messageDelta('end_turn', 10),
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
            ->and($streamEnds[0]->usage)
            ->inputTokens->toBe(50)
            ->outputTokens->toBe(15)
            ->cacheWriteInputTokens->toBe(10)
            ->cacheReadInputTokens->toBe(10);
    });

    test('streaming finish reason maps correctly', function (string $apiReason, $expected): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Hello']),
                    $this->contentBlockStop(0),
                    $this->messageDelta($apiReason, 10),
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $events = $this->collectStreamEvents();

        $streamEnd = array_values(array_filter($events, fn ($e): bool => $e instanceof StreamEnd))[0];

        expect($streamEnd->reason)->toBe($expected->value);
    })->with([
        'end_turn maps to Stop' => ['end_turn', FinishReason::Stop],
        'stop_sequence maps to Stop' => ['stop_sequence', FinishReason::Stop],
        'max_tokens maps to Length' => ['max_tokens', FinishReason::Length],
        'model_context_window_exceeded maps to Length' => ['model_context_window_exceeded', FinishReason::Length],
        'refusal maps to ContentFilter' => ['refusal', FinishReason::ContentFilter],
        'tool_use without tool blocks normalizes to Stop (StreamEnd still emitted)' => ['tool_use', FinishReason::Stop],
    ]);
});

describe('provider tool citations', function (): void {
    test('streaming emits a citation for a fetched url', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, [
                        'type' => 'web_fetch_tool_result',
                        'tool_use_id' => 'srvtoolu_1',
                        'content' => [
                            'type' => 'web_fetch_result',
                            'url' => 'https://example.com/article',
                            'content' => ['type' => 'document', 'title' => 'Article Title'],
                        ],
                    ]),
                    $this->contentBlockStop(0),
                    $this->contentBlockStart(1, ['type' => 'text', 'text' => '']),
                    $this->contentBlockDelta(1, ['type' => 'text_delta', 'text' => 'The article argues X.']),
                    $this->contentBlockStop(1),
                    $this->messageDelta('end_turn', 10),
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $events = $this->collectStreamEvents();

        $citations = array_values(array_filter($events, fn ($e): bool => $e instanceof CitationEvent));

        expect($citations)->toHaveCount(1)
            ->and($citations[0]->citation)->url->toBe('https://example.com/article')->title->toBe('Article Title');
    });

    test('streaming skips citations for a failed fetch', function (): void {
        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, [
                        'type' => 'web_fetch_tool_result',
                        'tool_use_id' => 'srvtoolu_1',
                        'content' => ['type' => 'web_fetch_tool_result_error', 'error_code' => 'url_not_accessible'],
                    ]),
                    $this->contentBlockStop(0),
                    $this->messageDelta('end_turn', 10),
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $citations = array_filter($this->collectStreamEvents(), fn ($e): bool => $e instanceof CitationEvent);

        expect($citations)->toBeEmpty();
    });

    test('streaming emits one citation per cited web search source', function (): void {
        $citation = ['type' => 'citations_delta', 'citation' => ['type' => 'web_search_result_location', 'url' => 'https://laravel-news.com/laravel-13', 'title' => 'Laravel 13', 'cited_text' => 'Laravel 13', 'encrypted_index' => 'xyz']];

        Http::fake([
            'api.anthropic.com/*' => Http::response(
                body: $this->ssePayload([
                    $this->messageStart(),
                    $this->contentBlockStart(0, [
                        'type' => 'web_search_tool_result',
                        'tool_use_id' => 'srvtoolu_1',
                        'content' => [
                            ['type' => 'web_search_result', 'url' => 'https://laravel.com/docs/releases', 'title' => 'Release Notes', 'encrypted_content' => 'abc', 'page_age' => null],
                            ['type' => 'web_search_result', 'url' => 'https://laravel-news.com/laravel-13', 'title' => 'Laravel 13', 'encrypted_content' => 'def', 'page_age' => null],
                        ],
                    ]),
                    $this->contentBlockStop(0),
                    $this->contentBlockStart(1, ['type' => 'text', 'text' => '', 'citations' => []]),
                    $this->contentBlockDelta(1, $citation),
                    $this->contentBlockDelta(1, ['type' => 'text_delta', 'text' => 'The latest version is Laravel 13.']),
                    $this->contentBlockStop(1),
                    $this->contentBlockStart(2, ['type' => 'text', 'text' => '', 'citations' => []]),
                    $this->contentBlockDelta(2, $citation),
                    $this->contentBlockDelta(2, ['type' => 'text_delta', 'text' => ' It ships with PHP 8.3 support.']),
                    $this->contentBlockStop(2),
                    $this->messageDelta('end_turn', 10),
                ]),
                status: 200,
                headers: ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $citations = array_map(
            fn (CitationEvent $e): array => [$e->citation->url, $e->citation->title],
            array_values(array_filter($this->collectStreamEvents(), fn ($e): bool => $e instanceof CitationEvent)),
        );

        expect($citations)->toBe([['https://laravel-news.com/laravel-13', 'Laravel 13']]);
    });
});

test('streaming without a stop reason throws', function (): void {
    Http::fake([
        'api.anthropic.com/*' => Http::response(
            body: $this->ssePayload([
                $this->messageStart(),
                $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Partial']),
            ]),
            status: 200,
            headers: ['Content-Type' => 'text/event-stream'],
        ),
    ]);

    $this->collectStreamEvents();
})->throws(StreamErrorException::class, 'The provider ended the stream without completing the step.');

test('a later message delta without a stop reason keeps the stop reason', function (): void {
    Http::fake([
        'api.anthropic.com/*' => Http::response(
            body: $this->ssePayload([
                $this->messageStart(),
                $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
                $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'Hello']),
                $this->contentBlockStop(0),
                $this->messageDelta('end_turn', 5),
                ['type' => 'message_delta', 'delta' => [], 'usage' => ['output_tokens' => 7]],
            ]),
            status: 200,
            headers: ['Content-Type' => 'text/event-stream'],
        ),
    ]);

    $events = $this->collectStreamEvents();

    expect(end($events))->toBeInstanceOf(StreamEnd::class)->reason->toBe(FinishReason::Stop->value);
});
