<?php

namespace Laravel\Ai\Responses;

use Illuminate\Support\Collection;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Streaming\Events\Citation;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamEvent;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolApprovalRequest;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolResult;

class StreamedAgentResponse extends AgentResponse
{
    /** @var Collection<int, StreamEvent> */
    public Collection $events;

    /** @var array<string, mixed>|null */
    public ?array $structured = null;

    /**
     * @param  Collection<int, StreamEvent>  $events
     */
    public function __construct(string $invocationId, Collection $events, Meta $meta)
    {
        parent::__construct(
            $invocationId,
            TextDelta::combine($events),
            StreamEnd::combineUsage($events),
            $meta,
        );

        $this->withToolCallsAndResults(
            toolCalls: $events->whereInstanceOf(ToolCall::class)->map->toolCall,
            toolResults: $events->whereInstanceOf(ToolResult::class)
                ->reject(fn (ToolResult $event): bool => $event->preliminary)
                ->map->toolResult,
        );

        $this->events = $events;

        $this->structured = $events->whereInstanceOf(StreamEnd::class)->last()?->structured;

        $this->reasoning = ReasoningDelta::combine($events);

        // A streamed run only ever sees its citations as events, not on the parsed body...
        $this->meta->citations = Citation::combine($events);

        $this->withPendingApprovals(
            $events->whereInstanceOf(ToolApprovalRequest::class)
                ->flatMap(fn (ToolApprovalRequest $event): Collection => $event->pendingApprovals)
                ->values()
        );

        $this->withSteps(
            $events->whereInstanceOf([StreamEnd::class, ToolApprovalRequest::class])->last()?->steps ?? new Collection
        );
    }
}
