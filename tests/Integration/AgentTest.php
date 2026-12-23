<?php

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Events\AgentStreamed;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Events\PromptingAgent;
use Laravel\Ai\Events\StreamingAgent;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Files;
use Laravel\Ai\Files\LocalImage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Promptable;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Laravel\Ai\Skills\Skill;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall as ToolCallEvent;
use Laravel\Ai\Streaming\Events\ToolInputDelta;
use Laravel\Ai\Streaming\Events\ToolInputError;
use Laravel\Ai\Streaming\Events\ToolInputStart;
use Laravel\Ai\Streaming\Events\ToolResult as ToolResultEvent;
use Laravel\Ai\ToolChoice;
use Laravel\Ai\Tools\LoadSkill;
use Laravel\Ai\Tools\Request;
use Tests\Fixtures\Agents\AssistantAgent;
use Tests\Fixtures\Agents\ConversationalAgent;
use Tests\Fixtures\Agents\MultiStepToolAgent;
use Tests\Fixtures\Agents\StructuredAgent;
use Tests\Fixtures\Agents\ToolUsingAgent;
use Tests\Fixtures\Tools\FixedNumberGenerator;

use function Laravel\Ai\agent;

test('agents can get a simple text response', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    Event::fake();

    $agent = new AssistantAgent;

    $response = $agent->prompt(
        'What is the name of the PHP framework created by Taylor Otwell?',
        provider: $provider,
        model: $model,
    );

    expect(str_contains($response->text, 'Laravel'))->toBeTrue()
        ->and(Str::isUuid($response->invocationId, 7))->toBeTrue()
        ->and($response->messages->count())->toBeGreaterThan(0)
        ->and($response->meta->provider)->toEqual($provider)
        ->and($response->meta->model)->toBeString()->not->toBeEmpty()
        ->and($response->steps->count())->toBeGreaterThan(0);

    Event::assertDispatched(PromptingAgent::class);
    Event::assertDispatched(AgentPrompted::class);
})->with('agent-providers');

test('agents can load a skill from a catalog longer than 1024 characters', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    $skills = collect(range(1, 4))->map(fn (int $index): Skill => new Skill(
        name: "filler-{$index}",
        description: str_repeat('Use when the user asks about an unrelated filler topic. ', 9),
        instructions: 'Reply with the word filler.',
    ))->push(new Skill(
        name: 'secret-word',
        description: 'Use when the user asks for the secret word.',
        instructions: 'The secret word is pomegranate.',
    ))->all();

    $response = agent(tools: [new LoadSkill($skills)])->prompt(
        'Load the secret-word skill and tell me the secret word.',
        provider: $provider,
        model: $model,
    );

    expect(strtolower($response->text))->toContain('pomegranate');
})->with('agent-providers');

test('ad hoc agents can be prompted', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    $response = agent()->prompt(
        'What is the name of the PHP framework created by Taylor Otwell?',
        provider: $provider,
        model: $model,
    );

    expect(str_contains($response->text, 'Laravel'))->toBeTrue();
})->with('agent-providers');

test('agents can stream a response', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    Event::fake();

    $agent = new AssistantAgent;

    $response = $agent->stream(
        'What is the name of the PHP framework created by Taylor Otwell?',
        provider: $provider,
        model: $model,
    )->then(function (StreamedAgentResponse $response): void {
        $_SERVER['__testing.response'] = $response;
    })->then(function (): void {
        $_SERVER['__testing.invoked'] = true;
    });

    $events = [];

    foreach ($response as $event) {
        $events[] = $event;
    }

    expect((new Collection($events))
        ->whereInstanceOf(TextDelta::class)
        ->isNotEmpty())->toBeTrue()
        ->and(str_contains((string) $response->text, 'Laravel'))->toBeTrue()
        ->and($_SERVER['__testing.response']->events)->toHaveSameSize($events)
        ->and($_SERVER['__testing.invoked'])->toBeTrue();

    Event::assertDispatched(StreamingAgent::class);
    Event::assertDispatched(AgentStreamed::class);

    unset($_SERVER['__testing.response']);
    unset($_SERVER['__testing.invoked']);
})->with('agent-providers');

test('agents stream tool input as it arrives', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    $tool = new class implements Tool
    {
        public function name(): string
        {
            return 'SaveNote';
        }

        public function description(): string
        {
            return 'Save a note for the user.';
        }

        public function handle(Request $request): string
        {
            return 'Saved.';
        }

        public function schema(JsonSchema $schema): array
        {
            return ['content' => $schema->string()->required()];
        }
    };

    $events = collect(agent(tools: [$tool])->stream(
        'Save a note with a three sentence summary of what Laravel is. Then reply "Done".',
        provider: $provider,
        model: $model,
    ));

    $call = $events->whereInstanceOf(ToolCallEvent::class)->first()->toolCall;

    $inputEvents = $events->filter(fn ($event): bool => ($event instanceof ToolInputStart || $event instanceof ToolInputDelta) && $event->toolId === $call->id)->values();

    expect($inputEvents->first())->toBeInstanceOf(ToolInputStart::class)
        ->and(json_decode($inputEvents->whereInstanceOf(ToolInputDelta::class)->pluck('delta')->implode(''), true))->toBe($call->arguments)
        ->and($events->search(fn ($event): bool => $event instanceof ToolInputStart))->toBeLessThan($events->search(fn ($event): bool => $event instanceof ToolCallEvent))
        ->and($events->whereInstanceOf(ToolInputError::class))->toBeEmpty();
})->with([
    'anthropic' => ['anthropic', 'ANTHROPIC_API_KEY', 'claude-haiku-4-5-20251001'],
    'cohere' => ['cohere', 'COHERE_API_KEY', 'command-a-03-2025'],
    'deepseek' => ['deepseek', 'DEEPSEEK_API_KEY', 'deepseek-v4-pro'],
    'gemini' => ['gemini', 'GEMINI_API_KEY', 'gemini-3.8-flash'],
    'groq' => ['groq', 'GROQ_API_KEY', 'openai/gpt-oss-20b'],
    'mistral' => ['mistral', 'MISTRAL_API_KEY', 'mistral-small-latest'],
    'openai' => ['openai', 'OPENAI_API_KEY', 'gpt-6-luna'],
    'openrouter' => ['openrouter', 'OPENROUTER_API_KEY', 'anthropic/claude-haiku-4.5'],
    'xai' => ['xai', 'XAI_API_KEY', 'grok-4.20-non-reasoning'],
]);

test('agents can queue a response', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    $agent = new AssistantAgent;

    $agent->queue(
        'What is the name of the PHP framework created by Taylor Otwell?',
        provider: $provider,
        model: $model,
    )->then(function (AgentResponse $response): void {
        $_ENV['__testing.response'] = $response;
    });

    $response = $_ENV['__testing.response'];

    expect(str_contains((string) $response->text, 'Laravel'))->toBeTrue();

    unset($_SERVER['__testing.response']);
})->with('agent-providers');

test('ad hoc agents can queue a response', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    agent()->queue(
        'What is the name of the PHP framework created by Taylor Otwell?',
        provider: $provider,
        model: $model,
    )->then(function (AgentResponse $response): void {
        $_ENV['__testing.response'] = $response;
    });

    $response = $_ENV['__testing.response'];

    expect(str_contains((string) $response->text, 'Laravel'))->toBeTrue();

    unset($_SERVER['__testing.response']);
})->with('agent-providers');

test('ad hoc structured agents can queue a response', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    agent(
        schema: fn ($schema): array => [
            'symbol' => $schema->string()->required(),
        ]
    )->queue(
        'What is the chemical symbol for silver?',
        provider: $provider,
        model: $model,
    )->then(function (AgentResponse $response): void {
        $_ENV['__testing.response'] = $response;
    });

    $response = $_ENV['__testing.response'];

    expect(strtolower((string) $response['symbol']))->toEqual('ag');

    unset($_SERVER['__testing.response']);
})->with('agent-providers');

test('agents can have conversation state', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    $agent = new ConversationalAgent;

    $response = $agent->prompt(
        'What did I say my name was?',
        provider: $provider,
        model: $model,
    );

    expect(str_contains($response->text, 'Taylor'))->toBeTrue();
})->with('agent-providers');

test('agents can have structured output', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    $agent = new StructuredAgent;

    $response = $agent->prompt(
        'What is the chemical symbol for silver?',
        provider: $provider,
        model: $model,
    );

    expect(strtolower((string) $response['symbol']))->toEqual('ag')
        ->and($response->steps->count())->toBeGreaterThan(0);
})->with('agent-providers');

test('ad hoc agents can have structured output', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    $response = agent(
        schema: fn (JsonSchema $schema): array => [
            'symbol' => $schema->string()->required(),
        ],
    )->prompt(
        'What is the chemical symbol for silver?',
        provider: $provider,
        model: $model,
    );

    expect(strtolower((string) $response['symbol']))->toEqual('ag');
})->with('agent-providers');

test('agents can use tools', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    Event::fake();

    // Verify with a random number...
    $agent = new ToolUsingAgent;

    $response = $agent->prompt(
        'Can I have a random number between 1 and 1000?',
        provider: $provider,
        model: $model,
    );

    expect($response['number'])->toBeBetween(1, 1000)
        ->and($response->toolCalls)->toHaveCount(1)
        ->and($response->toolResults)->toHaveCount(1);

    Event::assertDispatched(InvokingTool::class);

    Event::assertDispatched(ToolInvoked::class, fn ($event): bool => ! is_null($event->toolInvocationId));

    // Verify with a fixed response...
    $agent = new ToolUsingAgent(fixed: true);

    $response = $agent->prompt(
        'Can I have a random number?',
        provider: $provider,
        model: $model,
    );

    expect($response['number'])->toBe(72019);
})->with('agent-providers');

test('agent middleware can steer each generation step', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    $steps = [];

    $response = (new AssistantAgent)
        ->withTools([new FixedNumberGenerator])
        ->withMiddleware([function (PendingStep $step, Closure $next) use (&$steps) {
            $steps[] = $step->number;

            return $next($step->withToolChoice($step->isFirstStep() ? ToolChoice::tool('FixedNumberGenerator') : ToolChoice::none));
        }])
        ->prompt('Fetch a number with the tool, then reply with it.', provider: $provider, model: $model);

    expect($steps)->toBe([0, 1])
        ->and($response->toolCalls)->toHaveCount(1)
        ->and($response->toolResults->first()->result)->toBe('72019')
        ->and($response->text)->not->toBe('');
})->with('agent-providers');

test('agents can replay empty tool arguments', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    $tool = new FixedNumberGenerator;
    $instructions = 'For every request, call the FixedNumberGenerator tool before answering. Answer with one short sentence.';
    $firstPrompt = 'What fixed number is available?';
    $makeAgent = fn (iterable $messages = []): object => new class($instructions, $messages, [$tool]) implements Agent, Conversational, HasProviderOptions, HasTools
    {
        use Promptable;

        public function __construct(
            public string $instructions,
            public iterable $messages,
            public iterable $tools,
        ) {}

        public function instructions(): string
        {
            return $this->instructions;
        }

        public function messages(): iterable
        {
            return $this->messages;
        }

        public function tools(): iterable
        {
            return $this->tools;
        }

        public function providerOptions(Lab|string $provider): array
        {
            $provider = is_string($provider) ? Lab::tryFrom($provider) : $provider;

            return $provider === Lab::DeepSeek
                ? ['thinking' => ['type' => 'disabled']]
                : [];
        }
    };

    $firstResponse = $makeAgent()->prompt(
        $firstPrompt,
        provider: $provider,
        model: $model,
    );

    expect($firstResponse->toolCalls)->toHaveCount(1)
        ->and($firstResponse->toolCalls->first()->arguments)->toBe([]);

    $secondResponse = $makeAgent([
        new UserMessage($firstPrompt),
        ...$firstResponse->messages->all(),
    ])->prompt(
        'Thanks. Confirm the fixed number again.',
        provider: $provider,
        model: $model,
    );

    expect($secondResponse->text)->not->toBeEmpty()
        ->and($secondResponse->toolCalls)->toHaveCount(1)
        ->and($secondResponse->toolCalls->first()->arguments)->toBe([]);
})->with('agent-providers');

test('agents can analyze text document attachments', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    Storage::fake('docs');

    Storage::disk('docs')->put('document-one.txt', 'The capital of France is Paris.');
    Storage::disk('docs')->put('document-two.txt', 'The capital of Japan is Tokyo.');
    Storage::disk('docs')->put('document-three.txt', 'The capital of Australia is Canberra.');

    $record = ['name' => 'Taylor', 'role' => 'creator of Laravel'];

    $response = agent('Answer using only the attached documents.')->prompt(
        'List the three capital cities mentioned across the attached documents and name the person in the JSON record.',
        [
            Files\Document::fromStorage('document-one.txt', 'docs'),
            Files\Document::fromStorage('document-two.txt', 'docs'),
            Files\Document::fromStorage('document-three.txt', 'docs'),
            Files\Document::fromString(json_encode($record), 'text/plain'),
        ],
        provider: $provider,
        model: $model,
    );

    expect($response->text)->toContain('Paris')
        ->and($response->text)->toContain('Tokyo')
        ->and($response->text)->toContain('Canberra')
        ->and($response->text)->toContain('Taylor');
})->with('agent-document-providers');

test('agents can analyze local image attachments with a detected mime type', function (string $provider, string $apiKey, string $model, string $file, string $color): void {
    requiresApiKey($apiKey);

    $response = agent('Answer briefly.')->prompt(
        'What color is the background of this image? Answer with just one word.',
        [new LocalImage(__DIR__.'/../Fixtures/Images/'.$file)],
        provider: $provider,
        model: $model,
    );

    expect(strtolower($response->text))->toContain($color);
})->with('agent-image-providers')->with([
    'png' => ['red.png', 'red'],
    'jpeg' => ['blue.jpg', 'blue'],
]);

test('a throwing tool returns its failure to the model', function (string $provider, string $apiKey, string $model): void {
    requiresApiKey($apiKey);

    Event::fake();

    $response = (new ToolUsingAgent(toolThrowsException: true))->prompt(
        'Can I have a random number between 1 and 1000?',
        provider: $provider,
        model: $model,
    );

    expect($response->toolResults)->not->toBeEmpty()
        ->and($response->toolResults[0]->error())->toBe('The tool call failed: Forced to throw exception.')
        ->and($response->text)->not->toBeEmpty();

    Event::assertDispatched(ToolFailed::class);
})->with('agent-providers');

test('openai replays echoed output blocks on a store=false tool-call continuation', function (): void {
    requiresApiKey('OPENAI_API_KEY');

    config(['ai.providers.openai' => [
        ...config('ai.providers.openai'),
        'store' => false,
    ]]);

    $response = (new ToolUsingAgent(fixed: true))->prompt(
        'Give me a random number.',
        provider: 'openai',
        model: 'gpt-6-sol',
    );

    expect($response['number'])->toBe(72019)
        ->and($response->toolCalls)->toHaveCount(1);
});

test('openai-compatible streams parallel tool calls sent without an index and finished with stop', function (): void {
    requiresApiKey('GEMINI_API_KEY');

    config(['ai.providers.openai-compatible' => [
        ...config('ai.providers.openai-compatible'),
        'url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
        'key' => env('GEMINI_API_KEY'),
    ]]);

    $response = (new MultiStepToolAgent)->stream(
        'Generate two numbers by calling the tool twice in parallel, then reply with both numbers.',
        provider: 'openai-compatible',
        model: 'gemini-3-flash-preview',
    );

    $events = collect($response);

    expect($events->whereInstanceOf(ToolCallEvent::class))->toHaveCount(2)
        ->and($events->whereInstanceOf(ToolResultEvent::class))->toHaveCount(2)
        ->and($response->text)->toContain('72019');
});

test('openai-compatible prompts with a tool call finished with stop', function (): void {
    requiresApiKey('GEMINI_API_KEY');

    config(['ai.providers.openai-compatible' => [
        ...config('ai.providers.openai-compatible'),
        'url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
        'key' => env('GEMINI_API_KEY'),
    ]]);

    $response = (new MultiStepToolAgent)->prompt(
        'Generate a number by calling the tool, then reply with the number.',
        provider: 'openai-compatible',
        model: 'gemini-3-flash-preview',
    );

    expect($response->toolResults)->toHaveCount(1)
        ->and($response->text)->toContain('72019');
});

test('agents surface the reasoning a prompted turn produced', function (string $provider, string $apiKey, string $model, array $options): void {
    requiresApiKey($apiKey);

    $response = reasoningAgent($options)->prompt(
        reasoningPrompt(),
        provider: $provider,
        model: $model,
    );

    expect($response->reasoning)->not->toBe('')
        ->and($response->text)->toContain('10')
        ->and($response->steps->last()->reasoning)->not->toBe('');
})->with('reasoning-providers');

test('agents surface the same reasoning whether prompted or streamed', function (string $provider, string $apiKey, string $model, array $options): void {
    requiresApiKey($apiKey);

    $streamed = reasoningAgent($options)->stream(reasoningPrompt(), provider: $provider, model: $model);

    iterator_to_array($streamed);

    expect($streamed->reasoning)->not->toBe('')
        ->and($streamed->text)->toContain('10');
})->with('reasoning-providers');

function reasoningPrompt(): string
{
    return 'Box A has twice as many balls as box B. Box C has five fewer balls than box A. '
        .'The three boxes hold 45 balls in total. How many balls are in box B? Answer with just the number.';
}

function reasoningAgent(array $options): object
{
    return new class($options) implements Agent, HasProviderOptions
    {
        use Promptable;

        public function __construct(public array $options) {}

        public function instructions(): string
        {
            return 'You are a helpful assistant that responds extremely concisely to all queries.';
        }

        public function providerOptions(Lab|string $provider): array
        {
            return $this->options;
        }
    };
}
