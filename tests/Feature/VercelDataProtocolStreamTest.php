<?php

use Illuminate\Support\Facades\Exceptions;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Exceptions\StreamErrorException;
use Laravel\Ai\Responses\Data;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Streaming\Events\Citation;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\ProviderToolEvent;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\ReasoningEnd;
use Laravel\Ai\Streaming\Events\ReasoningStart;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\TextStart;
use Laravel\Ai\Streaming\Events\ToolApprovalRequest;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolInputDelta;
use Laravel\Ai\Streaming\Events\ToolInputError;
use Laravel\Ai\Streaming\Events\ToolInputStart;
use Laravel\Ai\Streaming\Events\ToolResult;
use Laravel\Ai\Streaming\Protocols\VercelDataProtocol;
use Laravel\Ai\Vercel\Vercel;

function vercelProtocolParts(array|Closure $events, ?string $messageId = null, ?VercelDataProtocol $protocol = null): array
{
    $stream = $events instanceof Closure ? $events : fn () => yield from $events;

    $response = (new StreamableAgentResponse('invocation-1', $stream, new Data\Meta('anthropic', 'claude-sonnet-4-6')))
        ->usingProtocol($protocol ?? new VercelDataProtocol($messageId))
        ->toResponse(request());

    $output = '';

    ob_start(function (string $buffer) use (&$output): string {
        $output .= $buffer;

        return '';
    });

    $response->sendContent();

    ob_end_clean();

    return collect(explode("\n\n", trim($output)))
        ->map(fn (string $frame): string => str_replace('data: ', '', $frame))
        ->map(fn (string $payload): mixed => $payload === '[DONE]' ? ['type' => 'done'] : json_decode($payload, true))
        ->all();
}

function vercelFinishPart(string $reason = 'stop', ?TextUsage $usage = null): array
{
    $usage ??= new TextUsage;

    return [
        'type' => 'finish',
        'finishReason' => $reason,
        'messageMetadata' => [
            'usage' => [
                'inputTokens' => $usage->inputTokens,
                'outputTokens' => $usage->outputTokens,
                'totalTokens' => $usage->inputTokens + $usage->outputTokens,
                'reasoningTokens' => $usage->reasoningTokens,
                'cachedInputTokens' => $usage->cacheReadInputTokens,
            ],
        ],
    ];
}

test('a text stream emits start, delta, and end parts for the message', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new TextStart('event-1', 'msg-1', time()),
        new TextDelta('event-2', 'msg-1', 'Hello.', time()),
        new TextEnd('event-3', 'msg-1', time()),
        new StreamEnd('event-4', 'stop', new TextUsage, time()),
    ]);

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'text-start', 'id' => 'msg-1'],
        ['type' => 'text-delta', 'id' => 'msg-1', 'delta' => 'Hello.'],
        ['type' => 'text-end', 'id' => 'msg-1'],
        ['type' => 'finish-step'],
        vercelFinishPart(),
        ['type' => 'done'],
    ]);
});

test('a reasoning stream emits start, delta, and end parts for the reasoning block', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new ReasoningStart('event-1', 'reasoning-1', time()),
        new ReasoningDelta('event-2', 'reasoning-1', 'Considering the options.', time()),
        new ReasoningEnd('event-3', 'reasoning-1', time()),
        new StreamEnd('event-4', 'stop', new TextUsage, time()),
    ]);

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'reasoning-start', 'id' => 'reasoning-1'],
        ['type' => 'reasoning-delta', 'id' => 'reasoning-1', 'delta' => 'Considering the options.'],
        ['type' => 'reasoning-end', 'id' => 'reasoning-1'],
        ['type' => 'finish-step'],
        vercelFinishPart(),
        ['type' => 'done'],
    ]);
});

test('a cited text stream emits a source url part for the cited page', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new TextStart('event-1', 'msg-1', time()),
        new TextDelta('event-2', 'msg-1', 'Laravel is a PHP framework.', time()),
        new Citation('event-3', 'msg-1', new Data\UrlCitation('https://laravel.com/docs', 'Laravel Documentation'), time()),
        new TextEnd('event-4', 'msg-1', time()),
        new StreamEnd('event-5', 'stop', new TextUsage, time()),
    ]);

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'text-start', 'id' => 'msg-1'],
        ['type' => 'text-delta', 'id' => 'msg-1', 'delta' => 'Laravel is a PHP framework.'],
        ['type' => 'source-url', 'sourceId' => 'https://laravel.com/docs', 'url' => 'https://laravel.com/docs', 'title' => 'Laravel Documentation'],
        ['type' => 'text-end', 'id' => 'msg-1'],
        ['type' => 'finish-step'],
        vercelFinishPart(),
        ['type' => 'done'],
    ]);
});

test('a url citation without a title omits only the title from the source url part', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new Citation('event-1', 'msg-1', new Data\UrlCitation('https://laravel.com/docs'), time()),
        new StreamEnd('event-2', 'stop', new TextUsage, time()),
    ]);

    expect($parts[2])->toBe([
        'type' => 'source-url',
        'sourceId' => 'https://laravel.com/docs',
        'url' => 'https://laravel.com/docs',
    ]);
});

test('an unknown citation type is skipped instead of ending the stream', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new Citation('event-1', 'msg-1', new class extends Data\Citation {}, time()),
        new StreamEnd('event-2', 'stop', new TextUsage, time()),
    ]);

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'finish-step'],
        vercelFinishPart(),
        ['type' => 'done'],
    ]);
});

test('a failed stream emits an error part instead of a finish part', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new TextStart('event-1', 'msg-1', time()),
        new Error('event-2', 'overloaded_error', 'Overloaded', false, time()),
    ]);

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'text-start', 'id' => 'msg-1'],
        ['type' => 'error', 'errorText' => 'Overloaded'],
        ['type' => 'done'],
    ]);
});

test('a paused stream emits an approval request part for each pending approval', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new ToolCall('event-1', new Data\ToolCall('call-1', 'DeleteFile', ['path' => 'a.txt']), time()),
        new ToolApprovalRequest('event-2', collect([
            new PendingApproval('call-1', 'DeleteFile', ['path' => 'a.txt'], 'Destructive operation.'),
        ]), time()),
        new StreamEnd('event-3', 'tool_calls', new TextUsage, time()),
    ]);

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'tool-input-available', 'toolCallId' => 'call-1', 'toolName' => 'DeleteFile', 'input' => ['path' => 'a.txt']],
        ['type' => 'tool-approval-request', 'toolCallId' => 'call-1', 'approvalId' => 'call-1', 'reason' => 'Destructive operation.'],
        ['type' => 'finish-step'],
        vercelFinishPart('tool-calls'),
        ['type' => 'done'],
    ]);
});

test('a pause emits its payload as the approval descriptor', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new ToolCall('event-1', new Data\ToolCall('call-1', 'PickPlan', []), time()),
        new ToolApprovalRequest('event-2', collect([
            new PendingApproval('call-1', 'PickPlan', [], data: ['options' => ['Basic', 'Pro']]),
        ]), time()),
        new StreamEnd('event-3', 'tool_calls', new TextUsage, time()),
    ]);

    expect($parts[3])->toBe([
        'type' => 'tool-approval-request',
        'toolCallId' => 'call-1',
        'approvalId' => 'call-1',
        'reason' => null,
        'approvalDescriptor' => ['data' => ['options' => ['Basic', 'Pro']]],
    ]);
});

test('a pause waiting on values emits its schema within the approval descriptor', function (): void {
    $schema = ['type' => 'object', 'properties' => ['answer' => ['type' => 'string']], 'required' => ['answer']];

    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new ToolCall('event-1', new Data\ToolCall('call-1', 'PickPlan', []), time()),
        new ToolApprovalRequest('event-2', collect([
            new PendingApproval('call-1', 'PickPlan', [], 'Pick a plan.', inputSchema: $schema),
        ]), time()),
        new StreamEnd('event-3', 'tool_calls', new TextUsage, time()),
    ]);

    expect($parts[3])->toBe([
        'type' => 'tool-approval-request',
        'toolCallId' => 'call-1',
        'approvalId' => 'call-1',
        'reason' => 'Pick a plan.',
        'approvalDescriptor' => ['inputSchema' => $schema],
    ]);
});

test('a tool result carrying data streams the text as the tool output and the data in its own part', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new ToolCall('event-1', new Data\ToolCall('call-1', 'Receipt', []), time()),
        new ToolResult('event-2', new Data\ToolResult('call-1', 'Receipt', [], 'Total: $41.00', data: ['total' => '$41.00']), true, null, time()),
        new StreamEnd('event-3', 'stop', new TextUsage, time()),
    ]);

    expect($parts[3])->toBe(['type' => 'tool-output-available', 'toolCallId' => 'call-1', 'output' => 'Total: $41.00'])
        ->and($parts[4])->toBe(['type' => 'data-tool-output', 'id' => 'call-1', 'data' => ['total' => '$41.00']]);
});

test('a resumed stream emits the approved tool output for the prior turn tool call', function (): void {
    $parts = vercelProtocolParts([
        new ToolResult('event-1', new Data\ToolResult('call-1', 'DeleteFile', ['path' => 'a.txt'], 'deleted'), true, null, time()),
        new StreamStart('msg-2', 'anthropic', 'claude-sonnet-4-6', time()),
        new TextDelta('event-2', 'msg-2', 'Done.', time()),
        new StreamEnd('event-3', 'stop', new TextUsage, time()),
    ], messageId: 'client-message-1');

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'client-message-1'],
        ['type' => 'start-step'],
        ['type' => 'tool-output-available', 'toolCallId' => 'call-1', 'output' => 'deleted'],
        ['type' => 'finish-step'],
        ['type' => 'start-step'],
        ['type' => 'text-delta', 'id' => 'msg-2', 'delta' => 'Done.'],
        ['type' => 'finish-step'],
        vercelFinishPart(),
        ['type' => 'done'],
    ]);
});

test('a resumed stream may continue an existing client-side message', function (): void {
    $parts = vercelProtocolParts([
        new ToolResult('event-1', new Data\ToolResult('call-1', 'DeleteFile', ['path' => 'a.txt'], 'deleted'), true, null, time()),
        new StreamStart('msg-2', 'anthropic', 'claude-sonnet-4-6', time()),
        new StreamEnd('event-2', 'stop', new TextUsage, time()),
    ], messageId: 'client-message-1');

    expect($parts[0])->toBe(['type' => 'start', 'messageId' => 'client-message-1'])
        ->and(collect($parts)->where('type', 'start'))->toHaveCount(1);
});

test('a resumed chat streams the approved tool output into its assistant message', function (): void {
    $chat = Vercel::chat([
        ['id' => 'm1', 'role' => 'user', 'parts' => [['type' => 'text', 'text' => 'Delete a.txt']]],
        ['id' => 'm2', 'role' => 'assistant', 'parts' => [
            ['type' => 'tool-DeleteFile', 'toolCallId' => 'call-1', 'state' => 'approval-responded', 'input' => ['path' => 'a.txt'], 'approval' => ['id' => 'call-1', 'approved' => true]],
        ]],
    ]);

    $parts = vercelProtocolParts([
        new ToolResult('event-1', new Data\ToolResult('call-1', 'DeleteFile', ['path' => 'a.txt'], 'deleted'), true, null, time()),
        new StreamEnd('event-2', 'stop', new TextUsage, time()),
    ], protocol: $chat->protocol());

    expect($parts[0])->toBe(['type' => 'start', 'messageId' => 'm2'])
        ->and($parts[2])->toBe(['type' => 'tool-output-available', 'toolCallId' => 'call-1', 'output' => 'deleted']);
});

test('a rejected approval streams as a denied tool output', function (): void {
    $parts = vercelProtocolParts([
        new ToolResult('event-1', new Data\ToolResult('call-1', 'DeleteFile', ['path' => 'a.txt'], 'The user rejected this tool call.'), false, 'The user rejected this tool call.', time(), denied: true),
        new StreamEnd('event-2', 'stop', new TextUsage, time()),
    ], messageId: 'client-message-1');

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'client-message-1'],
        ['type' => 'start-step'],
        ['type' => 'tool-output-denied', 'toolCallId' => 'call-1'],
        ['type' => 'finish-step'],
        vercelFinishPart(),
        ['type' => 'done'],
    ]);
});

test('a tool result without a prior call or existing message is skipped', function (): void {
    $parts = vercelProtocolParts([
        new ToolResult('event-1', new Data\ToolResult('call-1', 'DeleteFile', ['path' => 'a.txt'], 'deleted'), true, null, time()),
        new StreamEnd('event-2', 'stop', new TextUsage, time()),
    ]);

    expect($parts)->toBe([
        ['type' => 'done'],
    ]);
});

test('an unexecuted tool call streams as a tool output error', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new ToolCall('event-1', new Data\ToolCall('call-1', 'DeleteFile', ['path' => 'a.txt']), time()),
        new ToolResult('event-2', new Data\ToolResult('call-1', 'DeleteFile', ['path' => 'a.txt'], 'The agent reached its maximum number of steps without running this tool call.'), false, 'The agent reached its maximum number of steps without running this tool call.', time()),
        new StreamEnd('event-3', 'stop', new TextUsage, time()),
    ]);

    expect($parts[3])->toBe([
        'type' => 'tool-output-error',
        'toolCallId' => 'call-1',
        'errorText' => 'The agent reached its maximum number of steps without running this tool call.',
    ]);
});

test('a failed tool call without an error message streams a default error text', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new ToolCall('event-1', new Data\ToolCall('call-1', 'GetWeather', ['city' => 'Lisbon']), time()),
        new ToolResult('event-2', new Data\ToolResult('call-1', 'GetWeather', ['city' => 'Lisbon'], null), false, null, time()),
        new StreamEnd('event-3', 'stop', new TextUsage, time()),
    ]);

    expect($parts[3])->toBe([
        'type' => 'tool-output-error',
        'toolCallId' => 'call-1',
        'errorText' => 'The tool call failed.',
    ]);
});

test('the finish part carries the stream usage and finish reason as message metadata', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new TextDelta('event-1', 'msg-1', 'Hello.', time()),
        new StreamEnd('event-2', 'length', new TextUsage(inputTokens: 10, outputTokens: 20), time()),
    ]);

    expect($parts[count($parts) - 2])->toBe(vercelFinishPart('length', new TextUsage(inputTokens: 10, outputTokens: 20)));
});

test('finish reasons outside the Vercel enum emit as other', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new StreamEnd('event-1', 'continue', new TextUsage, time()),
    ]);

    expect($parts[count($parts) - 2])->toBe(vercelFinishPart('other'));
});

test('an unknown finish reason emits as other', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new StreamEnd('event-1', 'unknown', new TextUsage, time()),
    ]);

    expect($parts[count($parts) - 2])->toBe(vercelFinishPart('other'));
});

test('a provider tool event emits as a custom provider part', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'openai', 'gpt-5', time()),
        new ProviderToolEvent('event-1', 'search-1', 'web_search_call', ['query' => 'Laravel'], 'in_progress', time(), 'openai'),
        new StreamEnd('event-2', 'stop', new TextUsage, time()),
    ]);

    expect($parts[2])->toBe([
        'type' => 'custom',
        'kind' => 'openai.web_search_call',
        'providerMetadata' => [
            'openai' => [
                'itemId' => 'search-1',
                'status' => 'in_progress',
                'data' => ['query' => 'Laravel'],
            ],
        ],
    ]);
});

test('a multi-step stream emits one finish part with combined usage and the final reason', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new ToolCall('event-1', new Data\ToolCall('call-1', 'GetWeather', ['city' => 'Lisbon']), time()),
        new StreamEnd('event-2', 'tool_calls', new TextUsage(inputTokens: 10, outputTokens: 5), time()),
        new ToolResult('event-3', new Data\ToolResult('call-1', 'GetWeather', ['city' => 'Lisbon'], 'sunny'), true, null, time()),
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new TextDelta('event-4', 'msg-1', 'Sunny.', time()),
        new StreamEnd('event-5', 'stop', new TextUsage(inputTokens: 20, outputTokens: 15), time()),
    ]);

    expect(collect($parts)->where('type', 'finish')->values()->all())->toBe([
        vercelFinishPart('stop', new TextUsage(inputTokens: 30, outputTokens: 20)),
    ])->and(collect($parts)->pluck('type')->all())->toBe([
        'start', 'start-step',
        'tool-input-available', 'tool-output-available', 'finish-step',
        'start-step', 'text-delta', 'finish-step',
        'finish', 'done',
    ]);
});

test('an exception mid-stream is reported and emitted as a masked terminal error part', function (): void {
    Exceptions::fake();

    $parts = vercelProtocolParts(function () {
        yield new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time());
        yield new TextDelta('event-1', 'msg-1', 'Hel', time());

        throw new RuntimeException('SQLSTATE[HY000] [2002] Connection refused');
    });

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'text-delta', 'id' => 'msg-1', 'delta' => 'Hel'],
        ['type' => 'error', 'errorText' => 'An error occurred.'],
        ['type' => 'done'],
    ]);

    Exceptions::assertReported(RuntimeException::class);
});

test('a provider stream error followed by the loop exception emits a single error part', function (): void {
    Exceptions::fake();

    $parts = vercelProtocolParts(function () {
        yield new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time());
        yield new TextDelta('event-1', 'msg-1', 'Hel', time());

        $error = new Error('event-2', 'overloaded_error', 'Overloaded', false, time());

        yield $error;

        throw new StreamErrorException($error);
    });

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'text-delta', 'id' => 'msg-1', 'delta' => 'Hel'],
        ['type' => 'error', 'errorText' => 'Overloaded'],
        ['type' => 'done'],
    ]);

    Exceptions::assertNothingReported();
});

test('an unexpected exception after an error part is still reported', function (): void {
    Exceptions::fake();

    $parts = vercelProtocolParts(function () {
        yield new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time());
        yield new Error('event-1', 'overloaded_error', 'Overloaded', false, time());

        throw new RuntimeException('Broken pipe');
    });

    expect(collect($parts)->where('type', 'error')->count())->toBe(1);

    Exceptions::assertReported(RuntimeException::class);
});

test('a stream end after an error does not emit finish parts', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new Error('event-1', 'overloaded_error', 'Overloaded', false, time()),
        new StreamEnd('event-2', 'error', new TextUsage, time()),
    ]);

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'error', 'errorText' => 'Overloaded'],
        ['type' => 'done'],
    ]);
});

test('a tool executed within the stream emits its input and output parts', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new ToolCall('event-1', new Data\ToolCall('call-1', 'GetWeather', ['city' => 'Lisbon']), time()),
        new ToolResult('event-2', new Data\ToolResult('call-1', 'GetWeather', ['city' => 'Lisbon'], 'sunny'), true, null, time()),
        new StreamEnd('event-3', 'stop', new TextUsage, time()),
    ]);

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'tool-input-available', 'toolCallId' => 'call-1', 'toolName' => 'GetWeather', 'input' => ['city' => 'Lisbon']],
        ['type' => 'tool-output-available', 'toolCallId' => 'call-1', 'output' => 'sunny'],
        ['type' => 'finish-step'],
        vercelFinishPart(),
        ['type' => 'done'],
    ]);
});

test('a tool input streamed by the provider emits start and delta parts before the input is available', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new ToolInputStart('event-1', 'call-1', 'GetWeather', time()),
        new ToolInputDelta('event-2', 'call-1', '{"city":', time()),
        new ToolInputDelta('event-3', 'call-1', '"Lisbon"}', time()),
        new ToolCall('event-4', new Data\ToolCall('call-1', 'GetWeather', ['city' => 'Lisbon']), time()),
        new ToolResult('event-5', new Data\ToolResult('call-1', 'GetWeather', ['city' => 'Lisbon'], 'sunny'), true, null, time()),
        new StreamEnd('event-6', 'stop', new TextUsage, time()),
    ]);

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'tool-input-start', 'toolCallId' => 'call-1', 'toolName' => 'GetWeather'],
        ['type' => 'tool-input-delta', 'toolCallId' => 'call-1', 'inputTextDelta' => '{"city":'],
        ['type' => 'tool-input-delta', 'toolCallId' => 'call-1', 'inputTextDelta' => '"Lisbon"}'],
        ['type' => 'tool-input-available', 'toolCallId' => 'call-1', 'toolName' => 'GetWeather', 'input' => ['city' => 'Lisbon']],
        ['type' => 'tool-output-available', 'toolCallId' => 'call-1', 'output' => 'sunny'],
        ['type' => 'finish-step'],
        vercelFinishPart(),
        ['type' => 'done'],
    ]);
});

test('a tool input that never completed emits an input error part', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new ToolInputStart('event-1', 'call-1', 'GetWeather', time()),
        new ToolInputDelta('event-2', 'call-1', '{"city":', time()),
        new ToolInputError('event-3', 'call-1', 'GetWeather', '{"city":', 'This tool call was not executed because its input did not complete.', time()),
        new StreamEnd('event-4', 'length', new TextUsage, time()),
    ]);

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'tool-input-start', 'toolCallId' => 'call-1', 'toolName' => 'GetWeather'],
        ['type' => 'tool-input-delta', 'toolCallId' => 'call-1', 'inputTextDelta' => '{"city":'],
        ['type' => 'tool-input-error', 'toolCallId' => 'call-1', 'toolName' => 'GetWeather', 'input' => '{"city":', 'errorText' => 'This tool call was not executed because its input did not complete.'],
        ['type' => 'finish-step'],
        vercelFinishPart('length'),
        ['type' => 'done'],
    ]);
});

test('a tool input error for a call that never started still emits an input error part', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new ToolInputError('event-1', 'call-1', 'GetWeather', '', 'This tool call was not executed because its input did not complete.', time()),
        new StreamEnd('event-2', 'stop', new TextUsage, time()),
    ]);

    // The SDK creates the tool part from the error itself, so nothing needs to have started it...
    expect($parts[2])->toBe(['type' => 'tool-input-error', 'toolCallId' => 'call-1', 'toolName' => 'GetWeather', 'input' => '', 'errorText' => 'This tool call was not executed because its input did not complete.']);
});

test('a tool still producing its output emits preliminary parts without changing the run lifecycle', function (): void {
    $parts = vercelProtocolParts([
        new StreamStart('msg-1', 'anthropic', 'claude-sonnet-4-6', time()),
        new TextDelta('event-1', 'msg-1', 'Working on it.', time()),
        new ToolCall('event-2', new Data\ToolCall('call-1', 'document_specialist', ['task' => 'Report']), time()),
        new ToolResult('event-3', new Data\ToolResult('call-1', 'document_specialist', ['task' => 'Report'], 'internal monologue'), true, null, 200, preliminary: true),
        new ToolResult('event-4', new Data\ToolResult('call-1', 'document_specialist', ['task' => 'Report'], 'done'), true, null, time()),
        new TextDelta('event-5', 'msg-1', ' Done.', time()),
        new StreamEnd('event-6', 'stop', new TextUsage, time()),
    ]);

    expect($parts)->toBe([
        ['type' => 'start', 'messageId' => 'msg-1'],
        ['type' => 'start-step'],
        ['type' => 'text-delta', 'id' => 'msg-1', 'delta' => 'Working on it.'],
        ['type' => 'tool-input-available', 'toolCallId' => 'call-1', 'toolName' => 'document_specialist', 'input' => ['task' => 'Report']],
        [
            'type' => 'tool-output-available',
            'toolCallId' => 'call-1',
            'output' => 'internal monologue',
            'preliminary' => true,
        ],
        ['type' => 'tool-output-available', 'toolCallId' => 'call-1', 'output' => 'done'],
        ['type' => 'text-delta', 'id' => 'msg-1', 'delta' => ' Done.'],
        ['type' => 'finish-step'],
        vercelFinishPart(),
        ['type' => 'done'],
    ]);
});
