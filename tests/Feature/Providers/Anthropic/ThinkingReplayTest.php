<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Gateway\Anthropic\AnthropicGateway;
use Laravel\Ai\Storage\DatabaseConversationStore;
use Tests\Fixtures\Agents\RememberingStructuredApprovableAgent;
use Tests\Fixtures\Agents\RememberingToolUsingAgent;
use Tests\Fixtures\Tools\FixedNumberGenerator;
use Tests\Fixtures\Tools\RandomNumberGenerator;

use function Laravel\Ai\agent;

describe('after a turn that thought before its tool calls', function (): void {
    beforeEach(function (): void {
        $toolUse = fn (string $id): array => ['type' => 'tool_use', 'id' => $id, 'name' => 'FixedNumberGenerator', 'input' => (object) [], 'caller' => ['type' => 'direct']];

        Http::fake(['*' => Http::sequence([
            $this->fakeThinkingResponse([
                ['type' => 'thinking', 'thinking' => 'A first number.', 'signature' => 'sig-1'],
                $toolUse('toolu_1'),
            ]),
            $this->fakeThinkingResponse([
                ['type' => 'thinking', 'thinking' => 'Then a second.', 'signature' => 'sig-2'],
                ['type' => 'text', 'text' => 'One more.'],
                $toolUse('toolu_2'),
            ]),
            $this->fakeThinkingResponse([
                ['type' => 'thinking', 'thinking' => 'Both are known.', 'signature' => 'sig-3'],
                ['type' => 'text', 'text' => 'Both are 72019.'],
            ]),
            $this->fakeTextResponse('Welcome.'),
        ])]);

        $this->user = (object) ['id' => 1];
        $this->conversationId = (new DatabaseConversationStore)->storeConversation('user', $this->user->id, 'Numbers');

        (new RememberingToolUsingAgent)->continue($this->conversationId, $this->user)->prompt('Two numbers', provider: 'anthropic');
    });

    test('the next turn replays its thinking exactly as the turn itself sent it', function (): void {
        (new RememberingToolUsingAgent)->continue($this->conversationId, $this->user)->prompt('Thanks', provider: 'anthropic');

        [, , $lastOfTurn, $nextTurn] = Http::recorded()->map(fn (array $pair): array => $pair[0]->data()['messages'])->all();

        expect(json_encode(array_slice($nextTurn, 0, 5)))->toBe(json_encode($lastOfTurn))
            ->and($nextTurn[3]['content'][0])->toBe(['type' => 'thinking', 'thinking' => 'Then a second.', 'signature' => 'sig-2'])
            ->and(array_slice($nextTurn, 5))->toBe([
                ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => 'Both are 72019.']]],
                ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Thanks']]],
            ]);
    });

    test('thinking is replayed only while what came before it is unchanged', function (string $changed, int $thinkingBlocks): void {
        config(['ai.providers.another' => config('ai.providers.anthropic')]);

        $agent = new RememberingToolUsingAgent;
        $history = (new DatabaseConversationStore)->getLatestConversationMessages($this->conversationId, $changed === 'a cut history' ? 1 : 100)->all();

        agent(
            $changed === 'instructions' ? 'Answer briefly.' : $agent->instructions(),
            $history,
            $changed === 'tools' ? [new FixedNumberGenerator, new RandomNumberGenerator] : [new FixedNumberGenerator],
        )->prompt('Thanks', provider: $changed === 'the provider' ? 'another' : 'anthropic');

        $blocks = collect(Http::recorded()->last()[0]->data()['messages'])->flatMap(fn (array $message): array => $message['content']);

        expect($blocks->where('type', 'thinking'))->toHaveCount($thinkingBlocks);
    })->with([
        ['nothing', 2],
        ['instructions', 0],
        ['tools', 0],
        ['a cut history', 0],
        ['the provider', 0],
    ]);
});

test('a streamed step keeps its thinking on its tool call', function (): void {
    $stream = fn (array $events) => Http::response($this->ssePayload([$this->messageStart(), ...$events]), 200, ['Content-Type' => 'text/event-stream']);

    Http::fake(['*' => Http::sequence([
        $stream([
            $this->contentBlockStart(0, ['type' => 'thinking', 'thinking' => '', 'signature' => '']),
            $this->contentBlockDelta(0, ['type' => 'thinking_delta', 'thinking' => 'A number.']),
            $this->contentBlockDelta(0, ['type' => 'signature_delta', 'signature' => 'sig-streamed']),
            $this->contentBlockStop(0),
            $this->contentBlockStart(1, ['type' => 'tool_use', 'id' => 'toolu_streamed', 'name' => 'FixedNumberGenerator', 'input' => (object) []]),
            $this->contentBlockStop(1),
            $this->messageDelta('tool_use', 5),
        ]),
        $stream([
            $this->contentBlockStart(0, ['type' => 'text', 'text' => '']),
            $this->contentBlockDelta(0, ['type' => 'text_delta', 'text' => 'It is 72019.']),
            $this->contentBlockStop(0),
            $this->messageDelta('end_turn', 5),
        ]),
    ])]);

    $user = (object) ['id' => 1];
    $conversationId = (new DatabaseConversationStore)->storeConversation('user', $user->id, 'Numbers');

    (new RememberingToolUsingAgent)->continue($conversationId, $user)->stream('A number', provider: 'anthropic')->each(fn () => null);

    $steps = json_decode(DB::table('agent_conversation_messages')->where('role', 'assistant')->value('steps'), true);

    expect($steps[0]['tool_calls'][0]['thinking_blocks'])->toBe([['type' => 'thinking', 'thinking' => 'A number.', 'signature' => 'sig-streamed']])
        ->and($steps[0]['tool_calls'][0]['thinking_fingerprint'])->toBeString();
});

test('a synthetic structured output call is never replayed', function (): void {
    config(['ai.providers.anthropic' => [...config('ai.providers.anthropic'), 'use_native_structured_output' => false]]);

    Http::fake(['*' => Http::sequence([
        $this->fakeThinkingResponse([
            ['type' => 'thinking', 'thinking' => 'Seven.', 'signature' => 'sig-1'],
            ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'output_structured_data', 'input' => ['number' => 7]],
        ]),
        $this->fakeSyntheticStructuredResponse(['number' => 8]),
    ])]);

    $user = (object) ['id' => 1];
    $conversationId = (new DatabaseConversationStore)->storeConversation('user', $user->id, 'Numbers');

    (new RememberingStructuredApprovableAgent)->continue($conversationId, $user)->prompt('A number', provider: 'anthropic');
    (new RememberingStructuredApprovableAgent)->continue($conversationId, $user)->prompt('Another', provider: 'anthropic');

    expect(Http::recorded()->last()[0]->data()['messages'][1])->toBe([
        'role' => 'assistant',
        'content' => [['type' => 'text', 'text' => '{"number":7}']],
    ]);
});

test('the fingerprint ignores key order and cache breakpoints, and nothing else', function (): void {
    $gateway = app(AnthropicGateway::class);
    $canonicalJson = (new ReflectionClass($gateway))->getMethod('canonicalJson');

    expect($canonicalJson->invoke($gateway, [
        'tools' => [['name' => 'b', 'input_schema' => (object) [], 'cache_control' => ['type' => 'ephemeral']], ['name' => 'a']],
        'system' => ['text' => 'Hi', 'citations' => null],
    ]))->toBe('{"system":{"citations":null,"text":"Hi"},"tools":[{"input_schema":{},"name":"b"},{"name":"a"}]}');
});
