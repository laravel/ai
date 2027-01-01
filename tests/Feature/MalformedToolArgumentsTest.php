<?php

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Streaming\Events\ToolApprovalRequest;
use Laravel\Ai\Streaming\Events\ToolResult;
use Laravel\Ai\Tools\Request;
use Tests\Fixtures\Tools\ApprovableNumberGenerator;

use function Laravel\Ai\agent;

class DeleteOrders implements Tool
{
    public array $calls = [];

    public function description(): string
    {
        return 'Delete the orders that match the filters.';
    }

    public function handle(Request $request): string
    {
        $this->calls[] = $request->all();

        return 'Deleted.';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['customer' => $schema->string()];
    }
}

function chatTurn(array $message, string $finishReason, bool $stream): PromiseInterface
{
    $body = [
        'id' => 'chat_1',
        'model' => 'test-model',
        'choices' => [['index' => 0, $stream ? 'delta' : 'message' => $message, 'finish_reason' => $finishReason]],
        'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1],
    ];

    return Http::response($stream ? 'data: '.json_encode($body)."\n\ndata: [DONE]\n\n" : $body);
}

function responsesTurn(array $item, bool $stream): PromiseInterface
{
    $response = ['id' => 'resp_1', 'model' => 'test-model', 'status' => 'completed', 'output' => [$item], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]];

    if (! $stream) {
        return Http::response($response);
    }

    $events = [
        ['type' => 'response.created', 'response' => ['id' => 'resp_1', 'model' => 'test-model']],
        ...$item['type'] === 'function_call' ? [
            ['type' => 'response.output_item.added', 'output_index' => 0, 'item' => [...$item, 'arguments' => '']],
            ['type' => 'response.function_call_arguments.done', 'output_index' => 0, 'item_id' => $item['id'], 'arguments' => $item['arguments']],
        ] : [
            ['type' => 'response.output_text.delta', 'delta' => 'Sorry.'],
        ],
        ['type' => 'response.completed', 'response' => $response],
    ];

    return Http::response(implode('', array_map(fn (array $event): string => 'data: '.json_encode($event)."\n\n", $events)));
}

function fakeToolCall(string $provider, string $arguments, bool $stream, string $tool = 'DeleteOrders'): void
{
    config([
        "ai.providers.{$provider}.key" => 'test-key',
        'ai.providers.compatible' => ['driver' => 'openai-compatible', 'key' => 'test-key', 'url' => 'http://localhost/v1'],
    ]);

    Http::fake(['*' => Http::sequence(in_array($provider, ['openai', 'xai'], true) ? [
        responsesTurn(['type' => 'function_call', 'id' => 'fc_1', 'call_id' => 'call_1', 'name' => $tool, 'arguments' => $arguments], $stream),
        responsesTurn(['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Sorry.']]], $stream),
    ] : [
        chatTurn(['role' => 'assistant', 'content' => '', 'tool_calls' => [['index' => 0, 'id' => 'call_1', 'type' => 'function', 'function' => ['name' => $tool, 'arguments' => $arguments]]]], 'tool_calls', $stream),
        chatTurn(['role' => 'assistant', 'content' => 'Sorry.'], 'stop', $stream),
    ])]);
}

dataset('providers', ['openai', 'xai', 'compatible', 'deepseek', 'groq', 'mistral', 'openrouter']);

dataset('malformed arguments', [
    'cut off' => '{"customer": "acme"',
    'a raw line break' => "{\"customer\": \"acme\n\"}",
    'not an object' => '"acme"',
]);

test('a tool is not run with empty arguments when the model wrote malformed ones', function (string $provider, string $arguments): void {
    fakeToolCall($provider, $arguments, stream: false);

    $response = agent(tools: [$tool = new DeleteOrders])->prompt('Delete the orders of acme.', provider: $provider, model: 'test-model');

    expect($tool->calls)->toBe([])
        ->and($response->text)->toBe('Sorry.')
        ->and($response->toolResults[0]->successful())->toBeFalse()
        ->and($response->toolResults[0]->error())->toContain('not a valid JSON object', $arguments);

    Http::assertSentCount(2);
})->with('providers')->with('malformed arguments');

test('a tool is not run with empty arguments when the model streamed malformed ones', function (string $provider, string $arguments): void {
    fakeToolCall($provider, $arguments, stream: true);

    $events = iterator_to_array(agent(tools: [$tool = new DeleteOrders])->stream('Delete the orders of acme.', provider: $provider, model: 'test-model'), false);

    expect($tool->calls)->toBe([])
        ->and(collect($events)->whereInstanceOf(ToolResult::class)->sole()->error)->toContain('not a valid JSON object', $arguments);

    Http::assertSentCount(2);
})->with('providers')->with('malformed arguments');

test('approval is not requested for malformed arguments', function (): void {
    fakeToolCall('openai', '{"start": 1', stream: true, tool: 'ApprovableNumberGenerator');

    $events = collect(agent(tools: [new ApprovableNumberGenerator])->stream('Delete the orders of acme.', provider: 'openai', model: 'test-model'));

    expect($events->whereInstanceOf(ToolApprovalRequest::class))->toBeEmpty()
        ->and($events->whereInstanceOf(ToolResult::class)->sole()->successful)->toBeFalse();
});

test('a tool still runs when the model wrote no arguments', function (string $arguments): void {
    fakeToolCall('openai', $arguments, stream: false);

    agent(tools: [$tool = new DeleteOrders])->prompt('Delete all orders.', provider: 'openai', model: 'test-model');

    expect($tool->calls)->toBe([[]]);
})->with(['', '{}', 'null']);
