<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Approvals\Decisions;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolInputDelta;
use Laravel\Ai\Streaming\Events\ToolInputStart;
use Tests\Fixtures\Agents\AssistantAgent;
use Tests\Fixtures\Agents\RememberingStructuredApprovableAgent;
use Tests\Fixtures\Agents\StructuredAgent;

function fakeEventStream(array $events): void
{
    Http::fake(['*' => Http::response(
        collect($events)->map(fn (array $event): string => 'data: '.json_encode($event)."\n\n")->join(''),
        headers: ['Content-Type' => 'text/event-stream'],
    )]);
}

test('a structured agent streams its json as text and resolves the decoded output', function (): void {
    config(['ai.providers.mistral.key' => 'test-key']);

    fakeEventStream([
        ['id' => 'chat_1', 'model' => 'mistral-large-latest', 'choices' => [['index' => 0, 'delta' => ['role' => 'assistant', 'content' => '{"symbol":'], 'finish_reason' => null]]],
        ['id' => 'chat_1', 'model' => 'mistral-large-latest', 'choices' => [['index' => 0, 'delta' => ['content' => '"Au"}'], 'finish_reason' => 'stop']]],
    ]);

    $completed = null;

    $stream = (new StructuredAgent)->stream('Gold?', provider: 'mistral')
        ->then(function (StreamedAgentResponse $response) use (&$completed): void {
            $completed = $response;
        });

    $deltas = collect($stream)->whereInstanceOf(TextDelta::class)->pluck('delta')->all();

    expect($deltas)->toBe(['{"symbol":', '"Au"}'])
        ->and($stream->structured)->toBe(['symbol' => 'Au'])
        ->and($completed->structured)->toBe(['symbol' => 'Au']);

    Http::assertSent(fn (Request $request): bool => $request['stream'] === true
        && isset($request['response_format']['json_schema']['schema']['properties']['symbol']));
});

test('a message before the answer is only left out when there is a schema', function (string $provider, string $agent, string $text, ?array $structured): void {
    config(["ai.providers.{$provider}.key" => 'test-key']);

    fakeEventStream([
        ['type' => 'response.created', 'response' => ['id' => 'resp_1', 'model' => 'model-1']],
        ['type' => 'response.output_text.delta', 'delta' => 'Classifying the metal.', 'item_id' => 'msg_1'],
        ['type' => 'response.output_text.done', 'item_id' => 'msg_1'],
        ['type' => 'response.output_text.delta', 'delta' => '{"symbol":"Au"}', 'item_id' => 'msg_2'],
        ['type' => 'response.output_text.done', 'item_id' => 'msg_2'],
        ['type' => 'response.completed', 'response' => ['id' => 'resp_1', 'status' => 'completed', 'output' => []]],
    ]);

    $stream = (new $agent)->stream('Gold?', provider: $provider)->each(fn (): null => null);

    expect($stream->structured)->toBe($structured)
        ->and($stream->events->last()->steps->last()->text)->toBe($text);
})->with(['openai', 'xai'])->with([
    'with a schema' => [StructuredAgent::class, '{"symbol":"Au"}', ['symbol' => 'Au']],
    'without a schema' => [AssistantAgent::class, 'Classifying the metal.{"symbol":"Au"}', null],
]);

test('anthropic streams the input of its synthetic output tool as text', function (): void {
    config(['ai.providers.anthropic.key' => 'test-key', 'ai.providers.anthropic.use_native_structured_output' => false]);

    fakeEventStream([
        ['type' => 'message_start', 'message' => ['id' => 'msg_1', 'model' => 'claude-sonnet-4-6']],
        ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => '']],
        ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => 'Here you go.']],
        ['type' => 'content_block_stop', 'index' => 0],
        ['type' => 'content_block_start', 'index' => 1, 'content_block' => ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'output_structured_data', 'input' => (object) []]],
        ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{"symbol":']],
        ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '"Au"}']],
        ['type' => 'content_block_stop', 'index' => 1],
        ['type' => 'message_delta', 'delta' => ['stop_reason' => 'tool_use']],
    ]);

    $stream = (new StructuredAgent)->stream('Gold?', provider: 'anthropic')->each(fn (): null => null);

    expect($stream->structured)->toBe(['symbol' => 'Au'])
        ->and($stream->text)->toBe("Here you go.\n\n{\"symbol\":\"Au\"}")
        ->and($stream->events->whereInstanceOf([ToolCall::class, ToolInputStart::class, ToolInputDelta::class]))->toBeEmpty();
});

test('groq receives the schema as instructions and its reasoning is left out of the answer', function (): void {
    config(['ai.providers.groq.key' => 'test-key']);

    fakeEventStream([
        ['id' => 'chatcmpl-1', 'model' => 'qwen/qwen3.8-27b', 'choices' => [['index' => 0, 'delta' => ['content' => "<think>\nGold is {Au}."], 'finish_reason' => null]]],
        ['id' => 'chatcmpl-1', 'model' => 'qwen/qwen3.8-27b', 'choices' => [['index' => 0, 'delta' => ['content' => "\n</think>\n\n"], 'finish_reason' => null]]],
        ['id' => 'chatcmpl-1', 'model' => 'qwen/qwen3.8-27b', 'choices' => [['index' => 0, 'delta' => ['content' => '{"symbol":"Au"}'], 'finish_reason' => 'stop']]],
    ]);

    $stream = (new StructuredAgent)->stream('Gold?', provider: 'groq')->each(fn (): null => null);

    expect($stream->structured)->toBe(['symbol' => 'Au'])
        ->and($stream->events->last()->steps->last()->text)->toBe('{"symbol":"Au"}');

    Http::assertSent(fn (Request $request): bool => ! isset($request['response_format'])
        && str_contains((string) $request['messages'][0]['content'], '"symbol"'));
});

test('step middleware receives the decoded output of a streamed step', function (): void {
    config(['ai.providers.mistral.key' => 'test-key']);

    fakeEventStream([
        ['id' => 'chat_1', 'model' => 'mistral-large-latest', 'choices' => [['index' => 0, 'delta' => ['content' => '{"symbol":"Au"}'], 'finish_reason' => 'stop']]],
    ]);

    $agent = new class extends StructuredAgent implements HasMiddleware
    {
        public ?array $seen = null;

        public function middleware(): array
        {
            return [fn (PendingStep $step, Closure $next): StepResult => $next($step)->then(function (StepResponse $response): void {
                $this->seen = $response->structured;
            })];
        }
    };

    $agent->stream('Gold?', provider: 'mistral')->each(fn (): null => null);

    expect($agent->seen)->toBe(['symbol' => 'Au']);
});

test('a run stopped by middleware resolves to an empty array', function (): void {
    $agent = new class extends StructuredAgent implements HasMiddleware
    {
        public function middleware(): array
        {
            return [fn (): StepResult => StepResult::stop()];
        }
    };

    $agent::fake();

    expect($agent->stream('Gold?')->each(fn (): null => null)->structured)->toBe([]);
});

test('output that is not json resolves to an empty array', function (): void {
    StructuredAgent::fake(['not json']);

    $stream = (new StructuredAgent)->stream('Gold?')->each(fn (): null => null);

    expect($stream->structured)->toBe([])
        ->and($stream->text)->toBe('not json');
});

test('a remembered structured agent streams, pauses and resumes like it does when prompted', function (bool $approved, array $structured, string $content): void {
    config(['ai.conversations.generate_title' => false]);

    $pause = AgentResponse::fakeWithPendingApprovals([new PendingApproval('call_1', 'ApprovableNumberGenerator', [])]);

    $pause->text = 'Let me pick one.';

    RememberingStructuredApprovableAgent::fake([$pause, ['number' => 72]]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingStructuredApprovableAgent)->forUser($user)->stream('Pick a number')->each(fn (): null => null);

    expect($paused->structured)->toBe([]);

    $resumed = (new RememberingStructuredApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->stream(Decisions::from(['call_1' => $approved]))
        ->each(fn (): null => null);

    expect($resumed->structured)->toBe($structured)
        ->and(DB::table('agent_conversation_messages')->where('role', 'assistant')->value('content'))->toBe($content);
})->with([
    'approved' => [true, ['number' => 72], '{"number":72}'],
    'rejected' => [false, [], 'Let me pick one.'],
]);
