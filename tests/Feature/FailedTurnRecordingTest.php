<?php

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Storage\DatabaseConversationStore;
use Tests\Fixtures\Agents\RememberingAssistantAgent;
use Tests\Fixtures\Agents\RememberingFailingToolAgent;
use Tests\Fixtures\Agents\RememberingStructuredApprovableAgent;
use Tests\Fixtures\Agents\RememberingToolUsingAgent;
use Tests\Fixtures\ConversationStores\DecoratedConversationStore;

beforeEach(function (): void {
    Config::set('ai.conversations.generate_title', false);
    Config::set('ai.providers.anthropic.key', 'test-key');
});

function anthropicToolTurn(string $id, string $name = 'FixedNumberGenerator'): array
{
    return [
        'id' => 'msg_'.$id,
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-sonnet-4-6',
        'content' => [['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => (object) []]],
        'stop_reason' => 'tool_use',
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ];
}

function failedAssistantRow(): ?object
{
    return DB::table('agent_conversation_messages')->where('role', 'assistant')->first();
}

function anthropicToolStream(string $id, string $name = 'FixedNumberGenerator'): string
{
    return implode("\n\n", array_map(fn (array $event): string => 'data: '.json_encode($event), [
        ['type' => 'message_start', 'message' => ['id' => 'msg_1', 'model' => 'claude-sonnet-4-6', 'role' => 'assistant', 'content' => [], 'usage' => ['input_tokens' => 10, 'output_tokens' => 0]]],
        ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => (object) []]],
        ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{}']],
        ['type' => 'content_block_stop', 'index' => 0],
        ['type' => 'message_delta', 'delta' => ['stop_reason' => 'tool_use'], 'usage' => ['output_tokens' => 5]],
    ]))."\n\n";
}

test('a turn that dies after a tool ran keeps the step and its result', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(anthropicToolTurn('toolu_1'))
        ->pushStatus(500)
        ->pushStatus(500)
        ->pushStatus(500),
    ]);

    expect(fn (): AgentResponse => (new RememberingToolUsingAgent)->forUser((object) ['id' => 1])->prompt('Go', provider: 'anthropic'))
        ->toThrow(RequestException::class);

    $row = failedAssistantRow();

    expect($row->status)->toBe(MessageStatus::Failed->value)
        ->and(json_decode($row->meta, true)['error'])->not->toBeEmpty()
        ->and($row->steps)->json()->toHaveCount(1)
        ->{'0'}->tool_calls->toHaveCount(1)->each->toMatchArray(['id' => 'toolu_1', 'result' => '72019'])
        ->and(DB::table('agent_conversation_messages')->where('role', 'user')->count())->toBe(1);
});

test('a failed turn replays its answered call and flags the one it never answered', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(anthropicToolTurn('toolu_1'))
        ->pushStatus(500)
        ->pushStatus(500)
        ->pushStatus(500),
    ]);

    $agent = (new RememberingToolUsingAgent)->forUser((object) ['id' => 1]);

    expect(fn (): AgentResponse => $agent->prompt('Go', provider: 'anthropic'))->toThrow(RequestException::class);

    $conversationId = DB::table('agent_conversations')->value('id');

    $messages = (new DatabaseConversationStore)->getLatestConversationMessages($conversationId, 10);

    expect($messages->last())->toBeInstanceOf(ToolResultMessage::class)
        ->toolResults->toHaveCount(1)->each->toMatchObject(['id' => 'toolu_1', 'result' => '72019'])
        ->and($messages[1])->toBeInstanceOf(AssistantMessage::class)
        ->toolCalls->toHaveCount(1)->each->toMatchObject(['id' => 'toolu_1']);
});

test('a prompt sent after a turn that died on a tool call is stored before its run', function (): void {
    $inFlight = [];

    Http::fake(['api.anthropic.com/*' => function (Request $request) use (&$inFlight): PromiseInterface {
        $inFlight[] = DB::table('agent_conversation_messages')->orderBy('id')->pluck('content')->all();

        return match (true) {
            count($inFlight) === 1 => Http::response(anthropicToolTurn('toolu_1')),
            str_contains($request->body(), 'Again') => Http::response([...anthropicToolTurn('done'), 'content' => [['type' => 'text', 'text' => 'Done.']], 'stop_reason' => 'end_turn']),
            default => Http::response(['error' => 'boom'], 500),
        };
    }]);

    $user = (object) ['id' => 1];

    expect(fn (): AgentResponse => (new RememberingToolUsingAgent)->forUser($user)->prompt('Go', provider: 'anthropic'))
        ->toThrow(RequestException::class);

    (new RememberingToolUsingAgent)->continueLastConversation($user)->prompt('Again', provider: 'anthropic');

    expect(end($inFlight))->toBe(['Go', '', 'Again'])
        ->and(collect(Http::recorded()->last()[0]->data()['messages'])->pluck('role')->all())->toBe(['user', 'assistant', 'user', 'user']);
});

test('a turn that dies before any step fails the prompt it had stored', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::response(['error' => 'boom'], 500)]);

    expect(fn (): AgentResponse => (new RememberingAssistantAgent)->forUser((object) ['id' => 1])->prompt('Go', provider: 'anthropic'))
        ->toThrow(RequestException::class);

    $row = failedAssistantRow();

    expect(DB::table('agent_conversation_messages')->orderBy('id')->pluck('content', 'role')->all())->toBe(['user' => 'Go', 'assistant' => ''])
        ->and($row->status)->toBe(MessageStatus::Failed->value)
        ->and(json_decode($row->meta, true))->toMatchArray(['provider' => 'anthropic'])->error->not->toBeEmpty()
        ->and($row->conversation_id)->toBe(DB::table('agent_conversations')->value('id'));
});

test('a stream that dies before any step fails the prompt it had stored', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::response(['error' => 'boom'], 500)]);

    $stream = (new RememberingAssistantAgent)->forUser((object) ['id' => 1])->stream('Go', provider: 'anthropic');

    expect(function () use ($stream): void {
        foreach ($stream as $event) {
            //
        }
    })->toThrow(RequestException::class);

    expect(DB::table('agent_conversation_messages')->orderBy('id')->pluck('status', 'role')->all())
        ->toBe(['user' => MessageStatus::Completed->value, 'assistant' => MessageStatus::Failed->value])
        ->and(failedAssistantRow()->conversation_id)->toBe($stream->conversationId);
});

test('a turn that dies before its run is set up fails the prompt it had stored', function (): void {
    expect(fn (): StreamableAgentResponse => (new RememberingStructuredApprovableAgent)->forUser((object) ['id' => 1])->stream('Go', provider: 'anthropic'))
        ->toThrow(InvalidArgumentException::class);

    expect(DB::table('agent_conversation_messages')->orderBy('id')->pluck('role')->all())->toBe(['user', 'assistant'])
        ->and(failedAssistantRow()->status)->toBe(MessageStatus::Failed->value)
        ->and(json_decode(failedAssistantRow()->meta, true))->toMatchArray([
            'provider' => 'anthropic',
            'error' => 'Streaming structured output is not currently supported.',
        ]);
});

test('a prompt that failed before any step is sent unanswered ahead of the next one', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->pushStatus(500)
        ->push([
            'id' => 'msg_1',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-sonnet-4-6',
            'content' => [['type' => 'text', 'text' => 'Done.']],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ]),
    ]);

    $user = (object) ['id' => 1];

    expect(fn (): AgentResponse => (new RememberingToolUsingAgent)->forUser($user)->prompt('Go', provider: 'anthropic'))
        ->toThrow(RequestException::class);

    (new RememberingToolUsingAgent)->continueLastConversation($user)->prompt('Again', provider: 'anthropic');

    expect(collect(Http::recorded()->last()[0]->data()['messages'])->map(fn (array $message): string => $message['role'].': '.$message['content'][0]['text'])->all())
        ->toBe(['user: Go', 'user: Again'])
        ->and(DB::table('agent_conversation_messages')->orderBy('id')->pluck('status')->all())
        ->toBe([MessageStatus::Completed->value, MessageStatus::Failed->value, MessageStatus::Completed->value, MessageStatus::Completed->value]);
});

test('a store that cannot retitle conversations records nothing for a turn that dies before any step', function (): void {
    app()->instance(ConversationStore::class, new DecoratedConversationStore(new DatabaseConversationStore));

    Http::fake(['api.anthropic.com/*' => Http::response(['error' => 'boom'], 500)]);

    expect(fn (): AgentResponse => (new RememberingAssistantAgent)->forUser((object) ['id' => 1])->prompt('Go', provider: 'anthropic'))
        ->toThrow(RequestException::class);

    expect(DB::table('agent_conversation_messages')->count())->toBe(0)
        ->and(DB::table('agent_conversations')->count())->toBe(0);
});

test('an agent with nothing to remember records nothing when it dies', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(anthropicToolTurn('toolu_1'))
        ->pushStatus(500)
        ->pushStatus(500)
        ->pushStatus(500),
    ]);

    expect(fn (): AgentResponse => (new RememberingToolUsingAgent)->prompt('Go', provider: 'anthropic'))
        ->toThrow(RequestException::class);

    expect(DB::table('agent_conversation_messages')->count())->toBe(0);
});

test('an attempt that fails over to another provider leaves no failed turn behind', function (): void {
    config([
        'ai.providers.primary' => ['driver' => 'groq', 'key' => 'test-key'],
        'ai.providers.backup' => ['driver' => 'groq', 'key' => 'test-key'],
    ]);

    Http::fakeSequence()
        ->pushStatus(429)
        ->push([
            'id' => 'chat-1',
            'model' => 'llama',
            'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Done.'], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5],
        ]);

    (new RememberingAssistantAgent)->forUser((object) ['id' => 1])->prompt('Go', provider: ['primary', 'backup']);

    expect(DB::table('agent_conversation_messages')->where('role', 'assistant')->pluck('status')->all())->toBe(['completed']);
});

test('a stream that dies mid-flight keeps the steps it completed', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(anthropicToolStream('toolu_1'), 200, ['Content-Type' => 'text/event-stream'])
        ->pushStatus(500)
        ->pushStatus(500)
        ->pushStatus(500),
    ]);

    $stream = (new RememberingToolUsingAgent)->forUser((object) ['id' => 1])->stream('Go', provider: 'anthropic');

    expect(function () use ($stream): void {
        foreach ($stream as $event) {
            //
        }
    })->toThrow(RequestException::class);

    $row = failedAssistantRow();

    expect($row->status)->toBe(MessageStatus::Failed->value)
        ->and($row->steps)->json()->toHaveCount(1)
        ->{'0'}->tool_calls->toHaveCount(1)->each->toMatchArray(['id' => 'toolu_1', 'result' => '72019']);
});

test('a stream that dies records the conversation the client was already handed', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(anthropicToolStream('toolu_1'), 200, ['Content-Type' => 'text/event-stream'])
        ->pushStatus(500)
        ->pushStatus(500)
        ->pushStatus(500),
    ]);

    $stream = (new RememberingToolUsingAgent)->forUser((object) ['id' => 1])->stream('Go', provider: 'anthropic');

    $surfaced = $stream->conversationId;

    expect(function () use ($stream): void {
        foreach ($stream as $event) {
            //
        }
    })->toThrow(RequestException::class);

    expect($surfaced)->not->toBeNull()
        ->and(DB::table('agent_conversations')->value('id'))->toBe($surfaced);
});

test('a turn that dies keeps the text it had already produced', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push([
            'id' => 'msg_1',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-sonnet-4-6',
            'content' => [
                ['type' => 'text', 'text' => 'Let me generate that number.'],
                ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'FixedNumberGenerator', 'input' => (object) []],
            ],
            'stop_reason' => 'tool_use',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ])
        ->pushStatus(500)
        ->pushStatus(500)
        ->pushStatus(500),
    ]);

    expect(fn (): AgentResponse => (new RememberingToolUsingAgent)->forUser((object) ['id' => 1])->prompt('Go', provider: 'anthropic'))
        ->toThrow(RequestException::class);

    expect(failedAssistantRow()->content)->toBe('Let me generate that number.');
});

test('a step that dies on its second call keeps the result of the first', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::response([
        'id' => 'msg_1',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-sonnet-4-6',
        'content' => [
            ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'SecretCodeGenerator', 'input' => (object) []],
            ['type' => 'tool_use', 'id' => 'toolu_2', 'name' => 'FixedNumberGenerator', 'input' => (object) []],
        ],
        'stop_reason' => 'tool_use',
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ])]);

    Event::listen(ToolFailed::class, fn (ToolFailed $event): never => throw $event->exception);

    $agent = (new RememberingFailingToolAgent)->forUser((object) ['id' => 1]);

    expect(fn (): AgentResponse => $agent->prompt('Go', provider: 'anthropic'))->toThrow(Exception::class, 'Forced to throw exception.');

    expect(failedAssistantRow()->steps)->json()
        ->{'0'}->tool_calls->{'0'}->toMatchArray(['id' => 'toolu_1', 'result' => 'ZEBRA-4417'])
        ->{'0'}->tool_calls->{'1'}->not->toHaveKey('result');

    $messages = (new DatabaseConversationStore)->getLatestConversationMessages(
        DB::table('agent_conversations')->value('id'), 10,
    );

    expect($messages->last()->toolResults->pluck('result')->all())->toBe([
        'ZEBRA-4417',
        'This tool call was interrupted before a result was recorded, so it may or may not have run.',
    ]);
});

test('a conversation opened by a failed turn is titled the way a completed one is', function (): void {
    Config::set('ai.conversations.generate_title', true);

    Http::fake(['api.anthropic.com/*' => Http::sequence()
        ->push(anthropicToolTurn('toolu_1'))
        ->pushStatus(500)
        ->pushStatus(500)
        ->pushStatus(500),
    ]);

    $prompt = 'Generate a number for the quarterly report and then explain how you arrived at it in detail';

    expect(fn (): AgentResponse => (new RememberingToolUsingAgent)->forUser((object) ['id' => 1])->prompt($prompt, provider: 'anthropic'))
        ->toThrow(RequestException::class);

    expect(DB::table('agent_conversations')->value('title'))->toContain('arrived at it');
});

test('a replayed interrupted call keeps the call id the Responses API pairs its output by', function (string $provider): void {
    Config::set("ai.providers.{$provider}.key", 'test-key');

    Http::fake(['*' => Http::sequence()
        ->push([
            'id' => 'resp_1',
            'object' => 'response',
            'status' => 'completed',
            'output' => [[
                'type' => 'function_call',
                'id' => 'fc_1',
                'call_id' => 'call_1',
                'name' => 'FixedNumberGenerator',
                'arguments' => '{}',
                'status' => 'completed',
            ]],
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ])
        ->push([
            'id' => 'resp_2',
            'object' => 'response',
            'status' => 'completed',
            'output' => [[
                'type' => 'message',
                'id' => 'msg_2',
                'role' => 'assistant',
                'content' => [['type' => 'output_text', 'text' => 'Done.', 'annotations' => []]],
            ]],
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ]),
    ]);

    Event::listen(ToolFailed::class, fn (ToolFailed $event): never => throw $event->exception);

    $agent = (new RememberingFailingToolAgent)->forUser((object) ['id' => 1]);

    expect(fn (): AgentResponse => $agent->prompt('Go', provider: $provider))->toThrow(Exception::class, 'Forced to throw exception.');

    (new RememberingFailingToolAgent)->continueLastConversation((object) ['id' => 1])->prompt('Again', provider: $provider);

    $input = collect(json_decode((string) Http::recorded()[1][0]->body(), true)['input']);

    expect($input->firstWhere('type', 'function_call')['call_id'])->toBe('call_1')
        ->and($input->firstWhere('type', 'function_call_output')['call_id'])->toBe('call_1');
})->with(['openai', 'xai']);
