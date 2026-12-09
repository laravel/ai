<?php

namespace Laravel\Ai\Tools;

use Generator;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\CanActAsTool;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Exceptions\ApprovalNotResumableException;
use Laravel\Ai\Streaming\Events\StreamEvent;
use Laravel\Ai\Streaming\Events\ToolApprovalRequest;
use Stringable;

class AgentTool implements Approvable, Tool
{
    use InteractsWithApprovals;

    public function __construct(protected Agent $agent)
    {
        //
    }

    /**
     * Get the name of the tool.
     */
    public function name(): string
    {
        return $this->agent instanceof CanActAsTool
            ? $this->agent->name()
            : class_basename($this->agent);
    }

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): Stringable|string
    {
        return $this->agent instanceof CanActAsTool
            ? $this->agent->description()
            : sprintf(
                'Delegates a task to the %s sub-agent and returns its response. Pass a clear, self-contained task description as the sub-agent runs in isolation and has no access to the parent conversation history.',
                $this->name(),
            );
    }

    /**
     * Execute the tool.
     *
     * @throws ApprovalNotResumableException if the sub-agent pauses to request tool approval.
     */
    public function handle(Request $request): string
    {
        $response = $this->agent->prompt((string) $request['task']);

        $this->ensureNotAwaitingApproval($response->pendingApprovals);

        return $response->text;
    }

    /**
     * Execute the sub-agent and stream its activity.
     *
     * @return Generator<int, StreamEvent, mixed, string>
     *
     * @throws ApprovalNotResumableException if the sub-agent pauses to request tool approval.
     */
    public function stream(Request $request): Generator
    {
        if ($this->agent instanceof HasStructuredOutput) {
            return $this->handle($request);
        }

        $stream = $this->agent->stream((string) $request['task']);

        yield from $stream;

        $this->ensureNotAwaitingApproval(
            $stream->events->whereInstanceOf(ToolApprovalRequest::class)
                ->flatMap(fn (ToolApprovalRequest $event) => $event->pendingApprovals)
                ->values()
        );

        return (string) $stream->text;
    }

    /**
     * Throw when the sub-agent paused for a tool approval, since its parent cannot resume it.
     *
     * @param  Collection<int, PendingApproval>  $pendingApprovals
     *
     * @throws ApprovalNotResumableException if the sub-agent pauses to request tool approval.
     */
    protected function ensureNotAwaitingApproval(Collection $pendingApprovals): void
    {
        if ($pendingApprovals->isNotEmpty()) {
            throw ApprovalNotResumableException::forSubAgent($this->name(), $pendingApprovals);
        }
    }

    /**
     * Get the tool's schema definition.
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('The task to delegate to this agent.')->required(),
        ];
    }

    /**
     * Get the underlying agent instance.
     */
    public function agent(): Agent
    {
        return $this->agent;
    }

    /**
     * Determine whether the tool needs approval for the given request.
     */
    protected function needsApproval(Request $request): Approval|bool
    {
        return false;
    }
}
