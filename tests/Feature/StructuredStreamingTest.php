<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\Data\ToolCall as ToolCallData;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Laravel\Ai\Responses\StructuredStreamedAgentResponse;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolInputDelta;
use Laravel\Ai\Streaming\Events\ToolInputStart;
use Laravel\Ai\Streaming\Events\ToolResult;
use Tests\Fixtures\Agents\AssistantAgent;
use Tests\Fixtures\Agents\NamedToolAgent;
use Tests\Fixtures\Agents\RememberingStructuredApprovableAgent;
use Tests\Fixtures\Agents\StructuredAgent;
use Tests\Fixtures\Agents\ToolUsingAgent;

function fakeEventStream(string $url, array $events): void
{
    Http::fake([$url => Http::response(
        collect($events)->map(fn (array $event): string => 'data: '.json_encode($event))->implode("\n\n")."\n\n",
        200,
        ['Content-Type' => 'text/event-stream'],
    )]);
}

test('a streamed structured agent yields json deltas and resolves the decoded output', function (): void {
    config(['ai.providers.openai.key' => 'test-key']);

    fakeEventStream('api.openai.com/*', [
        ['type' => 'response.created', 'response' => ['id' => 'resp_1', 'model' => 'gpt-5.4', 'status' => 'in_progress', 'output' => []]],
        ['type' => 'response.output_text.delta', 'delta' => '{"symbol":', 'item_id' => 'msg_1', 'output_index' => 0, 'content_index' => 0],
        ['type' => 'response.output_text.delta', 'delta' => '"Au"}', 'item_id' => 'msg_1', 'output_index' => 0, 'content_index' => 0],
        ['type' => 'response.output_text.done', 'text' => '{"symbol":"Au"}', 'item_id' => 'msg_1', 'output_index' => 0, 'content_index' => 0],
        ['type' => 'response.completed', 'response' => ['id' => 'resp_1', 'model' => 'gpt-5.4', 'status' => 'completed', 'output' => [], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]]],
    ]);

    $completed = null;

    $stream = (new StructuredAgent)->stream('Gold?', provider: 'openai')
        ->then(function (StreamedAgentResponse $response) use (&$completed): void {
            $completed = $response;
        });

    $deltas = collect($stream)->whereInstanceOf(TextDelta::class)->pluck('delta')->all();

    expect($deltas)->toBe(['{"symbol":', '"Au"}'])
        ->and($stream->structured)->toBe(['symbol' => 'Au'])
        ->and($completed)->toBeInstanceOf(StructuredStreamedAgentResponse::class)
        ->and($completed['symbol'])->toBe('Au')
        ->and($completed->toArray())->toBe(['symbol' => 'Au'])
        ->and(json_encode($completed))->toBe('{"symbol":"Au"}')
        ->and((string) $completed)->toBe('{"symbol":"Au"}');

    Http::assertSent(fn (Request $request): bool => $request['stream'] === true
        && $request['text']['format']['type'] === 'json_schema');
});

test('middleware and events receive the decoded output of a streamed step', function (): void {
    config(['ai.providers.openai.key' => 'test-key']);

    fakeEventStream('api.openai.com/*', [
        ['type' => 'response.created', 'response' => ['id' => 'resp_1', 'model' => 'gpt-5.4', 'status' => 'in_progress', 'output' => []]],
        ['type' => 'response.output_text.delta', 'delta' => '{"symbol":"Au"}', 'item_id' => 'msg_1', 'output_index' => 0, 'content_index' => 0],
        ['type' => 'response.completed', 'response' => ['id' => 'resp_1', 'model' => 'gpt-5.4', 'status' => 'completed', 'output' => [], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]]],
    ]);

    $seen = [];

    Event::listen(StepCompleted::class, function (StepCompleted $event) use (&$seen): void {
        $seen['event'] = $event->response->structured;
    });

    $agent = new class extends StructuredAgent implements HasMiddleware
    {
        public array $middleware = [];

        public function middleware(): array
        {
            return $this->middleware;
        }
    };

    $agent->middleware = [function (PendingStep $step, Closure $next) use (&$seen) {
        return $next($step)->then(function (StepResponse $response) use (&$seen): void {
            $seen['middleware'] = $response->structured;
        });
    }];

    $agent->stream('Gold?', provider: 'openai')->each(fn (): null => null);

    expect($seen)->toBe(['middleware' => ['symbol' => 'Au'], 'event' => ['symbol' => 'Au']]);
});

test('a commentary message before the answer is only left out when there is a schema', function (string $provider, string $agent, string $text, ?array $structured): void {
    config(["ai.providers.{$provider}.key" => 'test-key']);

    $message = fn (string $id, string $text): array => [
        'id' => $id, 'type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $text]],
    ];

    fakeEventStream('*', [
        ['type' => 'response.created', 'response' => ['id' => 'resp_1', 'model' => 'model-1']],
        ['type' => 'response.output_text.delta', 'delta' => 'Classifying the metal.', 'item_id' => 'msg_1'],
        ['type' => 'response.output_text.done', 'item_id' => 'msg_1'],
        ['type' => 'response.output_text.delta', 'delta' => '{"symbol":"Au"}', 'item_id' => 'msg_2'],
        ['type' => 'response.output_text.done', 'item_id' => 'msg_2'],
        ['type' => 'response.completed', 'response' => ['id' => 'resp_1', 'status' => 'completed', 'output' => [
            $message('msg_1', 'Classifying the metal.'), $message('msg_2', '{"symbol":"Au"}'),
        ], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]]],
    ]);

    $stream = (new $agent)->stream('Gold?', provider: $provider)->each(fn (): null => null);

    expect($stream->structured)->toBe($structured)
        ->and($stream->events->last()->steps->last()->text)->toBe($text);
})->with(['openai', 'xai'])->with([
    'with a schema' => [StructuredAgent::class, '{"symbol":"Au"}', ['symbol' => 'Au']],
    'without a schema' => [AssistantAgent::class, 'Classifying the metal.{"symbol":"Au"}', null],
]);

test('json split over the parts of one message is decoded as a whole', function (string $provider): void {
    config(["ai.providers.{$provider}.key" => 'test-key']);

    fakeEventStream('*', [
        ['type' => 'response.created', 'response' => ['id' => 'resp_1', 'model' => 'model-1']],
        ['type' => 'response.output_text.delta', 'delta' => '{"symbol":', 'item_id' => 'msg_1', 'content_index' => 0],
        ['type' => 'response.output_text.delta', 'delta' => '"Au"}', 'item_id' => 'msg_1', 'content_index' => 1],
        ['type' => 'response.completed', 'response' => ['id' => 'resp_1', 'status' => 'completed', 'output' => [
            ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'content' => [
                ['type' => 'output_text', 'text' => '{"symbol":'], ['type' => 'output_text', 'text' => '"Au"}'],
            ]],
        ], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]]],
    ]);

    $stream = (new StructuredAgent)->stream('Gold?', provider: $provider)->each(fn (): null => null);

    expect($stream->structured)->toBe(['symbol' => 'Au']);
})->with(['openai', 'xai']);

test('invalid json resolves to an empty structured output', function (): void {
    StructuredAgent::fake(['not json']);

    $stream = (new StructuredAgent)->stream('Gold?')->each(fn (): null => null);

    expect($stream->structured)->toBe([])
        ->and($stream->text)->toBe('not json');
});

test('a streamed agent without a schema has no structured output', function (): void {
    AssistantAgent::fake(['{"symbol":"Au"}']);

    $completed = null;

    $stream = (new AssistantAgent)->stream('Gold?')
        ->then(function (StreamedAgentResponse $response) use (&$completed): void {
            $completed = $response;
        })
        ->each(fn (): null => null);

    expect($stream->structured)->toBeNull()
        ->and($completed)->not->toBeInstanceOf(StructuredStreamedAgentResponse::class);
});

test('groq receives the schema in the instructions because it cannot stream a json schema format', function (): void {
    config(['ai.providers.groq.key' => 'test-key']);

    $chunk = fn (array $delta, ?string $reason = null): array => [
        'id' => 'chatcmpl-1', 'model' => 'openai/gpt-oss-20b',
        'choices' => [['index' => 0, 'delta' => (object) $delta, 'finish_reason' => $reason]],
    ];

    fakeEventStream('api.groq.com/*', [$chunk(['content' => '{"symbol":"Au"}']), $chunk([], 'stop')]);

    $stream = (new StructuredAgent)->stream('Gold?', provider: 'groq')->each(fn (): null => null);

    expect($stream->structured)->toBe(['symbol' => 'Au']);

    Http::assertSent(fn (Request $request): bool => ! isset($request['response_format'])
        && str_contains((string) $request['messages'][0]['content'], '"symbol"'));
});

test('groq thinking in front of the answer is left out of the structured output', function (): void {
    config(['ai.providers.groq.key' => 'test-key']);

    $chunk = fn (array $delta, ?string $reason = null): array => [
        'id' => 'chatcmpl-1', 'model' => 'qwen/qwen3.8-27b',
        'choices' => [['index' => 0, 'delta' => (object) $delta, 'finish_reason' => $reason]],
    ];

    fakeEventStream('api.groq.com/*', [
        $chunk(['content' => "<think>\nGold is {Au}."]),
        $chunk(['content' => "\n</think>\n\n"]),
        $chunk(['content' => '{"symbol":"Au"}']),
        $chunk([], 'stop'),
    ]);

    $stream = (new StructuredAgent)->stream('Gold?', provider: 'groq')->each(fn (): null => null);

    expect($stream->structured)->toBe(['symbol' => 'Au'])
        ->and($stream->events->last()->steps->last()->text)->toBe('{"symbol":"Au"}');
});

test('anthropic streams its synthetic output tool as text instead of a tool call', function (): void {
    config(['ai.providers.anthropic.key' => 'test-key', 'ai.providers.anthropic.use_native_structured_output' => false]);

    fakeEventStream('api.anthropic.com/*', [
        ['type' => 'message_start', 'message' => ['id' => 'msg_1', 'model' => 'claude-sonnet-4-6', 'role' => 'assistant', 'content' => [], 'usage' => ['input_tokens' => 10, 'output_tokens' => 0]]],
        ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'output_structured_data', 'input' => (object) []]],
        ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{"symbol":']],
        ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '"Au"}']],
        ['type' => 'content_block_stop', 'index' => 0],
        ['type' => 'message_delta', 'delta' => ['stop_reason' => 'tool_use'], 'usage' => ['output_tokens' => 5]],
    ]);

    $stream = (new StructuredAgent)->stream('Gold?', provider: 'anthropic')->each(fn (): null => null);

    expect($stream->structured)->toBe(['symbol' => 'Au'])
        ->and($stream->text)->toBe('{"symbol":"Au"}')
        ->and($stream->events->whereInstanceOf([ToolCall::class, ToolInputStart::class, ToolInputDelta::class]))->toBeEmpty();
});

test('anthropic streams a tool named like its synthetic output tool as a tool call without a schema', function (): void {
    config(['ai.providers.anthropic.key' => 'test-key']);

    fakeEventStream('api.anthropic.com/*', [
        ['type' => 'message_start', 'message' => ['id' => 'msg_1', 'model' => 'claude-sonnet-4-6', 'role' => 'assistant', 'content' => [], 'usage' => ['input_tokens' => 10, 'output_tokens' => 0]]],
        ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'output_structured_data', 'input' => (object) []]],
        ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{}']],
        ['type' => 'content_block_stop', 'index' => 0],
        ['type' => 'message_delta', 'delta' => ['stop_reason' => 'end_turn'], 'usage' => ['output_tokens' => 5]],
    ]);

    $stream = (new NamedToolAgent('output_structured_data'))->stream('Hi', provider: 'anthropic')->each(fn (): null => null);

    expect($stream->text)->toBe('')
        ->and($stream->events->whereInstanceOf(ToolCall::class))->toHaveCount(1)
        ->and($stream->events->whereInstanceOf(ToolInputDelta::class))->toHaveCount(1);
});

test('anthropic keeps its synthetic output apart from the text around it', function (): void {
    config(['ai.providers.anthropic.key' => 'test-key', 'ai.providers.anthropic.use_native_structured_output' => false]);

    $text = fn (int $index, string $text): array => [
        ['type' => 'content_block_start', 'index' => $index, 'content_block' => ['type' => 'text', 'text' => '']],
        ['type' => 'content_block_delta', 'index' => $index, 'delta' => ['type' => 'text_delta', 'text' => $text]],
        ['type' => 'content_block_stop', 'index' => $index],
    ];

    fakeEventStream('api.anthropic.com/*', [
        ['type' => 'message_start', 'message' => ['id' => 'msg_1', 'model' => 'claude-sonnet-4-6', 'role' => 'assistant', 'content' => [], 'usage' => ['input_tokens' => 10, 'output_tokens' => 0]]],
        ...$text(0, 'Here is the data.'),
        ['type' => 'content_block_start', 'index' => 1, 'content_block' => ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'output_structured_data', 'input' => (object) []]],
        ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{"symbol":']],
        ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '"Au"}']],
        ['type' => 'content_block_stop', 'index' => 1],
        ...$text(2, 'Done.'),
        ['type' => 'message_delta', 'delta' => ['stop_reason' => 'tool_use'], 'usage' => ['output_tokens' => 5]],
    ]);

    $stream = (new StructuredAgent)->stream('Gold?', provider: 'anthropic')->each(fn (): null => null);

    expect($stream->structured)->toBe(['symbol' => 'Au'])
        ->and($stream->text)->toBe("Here is the data.\n\n{\"symbol\":\"Au\"}\n\nDone.");
});

dataset('providers streaming structured output', function (): array {
    $chunk = fn (array $delta, ?string $reason = null): array => [
        'id' => 'chatcmpl-1', 'object' => 'chat.completion.chunk', 'model' => 'model-1',
        'choices' => [['index' => 0, 'delta' => $delta, 'finish_reason' => $reason]],
    ];

    $chat = [$chunk(['role' => 'assistant', 'content' => '{"symbol":']), $chunk(['content' => '"Au"}']), $chunk([], 'stop')];

    return [
        'anthropic' => ['anthropic', [
            ['type' => 'message_start', 'message' => ['id' => 'msg_1', 'model' => 'claude-sonnet-4-6', 'role' => 'assistant', 'content' => [], 'usage' => ['input_tokens' => 1, 'output_tokens' => 0]]],
            ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => '']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => '{"symbol":']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => '"Au"}']],
            ['type' => 'content_block_stop', 'index' => 0],
            ['type' => 'message_delta', 'delta' => ['stop_reason' => 'end_turn'], 'usage' => ['output_tokens' => 1]],
        ], 'output_config.format.type', 'json_schema'],
        'mistral' => ['mistral', $chat, 'response_format.type', 'json_schema'],
        'openrouter' => ['openrouter', $chat, 'response_format.type', 'json_schema'],
        'deepseek' => ['deepseek', $chat, 'response_format.type', 'json_object'],
        'xai' => ['xai', [
            ['type' => 'response.created', 'response' => ['id' => 'resp_1', 'model' => 'grok-4']],
            ['type' => 'response.output_text.delta', 'delta' => '{"symbol":'],
            ['type' => 'response.output_text.delta', 'delta' => '"Au"}'],
            ['type' => 'response.output_text.done'],
            ['type' => 'response.completed', 'response' => ['id' => 'resp_1', 'status' => 'completed', 'output' => [], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]]],
        ], 'text.format.type', 'json_schema'],
        'cohere' => ['cohere', [
            ['type' => 'message-start', 'id' => 'msg_1', 'delta' => ['message' => ['role' => 'assistant', 'content' => []]]],
            ['type' => 'content-start', 'index' => 0, 'delta' => ['message' => ['content' => ['type' => 'text', 'text' => '']]]],
            ['type' => 'content-delta', 'index' => 0, 'delta' => ['message' => ['content' => ['text' => '{"symbol":']]]],
            ['type' => 'content-delta', 'index' => 0, 'delta' => ['message' => ['content' => ['text' => '"Au"}']]]],
            ['type' => 'content-end', 'index' => 0],
            ['type' => 'message-end', 'delta' => ['finish_reason' => 'COMPLETE', 'usage' => ['tokens' => ['input_tokens' => 1, 'output_tokens' => 1]]]],
        ], 'response_format.type', 'json_object'],
        'gemini' => ['gemini', [
            ['event_type' => 'step.start', 'index' => 0, 'step' => ['type' => 'model_output']],
            ['event_type' => 'step.delta', 'index' => 0, 'delta' => ['type' => 'text', 'text' => '{"symbol":']],
            ['event_type' => 'step.delta', 'index' => 0, 'delta' => ['type' => 'text', 'text' => '"Au"}']],
            ['event_type' => 'step.stop', 'index' => 0],
            ['event_type' => 'interaction.completed', 'interaction' => ['id' => 'int_1', 'status' => 'completed', 'usage' => []]],
        ], 'response_format.schema.type', 'object'],
    ];
});

test('providers stream json text for the schema they were sent', function (string $provider, array $events, string $path, string $expected): void {
    config(["ai.providers.{$provider}.key" => 'test-key']);

    fakeEventStream('*', $events);

    $stream = (new StructuredAgent)->stream('Gold?', provider: $provider)->each(fn (): null => null);

    expect($stream->text)->toBe('{"symbol":"Au"}')
        ->and($stream->structured)->toBe(['symbol' => 'Au']);

    Http::assertSent(fn (Request $request): bool => data_get($request->data(), $path) === $expected);
})->with('providers streaming structured output');

test('ollama streams json text for the schema it was sent', function (): void {
    Http::fake(['*' => Http::response(implode("\n", array_map(json_encode(...), [
        ['model' => 'llama3.1:8b', 'message' => ['role' => 'assistant', 'content' => '{"symbol":'], 'done' => false],
        ['model' => 'llama3.1:8b', 'message' => ['role' => 'assistant', 'content' => '"Au"}'], 'done' => false],
        ['model' => 'llama3.1:8b', 'message' => ['role' => 'assistant', 'content' => ''], 'done' => true, 'done_reason' => 'stop'],
    ]))."\n")]);

    $stream = (new StructuredAgent)->stream('Gold?', provider: 'ollama')->each(fn (): null => null);

    expect($stream->structured)->toBe(['symbol' => 'Au']);

    Http::assertSent(fn (Request $request): bool => isset($request['format']['properties']['symbol']));
});

test('the final step is decoded when a tool runs first', function (): void {
    ToolUsingAgent::fake([
        new ToolCallData('call_1', 'FixedNumberGenerator', []),
        ['number' => 72],
    ]);

    $stream = (new ToolUsingAgent(fixed: true))->stream('Pick a number')->each(fn (): null => null);

    expect($stream->structured)->toBe(['number' => 72])
        ->and($stream->events->whereInstanceOf(ToolResult::class))->toHaveCount(1);
});

test('structured output survives a failover to the next provider', function (): void {
    config([
        'ai.providers.primary' => ['driver' => 'groq', 'key' => 'test-key'],
        'ai.providers.backup' => ['driver' => 'groq', 'key' => 'test-key'],
    ]);

    Http::fakeSequence()
        ->push(status: 429)
        ->push(implode("\n\n", [
            'data: '.json_encode(['id' => 'chatcmpl-1', 'model' => 'm', 'choices' => [['index' => 0, 'delta' => ['content' => '{"symbol":"Au"}'], 'finish_reason' => null]]]),
            'data: '.json_encode(['id' => 'chatcmpl-1', 'model' => 'm', 'choices' => [['index' => 0, 'delta' => [], 'finish_reason' => 'stop']]]),
        ])."\n\n");

    $stream = (new StructuredAgent)->stream('Gold?', provider: ['primary', 'backup'])->each(fn (): null => null);

    expect($stream->structured)->toBe(['symbol' => 'Au']);
});

test('a remembered structured stream stores its json as the assistant message', function (): void {
    RememberingStructuredApprovableAgent::fake([['number' => 5]]);

    $user = new class extends Model
    {
        protected $guarded = [];
    };

    $user->id = 1;

    $stream = (new RememberingStructuredApprovableAgent)->forUser($user)->stream('Pick a number')->each(fn (): null => null);

    expect($stream->structured)->toBe(['number' => 5])
        ->and(DB::table('agent_conversation_messages')->where('id', $stream->assistantMessageId)->value('content'))->toBe('{"number":5}');
});
