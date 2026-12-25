<?php

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Ai\Agents\ConversationTitleAgent;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Models\Conversation;
use Tests\Fixtures\Agents\RememberingAssistantAgent;
use Tests\Fixtures\Agents\SupportTitleAgent;

beforeEach(function (): void {
    config(['ai.providers.groq' => [...config('ai.providers.groq'), 'key' => 'test-key']]);

    Http::preventStrayRequests();
});

function titleOfConversationStartedWith(string $message): string
{
    $response = (new RememberingAssistantAgent)->forUser((object) ['id' => 1])->prompt($message, provider: 'groq');

    return Conversation::find($response->conversationId)->title;
}

test('a conversation is titled by the title agent on the cheapest model of its provider', function (): void {
    Event::fake();

    Http::fakeSequence()
        ->pushResponse(fakeGroqResponse('Hello there.'))
        ->pushResponse(fakeGroqResponse('Greeting Conversation'));

    $response = (new RememberingAssistantAgent)->forUser((object) ['id' => 1])->prompt('Hello', provider: 'groq');

    expect(Conversation::find($response->conversationId)->title)->toBe('Greeting Conversation');

    Event::assertDispatched(AgentPrompted::class, fn (AgentPrompted $event): bool => $event->prompt->agent instanceof ConversationTitleAgent
        && $event->prompt->prompt === 'Hello'
        && $event->prompt->model === 'openai/gpt-oss-20b'
        && $event->prompt->parentInvocationId === $response->invocationId);
});

test('a title agent bound in the container titles the conversation', function (): void {
    Event::fake();

    app()->bind(ConversationTitleAgent::class, SupportTitleAgent::class);

    Http::fakeSequence()
        ->pushResponse(fakeGroqResponse('Hello there.'))
        ->pushResponse(fakeGroqResponse('Billing Refund Request'));

    expect(titleOfConversationStartedWith('I want a refund'))->toBe('Billing Refund Request');

    Event::assertDispatched(AgentPrompted::class, fn (AgentPrompted $event): bool => $event->prompt->agent instanceof SupportTitleAgent
        && $event->prompt->model === 'llama-3.1-8b-instant');
});

test('a conversation carries its shortened prompt as its title until the run has been stored', function (): void {
    $inFlight = [];

    Http::fake(function () use (&$inFlight): PromiseInterface {
        $inFlight[] = [Conversation::value('title'), DB::table('agent_conversation_messages')->orderBy('id')->pluck('role')->all()];

        return fakeGroqResponse(count($inFlight) === 1 ? 'Hello there.' : 'Greeting Conversation');
    });

    $message = str_repeat('word ', 30);

    $shortened = Str::limit($message, 100, preserveWords: true);

    expect(titleOfConversationStartedWith($message))->toBe('Greeting Conversation')
        ->and($inFlight)->toBe([[$shortened, ['user']], [$shortened, ['user', 'assistant']]]);
});

test('a run that fails before any step keeps the shortened prompt as its title without a title run', function (): void {
    Http::fakeSequence()
        ->push(status: 400)
        ->pushResponse(fakeGroqResponse('Greeting Conversation'));

    $message = str_repeat('word ', 30);

    expect(fn (): string => titleOfConversationStartedWith($message))->toThrow(RequestException::class);

    expect(Conversation::value('title'))->toBe(Str::limit($message, 100, preserveWords: true));

    Http::assertSentCount(1);
});

test('a turn that continues a conversation leaves its title alone', function (): void {
    RememberingAssistantAgent::fake(['First answer', 'Second answer']);
    ConversationTitleAgent::fake(['Greeting Conversation', 'Another Title']);

    $user = (object) ['id' => 1];

    $first = (new RememberingAssistantAgent)->forUser($user)->prompt('Hello');

    (new RememberingAssistantAgent)->continue($first->conversationId, as: $user)->prompt('Again');

    expect(Conversation::find($first->conversationId)->title)->toBe('Greeting Conversation');

    ConversationTitleAgent::assertNotPrompted('Again');
});

test('a failed title run falls back to the message', function (): void {
    Http::fakeSequence()
        ->pushResponse(fakeGroqResponse('Hello there.'))
        ->push(status: 500);

    $message = str_repeat('word ', 30);

    expect(titleOfConversationStartedWith($message))->toBe(Str::limit($message, 100, preserveWords: true));
});

test('disabled title generation shortens the message without a title run', function (): void {
    config(['ai.conversations.generate_title' => false]);

    Http::fakeSequence()->pushResponse(fakeGroqResponse('Hello there.'));

    expect(titleOfConversationStartedWith(str_repeat('word ', 20)))->toBe('word word word word word word word word word...');

    Http::assertSentCount(1);
});

test('a faked conversation fakes its title run instead of spending its own responses', function (): void {
    RememberingAssistantAgent::fake(['First answer', 'Second answer']);

    $user = (object) ['id' => 1];

    $first = (new RememberingAssistantAgent)->forUser($user)->prompt('Hello');
    $second = (new RememberingAssistantAgent)->continue($first->conversationId, as: $user)->prompt('Again');

    expect($second->text)->toBe('Second answer')
        ->and(Conversation::find($first->conversationId)->title)->toBe('Fake response for prompt: Hello');

    ConversationTitleAgent::assertPrompted('Hello');
});

test('a faked title agent titles a faked conversation', function (): void {
    RememberingAssistantAgent::fake(['First answer']);
    ConversationTitleAgent::fake(['Greeting Conversation']);

    $response = (new RememberingAssistantAgent)->forUser((object) ['id' => 1])->prompt('Hello');

    expect($response->text)->toBe('First answer')
        ->and(Conversation::find($response->conversationId)->title)->toBe('Greeting Conversation');
});

test('a bound title agent is faked under its own class', function (): void {
    app()->bind(ConversationTitleAgent::class, SupportTitleAgent::class);

    RememberingAssistantAgent::fake(['First answer']);
    SupportTitleAgent::fake(['Billing Refund Request']);

    expect(titleOfConversationStartedWith('I want a refund'))->toBe('Billing Refund Request');
});

test('the generated title is trimmed before it is shortened', function (string $title, string $expected): void {
    RememberingAssistantAgent::fake(['First answer']);
    ConversationTitleAgent::fake([$title]);

    expect(titleOfConversationStartedWith('Hello'))->toBe($expected);
})->with([
    'surrounding whitespace' => ["\n\nGreeting Conversation\n", 'Greeting Conversation'],
    'whitespace past the limit' => ["\n\n".str_repeat('a', 100), str_repeat('a', 100)],
]);
