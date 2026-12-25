<?php

namespace Laravel\Ai\Storage;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\ClaimsApprovals;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Contracts\PaginatesConversations;
use Laravel\Ai\Contracts\ResolvesPendingApprovals;
use Laravel\Ai\Contracts\VerifiesConversationOwnership;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Exceptions\ApprovalMismatchException;
use Laravel\Ai\Files\File;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\ProviderToolCall;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Laravel\Ai\Streaming\Events\TextDelta;
use Throwable;

class DatabaseConversationStore implements ClaimsApprovals, ConversationStore, PaginatesConversations, ResolvesPendingApprovals, VerifiesConversationOwnership
{
    /**
     * Create a new conversation store instance.
     */
    public function __construct(protected ?string $connection = null)
    {
        //
    }

    /**
     * Get the participant's most recent conversation ID with the given agent.
     *
     * @param  class-string<Agent>  $agent
     */
    public function latestConversationId(string $participantType, string|int $participantId, string $agent): ?string
    {
        return $this->table($this->messagesTable())
            ->where('participant_type', $participantType)
            ->where('participant_id', $participantId)
            ->where('agent', $agent)
            ->orderByDesc('id')
            ->value('conversation_id');
    }

    /**
     * Determine whether the given conversation was stored for the given participant.
     */
    public function conversationBelongsTo(string $conversationId, ?string $participantType, string|int|null $participantId): bool
    {
        $conversation = $this->table($this->conversationsTable())
            ->where('id', $conversationId)
            ->first(['participant_type', 'participant_id']);

        return $conversation !== null
            && $conversation->participant_type === $participantType
            && (string) $conversation->participant_id === (string) $participantId;
    }

    /**
     * Store a new conversation and return its ID.
     */
    public function storeConversation(?string $participantType, string|int|null $participantId, string $title, ?string $id = null): string
    {
        $conversationId = $id ?? (string) Str::uuid7();

        $this->table($this->conversationsTable())->insert([
            'id' => $conversationId,
            'participant_type' => $participantType,
            'participant_id' => $participantId,
            'title' => $title,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $conversationId;
    }

    /**
     * Store a new user message for the given conversation and return its ID.
     *
     * @param  class-string<Agent>  $agent
     */
    public function storeUserMessage(string $conversationId, ?string $participantType, string|int|null $participantId, string $agent, UserMessage $message): string
    {
        $messageId = (string) Str::uuid7();

        $now = now();

        $this->table($this->messagesTable())->insert($this->messageAttributes($messageId, $conversationId, $participantType, $participantId, $now, [
            'agent' => $agent,
            'role' => 'user',
            'content' => $message->content,
            'attachments' => $message->attachments->toJson(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'steps' => '[]',
            'usage' => '[]',
            'meta' => '[]',
            'status' => MessageStatus::Completed,
        ]));

        $this->touchConversation($conversationId, $now);

        return $messageId;
    }

    /**
     * Store the assistant turn for the given conversation, folding a resumed run into the row it paused on.
     */
    public function storeAssistantMessage(string $conversationId, ?string $participantType, string|int|null $participantId, AgentPrompt $prompt, AgentResponse $response, ?Throwable $exception = null): ?string
    {
        if ($prompt->hasApprovalDecisions() && ($paused = $this->pausedRowFor($conversationId, $prompt)) !== null) {
            return $this->resumePausedRow($conversationId, $paused, $prompt, $response, $exception);
        }

        $messageId = (string) Str::uuid7();

        $now = now();

        $steps = $this->stepsFor($prompt, $response);

        if ($prompt->hasApprovalDecisions() && blank($response->text) && $steps->every(fn (array $step): bool => $step['tool_calls'] === [])) {
            return null;
        }

        $this->table($this->messagesTable())->insert($this->messageAttributes($messageId, $conversationId, $participantType, $participantId, $now, [
            'agent' => $prompt->agent::class,
            'role' => 'assistant',
            'content' => $this->contentFor($response, $steps),
            'attachments' => '[]',
            'steps' => $steps->toJson(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'usage' => json_encode($response->usage, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'meta' => json_encode($this->metaFor($response, $exception), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => $this->statusFor($response, $exception),
        ]));

        if (! $response->hasPendingApprovals()) {
            $this->forgetReplayBlocks($conversationId);
        }

        $this->touchConversation($conversationId, $now);

        return $messageId;
    }

    /**
     * The status the turn is stored under, given how it ended.
     */
    protected function statusFor(AgentResponse $response, ?Throwable $exception): MessageStatus
    {
        return match (true) {
            $exception instanceof Throwable => MessageStatus::Failed,
            $response->hasPendingApprovals() => MessageStatus::Paused,
            default => MessageStatus::Completed,
        };
    }

    /**
     * The meta the turn is stored under, carrying the error it died with.
     *
     * @return array<string, mixed>
     */
    protected function metaFor(AgentResponse $response, ?Throwable $exception): array
    {
        return $exception instanceof Throwable
            ? [...$response->meta->toArray(), 'error' => $exception->getMessage()]
            : $response->meta->toArray();
    }

    /**
     * Find the row the given resume paused on, matching the turn its decisions name.
     */
    protected function pausedRowFor(string $conversationId, AgentPrompt $prompt): ?object
    {
        $decided = array_keys($prompt->approvalDecisions->all());

        $named = $this->assistantRows($conversationId)
            ->where('status', MessageStatus::Paused)
            ->get()
            ->first(fn (object $record): bool => array_intersect($this->gatedCallIds($record), $decided) !== []);

        if ($named !== null) {
            return $named;
        }

        $newest = $this->assistantRows($conversationId)->first();

        return $newest === null || MessageStatus::from($newest->status) !== MessageStatus::Paused ? null : $newest;
    }

    /**
     * Append the steps a resumed run made to the row its turn paused on.
     */
    protected function resumePausedRow(string $conversationId, object $paused, AgentPrompt $prompt, AgentResponse $response, ?Throwable $exception = null): string
    {
        $steps = $this->decodedSteps($paused);

        if (($this->decoded($paused->meta)['provider'] ?? null) !== $response->meta->provider) {
            $steps = $this->withoutReplayBlocks($steps);
        }

        if ($response->steps->isNotEmpty()) {
            $steps = $steps->concat($this->stepsFor($prompt, $response));
        }

        if (! $response->hasPendingApprovals()) {
            $steps = $this->withoutReplayBlocks($steps);
        }

        $content = $this->contentFor($response, $steps);

        if (blank($content)) {
            $content = $paused->content;
        }

        $now = now();

        $this->table($this->messagesTable())->where('id', $paused->id)->update([
            'content' => $content,
            'steps' => $steps->toJson(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'usage' => json_encode(TextUsage::fromArray($this->decoded($paused->usage))->add($response->usage), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'meta' => json_encode($this->mergedMeta($paused, $response, $exception), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => $this->statusFor($response, $exception),
            'updated_at' => $now,
        ]);

        if (! $response->hasPendingApprovals()) {
            $this->forgetReplayBlocks($conversationId);
        }

        $this->touchConversation($conversationId, $now);

        return $paused->id;
    }

    /**
     * Keep the citations the paused half of the turn collected, under the resuming provider and model.
     *
     * @return array<string, mixed>
     */
    protected function mergedMeta(object $paused, AgentResponse $response, ?Throwable $exception = null): array
    {
        return [
            ...$this->metaFor($response, $exception),
            'citations' => [...$this->decoded($paused->meta)['citations'] ?? [], ...$response->meta->citations->all()],
        ];
    }

    /**
     * Serialize the turn's steps, one entry per model round-trip.
     *
     * @return Collection<int, array{content: string, tool_calls: array, reasoning: string, replay_blocks: array, provider_tool_calls: array}>
     */
    protected function stepsFor(AgentPrompt $prompt, AgentResponse $response): Collection
    {
        $pending = $this->pendingApprovalsById($response);

        if ($response->steps->isNotEmpty()) {
            return $response->steps->values()->map(fn (Step $step): array => [
                'content' => $step->text,
                'tool_calls' => $this->toolCallsFor($step->toolCalls, $step->toolResults, $pending),
                'reasoning' => $step->reasoning,
                'replay_blocks' => $response->hasPendingApprovals() ? $step->replayBlocks : [],
                'provider_tool_calls' => array_map(fn (ProviderToolCall $call): array => $call->toArray(), $step->providerToolCalls),
            ]);
        }

        // A resume that ran no step only carries the approval results storeApprovalResults() already wrote to the paused row...
        return collect([[
            'content' => $response->text,
            'tool_calls' => $this->toolCallsFor(
                $response->toolCalls->all(),
                $prompt->hasApprovalDecisions() ? [] : $response->toolResults->all(),
                $pending,
            ),
            'reasoning' => $response->reasoning,
            'replay_blocks' => [],
            'provider_tool_calls' => [],
        ]]);
    }

    /**
     * Pair a step's tool calls with the results they were answered by, marking those awaiting approval with their reason and payload.
     *
     * @param  iterable<int, ToolCall>  $toolCalls
     * @param  iterable<int, ToolResult>  $toolResults
     * @param  Collection<string, PendingApproval>  $pending
     * @return list<array<string, mixed>>
     */
    protected function toolCallsFor(iterable $toolCalls, iterable $toolResults, Collection $pending): array
    {
        $results = collect($toolResults)->keyBy(fn (ToolResult $result): string => $result->id);

        return collect($toolCalls)->map(function (ToolCall $toolCall) use ($results, $pending): array {
            $result = $results->get($toolCall->id);

            $stored = Arr::except($toolCall->toArray(), ['reasoning_id', 'reasoning_summary', 'reasoning_encrypted_content']);

            if ($toolCall->thoughtSignature === null) {
                unset($stored['thought_signature']);
            }

            return [
                ...$stored,
                ...$pending->has($toolCall->id) ? $this->approvalFields($pending[$toolCall->id]) : [],
                ...$result === null ? [] : Arr::only($result->toArray(), ['arguments', 'result', 'denied', 'failed', 'data']),
            ];
        })->values()->all();
    }

    /**
     * Join the text of the turn's steps the way TextDelta::combine() joins a stream.
     *
     * @param  Collection<int, array{content: string, tool_calls: array}>  $steps
     */
    protected function contentFor(AgentResponse $response, Collection $steps): string
    {
        if ($response instanceof StructuredAgentResponse) {
            return $response->text;
        }

        return TextDelta::join($steps
            ->chunkWhile(fn (array $step, $key, Collection $previous): bool => $previous->last()['tool_calls'] === [])
            ->map(fn (Collection $steps): string => $steps->pluck('content')->join('')));
    }

    /**
     * Drop the raw provider blocks of the paused rows a now-completed turn resumed from.
     */
    protected function forgetReplayBlocks(string $conversationId): void
    {
        $this->table($this->messagesTable())
            ->where('conversation_id', $conversationId)
            ->where('status', MessageStatus::Paused)
            ->get(['id', 'steps'])
            ->each(function (object $record): void {
                $steps = $this->decodedSteps($record);

                if ($steps->every(fn (array $step): bool => $step['replay_blocks'] === [])) {
                    return;
                }

                $this->table($this->messagesTable())->where('id', $record->id)->update([
                    'steps' => $this->withoutReplayBlocks($steps)->toJson(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            });
    }

    /**
     * Drop the raw provider blocks from the given steps.
     *
     * @param  Collection<int, array<string, mixed>>  $steps
     * @return Collection<int, array<string, mixed>>
     */
    protected function withoutReplayBlocks(Collection $steps): Collection
    {
        return $steps->map(fn (array $step): array => [...$step, 'replay_blocks' => []]);
    }

    /**
     * The approvals a response paused on, keyed by tool call ID.
     *
     * @return Collection<string, PendingApproval>
     */
    protected function pendingApprovalsById(AgentResponse $response): Collection
    {
        return $response->pendingApprovals->keyBy(fn (PendingApproval $approval): string => $approval->id);
    }

    /**
     * The fields a stored tool call carries while it awaits a decision.
     *
     * @return array<string, mixed>
     */
    protected function approvalFields(PendingApproval $approval): array
    {
        return [
            'arguments' => $approval->arguments,
            'approval_reason' => $approval->reason,
            ...array_filter(['approval_input_schema' => $approval->inputSchema, 'approval_data' => $approval->data], fn ($value): bool => $value !== null),
        ];
    }

    /**
     * Decode a stored JSON column.
     *
     * @return array<array-key, mixed>
     */
    protected function decoded(?string $json): array
    {
        return is_array($decoded = json_decode($json ?? '', true)) ? $decoded : [];
    }

    /**
     * Get the tool-call IDs a stored row is still awaiting a decision on.
     *
     * @return array<int, string>
     */
    protected function pausedCallIds(object $record): array
    {
        return $this->pendingApprovalsIn($record)->map(fn (PendingApproval $approval): string => $approval->id)->all();
    }

    /**
     * Get the IDs of a stored row's gated tool calls that no result has answered yet, whether or not a resume claimed them.
     *
     * @return array<int, string>
     */
    protected function unansweredCallIds(object $record): array
    {
        return $this->decodedSteps($record)->flatMap(fn (array $step) => $step['tool_calls'])
            ->filter(fn (array $toolCall): bool => array_key_exists('approval_reason', $toolCall) && ! PendingApproval::isAnswered($toolCall))
            ->pluck('id')
            ->all();
    }

    /**
     * Get the IDs of a stored row's tool calls that were gated behind an approval.
     *
     * @return array<int, string>
     */
    protected function gatedCallIds(object $record): array
    {
        return $this->decodedSteps($record)->flatMap(fn (array $step) => $step['tool_calls'])
            ->filter(fn (array $toolCall): bool => array_key_exists('approval_reason', $toolCall))
            ->pluck('id')
            ->all();
    }

    /**
     * Rebuild the approvals a stored row is still awaiting a decision on.
     *
     * @return Collection<int, PendingApproval>
     */
    protected function pendingApprovalsIn(object $record): Collection
    {
        return $this->decodedSteps($record)->flatMap(fn (array $step) => $step['tool_calls'])
            ->filter(PendingApproval::isPending(...))
            ->map(fn (array $toolCall): PendingApproval => new PendingApproval(
                $toolCall['id'],
                $toolCall['name'],
                $toolCall['arguments'],
                $toolCall['approval_reason'],
                $toolCall['approval_input_schema'] ?? null,
                $toolCall['approval_data'] ?? null,
            ))->values();
    }

    /**
     * Update the conversation's activity timestamp.
     */
    protected function touchConversation(string $conversationId, mixed $timestamp): void
    {
        $this->table($this->conversationsTable())
            ->where('id', $conversationId)
            ->update(['updated_at' => $timestamp]);
    }

    /**
     * Build the message row attributes.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function messageAttributes(string $messageId, string $conversationId, ?string $participantType, string|int|null $participantId, mixed $now, array $attributes): array
    {
        return array_merge($attributes, [
            'id' => $messageId,
            'conversation_id' => $conversationId,
            'participant_type' => $participantType,
            'participant_id' => $participantId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Get the latest messages for the given conversation.
     *
     * @return Collection<int, Message>
     */
    public function getLatestConversationMessages(string $conversationId, int $limit): Collection
    {
        $records = $this->table($this->messagesTable())
            ->where('conversation_id', $conversationId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        return $records->flatMap(fn (object $record): array => $record->role === 'user'
            ? [$this->userMessageFrom($record)]
            : $this->assistantTurnFrom($record));
    }

    /**
     * Rebuild a stored user turn.
     */
    protected function userMessageFrom(object $record): Message
    {
        $attachments = $this->rehydrateAttachments($record->attachments);

        return $attachments->isNotEmpty()
            ? new UserMessage($record->content, $attachments)
            : new Message('user', $record->content);
    }

    /**
     * Rebuild a stored assistant turn step by step, so every tool result answers the message that made its call.
     *
     * @return array<int, Message>
     */
    protected function assistantTurnFrom(object $record): array
    {
        $pending = $this->pausedCallIds($record);
        $provider = $this->decoded($record->meta)['provider'] ?? null;
        $failed = MessageStatus::from($record->status) === MessageStatus::Failed;

        return $this->decodedSteps($record)->flatMap(function (array $step) use ($pending, $provider, $failed): array {
            $content = $step['content'];

            $replayed = collect($step['tool_calls'])
                ->filter(fn (array $toolCall): bool => $failed || PendingApproval::isAnswered($toolCall) || PendingApproval::isClaimed($toolCall) || in_array($toolCall['id'] ?? null, $pending, true))
                ->values();

            $toolCalls = $replayed->map(ToolCall::fromArray(...));

            // A failed turn, or a resume that claimed a call and never recorded its result, may have run it, so the model is told so rather than shown a call with no result...
            $toolResults = $replayed
                ->filter(fn (array $toolCall): bool => PendingApproval::isAnswered($toolCall) || PendingApproval::isClaimed($toolCall) || $failed)
                ->map(fn (array $toolCall): ToolResult => PendingApproval::isAnswered($toolCall) ? ToolResult::fromArray($toolCall) : $this->interruptedResultFor($toolCall))
                ->values();

            // Raw blocks still name a dropped call, so a step missing one rebuilds generically rather than replaying a call no result answers...
            $replayBlocks = $replayed->count() === count($step['tool_calls']) ? $step['replay_blocks'] : [];

            $isBlank = $content === '' && $toolCalls->isEmpty() && $replayBlocks === [];

            $messages = $isBlank ? [] : [new AssistantMessage($content, $toolCalls, $replayBlocks, $provider)];

            if ($toolResults->isNotEmpty()) {
                $messages[] = new ToolResultMessage($toolResults);
            }

            return $messages;
        })->all();
    }

    /**
     * The result a failed turn's unanswered call replays with.
     *
     * @param  array<string, mixed>  $toolCall
     */
    protected function interruptedResultFor(array $toolCall): ToolResult
    {
        return new ToolResult(
            id: $toolCall['id'],
            name: $toolCall['name'],
            arguments: $toolCall['arguments'] ?? [],
            result: 'This tool call was interrupted before a result was recorded, so it may or may not have run.',
            resultId: $toolCall['result_id'] ?? null,
        );
    }

    /**
     * Decode a stored row's steps.
     *
     * @return Collection<int, array{content: string, tool_calls: array, reasoning: string, replay_blocks: array, provider_tool_calls: array}>
     */
    protected function decodedSteps(object $record): Collection
    {
        return collect($this->decoded($record->steps))->map(fn (array $step): array => [
            'content' => (string) ($step['content'] ?? ''),
            'tool_calls' => array_values($step['tool_calls'] ?? []),
            'reasoning' => (string) ($step['reasoning'] ?? ''),
            'replay_blocks' => $step['replay_blocks'] ?? [],
            'provider_tool_calls' => array_values($step['provider_tool_calls'] ?? []),
        ])->values();
    }

    /**
     * Paginate the given conversation's messages, newest first.
     *
     * @return CursorPaginator<int, StoredMessage>
     */
    public function paginateConversationMessages(string $conversationId, int $perPage = 15, string $cursorName = 'cursor', Cursor|string|null $cursor = null): CursorPaginator
    {
        return $this->table($this->messagesTable())
            ->where('conversation_id', $conversationId)
            ->orderByDesc('id')
            ->cursorPaginate($perPage, ['*'], $cursorName, $cursor)
            ->through(fn (object $record): StoredMessage => StoredMessage::fromArray((array) $record));
    }

    /**
     * Get the tool calls the given conversation's newest turn is still waiting on.
     *
     * @return list<PendingApproval>
     */
    public function pendingApprovalsFor(string $conversationId): array
    {
        $newest = $this->table($this->messagesTable())
            ->where('conversation_id', $conversationId)
            ->orderByDesc('id')
            ->first(['role', 'steps', 'status']);

        return $newest === null || $newest->role !== 'assistant' || MessageStatus::from($newest->status) !== MessageStatus::Paused
            ? []
            : $this->pendingApprovalsIn($newest)->all();
    }

    /**
     * Rehydrate attachments from their stored JSON representation.
     *
     * @return Collection<int, File>
     */
    protected function rehydrateAttachments(string $attachments): Collection
    {
        $decoded = json_decode($attachments, true);

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            throw new InvalidArgumentException('Stored conversation attachments must be a JSON array.');
        }

        if ($decoded === []) {
            return collect();
        }

        return collect($decoded)
            ->map(function (mixed $attachment): ?File {
                if (! is_array($attachment)) {
                    throw new InvalidArgumentException('Stored conversation attachment entries must be objects.');
                }

                return File::fromArray($attachment);
            })
            ->filter()
            ->values();
    }

    /**
     * Durably record resolved approval results on the paused turn before the run continues.
     *
     * @param  array<int, ToolResult>  $toolResults
     *
     * @throws ApprovalMismatchException when no paused row matches the resolved results
     */
    public function storeApprovalResults(string $conversationId, array $toolResults): void
    {
        if ($toolResults === []) {
            return;
        }

        $resultIds = array_map(fn (ToolResult $result): string => $result->id, $toolResults);

        DB::connection($this->connection)->transaction(function () use ($conversationId, $toolResults, $resultIds): void {
            $paused = $this->assistantRows($conversationId)
                ->where('status', MessageStatus::Paused)
                ->lockForUpdate()
                ->get();

            $row = $paused->first(fn ($record): bool => array_intersect($this->unansweredCallIds($record), $resultIds) !== []);

            if ($row === null) {
                throw new ApprovalMismatchException(
                    'The approval results do not match a paused conversation turn.',
                    $paused->first() === null ? collect() : $this->pendingApprovalsIn($paused->first()),
                );
            }

            $resolved = collect($toolResults)->keyBy(fn (ToolResult $result): string => $result->id);

            $steps = $this->decodedSteps($row)->map(function (array $step) use ($resolved): array {
                $step['tool_calls'] = array_map(function (array $toolCall) use ($resolved): array {
                    $result = $resolved->get($toolCall['id'] ?? '');

                    return $result === null || PendingApproval::isAnswered($toolCall)
                        ? $toolCall
                        // Arguments come along because an edited approval runs the tool with different ones than the call asked for...
                        : [...$toolCall, ...Arr::only($result->toArray(), ['arguments', 'result', 'denied', 'failed', 'data'])];
                }, $step['tool_calls']);

                return $step;
            });

            $this->table($this->messagesTable())
                ->where('id', $row->id)
                ->update(['steps' => $steps->toJson(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => now()]);
        });
    }

    /**
     * Claim the paused turn's tool calls for one resume before any of them runs, so a concurrent resume cannot run them again.
     *
     * @param  array<int, string>  $toolCallIds
     *
     * @throws ApprovalMismatchException when another resume already claimed or answered the calls
     */
    public function claimApprovals(string $conversationId, array $toolCallIds): void
    {
        DB::connection($this->connection)->transaction(function () use ($conversationId, $toolCallIds): void {
            $row = $this->assistantRows($conversationId)
                ->where('status', MessageStatus::Paused)
                ->lockForUpdate()
                ->get()
                ->first(fn ($record): bool => array_intersect($this->gatedCallIds($record), $toolCallIds) !== []);

            $claimed = $row === null ? [] : array_values(array_intersect($this->gatedCallIds($row), $toolCallIds));

            if ($row === null || array_diff($claimed, $this->pausedCallIds($row)) !== []) {
                throw new ApprovalMismatchException(
                    'The tool calls were already claimed by another resume.',
                    $row === null ? collect() : $this->pendingApprovalsIn($row),
                );
            }

            $claimedAt = now()->toIso8601String();

            $steps = $this->decodedSteps($row)->map(function (array $step) use ($claimed, $claimedAt): array {
                $step['tool_calls'] = array_map(fn (array $toolCall): array => in_array($toolCall['id'] ?? null, $claimed, true)
                    ? [...$toolCall, 'claimed_at' => $claimedAt]
                    : $toolCall, $step['tool_calls']);

                return $step;
            });

            $this->table($this->messagesTable())
                ->where('id', $row->id)
                ->update(['steps' => $steps->toJson(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => now()]);
        });
    }

    /**
     * Query the conversation's assistant rows, newest first.
     */
    protected function assistantRows(string $conversationId): Builder
    {
        return $this->table($this->messagesTable())
            ->where('conversation_id', $conversationId)
            ->where('role', 'assistant')
            ->orderByDesc('id');
    }

    /**
     * Get a query builder for the given table using the configured connection.
     */
    protected function table(string $table): Builder
    {
        return DB::connection($this->connection)->table($table);
    }

    /**
     * Resolve the conversations table name from config.
     */
    protected function conversationsTable(): string
    {
        return config('ai.conversations.tables.conversations', 'agent_conversations');
    }

    /**
     * Resolve the messages table name from config.
     */
    protected function messagesTable(): string
    {
        return config('ai.conversations.tables.messages', 'agent_conversation_messages');
    }
}
