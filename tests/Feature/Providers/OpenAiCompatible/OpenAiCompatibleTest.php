<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Exceptions\StreamErrorException;
use Laravel\Ai\Promptable;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Streaming\Events\ToolCall as ToolCallEvent;
use Laravel\Ai\Streaming\Events\ToolInputError;
use Laravel\Ai\Streaming\Events\ToolResult as ToolResultEvent;
use Tests\Fixtures\Agents\AttributeAgent;
use Tests\Fixtures\Agents\AttributeToolChoiceAgent;
use Tests\Fixtures\Agents\MultiStepToolAgent;
use Tests\Fixtures\Agents\NestedStructuredAgent;
use Tests\Fixtures\Agents\StructuredAgent;
use Tests\Fixtures\Agents\ToolChoiceAgent;
use Tests\Fixtures\Tools\NonStrictTool;
use Tests\Fixtures\Tools\RandomNumberGenerator;

use function Laravel\Ai\agent;

beforeEach(function (): void {
    configureOpenAiCompatible();
});

test('throws when no url is configured', function (): void {
    config(['ai.providers.openai-compatible' => [
        'driver' => 'openai-compatible',
        'key' => 'test-key',
        'models' => ['text' => ['default' => 'local-model']],
    ]]);

    Http::fake(['*' => fakeOpenAiCompatibleResponse('Hello')]);

    expect(fn (): AgentResponse => agent()->prompt('Hello', provider: 'openai-compatible'))
        ->toThrow(InvalidArgumentException::class, "requires a 'url'");
});

test('throws when no default model is configured and none is passed', function (): void {
    config(['ai.providers.openai-compatible' => [
        'driver' => 'openai-compatible',
        'url' => 'http://localhost:1234/v1',
        'key' => 'test-key',
    ]]);

    expect(fn (): AgentResponse => agent()->prompt('Hello', provider: 'openai-compatible'))
        ->toThrow(InvalidArgumentException::class, 'requires a default text model');
});

test('text requests use the configured base url and path', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('Hello from local model')]);

    $response = agent()->prompt('Hello', provider: 'openai-compatible');

    expect($response->text)->toBe('Hello from local model')
        ->and($response->meta->provider)->toBe('openai-compatible');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'http://localhost:1234/v1/chat/completions');
});

test('request sends bearer token authorization', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('Hello')]);

    agent()->prompt('Hello', provider: 'openai-compatible');

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer test-key'));
});

test('request omits authorization header when no key is configured', function (): void {
    config(['ai.providers.openai-compatible' => [
        ...config('ai.providers.openai-compatible'),
        'key' => null,
    ]]);

    Http::fake(['*' => fakeOpenAiCompatibleResponse('Hello')]);

    agent()->prompt('Hello', provider: 'openai-compatible');

    Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('Authorization'));
});

test('request works when the key is absent from the config entirely', function (): void {
    config(['ai.providers.openai-compatible' => [
        'driver' => 'openai-compatible',
        'url' => 'http://localhost:1234/v1',
        'models' => ['text' => ['default' => 'local-model']],
    ]]);

    Http::fake(['*' => fakeOpenAiCompatibleResponse('Hello')]);

    agent()->prompt('Hello', provider: 'openai-compatible');

    Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('Authorization'));
});

test('structured output defaults to json schema response format', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('{"symbol": "Au"}')]);

    (new StructuredAgent)->prompt('What is the symbol for Gold?', provider: 'openai-compatible');

    Http::assertSent(function (Request $request): bool {
        $format = data_get(json_decode($request->body(), true), 'response_format');

        return $format['type'] === 'json_schema'
            && $format['json_schema']['strict'] === true;
    });
});

test('structured output without Strict attribute sends strict false in response format', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('{"elements": []}')]);

    (new NestedStructuredAgent)->prompt('List elements.', provider: 'openai-compatible');

    Http::assertSent(function (Request $request): bool {
        $format = data_get(json_decode($request->body(), true), 'response_format');

        return $format['type'] === 'json_schema'
            && $format['json_schema']['strict'] === false;
    });
});

test('structured response is correctly parsed', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('{"symbol": "Au"}')]);

    $response = (new StructuredAgent)->prompt('What is the symbol for Gold?', provider: 'openai-compatible');

    expect($response->structured['symbol'])->toBe('Au');
});

test('structured response tolerates a markdown code fence', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse("```json\n".'{"symbol": "Au"}'."\n```")]);

    $response = (new StructuredAgent)->prompt('What is the symbol for Gold?', provider: 'openai-compatible');

    expect($response->structured['symbol'])->toBe('Au');
});

test('required tool choice forces the model to call a tool', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('42')]);

    (new ToolChoiceAgent('required'))->prompt('Give me a number', provider: 'openai-compatible');

    Http::assertSent(fn (Request $request): bool => json_decode($request->body(), true)['tool_choice'] === 'required');
});

test('required tool choice can be set via attribute', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('42')]);

    (new AttributeToolChoiceAgent)->prompt('Give me a number', provider: 'openai-compatible');

    Http::assertSent(fn (Request $request): bool => json_decode($request->body(), true)['tool_choice'] === 'required');
});

test('named tool choice forces a specific function', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('42')]);

    (new ToolChoiceAgent(['tool' => 'custom_named_tool']))->prompt('Give me a number', provider: 'openai-compatible');

    Http::assertSent(fn (Request $request): bool => json_decode($request->body(), true)['tool_choice'] === [
        'type' => 'function',
        'function' => ['name' => 'custom_named_tool'],
    ]);
});

test('none tool choice prevents tool calls', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('Sure')]);

    (new ToolChoiceAgent('none'))->prompt('Just talk', provider: 'openai-compatible');

    Http::assertSent(fn (Request $request): bool => json_decode($request->body(), true)['tool_choice'] === 'none');
});

test('tool with Strict attribute omits strict by default', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('42')]);

    agent(tools: [new RandomNumberGenerator])->prompt('Give me a random number', provider: 'openai-compatible');

    Http::assertSent(function (Request $request): bool {
        $function = collect(data_get(json_decode($request->body(), true), 'tools'))
            ->firstWhere('function.name', 'RandomNumberGenerator')['function'];

        return ! array_key_exists('strict', $function);
    });
});

test('tool with Strict attribute sends strict true when strict tools are enabled on the instance', function (): void {
    config(['ai.providers.openai-compatible' => [
        ...config('ai.providers.openai-compatible'),
        'strict_tools' => true,
    ]]);

    Http::fake(['*' => fakeOpenAiCompatibleResponse('42')]);

    agent(tools: [new RandomNumberGenerator])->prompt('Give me a random number', provider: 'openai-compatible');

    Http::assertSent(function (Request $request): bool {
        $function = collect(data_get(json_decode($request->body(), true), 'tools'))
            ->firstWhere('function.name', 'RandomNumberGenerator')['function'];

        return $function === [
            'name' => 'RandomNumberGenerator',
            'description' => 'This tool can be used to generate cryptographically secure random numbers.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'min' => ['description' => 'The minimum value of the random number', 'default' => 1, 'type' => 'integer'],
                    'max' => ['description' => 'The maximum value of the random number', 'default' => 100, 'type' => 'integer'],
                ],
                'required' => ['min', 'max'],
                'additionalProperties' => false,
            ],
            'strict' => true,
        ];
    });
});

test('tool without Strict attribute omits strict when strict tools are enabled on the instance', function (): void {
    config(['ai.providers.openai-compatible' => [
        ...config('ai.providers.openai-compatible'),
        'strict_tools' => true,
    ]]);

    Http::fake(['*' => fakeOpenAiCompatibleResponse('ok')]);

    agent(tools: [new NonStrictTool])->prompt('Hi', provider: 'openai-compatible');

    Http::assertSent(function (Request $request): bool {
        $function = collect(data_get(json_decode($request->body(), true), 'tools'))
            ->firstWhere('function.name', 'NonStrictTool')['function'];

        return ! array_key_exists('strict', $function);
    });
});

test('max tokens uses the max_tokens field by default', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleResponse('Hello')]);

    (new AttributeAgent)->prompt('Hello', provider: 'openai-compatible');

    Http::assertSent(function (Request $request): bool {
        $body = json_decode($request->body(), true);

        return data_get($body, 'max_tokens') === 4096
            && ! array_key_exists('max_completion_tokens', $body);
    });
});

test('response usage is parsed using the openai standard shape', function (): void {
    Http::fake(['*' => Http::response([
        'id' => 'chatcmpl-1',
        'object' => 'chat.completion',
        'model' => 'local-model',
        'choices' => [[
            'index' => 0,
            'message' => ['role' => 'assistant', 'content' => 'Hello'],
            'finish_reason' => 'stop',
        ]],
        'usage' => [
            'prompt_tokens' => 100,
            'completion_tokens' => 50,
            'prompt_tokens_details' => ['cached_tokens' => 40],
            'completion_tokens_details' => ['reasoning_tokens' => 10],
        ],
    ])]);

    $response = agent()->prompt('Hello', provider: 'openai-compatible');

    expect($response->usage->inputTokens)->toBe(100)
        ->and($response->usage->outputTokens)->toBe(50)
        ->and($response->usage->cacheReadInputTokens)->toBe(40)
        ->and($response->usage->reasoningTokens)->toBe(10);
});

test('streaming omits stream_options by default', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleStream()]);

    foreach (agent()->stream('Hello', provider: 'openai-compatible') as $event) {
        // drain the stream
    }

    Http::assertSent(function (Request $request): bool {
        $body = json_decode($request->body(), true);

        return $body['stream'] === true
            && ! array_key_exists('stream_options', $body);
    });
});

test('streaming sends stream_options when configured on the instance', function (): void {
    config(['ai.providers.openai-compatible' => [
        ...config('ai.providers.openai-compatible'),
        'stream_options' => ['include_usage' => true],
    ]]);

    Http::fake(['*' => fakeOpenAiCompatibleStream()]);

    foreach (agent()->stream('Hello', provider: 'openai-compatible') as $event) {
        // drain the stream
    }

    Http::assertSent(fn (Request $request): bool => data_get(json_decode($request->body(), true), 'stream_options.include_usage') === true);
});

test('streaming sends stream_options supplied via provider options', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleStream()]);

    $agent = new class implements Agent, HasProviderOptions
    {
        use Promptable;

        public function instructions(): string
        {
            return 'You are a helpful assistant.';
        }

        public function providerOptions(Lab|string $provider): array
        {
            return ['stream_options' => ['include_usage' => true]];
        }
    };

    foreach ($agent->stream('Hello', provider: 'openai-compatible') as $event) {
        // drain the stream
    }

    Http::assertSent(fn (Request $request): bool => data_get(json_decode($request->body(), true), 'stream_options.include_usage') === true);
});

test('custom named instances use their own configured base url and model', function (): void {
    config(['ai.providers.lm-studio' => [
        'driver' => 'openai-compatible',
        'url' => 'http://localhost:4321/v1',
        'key' => 'lm-studio-key',
        'models' => ['text' => ['default' => 'lm-studio-model']],
    ]]);

    Http::fake(['*' => fakeOpenAiCompatibleResponse('Hello from LM Studio')]);

    $response = agent()->prompt('Hello', provider: 'lm-studio');

    expect($response->text)->toBe('Hello from LM Studio')
        ->and($response->meta->provider)->toBe('lm-studio');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://localhost:4321/v1/chat/completions'
        && $request->hasHeader('Authorization', 'Bearer lm-studio-key')
        && data_get(json_decode($request->body(), true), 'model') === 'lm-studio-model');
});

test('named instances resolve provider options by their instance name', function (): void {
    config(['ai.providers.lm-studio' => [
        'driver' => 'openai-compatible',
        'url' => 'http://localhost:4321/v1',
        'key' => 'lm-studio-key',
        'models' => ['text' => ['default' => 'lm-studio-model']],
    ]]);

    config(['ai.providers.vllm' => [
        'driver' => 'openai-compatible',
        'url' => 'http://localhost:8000/v1',
        'key' => 'vllm-key',
        'models' => ['text' => ['default' => 'vllm-model']],
    ]]);

    Http::fake(['*' => fakeOpenAiCompatibleResponse('Hello')]);

    $agent = new class implements Agent, HasProviderOptions
    {
        use Promptable;

        public function instructions(): string
        {
            return 'You are a helpful assistant.';
        }

        public function providerOptions(Lab|string $provider): array
        {
            return match ($provider) {
                'lm-studio' => ['top_k' => 40],
                'vllm' => ['top_k' => 10],
                default => [],
            };
        }
    };

    $agent->prompt('Hello', provider: 'lm-studio');
    $agent->prompt('Hello', provider: 'vllm');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://localhost:4321/v1/chat/completions'
        && data_get(json_decode($request->body(), true), 'top_k') === 40);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://localhost:8000/v1/chat/completions'
        && data_get(json_decode($request->body(), true), 'top_k') === 10);
});

function fakeOpenAiCompatibleResponse(string $content)
{
    return Http::response([
        'id' => 'chatcmpl-123',
        'object' => 'chat.completion',
        'model' => 'local-model',
        'choices' => [[
            'index' => 0,
            'message' => ['role' => 'assistant', 'content' => $content],
            'finish_reason' => 'stop',
        ]],
        'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1],
    ]);
}

test('prompting runs a tool call that finishes with stop', function (): void {
    Http::fakeSequence()
        ->push([
            'id' => 'chatcmpl-123',
            'object' => 'chat.completion',
            'model' => 'local-model',
            'choices' => [[
                'index' => 0,
                'message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [fakeOpenAiCompatibleToolCall('call_123', '{}')]],
                'finish_reason' => 'stop',
            ]],
        ])
        ->pushResponse(fakeOpenAiCompatibleResponse('Done'));

    $response = (new MultiStepToolAgent)->prompt('Generate', provider: 'openai-compatible');

    expect($response->toolResults)->toHaveCount(1)
        ->and($response->text)->toBe('Done');
});

test('streaming runs a tool call that arrives without an index', function (): void {
    Http::fakeSequence()
        ->pushResponse(fakeOpenAiCompatibleToolCallStream([
            [fakeOpenAiCompatibleToolCall('call_123', '')],
            [['function' => ['arguments' => '{}']]],
        ], 'tool_calls'))
        ->pushResponse(fakeOpenAiCompatibleStream());

    $events = collect((new MultiStepToolAgent)->stream('Generate', provider: 'openai-compatible'));

    expect($events->filter(fn ($event): bool => $event instanceof ToolCallEvent))->toHaveCount(1)
        ->and($events->filter(fn ($event): bool => $event instanceof ToolResultEvent))->toHaveCount(1);
});

test('streaming runs a tool call that finishes with stop', function (): void {
    Http::fakeSequence()
        ->pushResponse(fakeOpenAiCompatibleToolCallStream([
            [['index' => 0] + fakeOpenAiCompatibleToolCall('call_123', '{}')],
        ], 'stop'))
        ->pushResponse(fakeOpenAiCompatibleStream());

    $events = collect((new MultiStepToolAgent)->stream('Generate', provider: 'openai-compatible'));

    expect($events->filter(fn ($event): bool => $event instanceof ToolCallEvent))->toHaveCount(1)
        ->and($events->filter(fn ($event): bool => $event instanceof ToolResultEvent))->toHaveCount(1);
});

test('streaming runs two whole tool calls that arrive without an index', function (): void {
    Http::fakeSequence()
        ->pushResponse(fakeOpenAiCompatibleToolCallStream([
            [fakeOpenAiCompatibleToolCall('call_1', '{}')],
            [fakeOpenAiCompatibleToolCall('call_2', '{}')],
        ], 'tool_calls'))
        ->pushResponse(fakeOpenAiCompatibleStream());

    $events = collect((new MultiStepToolAgent)->stream('Generate', provider: 'openai-compatible'));

    expect($events->filter(fn ($event): bool => $event instanceof ToolCallEvent))->toHaveCount(2)
        ->and($events->filter(fn ($event): bool => $event instanceof ToolResultEvent))->toHaveCount(2);
});

test('streaming emits the tool input as it arrives, before the tool call', function (): void {
    Http::fakeSequence()
        ->pushResponse(fakeOpenAiCompatibleToolCallStream([
            [fakeOpenAiCompatibleToolCall('call_123', '')],
            [['function' => ['arguments' => '{"sta']]],
            [['function' => ['arguments' => 'rt":1}']]],
        ], 'tool_calls'))
        ->pushResponse(fakeOpenAiCompatibleStream());

    $events = (new MultiStepToolAgent)->stream('Generate', provider: 'openai-compatible');

    expect(toolInputEvents($events))->toBe([
        ['start', 'call_123', 'FixedNumberGenerator'],
        ['delta', 'call_123', '{"sta'],
        ['delta', 'call_123', 'rt":1}'],
        ['call', 'call_123', ['start' => 1]],
    ]);
});

test('streaming emits no tool input for a call whose id arrives after it starts', function (): void {
    Http::fakeSequence()
        ->pushResponse(fakeOpenAiCompatibleToolCallStream([
            [['index' => 0, 'function' => ['name' => 'FixedNumberGenerator', 'arguments' => '{"sta']]],
            [['index' => 0, 'id' => 'call_123', 'function' => ['arguments' => 'rt":1}']]],
        ], 'tool_calls'))
        ->pushResponse(fakeOpenAiCompatibleStream());

    $events = toolInputEvents((new MultiStepToolAgent)->stream('Generate', provider: 'openai-compatible'));

    expect(array_column($events, 0))->toBe(['call'])
        ->and($events[0][2])->toBe(['start' => 1]);
});

test('streaming fails tool calls cut off by the length limit instead of running them', function (): void {
    Http::fake(['*' => fakeOpenAiCompatibleToolCallStream([
        [['index' => 0] + fakeOpenAiCompatibleToolCall('call_123', '{"min":')],
    ], 'length')]);

    $events = collect((new MultiStepToolAgent)->stream('Generate', provider: 'openai-compatible'));
    $errors = $events->whereInstanceOf(ToolInputError::class)->values();

    expect($events->filter(fn ($event): bool => $event instanceof ToolCallEvent))->toBeEmpty()
        ->and($events->filter(fn ($event): bool => $event instanceof ToolResultEvent))->toBeEmpty()
        ->and($errors)->toHaveCount(1)
        ->and($errors[0])->toolId->toBe('call_123')->input->toBe('{"min":');
});

function fakeOpenAiCompatibleToolCall(string $id, string $arguments): array
{
    return [
        'id' => $id,
        'type' => 'function',
        'function' => ['name' => 'FixedNumberGenerator', 'arguments' => $arguments],
    ];
}

/**
 * @param  array<int, array<int, array>>  $toolCallDeltas
 */
function fakeOpenAiCompatibleToolCallStream(array $toolCallDeltas, string $finish)
{
    $chunk = fn (array $delta, ?string $finish = null): string => 'data: '.json_encode([
        'id' => 'chatcmpl-123',
        'object' => 'chat.completion.chunk',
        'model' => 'local-model',
        'choices' => [['index' => 0, 'delta' => $delta, 'finish_reason' => $finish]],
    ]);

    $body = implode("\n\n", [
        ...array_map(fn (array $toolCalls): string => $chunk(['tool_calls' => $toolCalls]), $toolCallDeltas),
        $chunk([], $finish),
        'data: [DONE]',
    ])."\n\n";

    return Http::response($body, 200, ['Content-Type' => 'text/event-stream']);
}

function fakeOpenAiCompatibleStream()
{
    $chunk = fn (array $delta, ?string $finish = null): string => 'data: '.json_encode([
        'id' => 'chatcmpl-123',
        'object' => 'chat.completion.chunk',
        'model' => 'local-model',
        'choices' => [['index' => 0, 'delta' => $delta, 'finish_reason' => $finish]],
    ]);

    $body = implode("\n\n", [
        $chunk(['role' => 'assistant', 'content' => 'Hello']),
        $chunk([], 'stop'),
        'data: [DONE]',
    ])."\n\n";

    return Http::response($body, 200, ['Content-Type' => 'text/event-stream']);
}

test('streaming without a finish reason throws', function (): void {
    Http::fake(['*' => Http::response('data: '.json_encode([
        'id' => 'chatcmpl-123',
        'object' => 'chat.completion.chunk',
        'model' => 'local-model',
        'choices' => [['index' => 0, 'delta' => ['role' => 'assistant', 'content' => 'Partial'], 'finish_reason' => null]],
    ])."\n\n", 200, ['Content-Type' => 'text/event-stream'])]);

    iterator_to_array(agent()->stream('Hi', provider: 'openai-compatible'));
})->throws(StreamErrorException::class, 'The provider ended the stream without completing the step.');
