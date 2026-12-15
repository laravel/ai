<?php

use Illuminate\Support\Facades\DB;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Promptable;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\AgentTool;
use Tests\Fixtures\Agents\DelegatingAgent;
use Tests\Fixtures\Agents\MiddleManagerAgent;
use Tests\Fixtures\Agents\OrchestratorAgent;
use Tests\Fixtures\Agents\RememberingAssistantAgent;
use Tests\Fixtures\Agents\ResearchAgent;

test('agent returned from tools is invoked when called by parent agent', function (): void {
    DelegatingAgent::fake([
        new ToolCall('call_123', 'research_agent', ['task' => 'Research Laravel']),
        'Research delegated.',
    ]);

    ResearchAgent::fake(['Research result']);

    $response = (new DelegatingAgent)->prompt('Delegate research about Laravel');

    DelegatingAgent::assertPrompted('Delegate research about Laravel');
    ResearchAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Research Laravel');

    expect($response->toolCalls)->toHaveCount(1)
        ->and($response->toolCalls->first()->name)->toBe('research_agent')
        ->and($response->toolResults)->toHaveCount(1)
        ->and($response->toolResults->first()->result)->toBe('Research result');
});

test('research agent can be faked independently', function (): void {
    ResearchAgent::fake(['Research result']);

    $response = (new ResearchAgent)->prompt('Research topic');

    expect($response->text)->toBe('Research result');
});

test('agent tool uses name and description from agent when defined', function (): void {
    $tool = new AgentTool(new ResearchAgent);

    expect($tool->name())->toBe('research_agent')
        ->and($tool->description())->toBe('Research a topic in depth and return a summary.');
});

test('agent tool falls back to class basename for name when has tool metadata is not implemented', function (): void {
    $agent = new class implements Agent
    {
        use Promptable;

        public function instructions(): string
        {
            return '';
        }
    };

    $tool = new AgentTool($agent);
    $name = $tool->name();

    expect($name)->not->toBeEmpty()
        ->and((string) $tool->description())
        ->toStartWith("Delegates a task to the {$name} sub-agent");
});

test('agent tool falls back to a generic description that does not leak instructions', function (): void {
    $agent = new class implements Agent
    {
        use Promptable;

        public function instructions(): string
        {
            return 'You are a silent agent with very long internal instructions that should never be sent to the parent LLM as a tool description.';
        }
    };

    $tool = new AgentTool($agent);

    expect((string) $tool->description())
        ->toStartWith('Delegates a task to the')
        ->and((string) $tool->description())
        ->toContain('sub-agent')
        ->not->toContain('long internal instructions');
});

test('framework wraps an agent in tools automatically when resolving', function (): void {
    $tools = (new DelegatingAgent)->tools();

    $resolved = array_map(
        fn ($tool) => $tool instanceof Agent ? new AgentTool($tool) : $tool,
        [...$tools],
    );

    expect($resolved[0])->toBeInstanceOf(AgentTool::class)
        ->and($resolved[0]->agent())->toBeInstanceOf(ResearchAgent::class);
});

test('nested agent delegates through a middle manager to a research agent', function (): void {
    OrchestratorAgent::fake([
        new ToolCall('call_001', 'middle_manager', ['task' => 'Deep-dive on Laravel caching']),
        'Delegated to middle manager.',
    ]);

    MiddleManagerAgent::fake([
        new ToolCall('call_002', 'research_agent', ['task' => 'Research Laravel caching internals']),
        'Research delegated.',
    ]);

    ResearchAgent::fake(['Deep research result']);

    $response = (new OrchestratorAgent)->prompt('Do a deep dive on Laravel caching');

    OrchestratorAgent::assertPrompted('Do a deep dive on Laravel caching');
    MiddleManagerAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Deep-dive on Laravel caching');
    ResearchAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Research Laravel caching internals');

    expect($response->toolCalls)->toHaveCount(1)
        ->and($response->toolCalls->first()->name)->toBe('middle_manager')
        ->and($response->toolResults)->toHaveCount(1)
        ->and($response->toolResults->first()->result)->toBe('Research delegated.');
});

test('each delegation to a remembering sub-agent starts its own conversation', function (string $method): void {
    $subAgent = (new RememberingAssistantAgent)->forUser((object) ['id' => 1]);

    $parent = new #[MaxSteps(3)] class($subAgent) implements Agent, HasTools
    {
        use Promptable;

        public function __construct(protected Agent $subAgent)
        {
            //
        }

        public function instructions(): string
        {
            return '';
        }

        public function tools(): iterable
        {
            return [$this->subAgent];
        }
    };

    $parent::fake([
        new ToolCall('call_1', 'RememberingAssistantAgent', ['task' => 'First task']),
        new ToolCall('call_2', 'RememberingAssistantAgent', ['task' => 'Second task']),
        'Done.',
    ]);

    RememberingAssistantAgent::fake(['First result', 'Second result']);

    $method === 'stream'
        ? $parent->stream('Delegate both tasks')->each(fn () => null)
        : $parent->prompt('Delegate both tasks');

    $conversations = DB::table('agent_conversations')->orderBy('id')->pluck('id');

    $contents = fn (string $conversationId): array => DB::table('agent_conversation_messages')
        ->where('conversation_id', $conversationId)
        ->orderBy('id')
        ->pluck('content')
        ->all();

    expect($conversations)->toHaveCount(2)
        ->and($contents($conversations[0]))->toBe(['First task', 'First result'])
        ->and($contents($conversations[1]))->toBe(['Second task', 'Second result']);
})->with(['prompt', 'stream']);

test('a tool result links to the conversation its delegation was stored in', function (string $method): void {
    $parent = (new #[MaxSteps(3)] class implements Agent, HasTools
    {
        use Promptable, RemembersConversations;

        public function instructions(): string
        {
            return '';
        }

        public function tools(): iterable
        {
            return [(new RememberingAssistantAgent)->forUser($this->conversationParticipant()), new ResearchAgent];
        }
    })->forUser((object) ['id' => 1]);

    $parent::fake([
        new ToolCall('call_1', 'RememberingAssistantAgent', ['task' => 'Stored task']),
        new ToolCall('call_2', 'research_agent', ['task' => 'Unstored task']),
        'Done.',
    ]);

    RememberingAssistantAgent::fake(['Stored result']);
    ResearchAgent::fake(['Unstored result']);

    $method === 'stream'
        ? $parent->stream('Delegate both tasks')->each(fn () => null)
        : $parent->prompt('Delegate both tasks');

    $delegation = ConversationMessage::where('content', 'Stored task')->sole();

    $turn = ConversationMessage::where('conversation_id', $parent->currentConversation())->where('role', 'assistant')->sole();

    expect($delegation->conversation_id)->not->toBe($parent->currentConversation())
        ->and($turn->tool_calls[0]['sub_conversation_id'])->toBe($delegation->conversation_id)
        ->and($turn->tool_results[0]['sub_conversation_id'])->toBe($delegation->conversation_id)
        ->and($turn->tool_calls[1])->not->toHaveKey('sub_conversation_id')
        ->and($turn->tool_results[1])->not->toHaveKey('sub_conversation_id');
})->with(['prompt', 'stream']);
