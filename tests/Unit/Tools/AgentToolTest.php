<?php

use JMac\Testing\Double;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Exceptions\ApprovalNotResumableException;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolApprovalRequest;
use Laravel\Ai\Tools\AgentTool;
use Laravel\Ai\Tools\Request;

test('an agent tool streams its events by default and returns its final text', function (): void {
    $stream = new StreamableAgentResponse('invocation-sub', fn (): Generator => yield from [
        new TextDelta('event-1', 'message-1', 'sub answer', time()),
        new StreamEnd('event-2', 'stop', new TextUsage, time()),
    ], new Meta('fake', 'model'));

    $agent = Double::for(Agent::class);
    $agent->expects('stream')->returns($stream);
    $agent->expects('prompt')->never();

    $generator = (new AgentTool($agent))->stream(new Request(['task' => 'Do the thing']));

    $events = iterator_to_array($generator);

    expect($events)->toHaveCount(2)
        ->and($events[0])->toBeInstanceOf(TextDelta::class)
        ->and($generator->getReturn())->toBe('sub answer');
});

test('a structured sub-agent answers through a regular prompt on the streaming path', function (): void {
    $agent = Double::for(Agent::class, HasStructuredOutput::class);
    $agent->expects('stream')->never();
    $agent->expects('prompt')->returns(new StructuredAgentResponse(
        'invocation-sub', ['answer' => 42], '{"answer":42}', new TextUsage, new Meta('fake', 'model')
    ));

    $generator = (new AgentTool($agent))->stream(new Request(['task' => 'Do the thing']));

    expect(iterator_to_array($generator))->toBe([])
        ->and($generator->getReturn())->toBe('{"answer":42}');
});

test('a failing sub-agent throws its error on the streaming path', function (): void {
    $agent = Double::for(Agent::class);
    $agent->expects('stream')->throws(new RuntimeException('provider exploded'));

    $generator = (new AgentTool($agent))->stream(new Request(['task' => 'Do the thing']));

    expect(fn (): array => iterator_to_array($generator))->toThrow(RuntimeException::class, 'provider exploded');
});

test('a sub-agent that pauses for approval throws instead of returning its partial text', function (): void {
    $agent = Double::for(Agent::class);
    $agent->expects('prompt')->returns(AgentResponse::fakeWithPendingApprovals([
        new PendingApproval('call-1', 'RefundOrder', ['order' => 123]),
    ]));

    (new AgentTool($agent))->handle(new Request(['task' => 'Refund order 123']));
})->throws(ApprovalNotResumableException::class, 'paused to request approval for [RefundOrder]');

test('a sub-agent that pauses for approval throws on the streaming path after its events', function (): void {
    $stream = new StreamableAgentResponse('invocation-sub', fn (): Generator => yield from [
        new ToolApprovalRequest('event-1', collect([new PendingApproval('call-1', 'RefundOrder', ['order' => 123])]), time()),
        new StreamEnd('event-2', 'stop', new TextUsage, time()),
    ], new Meta('fake', 'model'));

    $agent = Double::for(Agent::class);
    $agent->expects('stream')->returns($stream);

    $generator = (new AgentTool($agent))->stream(new Request(['task' => 'Refund order 123']));

    $events = [];

    expect(function () use ($generator, &$events): void {
        foreach ($generator as $event) {
            $events[] = $event;
        }
    })->toThrow(ApprovalNotResumableException::class, 'paused to request approval for [RefundOrder]')
        ->and($events)->toHaveCount(2)
        ->and($events[0])->toBeInstanceOf(ToolApprovalRequest::class);
});
