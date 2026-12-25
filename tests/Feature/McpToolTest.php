<?php

use Illuminate\Support\Facades\Config;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\McpTool;
use Tests\Fixtures\Mcp\FakeMcpClient;
use Tests\Fixtures\Mcp\FakeMcpTool;
use Tests\Fixtures\Mcp\FakeMcpToolResult;

test('agents can return mcp client tools directly', function (): void {
    $client = new FakeMcpClient;
    $mcpTool = new FakeMcpTool($client, 'search', null, 'Search records.', [
        'type' => 'object',
        'properties' => [
            'query' => [
                'type' => 'string',
            ],
        ],
        'required' => ['query'],
    ]);

    $client->results['search'] = new FakeMcpToolResult([
        ['type' => 'text', 'text' => 'Found results.'],
    ], false);

    $agent = new class($mcpTool) implements Agent, HasTools
    {
        use Promptable;

        public function __construct(public object $tool) {}

        public function instructions(): string
        {
            return 'Use available tools.';
        }

        public function tools(): iterable
        {
            return [$this->tool];
        }
    };

    $agent::fake([
        new ToolCall('call_123', 'mcp_tools_search', ['query' => 'laravel']),
        'Done.',
    ]);

    $response = $agent->prompt('Search for Laravel');

    expect($response)
        ->toolCalls->toHaveCount(1)
        ->toolResults->toHaveCount(1);

    expect($response->toolResults->first())->toHaveProperty('result', 'Found results.');

    expect($client)->toHaveProperty(
        'toolCalls',
        [
            ['name' => 'search', 'arguments' => ['query' => 'laravel']],
        ]
    );
});

test('it runs mcp client tools whose schema uses unrepresentable json schema', function (): void {
    $client = new FakeMcpClient;

    $union = new McpTool(new FakeMcpTool($client, 'set_value', null, 'Set a value.', [
        'type' => 'object',
        'properties' => [
            'value' => ['type' => ['string', 'number', 'boolean']],
            'mode' => ['oneOf' => [['const' => 'fast'], ['const' => 'slow']]],
        ],
        'required' => ['value'],
    ]));

    $client->results['set_value'] = new FakeMcpToolResult([
        ['type' => 'text', 'text' => 'Value set.'],
    ], false);

    $agent = new class($union) implements Agent, HasTools
    {
        use Promptable;

        public function __construct(public object $tool) {}

        public function instructions(): string
        {
            return 'Use available tools.';
        }

        public function tools(): iterable
        {
            return [$this->tool];
        }
    };

    $agent::fake([
        new ToolCall('call_union', 'mcp_tools_set_value', ['value' => 'bug']),
        'Done.',
    ]);

    $response = $agent->prompt('Set the value');

    expect($response->toolResults)
        ->toHaveCount(1)
        ->first()->toHaveProperty('result', 'Value set.');

    expect($client)->toHaveProperty(
        'toolCalls',
        [
            ['name' => 'set_value', 'arguments' => ['value' => 'bug']],
        ]
    );
});

test('mcp client tools whose names only differ in replaced characters do not run each other', function (): void {
    $client = new FakeMcpClient;

    $tools = [
        new FakeMcpTool($client, 'files_read', null, 'Read a file.', ['type' => 'object']),
        new FakeMcpTool($client, 'files.read', null, 'Read many files.', ['type' => 'object']),
    ];

    $client->results['files_read'] = new FakeMcpToolResult([['type' => 'text', 'text' => 'One file.']], false);
    $client->results['files.read'] = new FakeMcpToolResult([['type' => 'text', 'text' => 'Many files.']], false);

    $agent = new class($tools) implements Agent, HasTools
    {
        use Promptable;

        public function __construct(public array $mcpTools) {}

        public function instructions(): string
        {
            return 'Use available tools.';
        }

        public function tools(): iterable
        {
            return $this->mcpTools;
        }
    };

    $agent::fake([
        new ToolCall('call_123', (new McpTool($tools[1]))->name(), []),
        'Done.',
    ]);

    $agent->prompt('Read the files');

    expect($client)->toHaveProperty('toolCalls', [
        ['name' => 'files.read', 'arguments' => []],
    ]);
});

test('mcp client tools that are not read-only can require approval', function (): void {
    Config::set('ai.conversations.generate_title', false);

    $client = new FakeMcpClient;

    $tools = collect([
        new FakeMcpTool($client, 'search', null, 'Search records.', ['type' => 'object'], annotations: ['readOnlyHint' => true]),
        new FakeMcpTool($client, 'delete', null, 'Delete a record.', ['type' => 'object']),
    ])->mapInto(McpTool::class)->map(fn (McpTool $tool): McpTool => ($tool->annotations()['readOnlyHint'] ?? false) ? $tool : $tool->requireApproval());

    $client->results['search'] = new FakeMcpToolResult([
        ['type' => 'text', 'text' => 'Found results.'],
    ], false);

    $agent = new class($tools->all()) implements Agent, Conversational, HasTools
    {
        use Promptable;
        use RemembersConversations;

        public function __construct(public array $mcpTools) {}

        public function instructions(): string
        {
            return 'Use available tools.';
        }

        public function tools(): iterable
        {
            return $this->mcpTools;
        }
    };

    $agent::fake([
        new ToolCall('call_search', 'mcp_tools_search', []),
        new ToolCall('call_delete', 'mcp_tools_delete', []),
    ]);

    $response = $agent->forUser((object) ['id' => 1])->prompt('Clean up the records');

    expect($response->pendingApprovals->pluck('id')->all())->toBe(['call_delete']);

    expect($client)->toHaveProperty('toolCalls', [
        ['name' => 'search', 'arguments' => []],
    ]);
});
