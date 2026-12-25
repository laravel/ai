<?php

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Ai;
use Laravel\Ai\Approvals\Decisions;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Events\StartingStep;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Middleware\RememberConversation;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Storage\DatabaseConversationStore;
use Tests\Fixtures\Agents\HandRolledRememberingAgent;
use Tests\Fixtures\Agents\RememberingApprovableAgent;
use Tests\Fixtures\Agents\RememberingAssistantAgent;
use Tests\Fixtures\Agents\RememberingToolUsingAgent;
use Tests\Fixtures\ConversationStores\DecoratedConversationStore;

/**
 * @return ArrayObject<int, list<string>>
 */
function messagesSentToTheModel(): ArrayObject
{
    $sent = new ArrayObject;

    Event::listen(StartingStep::class, function (StartingStep $event) use ($sent): void {
        $sent[] = array_map(fn (Message $message): string => $message->role->value.': '.$message->content, $event->messages);
    });

    return $sent;
}

/**
 * @return list<string>
 */
function storedTurns(): array
{
    return DB::table('agent_conversation_messages')->orderBy('id')->get()
        ->map(fn (object $row): string => $row->role.': '.$row->content)
        ->all();
}

/**
 * @return list<string>
 */
function turnsSentToGroq(int $request): array
{
    return collect(Http::recorded()[$request][0]->data()['messages'])
        ->whereIn('role', ['user', 'assistant'])
        ->map(fn (array $message): string => $message['role'].': '.$message['content'])
        ->values()
        ->all();
}

/**
 * @return array<string, mixed>
 */
function turnsAwaitingRetry(): array
{
    return (new ReflectionProperty(RememberConversation::class, 'turnsAwaitingRetry'))->getValue();
}

test('it threads the participant type into latestConversationId when continuing the last conversation', function (): void {
    $participant = new class extends Model
    {
        protected $guarded = [];

        public function getMorphClass(): string
        {
            return 'admin';
        }
    };

    $participant->id = 7;

    $store = new class implements ConversationStore
    {
        public ?string $receivedType = null;

        public ?string $receivedAgent = null;

        public function latestConversationId(string $participantType, string|int $participantId, string $agent): ?string
        {
            $this->receivedType = $participantType;
            $this->receivedAgent = $agent;

            return $participantType === 'admin' ? 'conversation-admin' : null;
        }

        public function storeConversation(?string $participantType, string|int|null $participantId, string $title, ?string $id = null): string
        {
            return 'conversation-1';
        }

        public function storeUserMessage(string $conversationId, ?string $participantType, string|int|null $participantId, string $agent, UserMessage $message): string
        {
            return 'user-1';
        }

        public function storeAssistantMessage(string $conversationId, ?string $participantType, string|int|null $participantId, AgentPrompt $prompt, AgentResponse $response, ?Throwable $exception = null): string
        {
            return 'assistant-1';
        }

        public function getLatestConversationMessages(string $conversationId, int $limit): Collection
        {
            return new Collection;
        }

        public function storeApprovalResults(string $conversationId, array $toolResults): void
        {
            //
        }
    };

    app()->instance(ConversationStore::class, $store);

    $agent = (new RememberingAssistantAgent)->continueLastConversation($participant);

    // The participant's morph type reaches the store, so it resolves that participant's own conversation...
    expect($store->receivedType)->toBe('admin')
        ->and($store->receivedAgent)->toBe(RememberingAssistantAgent::class)
        ->and($agent->currentConversation())->toBe('conversation-admin');
});

test('it continues the last conversation through a store that ignores the participant type', function (): void {
    $participant = new class
    {
        public int $id = 7;
    };

    $store = new class implements ConversationStore
    {
        public function latestConversationId(string $participantType, string|int $participantId, string $agent): string
        {
            return 'conversation-1';
        }

        public function storeConversation(?string $participantType, string|int|null $participantId, string $title, ?string $id = null): string
        {
            return 'conversation-1';
        }

        public function storeUserMessage(string $conversationId, ?string $participantType, string|int|null $participantId, string $agent, UserMessage $message): string
        {
            return 'user-1';
        }

        public function storeAssistantMessage(string $conversationId, ?string $participantType, string|int|null $participantId, AgentPrompt $prompt, AgentResponse $response, ?Throwable $exception = null): string
        {
            return 'assistant-1';
        }

        public function getLatestConversationMessages(string $conversationId, int $limit): Collection
        {
            return new Collection;
        }

        public function storeApprovalResults(string $conversationId, array $toolResults): void
        {
            //
        }
    };

    app()->instance(ConversationStore::class, $store);

    $agent = (new RememberingAssistantAgent)->continueLastConversation($participant);

    expect($agent->currentConversation())->toBe('conversation-1');
});

test('it resolves the participant id via getKey for models with custom primary keys', function (): void {
    $participant = new class extends Model
    {
        protected $guarded = [];

        protected $primaryKey = 'uuid';

        protected $keyType = 'string';

        public $incrementing = false;
    };

    $participant->uuid = 'uuid-123';

    $store = new class implements ConversationStore
    {
        public string|int|null $receivedId = null;

        public function latestConversationId(string $participantType, string|int $participantId, string $agent): string
        {
            $this->receivedId = $participantId;

            return 'conversation-1';
        }

        public function storeConversation(?string $participantType, string|int|null $participantId, string $title, ?string $id = null): string
        {
            return 'conversation-1';
        }

        public function storeUserMessage(string $conversationId, ?string $participantType, string|int|null $participantId, string $agent, UserMessage $message): string
        {
            return 'user-1';
        }

        public function storeAssistantMessage(string $conversationId, ?string $participantType, string|int|null $participantId, AgentPrompt $prompt, AgentResponse $response, ?Throwable $exception = null): string
        {
            return 'assistant-1';
        }

        public function getLatestConversationMessages(string $conversationId, int $limit): Collection
        {
            return new Collection;
        }

        public function storeApprovalResults(string $conversationId, array $toolResults): void
        {
            //
        }
    };

    app()->instance(ConversationStore::class, $store);

    (new RememberingAssistantAgent)->continueLastConversation($participant);

    // The participant's real primary key reaches the store, even when it is not named "id"...
    expect($store->receivedId)->toBe('uuid-123');
});

test('it starts a conversation for the participant when no conversation id is given', function (): void {
    $participant = new class
    {
        public int $id = 7;
    };

    $agent = (new RememberingAssistantAgent)->continueOrStart(null, as: $participant);

    expect($agent->currentConversation())->toBeNull()
        ->and($agent->conversationParticipant())->toBe($participant);
});

test('it continues the given conversation for the participant', function (): void {
    $participant = new class
    {
        public int $id = 7;
    };

    $agent = (new RememberingAssistantAgent)->continueOrStart('conversation-1', as: $participant);

    expect($agent->currentConversation())->toBe('conversation-1')
        ->and($agent->conversationParticipant())->toBe($participant);
});

test('it starts a conversation on the first turn and continues it on the next', function (): void {
    config(['ai.conversations.generate_title' => false]);

    $participant = new class
    {
        public int $id = 7;
    };

    RememberingAssistantAgent::fake(['First answer.', 'Second answer.']);

    // A route passes whatever the request carried, which is nothing on the first turn...
    $first = (new RememberingAssistantAgent)
        ->continueOrStart(null, as: $participant)
        ->prompt('Hello.');

    $second = (new RememberingAssistantAgent)
        ->continueOrStart($first->conversationId, as: $participant)
        ->prompt('Tell me more.');

    expect($first->conversationId)->not->toBeNull()
        ->and($second->conversationId)->toBe($first->conversationId)
        ->and(DB::table('agent_conversations')->count())->toBe(1)
        ->and(DB::table('agent_conversation_messages')->count())->toBe(4);
});

describe('a turn stored before its run', function (): void {
    beforeEach(function (): void {
        config([
            'ai.conversations.generate_title' => false,
            'ai.providers.groq' => [...config('ai.providers.groq'), 'key' => 'test-key'],
            'ai.providers.backup' => ['driver' => 'groq', 'key' => 'test-key'],
        ]);

        Http::preventStrayRequests();
    });

    test('the prompt and its conversation exist while the run is in flight', function (): void {
        $inFlight = null;

        Http::fake(function () use (&$inFlight): PromiseInterface {
            $inFlight = [DB::table('agent_conversations')->pluck('title', 'id')->all(), storedTurns()];

            return fakeGroqResponse('Hi.');
        });

        $response = (new RememberingToolUsingAgent)->forUser((object) ['id' => 1])->prompt('Hello', provider: 'groq');

        expect($inFlight)->toBe([[$response->conversationId => 'Hello'], ['user: Hello']])
            ->and(turnsSentToGroq(0))->toBe(['user: Hello'])
            ->and(storedTurns())->toBe(['user: Hello', 'assistant: Hi.'])
            ->and(DB::table('agent_conversation_messages')->where('role', 'user')->value('id'))->toBe($response->userMessageId);
    });

    test('the prompt is dated when it was sent rather than when it was answered', function (): void {
        $this->freezeTime();

        RememberingToolUsingAgent::fake([function (): string {
            $this->travel(30)->seconds();

            return 'Hi.';
        }]);

        (new RememberingToolUsingAgent)->forUser((object) ['id' => 1])->prompt('Hello');

        $sentAt = DB::table('agent_conversation_messages')->pluck('created_at', 'role');

        expect(Carbon::parse($sentAt['user'])->diffInSeconds($sentAt['assistant']))->toEqual(30)
            ->and(DB::table('agent_conversations')->value('created_at'))->toBe($sentAt['user']);
    });

    test('a continued conversation sends the prompt it stored to the model once', function (): void {
        $inFlight = [];

        Http::fake(function () use (&$inFlight): PromiseInterface {
            $inFlight[] = storedTurns();

            return fakeGroqResponse('Answer '.count($inFlight).'.');
        });

        $user = (object) ['id' => 1];

        $first = (new RememberingToolUsingAgent)->forUser($user)->prompt('Hello', provider: 'groq');

        (new RememberingToolUsingAgent)->continue($first->conversationId, as: $user)->prompt('Again', provider: 'groq');

        expect($inFlight[1])->toBe(['user: Hello', 'assistant: Answer 1.', 'user: Again'])
            ->and(turnsSentToGroq(1))->toBe(['user: Hello', 'assistant: Answer 1.', 'user: Again'])
            ->and(storedTurns())->toBe(['user: Hello', 'assistant: Answer 1.', 'user: Again', 'assistant: Answer 2.']);
    });

    test('a stream hands out a conversation that already holds its prompt', function (): void {
        Http::fake(fn (): PromiseInterface => fakeGroqStreamResponse('Hi.'));

        $stream = (new RememberingToolUsingAgent)->forUser((object) ['id' => 1])->stream('Hello', provider: 'groq');

        expect(DB::table('agent_conversations')->pluck('id')->all())->toBe([$stream->conversationId])
            ->and(storedTurns())->toBe(['user: Hello']);

        $stream->each(fn (): null => null);

        expect(turnsSentToGroq(0))->toBe(['user: Hello'])
            ->and(storedTurns())->toBe(['user: Hello', 'assistant: Hi.'])
            ->and(DB::table('agent_conversation_messages')->where('role', 'user')->value('id'))->toBe($stream->userMessageId);
    });

    test('a stream on a continued conversation sends the prompt it stored to the model once', function (): void {
        Http::fakeSequence()
            ->pushResponse(fakeGroqResponse('Answer.'))
            ->pushResponse(fakeGroqStreamResponse('Streamed answer.'));

        $user = (object) ['id' => 1];

        $first = (new RememberingToolUsingAgent)->forUser($user)->prompt('Hello', provider: 'groq');

        $stream = (new RememberingToolUsingAgent)->continue($first->conversationId, as: $user)->stream('Again', provider: 'groq');

        expect(storedTurns())->toBe(['user: Hello', 'assistant: Answer.', 'user: Again']);

        $stream->each(fn (): null => null);

        expect(turnsSentToGroq(1))->toBe(['user: Hello', 'assistant: Answer.', 'user: Again'])
            ->and(storedTurns())->toBe(['user: Hello', 'assistant: Answer.', 'user: Again', 'assistant: Streamed answer.']);
    });

    test('a stream that is never consumed leaves its prompt unanswered ahead of the next one', function (bool $reusesAgent): void {
        Http::fake(fn (): PromiseInterface => fakeGroqResponse('Hi.'));

        $user = (object) ['id' => 1];

        $agent = (new RememberingToolUsingAgent)->forUser($user);

        $abandoned = $agent->stream('First', provider: 'groq');

        $response = ($reusesAgent ? $agent : (new RememberingToolUsingAgent)->continueLastConversation($user))->prompt('Second', provider: 'groq');

        expect($response->conversationId)->toBe($abandoned->conversationId)
            ->and(turnsSentToGroq(0))->toBe(['user: First', 'user: Second'])
            ->and(storedTurns())->toBe(['user: First', 'user: Second', 'assistant: Hi.'])
            ->and(DB::table('agent_conversation_messages')->pluck('status')->unique()->all())->toBe([MessageStatus::Completed->value]);
    })->with([
        'another agent instance' => false,
        'the agent instance that streamed' => true,
    ]);

    test('a stream read after its agent moved on is answered in the conversation it stored its prompt in', function (bool $fails): void {
        Http::fakeSequence()
            ->pushResponse(fakeGroqResponse('Other answer.'))
            ->pushResponse($fails ? Http::response(['error' => 'boom'], 400) : fakeGroqStreamResponse('Late answer.'));

        $user = (object) ['id' => 1];

        $agent = (new RememberingToolUsingAgent)->forUser($user);

        $stream = $agent->stream('First', provider: 'groq');

        $other = $agent->forUser($user)->prompt('Other', provider: 'groq');

        rescue(fn () => $stream->each(fn (): null => null), report: false);

        expect($other->conversationId)->not->toBe($stream->conversationId)
            ->and(DB::table('agent_conversation_messages')->where('conversation_id', $stream->conversationId)->orderBy('id')->pluck('status', 'content')->all())
            ->toBe($fails
                ? ['First' => MessageStatus::Completed->value, '' => MessageStatus::Failed->value]
                : ['First' => MessageStatus::Completed->value, 'Late answer.' => MessageStatus::Completed->value]);
    })->with([
        'to completion' => false,
        'to a failure' => true,
    ]);

    test('a stream abandoned while it is being read leaves its prompt unanswered ahead of the next one', function (): void {
        Http::fakeSequence()
            ->pushResponse(fakeGroqStreamResponse('Partial answer.'))
            ->pushResponse(fakeGroqResponse('Hi.'));

        $user = (object) ['id' => 1];

        foreach ((new RememberingToolUsingAgent)->forUser($user)->stream('First', provider: 'groq') as $event) {
            break;
        }

        (new RememberingToolUsingAgent)->continueLastConversation($user)->prompt('Second', provider: 'groq');

        expect(turnsSentToGroq(1))->toBe(['user: First', 'user: Second'])
            ->and(storedTurns())->toBe(['user: First', 'user: Second', 'assistant: Hi.'])
            ->and(DB::table('agent_conversations')->count())->toBe(1);
    });

    test('a prompt whose process died mid-run is sent unanswered ahead of the next one', function (): void {
        $inFlight = null;

        Http::fake(function () use (&$inFlight): PromiseInterface {
            $inFlight ??= [DB::table('agent_conversations')->get(), DB::table('agent_conversation_messages')->get()];

            return fakeGroqResponse('Hi.');
        });

        $user = (object) ['id' => 1];

        (new RememberingToolUsingAgent)->forUser($user)->prompt('First', provider: 'groq');

        // A killed process leaves the tables as they were while the model was being called...
        DB::table('agent_conversation_messages')->delete();
        DB::table('agent_conversations')->delete();
        DB::table('agent_conversations')->insert($inFlight[0]->map(fn (object $row): array => (array) $row)->all());
        DB::table('agent_conversation_messages')->insert($inFlight[1]->map(fn (object $row): array => (array) $row)->all());

        (new RememberingToolUsingAgent)->continueLastConversation($user)->prompt('Second', provider: 'groq');

        expect(turnsSentToGroq(1))->toBe(['user: First', 'user: Second'])
            ->and(storedTurns())->toBe(['user: First', 'user: Second', 'assistant: Hi.'])
            ->and(DB::table('agent_conversation_messages')->pluck('status')->unique()->all())->toBe([MessageStatus::Completed->value])
            ->and(DB::table('agent_conversations')->count())->toBe(1);
    });

    test('a failover retry continues the turn its first attempt stored', function (): void {
        $inFlight = [];

        Http::fake(function () use (&$inFlight): PromiseInterface {
            $inFlight[] = [storedTurns(), count(turnsAwaitingRetry())];

            return count($inFlight) === 2 ? Http::response(status: 429) : fakeGroqResponse('Answer.');
        });

        $user = (object) ['id' => 1];

        $first = (new RememberingToolUsingAgent)->forUser($user)->prompt('Hello', provider: 'groq');

        $retried = (new RememberingToolUsingAgent)->continue($first->conversationId, as: $user)->prompt('Again', provider: ['groq', 'backup']);

        expect($inFlight[2])->toBe([['user: Hello', 'assistant: Answer.', 'user: Again'], 0])
            ->and(turnsSentToGroq(1))->toBe(['user: Hello', 'assistant: Answer.', 'user: Again'])
            ->and(turnsSentToGroq(2))->toBe(['user: Hello', 'assistant: Answer.', 'user: Again'])
            ->and(storedTurns())->toBe(['user: Hello', 'assistant: Answer.', 'user: Again', 'assistant: Answer.'])
            ->and(DB::table('agent_conversation_messages')->where('content', 'Again')->value('id'))->toBe($retried->userMessageId)
            ->and(turnsAwaitingRetry())->toBe([]);
    });

    test('a stream that fails over continues the turn its first attempt stored', function (): void {
        Http::fakeSequence()
            ->pushResponse(fakeGroqResponse('Answer.'))
            ->push(status: 429)
            ->pushResponse(fakeGroqStreamResponse('Streamed answer.'));

        $user = (object) ['id' => 1];

        $first = (new RememberingToolUsingAgent)->forUser($user)->prompt('Hello', provider: 'groq');

        $stream = (new RememberingToolUsingAgent)->continue($first->conversationId, as: $user)->stream('Again', provider: ['groq', 'backup']);

        expect(storedTurns())->toBe(['user: Hello', 'assistant: Answer.']);

        $stream->each(fn (): null => null);

        expect(turnsSentToGroq(2))->toBe(['user: Hello', 'assistant: Answer.', 'user: Again'])
            ->and(storedTurns())->toBe(['user: Hello', 'assistant: Answer.', 'user: Again', 'assistant: Streamed answer.'])
            ->and(DB::table('agent_conversation_messages')->where('content', 'Again')->value('id'))->toBe($stream->userMessageId)
            ->and(turnsAwaitingRetry())->toBe([]);
    });

    test('a first turn that fails over starts one conversation', function (bool $streams): void {
        Http::fakeSequence()
            ->push(status: 429)
            ->pushResponse($streams ? fakeGroqStreamResponse('Hi.') : fakeGroqResponse('Hi.'));

        $agent = (new RememberingToolUsingAgent)->forUser((object) ['id' => 1]);

        $response = $streams
            ? $agent->stream('Hello', provider: ['groq', 'backup'])->each(fn (): null => null)
            : $agent->prompt('Hello', provider: ['groq', 'backup']);

        expect(turnsSentToGroq(1))->toBe(['user: Hello'])
            ->and(storedTurns())->toBe(['user: Hello', 'assistant: Hi.'])
            ->and(DB::table('agent_conversations')->pluck('id')->all())->toBe([$response->conversationId])
            ->and(turnsAwaitingRetry())->toBe([]);
    })->with([
        'a prompt' => false,
        'a stream' => true,
    ]);

    test('a turn every provider failed leaves one failed answer and nothing awaiting a retry', function (): void {
        Http::fake(fn (): PromiseInterface => Http::response(status: 429));

        expect(fn (): AgentResponse => (new RememberingToolUsingAgent)->forUser((object) ['id' => 1])->prompt('Hello', provider: ['groq', 'backup']))
            ->toThrow(RateLimitedException::class);

        expect(DB::table('agent_conversation_messages')->orderBy('id')->pluck('status', 'role')->all())
            ->toBe(['user' => MessageStatus::Completed->value, 'assistant' => MessageStatus::Failed->value])
            ->and(turnsAwaitingRetry())->toBe([]);

        Http::assertSentCount(2);
    });

    test('the stored prompt does not take a place in the history window', function (): void {
        $sent = messagesSentToTheModel();

        $agent = new class extends RememberingToolUsingAgent
        {
            protected function maxConversationMessages(): int
            {
                return 3;
            }
        };

        $agent::fake(['Answer 1.', 'Answer 2.', 'Answer 3.']);

        $user = (object) ['id' => 1];

        $first = (new $agent)->forUser($user)->prompt('One');

        (new $agent)->continue($first->conversationId, as: $user)->prompt('Two');
        (new $agent)->continue($first->conversationId, as: $user)->prompt('Three');

        expect($sent[2])->toBe(['assistant: Answer 1.', 'user: Two', 'assistant: Answer 2.', 'user: Three']);
    });

    test('an agent that reads its own history stores the prompt before the run and sends it once', function (): void {
        $inFlight = [];

        Http::fake(function () use (&$inFlight): PromiseInterface {
            $inFlight[] = storedTurns();

            return fakeGroqResponse('Answer.');
        });

        $agent = fn (): RememberingToolUsingAgent => new class extends RememberingToolUsingAgent
        {
            public function messages(): iterable
            {
                return $this->conversationId === null
                    ? []
                    : resolve(ConversationStore::class)->getLatestConversationMessages($this->conversationId, 10)->all();
            }
        };

        $user = (object) ['id' => 1];

        $first = $agent()->forUser($user)->prompt('Hello', provider: 'groq');

        $agent()->continue($first->conversationId, as: $user)->prompt('Again', provider: 'groq');

        expect($inFlight)->toBe([['user: Hello'], ['user: Hello', 'assistant: Answer.', 'user: Again']])
            ->and(turnsSentToGroq(0))->toBe(['user: Hello'])
            ->and(turnsSentToGroq(1))->toBe(['user: Hello', 'assistant: Answer.', 'user: Again']);
    });

    test('an agent that remembers without the trait stores the prompt before the run and sends it once', function (): void {
        $inFlight = [];

        Http::fake(function () use (&$inFlight): PromiseInterface {
            $inFlight[] = storedTurns();

            return count($inFlight) === 3 ? fakeGroqStreamResponse('Answer.') : fakeGroqResponse('Answer.');
        });

        $user = (object) ['id' => 1];

        $first = (new HandRolledRememberingAgent)->forUser($user)->prompt('Hello', provider: 'groq');

        (new HandRolledRememberingAgent)->continue($first->conversationId, as: $user)->prompt('Again', provider: 'groq');
        (new HandRolledRememberingAgent)->continue($first->conversationId, as: $user)->stream('Once more', provider: 'groq')->each(fn (): null => null);

        expect($inFlight[1])->toBe(['user: Hello', 'assistant: Answer.', 'user: Again'])
            ->and(turnsSentToGroq(0))->toBe(['user: Hello'])
            ->and(turnsSentToGroq(1))->toBe(['user: Hello', 'assistant: Answer.', 'user: Again'])
            ->and(turnsSentToGroq(2))->toBe(['user: Hello', 'assistant: Answer.', 'user: Again', 'assistant: Answer.', 'user: Once more']);
    });

    test('an ad-hoc history is sent ahead of the prompt of a remembered turn as before', function (): void {
        $inFlight = [];

        Http::fake(function () use (&$inFlight): PromiseInterface {
            $inFlight[] = storedTurns();

            return fakeGroqResponse('Answer.');
        });

        $user = (object) ['id' => 1];

        $history = [new UserMessage('Earlier question'), new Message('assistant', 'Earlier answer')];

        $first = (new RememberingAssistantAgent)->forUser($user)->withMessages($history)->prompt('Hello', provider: 'groq');

        (new RememberingAssistantAgent)->continue($first->conversationId, as: $user)->prompt('Again', provider: 'groq');

        expect($inFlight)->toBe([['user: Hello'], ['user: Hello', 'assistant: Answer.', 'user: Again']])
            ->and(turnsSentToGroq(0))->toBe(['user: Earlier question', 'assistant: Earlier answer', 'user: Hello'])
            ->and(turnsSentToGroq(1))->toBe(['user: Again']);
    });

    test('a store that cannot retitle conversations writes the turn once it has run', function (): void {
        app()->instance(ConversationStore::class, new DecoratedConversationStore(new DatabaseConversationStore));

        $inFlight = [];

        Http::fake(function () use (&$inFlight): PromiseInterface {
            $inFlight[] = [DB::table('agent_conversations')->count(), storedTurns()];

            return fakeGroqResponse('Answer.');
        });

        $user = (object) ['id' => 1];

        $first = (new RememberingToolUsingAgent)->forUser($user)->prompt('Hello', provider: 'groq');

        (new RememberingToolUsingAgent)->continue($first->conversationId, as: $user)->prompt('Again', provider: 'groq');

        expect($inFlight)->toBe([[0, []], [1, ['user: Hello', 'assistant: Answer.']]])
            ->and(turnsSentToGroq(1))->toBe(['user: Hello', 'assistant: Answer.', 'user: Again'])
            ->and(storedTurns())->toBe(['user: Hello', 'assistant: Answer.', 'user: Again', 'assistant: Answer.']);
    });

    test('a store that recorded the prompt itself and hides it from the history keeps doing so', function (): void {
        $database = new DatabaseConversationStore;

        $conversationId = $database->storeConversation('user', 1, 'Recorded by the application');
        $recordedId = $database->storeUserMessage($conversationId, 'user', 1, RememberingToolUsingAgent::class, new UserMessage('Hello'));

        app()->instance(ConversationStore::class, new class($database, $recordedId) extends DecoratedConversationStore
        {
            public function __construct(ConversationStore $store, protected string $recordedId)
            {
                parent::__construct($store);
            }

            public function storeUserMessage(string $conversationId, ?string $participantType, string|int|null $participantId, string $agent, UserMessage $message): string
            {
                return $this->recordedId;
            }

            public function getLatestConversationMessages(string $conversationId, int $limit): Collection
            {
                return $this->store->getLatestConversationMessages($conversationId, $limit + 1)->slice(0, -1)->values();
            }
        });

        Http::fake(fn (): PromiseInterface => fakeGroqResponse('Answer.'));

        $response = (new RememberingToolUsingAgent)->continue($conversationId, as: (object) ['id' => 1])->prompt('Hello', provider: 'groq');

        expect(turnsSentToGroq(0))->toBe(['user: Hello'])
            ->and(storedTurns())->toBe(['user: Hello', 'assistant: Answer.'])
            ->and($response->userMessageId)->toBe($recordedId);
    });

    test('a resume adds no prompt to the turn that stored one before pausing', function (): void {
        $inFlight = [];

        Http::fake(function () use (&$inFlight): PromiseInterface {
            $inFlight[] = storedTurns();

            return count($inFlight) === 1
                ? fakeGroqToolCallResponse('ApprovableNumberGenerator')
                : fakeGroqResponse('The number is 72019.');
        });

        $user = (object) ['id' => 1];

        $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'groq');

        $resumed = (new RememberingApprovableAgent)
            ->continue($paused->conversationId, $user)
            ->prompt(Decisions::from(['call_123' => true]), provider: 'groq');

        expect($inFlight[0])->toBe(['user: Generate a number'])
            ->and(collect(Http::recorded()[1][0]->data()['messages'])->where('role', 'user')->pluck('content')->all())->toBe(['Generate a number'])
            ->and($resumed->userMessageId)->toBeNull()
            ->and($resumed->assistantMessageId)->toBe($paused->assistantMessageId)
            ->and(storedTurns())->toBe(['user: Generate a number', 'assistant: The number is 72019.']);
    });

    test('decisions sent to a conversation that is not paused store no prompt', function (): void {
        RememberingApprovableAgent::fake(['First answer.', 'Second answer.']);

        $user = (object) ['id' => 1];

        $first = (new RememberingApprovableAgent)->forUser($user)->prompt('Hello');

        (new RememberingApprovableAgent)->continue($first->conversationId, $user)->prompt(Decisions::from(['call_123' => true]));

        expect(storedTurns())->toBe(['user: Hello', 'assistant: First answer.', 'assistant: Second answer.']);
    });

    test('a prompt sent in place of the decisions a pause waits for is written once it has run', function (): void {
        $inFlight = [];

        Http::fake(function () use (&$inFlight): PromiseInterface {
            $inFlight[] = storedTurns();

            return count($inFlight) === 1
                ? fakeGroqToolCallResponse('ApprovableNumberGenerator')
                : fakeGroqResponse('Hi there.');
        });

        $user = (object) ['id' => 1];

        $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'groq');

        (new RememberingApprovableAgent)->continue($paused->conversationId, $user)->prompt('Never mind', provider: 'groq');

        expect($inFlight[1])->toBe(['user: Generate a number', 'assistant: '])
            ->and(collect(Http::recorded()[1][0]->data()['messages'])->pluck('role')->all())->toBe(['system', 'user', 'assistant', 'tool', 'user'])
            ->and(storedTurns())->toBe(['user: Generate a number', 'assistant: ', 'user: Never mind', 'assistant: Hi there.']);
    });

    test('a pause can still be resumed after a prompt sent in its place died before any step', function (): void {
        $requests = 0;

        Http::fake(function () use (&$requests): PromiseInterface {
            return match (++$requests) {
                1 => fakeGroqToolCallResponse('ApprovableNumberGenerator'),
                2 => Http::response(['error' => 'boom'], 400),
                default => fakeGroqResponse('The number is 72019.'),
            };
        });

        $user = (object) ['id' => 1];

        $paused = (new RememberingApprovableAgent)->forUser($user)->prompt('Generate a number', provider: 'groq');

        expect(fn (): AgentResponse => (new RememberingApprovableAgent)->continue($paused->conversationId, $user)->prompt('Never mind', provider: 'groq'))
            ->toThrow(RequestException::class);

        expect(storedTurns())->toBe(['user: Generate a number', 'assistant: '])
            ->and((new DatabaseConversationStore)->pendingApprovalsFor($paused->conversationId))->toHaveCount(1);

        (new RememberingApprovableAgent)->continue($paused->conversationId, $user)->prompt(Decisions::from(['call_123' => true]), provider: 'groq');

        expect(collect(Http::recorded()[2][0]->data()['messages'])->pluck('role')->all())->toBe(['system', 'user', 'assistant', 'tool'])
            ->and(storedTurns())->toBe(['user: Generate a number', 'assistant: The number is 72019.']);
    });

    test('a prompt dispatched without an invocation id is written once the run has ended', function (): void {
        $inFlight = null;

        RememberingToolUsingAgent::fake([function () use (&$inFlight): string {
            $inFlight = storedTurns();

            return 'Hi.';
        }]);

        $agent = (new RememberingToolUsingAgent)->forUser((object) ['id' => 1]);
        $provider = Ai::textProviderFor($agent, 'groq');

        $provider->prompt(new AgentPrompt($agent, 'Hello', [], $provider, 'test-model'));

        expect($inFlight)->toBe([])
            ->and(storedTurns())->toBe(['user: Hello', 'assistant: Hi.']);
    });

    test('a turn that starts while another is running also sends the prompt the other has not answered', function (): void {
        $sent = messagesSentToTheModel();
        $user = (object) ['id' => 1];
        $conversationId = null;

        // The overlapping turn starts and ends while the second is waiting on its model, as a concurrent request would...
        RememberingToolUsingAgent::fake(function (string $prompt) use ($user, &$conversationId): string {
            if ($prompt === 'Second') {
                (new RememberingToolUsingAgent)->continue($conversationId, as: $user)->prompt('Overlapping');
            }

            return "Answer to {$prompt}.";
        });

        $conversationId = (new RememberingToolUsingAgent)->forUser($user)->prompt('First')->conversationId;

        (new RememberingToolUsingAgent)->continue($conversationId, as: $user)->prompt('Second');

        expect($sent[1])->toBe(['user: First', 'assistant: Answer to First.', 'user: Second'])
            ->and($sent[2])->toBe(['user: First', 'assistant: Answer to First.', 'user: Second', 'user: Overlapping'])
            ->and(storedTurns())->toBe([
                'user: First',
                'assistant: Answer to First.',
                'user: Second',
                'user: Overlapping',
                'assistant: Answer to Overlapping.',
                'assistant: Answer to Second.',
            ]);
    });
});
