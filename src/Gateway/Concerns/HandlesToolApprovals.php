<?php

namespace Laravel\Ai\Gateway\Concerns;

use Illuminate\Support\Collection;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Exceptions\ApprovalMismatchException;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;

trait HandlesToolApprovals
{
    /**
     * Find the first tool call ID that cannot be matched to exactly one approval decision.
     *
     * @param  ToolCall[]  $toolCalls
     */
    protected function ambiguousToolCallId(array $toolCalls): ?string
    {
        $seen = [];

        foreach ($toolCalls as $toolCall) {
            if (trim($toolCall->id) === '' || $toolCall->id === '*' || isset($seen[$toolCall->id])) {
                return $toolCall->id;
            }

            $seen[$toolCall->id] = true;
        }

        return null;
    }

    /**
     * Get the unresolved tool calls in the latest assistant turn, plus the ids already answered.
     *
     * @param  Message[]  $messages
     * @return array{Collection<int, ToolCall>, array<int, string>}
     */
    protected function pendingToolCalls(array $messages): array
    {
        $resolved = collect($messages)
            ->whereInstanceOf(ToolResultMessage::class)
            ->flatMap(fn (ToolResultMessage $message): Collection => $message->toolResults)
            ->pluck('id')
            ->all();

        for ($index = count($messages) - 1; $index >= 0; $index--) {
            $message = $messages[$index];

            if (! $message instanceof AssistantMessage) {
                continue;
            }

            if (($id = $this->ambiguousToolCallId($message->toolCalls->all())) !== null) {
                throw new ApprovalMismatchException("Tool call ID [{$id}] is empty, duplicated, or reserved, so it cannot be approved.", collect());
            }

            return [
                $message->toolCalls
                    ->reject(fn (ToolCall $toolCall): bool => in_array($toolCall->id, $resolved, true))
                    ->values(),
                $resolved,
            ];
        }

        return [collect(), $resolved];
    }

    /**
     * Append a resume's tool results, merging into the pause turn's partial results so one assistant turn keeps one answering message.
     *
     * @param  Message[]  $messages
     * @param  array<int, ToolResult>  $toolResults
     * @return array{Message[], Message[]}
     */
    protected function appendApprovalResults(array $messages, array $toolResults): array
    {
        $last = end($messages);

        if ($last instanceof ToolResultMessage) {
            array_pop($messages);

            $toolResults = [...$last->toolResults->all(), ...$toolResults];
        }

        $answer = new ToolResultMessage($this->inCallOrder(collect($toolResults), $messages));

        $messages[] = $answer;

        return [$messages, [$answer]];
    }

    /**
     * Order a turn's tool results by its calls, as a stored conversation replays them.
     *
     * @param  Collection<int, ToolResult>  $toolResults
     * @param  Message[]  $messages
     * @return Collection<int, ToolResult>
     */
    protected function inCallOrder(Collection $toolResults, array $messages): Collection
    {
        $positions = collect($messages)->whereInstanceOf(AssistantMessage::class)->last()->toolCalls->pluck('id')->flip();

        return $toolResults->sortBy(fn (ToolResult $result) => $positions[$result->id] ?? PHP_INT_MAX)->values();
    }

    /**
     * Settle unresolved tool calls from abandoned pauses so the history remains replayable, optionally leaving the latest assistant turn for a resume to decide.
     *
     * @param  Message[]  $messages
     * @return Message[]
     */
    protected function settleAbandonedToolCalls(array $messages, bool $exceptLatestAssistantTurn = false): array
    {
        $resolved = collect($messages)
            ->whereInstanceOf(ToolResultMessage::class)
            ->flatMap(fn (ToolResultMessage $message): Collection => $message->toolResults)
            ->pluck('id')
            ->flip()
            ->all();

        $bound = $exceptLatestAssistantTurn ? $this->latestAssistantTurnIndex($messages) : count($messages);

        $output = [];

        for ($index = 0, $count = count($messages); $index < $count; $index++) {
            $message = $messages[$index];

            if ($index >= $bound || ! $message instanceof AssistantMessage) {
                $output[] = $message;

                continue;
            }

            $dangling = $message->toolCalls->reject(
                fn (ToolCall $toolCall): bool => isset($resolved[$toolCall->id])
            )->values();

            $output[] = $message;

            if ($dangling->isEmpty()) {
                continue;
            }

            $placeholders = $dangling->map(fn (ToolCall $toolCall): ToolResult => new ToolResult(
                $toolCall->id,
                $toolCall->name,
                $toolCall->arguments,
                'This tool call was not executed because it was not approved before the conversation continued.',
                $toolCall->resultId,
                denied: true,
            ));

            $next = $messages[$index + 1] ?? null;

            if ($next instanceof ToolResultMessage) {
                $output[] = new ToolResultMessage($next->toolResults->concat($placeholders)->values());

                $index++;
            } else {
                $output[] = new ToolResultMessage($placeholders->values());
            }
        }

        return $output;
    }

    /**
     * Find the index of the latest assistant message, or the message count when there is none.
     *
     * @param  Message[]  $messages
     */
    protected function latestAssistantTurnIndex(array $messages): int
    {
        for ($index = count($messages) - 1; $index >= 0; $index--) {
            if ($messages[$index] instanceof AssistantMessage) {
                return $index;
            }
        }

        return count($messages);
    }

    /**
     * @param  Collection<int, ToolCall>  $toolCalls
     * @param  Collection<string, ?Approval>  $approvals
     * @return Collection<int, PendingApproval>
     */
    protected function pendingApprovalsFor(Collection $toolCalls, Collection $approvals): Collection
    {
        return $toolCalls->map(fn (ToolCall $toolCall) => $this->pendingApproval(
            $toolCall, $approvals[$toolCall->id],
        ))->values();
    }

    /**
     * Build the pending approval handed to the caller.
     */
    protected function pendingApproval(ToolCall $toolCall, Approval $approval): PendingApproval
    {
        return new PendingApproval(
            $toolCall->id,
            $toolCall->name,
            $toolCall->arguments,
            $approval->reason,
            $approval->inputSchema,
            $approval->data,
        );
    }
}
