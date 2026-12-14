<?php

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Approvals\Decisions;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Exceptions\ApprovalMismatchException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Laravel\Ai\Storage\DatabaseConversationStore;
use Tests\Fixtures\Agents\RememberingApprovableAgent;
use Tests\Fixtures\Agents\RememberingMultiStepApprovableAgent;
use Tests\Fixtures\Agents\RememberingStructuredApprovableAgent;
use Tests\Fixtures\Agents\RememberingToolUsingAgent;
use Tests\Fixtures\Tools\ApprovableNumberGenerator;

test('a remembered agent pauses for approval, persists the tool_use, and resumes from history when approved', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            Http::response([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [[
                    'type' => 'tool_use',
                    'id' => 'toolu_1',
                    'name' => 'ApprovableNumberGenerator',
                    'input' => (object) [],
                ]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response([
                'id' => 'msg_2',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'The number is 72019.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    expect($paused->hasPendingApprovals())->toBeTrue()
        ->and($paused->pendingApprovals)->toHaveCount(1)
        ->and($paused->pendingApprovals[0]->id)->toBe('toolu_1')
        ->and($paused->conversationId)->not->toBeNull();

    $assistantRow = DB::table('agent_conversation_messages')
        ->where('conversation_id', $paused->conversationId)
        ->where('role', 'assistant')
        ->latest('id')
        ->first();

    expect($assistantRow->steps)->json()->toHaveCount(1)->{'0'}->tool_calls
        ->toHaveCount(1)->each->toMatchArray(['id' => 'toolu_1'])->each->not->toHaveKey('result');

    $resumed = (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic');

    expect($resumed->hasPendingApprovals())->toBeFalse()
        ->and($resumed->text)->toBe('The number is 72019.')
        ->and($resumed->toolResults)->toHaveCount(1)
        ->and($resumed->toolResults[0]->result)->toBe('72019');
});

test('an ownerless remembered agent pauses for approval and resumes without a participant', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            Http::response([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [[
                    'type' => 'tool_use',
                    'id' => 'toolu_1',
                    'name' => 'ApprovableNumberGenerator',
                    'input' => (object) [],
                ]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response([
                'id' => 'msg_2',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'The number is 72019.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]),
    ]);

    $paused = (new RememberingApprovableAgent)->prompt('Generate a number', provider: 'anthropic');

    expect($paused->hasPendingApprovals())->toBeTrue()
        ->and($paused->pendingApprovals)->toHaveCount(1)
        ->and($paused->pendingApprovals[0]->id)->toBe('toolu_1')
        ->and($paused->conversationId)->not->toBeNull()
        ->and($paused->conversationUser)->toBeNull();

    $assistantRow = DB::table('agent_conversation_messages')
        ->where('conversation_id', $paused->conversationId)
        ->where('role', 'assistant')
        ->latest('id')
        ->first();

    expect($assistantRow->participant_type)->toBeNull()
        ->and($assistantRow->participant_id)->toBeNull()
        ->and($assistantRow->steps)->json()->toHaveCount(1)->{'0'}->tool_calls
        ->toHaveCount(1)->each->toMatchArray(['id' => 'toolu_1'])->each->not->toHaveKey('result');

    $resumed = (new RememberingApprovableAgent)
        ->continue($paused->conversationId)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic');

    expect($resumed->hasPendingApprovals())->toBeFalse()
        ->and($resumed->text)->toBe('The number is 72019.')
        ->and($resumed->toolResults)->toHaveCount(1)
        ->and($resumed->toolResults[0]->result)->toBe('72019');
});

test('a resume settles the paused turn and runs the tool once whoever resumes it', function (?object $resumer): void {
    Config::set('ai.conversations.generate_title', false);

    ApprovableNumberGenerator::$invocations = 0;

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            Http::response([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [[
                    'type' => 'tool_use',
                    'id' => 'toolu_1',
                    'name' => 'ApprovableNumberGenerator',
                    'input' => (object) [],
                ]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response([
                'id' => 'msg_2',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'The number is 72019.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]),
    ]);

    $paused = (new RememberingApprovableAgent)->forUser((object) ['id' => 1])->prompt('Generate a number', provider: 'anthropic');

    $resumed = (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $resumer)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic');

    expect($resumed->text)->toBe('The number is 72019.')
        ->and(ApprovableNumberGenerator::$invocations)->toBe(1)
        ->and((new DatabaseConversationStore)->pendingApprovalsFor($paused->conversationId))->toBe([]);
})->with([
    'another participant' => [fn (): stdClass => (object) ['id' => 2]],
    'no participant' => [null],
]);

test('a resumed approval replays the paused turn replay blocks', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            Http::response([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [
                    [
                        'type' => 'thinking',
                        'thinking' => 'Deciding whether to call the tool.',
                        'signature' => 'signature-1',
                    ],
                    [
                        'type' => 'tool_use',
                        'id' => 'toolu_1',
                        'name' => 'ApprovableNumberGenerator',
                        'input' => (object) [],
                    ],
                ],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response([
                'id' => 'msg_2',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'The number is 72019.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    expect($paused->hasPendingApprovals())->toBeTrue();

    (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic');

    $resumeMessages = collect(Http::recorded())->last()[0]->data()['messages'];

    $assistantTurn = collect($resumeMessages)->firstWhere('role', 'assistant');

    expect($assistantTurn['content'][0]['type'])->toBe('thinking')
        ->and($assistantTurn['content'][0]['signature'])->toBe('signature-1')
        ->and(collect($assistantTurn['content'])->firstWhere('type', 'tool_use')['id'])->toBe('toolu_1');
});

test('a resume after a multi-step pause replays each step with its own signed thinking and answers its tool_use', function (): void {
    Config::set('ai.conversations.generate_title', false);

    $message = fn (array $content, string $stopReason) => Http::response([
        'id' => 'msg',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-sonnet-4-6',
        'content' => $content,
        'stop_reason' => $stopReason,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ]);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            $message([
                ['type' => 'thinking', 'thinking' => 'First the fixed number.', 'signature' => 'signature-1'],
                ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'FixedNumberGenerator', 'input' => (object) []],
            ], 'tool_use'),
            $message([
                ['type' => 'thinking', 'thinking' => 'Now the gated number.', 'signature' => 'signature-2'],
                ['type' => 'tool_use', 'id' => 'toolu_2', 'name' => 'ApprovableNumberGenerator', 'input' => (object) []],
            ], 'tool_use'),
            $message([['type' => 'text', 'text' => 'Both numbers are 72019.']], 'end_turn'),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingMultiStepApprovableAgent)->forUser($user)->prompt('Generate both numbers', provider: 'anthropic');

    expect($paused->pendingApprovals->pluck('id')->all())->toBe(['toolu_2']);

    $resumed = (new RememberingMultiStepApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_2' => true]), provider: 'anthropic');

    $resumeMessages = collect(Http::recorded())->last()[0]->data()['messages'];

    $turns = collect($resumeMessages)->map(fn (array $message): array => [
        $message['role'],
        collect($message['content'])->map(fn (array $block) => $block['tool_use_id'] ?? $block['id'] ?? $block['type'])->all(),
    ])->all();

    $signatures = collect($resumeMessages)
        ->flatMap(fn (array $message) => collect($message['content'])->pluck('signature')->filter())
        ->all();

    expect($resumed->text)->toBe('Both numbers are 72019.')
        ->and($turns)->toBe([
            ['user', ['text']],
            ['assistant', ['thinking', 'toolu_1']],
            ['user', ['toolu_1']],
            ['assistant', ['thinking', 'toolu_2']],
            ['user', ['toolu_2']],
        ])
        ->and($signatures)->toBe(['signature-1', 'signature-2']);
});

test('a second resume replays a mixed batch in the order the first resume sent it', function (): void {
    Config::set('ai.conversations.generate_title', false);

    $message = fn (array $content, string $stopReason) => Http::response([
        'id' => 'msg',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-sonnet-4-6',
        'content' => $content,
        'stop_reason' => $stopReason,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ]);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            $message([
                ['type' => 'thinking', 'thinking' => 'Both numbers at once.', 'signature' => 'signature-1'],
                ['type' => 'tool_use', 'id' => 'toolu_gated', 'name' => 'ApprovableNumberGenerator', 'input' => (object) []],
                ['type' => 'tool_use', 'id' => 'toolu_fixed', 'name' => 'FixedNumberGenerator', 'input' => (object) []],
            ], 'tool_use'),
            $message([
                ['type' => 'thinking', 'thinking' => 'One more gated number.', 'signature' => 'signature-2'],
                ['type' => 'tool_use', 'id' => 'toolu_gated_again', 'name' => 'ApprovableNumberGenerator', 'input' => (object) []],
            ], 'tool_use'),
            $message([['type' => 'text', 'text' => 'All three are 72019.']], 'end_turn'),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingMultiStepApprovableAgent)->forUser($user)->prompt('Generate the numbers', provider: 'anthropic');

    $pausedAgain = (new RememberingMultiStepApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_gated' => true]), provider: 'anthropic');

    (new RememberingMultiStepApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_gated_again' => true]), provider: 'anthropic');

    $resultOrder = fn (int $request) => collect(Http::recorded()[$request][0]->data()['messages'])
        ->flatMap(fn (array $message) => collect($message['content'])->pluck('tool_use_id')->filter())
        ->values()
        ->all();

    expect($pausedAgain->pendingApprovals->pluck('id')->all())->toBe(['toolu_gated_again'])
        ->and($resultOrder(1))->toBe(['toolu_gated', 'toolu_fixed'])
        ->and($resultOrder(2))->toBe(['toolu_gated', 'toolu_fixed', 'toolu_gated_again']);
});

test('a streamed multi-step pause stores every step so the resume replays each one with its own blocks', function (): void {
    Config::set('ai.conversations.generate_title', false);

    $sse = fn (array $events) => Http::response(
        implode("\n\n", array_map(fn (array $event): string => 'data: '.json_encode($event), $events))."\n\n",
        200,
        ['Content-Type' => 'text/event-stream'],
    );

    $step = fn (string $signature, string $toolId, string $toolName) => $sse([
        ['type' => 'message_start', 'message' => ['id' => 'msg_1', 'model' => 'claude-sonnet-4-6', 'role' => 'assistant', 'content' => [], 'usage' => ['input_tokens' => 10, 'output_tokens' => 0]]],
        ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'thinking', 'thinking' => '']],
        ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'thinking_delta', 'thinking' => 'Deciding.']],
        ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'signature_delta', 'signature' => $signature]],
        ['type' => 'content_block_stop', 'index' => 0],
        ['type' => 'content_block_start', 'index' => 1, 'content_block' => ['type' => 'tool_use', 'id' => $toolId, 'name' => $toolName, 'input' => (object) []]],
        ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{}']],
        ['type' => 'content_block_stop', 'index' => 1],
        ['type' => 'message_delta', 'delta' => ['stop_reason' => 'tool_use'], 'usage' => ['output_tokens' => 5]],
    ]);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            $step('signature-1', 'toolu_1', 'FixedNumberGenerator'),
            $step('signature-2', 'toolu_2', 'ApprovableNumberGenerator'),
            $sse([
                ['type' => 'message_start', 'message' => ['id' => 'msg_2', 'model' => 'claude-sonnet-4-6', 'role' => 'assistant', 'content' => [], 'usage' => ['input_tokens' => 10, 'output_tokens' => 0]]],
                ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => '']],
                ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => 'Both numbers are 72019.']],
                ['type' => 'content_block_stop', 'index' => 0],
                ['type' => 'message_delta', 'delta' => ['stop_reason' => 'end_turn'], 'usage' => ['output_tokens' => 5]],
            ]),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingMultiStepApprovableAgent)->forUser($user)->stream('Generate both numbers', provider: 'anthropic');

    $paused->each(fn (): true => true);

    $steps = DB::table('agent_conversation_messages')->where('role', 'assistant')->value('steps');

    expect($steps)->json()->toHaveCount(2)->sequence(
        fn ($step) => $step->tool_calls->toHaveCount(1)->each->toMatchArray(['id' => 'toolu_1']),
        fn ($step) => $step->tool_calls->toHaveCount(1)->each->toMatchArray(['id' => 'toolu_2']),
    )
        ->and($steps)->json()->{'0'}->replay_blocks->{'0'}->toMatchArray(['signature' => 'signature-1'])
        ->and($steps)->json()->{'1'}->replay_blocks->{'0'}->toMatchArray(['signature' => 'signature-2']);

    $resumed = (new RememberingMultiStepApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->stream(Decisions::from(['toolu_2' => true]), provider: 'anthropic');

    $resumed->each(fn (): true => true);

    $resumeMessages = collect(Http::recorded())->last()[0]->data()['messages'];

    $turns = collect($resumeMessages)->map(fn (array $message): array => [
        $message['role'],
        collect($message['content'])->map(fn (array $block) => $block['tool_use_id'] ?? $block['id'] ?? $block['type'])->all(),
    ])->all();

    expect($turns)->toBe([
        ['user', ['text']],
        ['assistant', ['thinking', 'toolu_1']],
        ['user', ['toolu_1']],
        ['assistant', ['thinking', 'toolu_2']],
        ['user', ['toolu_2']],
    ]);
});

test('a resume on a different provider falls back to the generic mapping instead of replaying foreign blocks', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            Http::response([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [
                    [
                        'type' => 'thinking',
                        'thinking' => 'Deciding whether to call the tool.',
                        'signature' => 'signature-1',
                    ],
                    [
                        'type' => 'tool_use',
                        'id' => 'toolu_1',
                        'name' => 'ApprovableNumberGenerator',
                        'input' => (object) [],
                    ],
                ],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response([
                'id' => 'msg_2',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'The number is 72019.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    expect($paused->hasPendingApprovals())->toBeTrue();

    // Rewrite the paused row as if the pause had happened on a failover provider...
    DB::table('agent_conversation_messages')
        ->where('conversation_id', $paused->conversationId)
        ->where('role', 'assistant')
        ->get()
        ->each(function ($row): void {
            $meta = json_decode($row->meta, true);
            $meta['provider'] = 'openai';

            DB::table('agent_conversation_messages')->where('id', $row->id)->update(['meta' => json_encode($meta)]);
        });

    (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic');

    $resumeMessages = collect(Http::recorded())->last()[0]->data()['messages'];

    $assistantTurn = collect($resumeMessages)->firstWhere('role', 'assistant');

    expect(collect($assistantTurn['content'])->firstWhere('type', 'thinking'))->toBeNull()
        ->and(collect($assistantTurn['content'])->firstWhere('type', 'tool_use')['id'])->toBe('toolu_1');
});

test('a resume that pauses again can itself be resumed', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            Http::response([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [[
                    'type' => 'tool_use',
                    'id' => 'toolu_1',
                    'name' => 'ApprovableNumberGenerator',
                    'input' => (object) [],
                ]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response([
                'id' => 'msg_tool_2',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [[
                    'type' => 'tool_use',
                    'id' => 'toolu_2',
                    'name' => 'ApprovableNumberGenerator',
                    'input' => (object) [],
                ]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response([
                'id' => 'msg_3',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'Both numbers generated.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate two numbers', provider: 'anthropic');

    $pausedAgain = (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic');

    expect($pausedAgain->hasPendingApprovals())->toBeTrue()
        ->and($pausedAgain->pendingApprovals[0]->id)->toBe('toolu_2');

    $resumed = (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_2' => true]), provider: 'anthropic');

    expect($resumed->hasPendingApprovals())->toBeFalse()
        ->and($resumed->text)->toBe('Both numbers generated.');
});

test('a plain prompt after an abandoned pause settles the dangling tool call', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            Http::response([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [[
                    'type' => 'tool_use',
                    'id' => 'toolu_1',
                    'name' => 'ApprovableNumberGenerator',
                    'input' => (object) [],
                ]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response([
                'id' => 'msg_2',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'Hi there.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response([
                'id' => 'msg_3',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'Hi again.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    expect($paused->hasPendingApprovals())->toBeTrue();

    $reply = (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt('Never mind, just say hi', provider: 'anthropic');

    expect($reply->text)->toBe('Hi there.');

    $messages = collect(Http::recorded())->last()[0]->data()['messages'];
    $toolResults = collect($messages)
        ->flatMap(fn (array $message): array => is_array($message['content']) ? $message['content'] : [])
        ->filter(fn ($block): bool => is_array($block) && ($block['type'] ?? null) === 'tool_result');

    expect($toolResults)->toHaveCount(1)
        ->and($toolResults->first()['tool_use_id'])->toBe('toolu_1');

    (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt('Say hi once more', provider: 'anthropic');

    $messages = collect(collect(Http::recorded())->last()[0]->data()['messages'])->values();

    $toolUseIndex = $messages->search(fn (array $message) => collect(is_array($message['content']) ? $message['content'] : [])
        ->contains(fn ($block): bool => is_array($block) && ($block['type'] ?? null) === 'tool_use' && $block['id'] === 'toolu_1'));

    $answeringBlocks = collect($messages[$toolUseIndex + 1]['content'] ?? [])
        ->filter(fn ($block): bool => is_array($block) && ($block['type'] ?? null) === 'tool_result');

    expect($toolUseIndex)->not->toBeFalse()
        ->and($answeringBlocks->pluck('tool_use_id')->all())->toBe(['toolu_1']);
});

test('a streamed resume with mismatched decisions throws before the stream begins and releases the claim', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            Http::response([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [[
                    'type' => 'tool_use',
                    'id' => 'toolu_1',
                    'name' => 'ApprovableNumberGenerator',
                    'input' => (object) [],
                ]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response([
                'id' => 'msg_2',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'The number is 72019.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    expect(fn (): StreamableAgentResponse => (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->stream(Decisions::from(['bogus-id' => true]), provider: 'anthropic')
    )->toThrow(ApprovalMismatchException::class);

    $resumed = (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic');

    expect($resumed->text)->toBe('The number is 72019.');
});

test('a valid streamed resume checks a gated tool call for approval exactly once', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            Http::response([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [[
                    'type' => 'tool_use',
                    'id' => 'toolu_1',
                    'name' => 'ApprovableNumberGenerator',
                    'input' => (object) [],
                ]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response(
                implode("\n\n", array_map(fn (array $event): string => 'data: '.json_encode($event), [
                    ['type' => 'message_start', 'message' => ['id' => 'msg_2', 'model' => 'claude-sonnet-4-6', 'role' => 'assistant', 'content' => [], 'usage' => ['input_tokens' => 10, 'output_tokens' => 0]]],
                    ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => '']],
                    ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => 'The number is 72019.']],
                    ['type' => 'content_block_stop', 'index' => 0],
                    ['type' => 'message_delta', 'delta' => ['stop_reason' => 'end_turn'], 'usage' => ['output_tokens' => 5]],
                ]))."\n\n",
                200,
                ['Content-Type' => 'text/event-stream'],
            ),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    ApprovableNumberGenerator::$approvalChecks = 0;

    $response = (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->stream(Decisions::from(['toolu_1' => true]), provider: 'anthropic');

    $response->each(fn (): true => true);

    expect(ApprovableNumberGenerator::$approvalChecks)->toBe(1);
});

test('a resume does not fail over to another provider and re-run the approved tool', function (): void {
    Config::set('ai.conversations.generate_title', false);

    config([
        'ai.providers.primary' => ['driver' => 'anthropic', 'key' => 'test-key'],
        'ai.providers.backup' => ['driver' => 'anthropic', 'key' => 'test-key'],
    ]);

    ApprovableNumberGenerator::$invocations = 0;

    Http::fake([
        'api.anthropic.com/*' => Http::sequence()
            ->push([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [[
                    'type' => 'tool_use',
                    'id' => 'toolu_1',
                    'name' => 'ApprovableNumberGenerator',
                    'input' => (object) [],
                ]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ], 200)
            ->push(status: 429)
            ->push(status: 429),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: ['primary', 'backup']);

    expect(fn (): AgentResponse => (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: ['primary', 'backup'])
    )->toThrow(RateLimitedException::class);

    expect(ApprovableNumberGenerator::$invocations)->toBe(1);
});

test('a successful resume records the approved result exactly once across history', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence()
            ->push([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'ApprovableNumberGenerator', 'input' => (object) []]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ], 200)
            ->push([
                'id' => 'msg_2',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'The number is 72019.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ], 200),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    (new RememberingApprovableAgent)->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic');

    $recorded = DB::table('agent_conversation_messages')
        ->where('conversation_id', $paused->conversationId)
        ->pluck('steps')
        ->flatMap(fn ($steps) => collect(json_decode($steps, true))->flatMap(fn ($step) => collect($step['tool_calls'])->filter(fn (array $toolCall): bool => array_key_exists('result', $toolCall))->pluck('id')))
        ->filter(fn ($id): bool => $id === 'toolu_1');

    expect($recorded)->toHaveCount(1);
});

test('a rejected resume stores and rehydrates the tool result as denied', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::response([
            'id' => 'msg_tool_1',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-sonnet-4-6',
            'content' => [[
                'type' => 'tool_use',
                'id' => 'toolu_1',
                'name' => 'ApprovableNumberGenerator',
                'input' => (object) [],
            ]],
            'stop_reason' => 'tool_use',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    $rejected = (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => false]), provider: 'anthropic');

    expect($rejected->hasPendingApprovals())->toBeFalse();

    $assistantRow = DB::table('agent_conversation_messages')
        ->where('conversation_id', $paused->conversationId)
        ->where('role', 'assistant')
        ->latest('id')
        ->first();

    expect($assistantRow->steps)->json()->{'0'}->tool_calls->toHaveCount(1)->each->toMatchArray(['denied' => true]);

    $store = new DatabaseConversationStore;
    $messages = $store->getLatestConversationMessages($paused->conversationId, 10);

    $toolResultMessage = $messages->first(fn ($message): bool => $message instanceof ToolResultMessage);

    expect($toolResultMessage->toolResults->first()->denied)->toBeTrue();
});

test('a rejected resume of a structured agent returns a structured response', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::response([
            'id' => 'msg_tool_1',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-sonnet-4-6',
            'content' => [[
                'type' => 'tool_use',
                'id' => 'toolu_1',
                'name' => 'ApprovableNumberGenerator',
                'input' => (object) [],
            ]],
            'stop_reason' => 'tool_use',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingStructuredApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    $rejected = (new RememberingStructuredApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => false]), provider: 'anthropic');

    expect($rejected)->toBeInstanceOf(StructuredAgentResponse::class)
        ->and($rejected->structured)->toBe([]);
});

test('a wildcard rejection resume records the denial once, on the paused row', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::response([
            'id' => 'msg_tool_1',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-sonnet-4-6',
            'content' => [[
                'type' => 'tool_use',
                'id' => 'toolu_1',
                'name' => 'ApprovableNumberGenerator',
                'input' => (object) [],
            ]],
            'stop_reason' => 'tool_use',
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['*' => false]), provider: 'anthropic');

    $assistantRows = DB::table('agent_conversation_messages')
        ->where('conversation_id', $paused->conversationId)
        ->where('role', 'assistant')
        ->get();

    expect($assistantRows)->toHaveCount(1)
        ->and($assistantRows->first()->steps)->json()->{'0'}->tool_calls->toHaveCount(1)->each->toMatchArray(['id' => 'toolu_1', 'denied' => true]);

    $messages = (new DatabaseConversationStore)->getLatestConversationMessages($paused->conversationId, 10);

    expect($messages->whereInstanceOf(ToolResultMessage::class))->toHaveCount(1);
});

test('a resume that fails after the tool runs does not re-execute the tool on retry', function (): void {
    Config::set('ai.conversations.generate_title', false);

    ApprovableNumberGenerator::$invocations = 0;

    Http::fake([
        'api.anthropic.com/*' => Http::sequence()
            ->push([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'ApprovableNumberGenerator', 'input' => (object) []]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ], 200)
            ->push(status: 500),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    expect(fn (): AgentResponse => (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic')
    )->toThrow(Exception::class);

    expect(ApprovableNumberGenerator::$invocations)->toBe(1);

    expect(fn (): AgentResponse => (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic')
    )->toThrow(ApprovalMismatchException::class);

    expect(ApprovableNumberGenerator::$invocations)->toBe(1);
});

test('a resume folds its result and reply into the paused row instead of writing a newer one', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            Http::response([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [[
                    'type' => 'tool_use',
                    'id' => 'toolu_1',
                    'name' => 'ApprovableNumberGenerator',
                    'input' => (object) [],
                ], [
                    'type' => 'tool_use',
                    'id' => 'toolu_2',
                    'name' => 'ApprovableNumberGenerator',
                    'input' => (object) [],
                ]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response([
                'id' => 'msg_2',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'The number is 72019.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]),
    ]);

    $user = (object) ['id' => 1];
    $store = new DatabaseConversationStore;

    $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    expect(collect($store->pendingApprovalsFor($paused->conversationId))->pluck('id')->all())
        ->toBe(['toolu_1', 'toolu_2']);

    $pausedRowId = DB::table('agent_conversation_messages')
        ->where('conversation_id', $paused->conversationId)
        ->where('role', 'assistant')
        ->latest('id')
        ->value('id');

    (new RememberingApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true, 'toolu_2' => true]), provider: 'anthropic');

    $pausedRow = DB::table('agent_conversation_messages')->where('id', $pausedRowId)->first();

    $newerRows = DB::table('agent_conversation_messages')
        ->where('conversation_id', $paused->conversationId)
        ->where('id', '>', $pausedRowId)
        ->count();

    expect($newerRows)->toBe(0)
        ->and($pausedRow->content)->toBe('The number is 72019.')
        ->and($pausedRow->steps)->json()->toHaveCount(2)
        ->and($store->pendingApprovalsFor($paused->conversationId))->toBe([]);
});

test('a completed two-step turn replays step by step on the next prompt', function (): void {
    Config::set('ai.conversations.generate_title', false);

    $toolUse = fn (string $id, string $text) => Http::response([
        'id' => "msg_{$id}",
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-sonnet-4-6',
        'content' => [
            ['type' => 'text', 'text' => $text],
            ['type' => 'tool_use', 'id' => $id, 'name' => 'FixedNumberGenerator', 'input' => (object) []],
        ],
        'stop_reason' => 'tool_use',
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ]);

    $text = fn (string $text) => Http::response([
        'id' => 'msg_text',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-sonnet-4-6',
        'content' => [['type' => 'text', 'text' => $text]],
        'stop_reason' => 'end_turn',
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ]);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            $toolUse('toolu_1', 'First number'),
            $toolUse('toolu_2', 'Second number'),
            $text('The numbers are 72019 and 72019.'),
            $text('Yes, both.'),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $first = (new RememberingToolUsingAgent)->forUser($user)->prompt('Generate two numbers', provider: 'anthropic');

    (new RememberingToolUsingAgent)->continue($first->conversationId, $user)->prompt('Are you sure?', provider: 'anthropic');

    $history = collect(Http::recorded())->last()[0]->data()['messages'];

    expect($history)->toHaveCount(7)->sequence(
        fn ($message) => $message->toMatchArray(['role' => 'user']),
        fn ($message) => $message->toMatchArray(['role' => 'assistant'])->content->toHaveCount(2)->sequence(
            fn ($block) => $block->toMatchArray(['type' => 'text', 'text' => 'First number']),
            fn ($block) => $block->toMatchArray(['type' => 'tool_use', 'id' => 'toolu_1']),
        ),
        fn ($message) => $message->toMatchArray(['role' => 'user'])->content->toHaveCount(1)->each->toMatchArray(['type' => 'tool_result', 'tool_use_id' => 'toolu_1']),
        fn ($message) => $message->toMatchArray(['role' => 'assistant'])->content->toHaveCount(2)->sequence(
            fn ($block) => $block->toMatchArray(['type' => 'text', 'text' => 'Second number']),
            fn ($block) => $block->toMatchArray(['type' => 'tool_use', 'id' => 'toolu_2']),
        ),
        fn ($message) => $message->toMatchArray(['role' => 'user'])->content->toHaveCount(1)->each->toMatchArray(['type' => 'tool_result', 'tool_use_id' => 'toolu_2']),
        fn ($message) => $message->toMatchArray(['role' => 'assistant'])->content->each->toMatchArray(['type' => 'text', 'text' => 'The numbers are 72019 and 72019.']),
        fn ($message) => $message->toMatchArray(['role' => 'user'])->content->each->toMatchArray(['type' => 'text', 'text' => 'Are you sure?']),
    );
});

test('a turn that pauses twice replays every step of the turn with its replay blocks on the second resume', function (): void {
    Config::set('ai.conversations.generate_title', false);

    $gated = fn (string $signature, string $id) => Http::response([
        'id' => "msg_{$id}",
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-sonnet-4-6',
        'content' => [
            ['type' => 'thinking', 'thinking' => 'Deciding.', 'signature' => $signature],
            ['type' => 'tool_use', 'id' => $id, 'name' => 'ApprovableNumberGenerator', 'input' => (object) []],
        ],
        'stop_reason' => 'tool_use',
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ]);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            $gated('signature-1', 'toolu_1'),
            $gated('signature-2', 'toolu_2'),
            Http::response([
                'id' => 'msg_text',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'Both numbers are 72019.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $first = (new RememberingMultiStepApprovableAgent)->forUser($user)->prompt('Generate two gated numbers', provider: 'anthropic');

    $second = (new RememberingMultiStepApprovableAgent)
        ->continue($first->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic');

    expect($first->pendingApprovals->pluck('id')->all())->toBe(['toolu_1'])
        ->and($second->pendingApprovals->pluck('id')->all())->toBe(['toolu_2']);

    (new RememberingMultiStepApprovableAgent)
        ->continue($first->conversationId, $user)
        ->prompt(Decisions::from(['toolu_2' => true]), provider: 'anthropic');

    $history = collect(Http::recorded())->last()[0]->data()['messages'];

    expect($history)->toHaveCount(5)->sequence(
        fn ($message) => $message->toMatchArray(['role' => 'user']),
        fn ($message) => $message->toMatchArray(['role' => 'assistant'])->content->{'0'}->toMatchArray(['type' => 'thinking', 'signature' => 'signature-1']),
        fn ($message) => $message->toMatchArray(['role' => 'user'])->content->each->toMatchArray(['type' => 'tool_result', 'tool_use_id' => 'toolu_1']),
        fn ($message) => $message->toMatchArray(['role' => 'assistant'])->content->{'0'}->toMatchArray(['type' => 'thinking', 'signature' => 'signature-2']),
        fn ($message) => $message->toMatchArray(['role' => 'user'])->content->each->toMatchArray(['type' => 'tool_result', 'tool_use_id' => 'toolu_2']),
    );
});

test('a plain call sharing a step with a gated call runs at the pause and both results land on the paused row', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence([
            Http::response([
                'id' => 'msg_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [
                    ['type' => 'tool_use', 'id' => 'toolu_plain', 'name' => 'FixedNumberGenerator', 'input' => (object) []],
                    ['type' => 'tool_use', 'id' => 'toolu_gated', 'name' => 'ApprovableNumberGenerator', 'input' => (object) []],
                ],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
            Http::response([
                'id' => 'msg_2',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'text', 'text' => 'Both done.']],
                'stop_reason' => 'end_turn',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]),
        ]),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingMultiStepApprovableAgent)->forUser($user)->prompt('Go', provider: 'anthropic');

    $store = new DatabaseConversationStore;

    $pausedCalls = collect(json_decode(DB::table('agent_conversation_messages')->where('role', 'assistant')->value('steps'), true)[0]['tool_calls'])->keyBy('id');

    expect($pausedCalls['toolu_plain'])->toHaveKey('result')->not->toHaveKey('approval_reason')
        ->and($pausedCalls['toolu_gated'])->toHaveKey('approval_reason')->not->toHaveKey('result')
        ->and($store->pendingApprovalsFor($paused->conversationId))->toHaveCount(1)->{'0'}->id->toBe('toolu_gated');

    (new RememberingMultiStepApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_gated' => true]), provider: 'anthropic');

    $sentResultIds = collect(collect(Http::recorded())->last()[0]->data()['messages'])
        ->flatMap(fn (array $message): array => is_array($message['content']) ? $message['content'] : [])
        ->where('type', 'tool_result')
        ->pluck('tool_use_id')
        ->all();

    $row = DB::table('agent_conversation_messages')->where('role', 'assistant')->sole();
    $calls = collect(json_decode($row->steps, true)[0]['tool_calls'])->keyBy('id');

    expect($sentResultIds)->toBe(['toolu_plain', 'toolu_gated'])
        ->and($calls['toolu_gated'])->toHaveKey('result')
        ->and($store->pendingApprovalsFor($paused->conversationId))->toBe([]);
});

test('a resume that dies after a step fails the row it paused on instead of writing a newer one', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence()
            ->push([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'ApprovableNumberGenerator', 'input' => (object) []]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ])
            ->push([
                'id' => 'msg_tool_2',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'tool_use', 'id' => 'toolu_2', 'name' => 'FixedNumberGenerator', 'input' => (object) []]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ])
            ->pushStatus(500)
            ->pushStatus(500)
            ->pushStatus(500),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingMultiStepApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    $pausedRowId = DB::table('agent_conversation_messages')
        ->where('conversation_id', $paused->conversationId)
        ->where('role', 'assistant')
        ->latest('id')
        ->value('id');

    expect(fn (): AgentResponse => (new RememberingMultiStepApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic')
    )->toThrow(Exception::class);

    $rows = DB::table('agent_conversation_messages')
        ->where('conversation_id', $paused->conversationId)
        ->where('role', 'assistant')
        ->get();

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->id)->toBe($pausedRowId)
        ->and($rows->first()->status)->toBe(MessageStatus::Failed->value)
        ->and($rows->first()->steps)->json()->toHaveCount(2)
        ->{'0'}->tool_calls->{'0'}->toMatchArray(['id' => 'toolu_1', 'result' => '72019'])
        ->{'1'}->tool_calls->{'0'}->toMatchArray(['id' => 'toolu_2', 'result' => '72019']);
});

test('a resume that dies before its first step still fails the row its approval was written to', function (): void {
    Config::set('ai.conversations.generate_title', false);

    Http::fake([
        'api.anthropic.com/*' => Http::sequence()
            ->push([
                'id' => 'msg_tool_1',
                'type' => 'message',
                'role' => 'assistant',
                'model' => 'claude-sonnet-4-6',
                'content' => [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'ApprovableNumberGenerator', 'input' => (object) []]],
                'stop_reason' => 'tool_use',
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ])
            ->pushStatus(500)
            ->pushStatus(500)
            ->pushStatus(500)
            ->pushStatus(500),
    ]);

    $user = (object) ['id' => 1];

    $paused = (new RememberingMultiStepApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'anthropic');

    expect(fn (): AgentResponse => (new RememberingMultiStepApprovableAgent)
        ->continue($paused->conversationId, $user)
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic')
    )->toThrow(Exception::class);

    $rows = DB::table('agent_conversation_messages')
        ->where('conversation_id', $paused->conversationId)
        ->where('role', 'assistant')
        ->get();

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->status)->toBe(MessageStatus::Failed->value)
        ->and(json_decode($rows->first()->meta, true)['error'])->not->toBeEmpty()
        ->and($rows->first()->steps)->json()->toHaveCount(1)
        ->{'0'}->tool_calls->{'0'}->toMatchArray(['id' => 'toolu_1', 'result' => '72019']);
});

test('a second resume started while the approved tool runs does not run it again', function (string $method) {
    $paused = pauseForApprovalThenAnswer(streamed: $method === 'stream');
    $resume = fn (string $method) => (new RememberingApprovableAgent)->continue($paused->conversationId, (object) ['id' => 1])
        ->{$method}(Decisions::from(['toolu_1' => true]), provider: 'anthropic');

    $duplicate = null;

    Event::listen(InvokingTool::class, function () use ($resume, &$duplicate) {
        if ($duplicate === null) {
            $duplicate = false;
            $duplicate = rescue(fn () => $resume('prompt'), fn (Throwable $e) => $e, report: false);
        }
    });

    $response = $resume($method);

    if ($method === 'stream') {
        $response->each(fn () => true);
    }

    expect(ApprovableNumberGenerator::$invocations)->toBe(1)
        ->and($duplicate)->toBeInstanceOf(ApprovalMismatchException::class)
        ->and(DB::table('agent_conversation_messages')->where('role', 'assistant')->sole())
        ->status->toBe(MessageStatus::Completed->value)
        ->steps->json()->{'0'}->tool_calls->{'0'}->toMatchArray(['id' => 'toolu_1', 'result' => '72019']);
})->with(['prompt', 'stream']);

test('a claimed call that never got a result is replayed as one that may have run and is not run again', function () {
    $paused = pauseForApprovalThenAnswer();
    $store = new DatabaseConversationStore;

    $store->claimApprovals($paused->conversationId, ['toolu_1']);

    expect(fn () => (new RememberingApprovableAgent)->continue($paused->conversationId, (object) ['id' => 1])
        ->prompt(Decisions::from(['toolu_1' => true]), provider: 'anthropic')
    )->toThrow(ApprovalMismatchException::class);

    expect(ApprovableNumberGenerator::$invocations)->toBe(0)
        ->and($store->pendingApprovalsFor($paused->conversationId))->toBe([])
        ->and($store->getLatestConversationMessages($paused->conversationId, 10)->last()->toolResults->sole()->result)
        ->toBe('This tool call was interrupted before a result was recorded, so it may or may not have run.');
});

function pauseForApprovalThenAnswer(bool $streamed = false): AgentResponse
{
    Config::set('ai.conversations.generate_title', false);
    ApprovableNumberGenerator::$invocations = 0;

    $usage = ['input_tokens' => 10, 'output_tokens' => 5];
    $answer = ['type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-4-6', 'usage' => $usage];

    Http::fake(['api.anthropic.com/*' => Http::sequence([
        Http::response([...$answer, 'id' => 'msg_1', 'stop_reason' => 'tool_use', 'content' => [
            ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'ApprovableNumberGenerator', 'input' => (object) []],
        ]]),
        $streamed
            ? Http::response(collect([
                ['type' => 'message_start', 'message' => [...$answer, 'id' => 'msg_2', 'content' => []]],
                ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => '']],
                ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => 'Done.']],
                ['type' => 'content_block_stop', 'index' => 0],
                ['type' => 'message_delta', 'delta' => ['stop_reason' => 'end_turn'], 'usage' => $usage],
            ])->map(fn (array $event) => 'data: '.json_encode($event)."\n\n")->join(''), 200, ['Content-Type' => 'text/event-stream'])
            : Http::response([...$answer, 'id' => 'msg_2', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'Done.']]]),
    ])]);

    return (new RememberingApprovableAgent)->forUser((object) ['id' => 1])->prompt('Generate a number', provider: 'anthropic');
}
