<?php

namespace Laravel\Ai\Middleware;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Agents\ConversationTitleAgent;
use Laravel\Ai\Ai;
use Laravel\Ai\Concerns\RemembersConversations as RemembersConversationsTrait;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Contracts\RemembersConversations;
use Laravel\Ai\Contracts\RetitlesConversations;
use Laravel\Ai\Exceptions\InvalidToolInputException;
use Laravel\Ai\Gateway\ParentInvocation;
use Laravel\Ai\Gateway\RunContext;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Throwable;

class RememberConversation
{
    /**
     * The turns a failed attempt opened and left for the failover attempt retrying it, keyed by invocation ID.
     *
     * @var array<string, OpenedTurn>
     */
    protected static array $turnsAwaitingRetry = [];

    /**
     * Create a new middleware instance.
     */
    public function __construct(
        protected ConversationStore $store,
        protected TextProvider $provider,
    ) {}

    /**
     * Determine whether the given agent remembers its conversations.
     */
    public static function appliesTo(Agent $agent): bool
    {
        return $agent instanceof RemembersConversations
            || in_array(RemembersConversationsTrait::class, class_uses_recursive($agent), true);
    }

    /**
     * Handle the incoming prompt.
     */
    public function handle(AgentPrompt $prompt, Closure $next)
    {
        /** @var Agent&RemembersConversations $agent */
        $agent = $prompt->agent;

        $turn = $this->turnAwaitingRetry($prompt) ?? $this->openTurnBeforeRun($agent, $prompt);

        $prompt->setRememberedMessages($turn?->history);

        $pendingConversationId = $agent->currentConversation() === null
            ? (string) Str::uuid7()
            : null;

        try {
            $response = $next($prompt);
        } catch (Throwable $throwable) {
            $this->rememberFailedTurn($prompt, $throwable, $pendingConversationId, turn: $turn);

            throw $throwable;
        }

        // A stream fails while it is being consumed, long after this pipeline returned, so it reports back here...
        if ($response instanceof StreamableAgentResponse) {
            $response->catch(fn (Throwable $throwable) => $this->rememberFailedTurn(
                $prompt, $throwable, $pendingConversationId, retryable: ! $response->hasYielded(), turn: $turn,
            ));
        }

        // Surface the ID to stream protocols without treating it as an existing conversation...
        if ($pendingConversationId !== null && $response instanceof StreamableAgentResponse) {
            $response->withinConversation($pendingConversationId, $agent->conversationParticipant());
        }

        return $response->then(function (AgentResponse $completedResponse) use ($prompt, $agent, $pendingConversationId, $turn): void {
            if (! $this->shouldRemember($agent, $prompt, $completedResponse)) {
                if ($pendingConversationId !== null) {
                    $completedResponse->conversationId = null;
                    $completedResponse->conversationUser = null;
                }

                return;
            }

            $participant = $agent->conversationParticipant();

            $userMessageId = $turn instanceof OpenedTurn
                ? $turn->userMessageId
                : $this->openTurn($agent, $prompt, $pendingConversationId);

            $conversationId = $turn?->conversationId ?? $agent->currentConversation();

            [$participantType, $participantId] = $this->participantKeys($participant);

            // Record assistant message...
            $assistantMessageId = $this->store->storeAssistantMessage(
                $conversationId,
                $participantType,
                $participantId,
                $prompt,
                $completedResponse,
            );

            if ($turn?->startedConversation) {
                $this->retitle($conversationId, $prompt);
            }

            $completedResponse->withinConversation(
                $conversationId,
                $participant,
            )->withStoredMessages($userMessageId, $assistantMessageId);
        });
    }

    /**
     * Take the turn an earlier attempt of this invocation opened, if it left one.
     */
    protected function turnAwaitingRetry(AgentPrompt $prompt): ?OpenedTurn
    {
        if ($prompt->invocationId === null) {
            return null;
        }

        $turn = static::$turnsAwaitingRetry[$prompt->invocationId] ?? null;

        unset(static::$turnsAwaitingRetry[$prompt->invocationId]);

        return $turn;
    }

    /**
     * Store the prompt before its run when the store can retitle the conversation the turn may start.
     *
     * @param  Agent&RemembersConversations  $agent
     */
    protected function openTurnBeforeRun(Agent $agent, AgentPrompt $prompt): ?OpenedTurn
    {
        if (! $this->store instanceof RetitlesConversations
            || $prompt->invocationId === null
            || $prompt->hasApprovalDecisions()
            || ! $this->shouldRememberTurn($agent, $prompt)) {
            return null;
        }

        // Read before the prompt is stored, so the run that appends the prompt itself sends it once...
        $history = $agent instanceof Conversational ? [...$agent->messages()] : [];

        // A pause stays open for its decisions until a run has answered the prompt sent in their place...
        if ($this->awaitsToolResults($history)) {
            return null;
        }

        $participant = $agent->conversationParticipant();

        [$participantType, $participantId] = $this->participantKeys($participant);

        $startedConversation = $agent->currentConversation() === null;

        if ($startedConversation) {
            $agent->continue($this->store->storeConversation(
                $participantType,
                $participantId,
                $this->truncatedTitle($prompt),
            ), $participant);
        }

        return new OpenedTurn(
            $agent->currentConversation(),
            $this->store->storeUserMessage(
                $agent->currentConversation(),
                $participantType,
                $participantId,
                $agent::class,
                new UserMessage($prompt->prompt, $prompt->attachments),
            ),
            $startedConversation,
            $history,
        );
    }

    /**
     * Determine whether the history ends on tool calls no result has answered, as a paused turn leaves it.
     *
     * @param  array<array-key, Message>  $history
     */
    protected function awaitsToolResults(array $history): bool
    {
        $history = collect($history);

        $answered = $history->whereInstanceOf(ToolResultMessage::class)
            ->flatMap(fn (ToolResultMessage $message): Collection => $message->toolResults)
            ->pluck('id');

        $latest = $history->last(fn (Message $message): bool => $message instanceof AssistantMessage);

        return $latest instanceof AssistantMessage
            && $latest->toolCalls->pluck('id')->diff($answered)->isNotEmpty();
    }

    /**
     * Record the steps a run completed before it died, so the tools it already ran are not lost with it.
     */
    protected function rememberFailedTurn(AgentPrompt $prompt, Throwable $exception, ?string $pendingConversationId, bool $retryable = true, ?OpenedTurn $turn = null): void
    {
        /** @var Agent&RemembersConversations $agent */
        $agent = $prompt->agent;

        // A refused submission ran nothing, and the pause stays open for the caller to answer again...
        if ($exception instanceof InvalidToolInputException) {
            return;
        }

        // A failover retry writes the turn itself, so only the attempt the caller gives up on is recorded...
        if ($retryable && $prompt->willRetry($exception)) {
            if ($turn instanceof OpenedTurn) {
                static::$turnsAwaitingRetry[$prompt->invocationId] = $turn;
            }

            return;
        }

        $context = $prompt->runContext();

        $prompt->setRunContext(null);

        if ($turn instanceof OpenedTurn) {
            $this->failOpenedTurn($turn, $prompt, $context, $exception);

            return;
        }

        if (! $context instanceof RunContext || ! $this->shouldRememberTurn($agent, $prompt)) {
            return;
        }

        $response = $context->recordedResponse();

        // A resume that died before its first step still has to fail the row its approvals were written to...
        if ($response->steps->isEmpty() && ! $prompt->hasApprovalDecisions()) {
            return;
        }

        $this->openTurn($agent, $prompt, $pendingConversationId);

        [$participantType, $participantId] = $this->participantKeys($agent->conversationParticipant());

        $this->store->storeAssistantMessage(
            $agent->currentConversation(),
            $participantType,
            $participantId,
            $prompt,
            $response,
            $exception,
        );
    }

    /**
     * Answer a prompt stored before its run with the failed turn, even when the run completed no step.
     */
    protected function failOpenedTurn(OpenedTurn $turn, AgentPrompt $prompt, ?RunContext $context, Throwable $exception): void
    {
        /** @var Agent&RemembersConversations $agent */
        $agent = $prompt->agent;

        $response = $context?->recordedResponse()
            ?? new AgentResponse($prompt->invocationId, '', new TextUsage, new Meta($prompt->provider->name(), $prompt->model));

        [$participantType, $participantId] = $this->participantKeys($agent->conversationParticipant());

        $this->store->storeAssistantMessage(
            $turn->conversationId,
            $participantType,
            $participantId,
            $prompt,
            $response,
            $exception,
        );

        // A run that died before its first step has no working provider to ask for a title...
        if ($turn->startedConversation && $response->steps->isNotEmpty()) {
            $this->retitle($turn->conversationId, $prompt);
        }
    }

    /**
     * Open the conversation this turn belongs to and record the prompt that started it.
     *
     * @param  Agent&RemembersConversations  $agent
     */
    protected function openTurn(Agent $agent, AgentPrompt $prompt, ?string $pendingConversationId): ?string
    {
        $participant = $agent->conversationParticipant();

        [$participantType, $participantId] = $this->participantKeys($participant);

        if ($pendingConversationId !== null || ! $agent->currentConversation()) {
            $agent->continue($this->store->storeConversation(
                $participantType,
                $participantId,
                $this->generateTitle($prompt),
                $pendingConversationId,
            ), $participant);
        }

        // A resume continues the turn its decisions answer, so it adds no message of its own...
        return $prompt->hasApprovalDecisions() ? null : $this->store->storeUserMessage(
            $agent->currentConversation(),
            $participantType,
            $participantId,
            $agent::class,
            new UserMessage($prompt->prompt, $prompt->attachments),
        );
    }

    /**
     * Split a participant into the type and key it is stored under.
     *
     * @return array{?string, string|int|null}
     */
    protected function participantKeys(?object $participant): array
    {
        return $participant === null
            ? [null, null]
            : [Conversation::participantType($participant), Conversation::participantKey($participant)];
    }

    /**
     * Determine whether this turn should be persisted.
     *
     * @param  Agent&RemembersConversations  $agent
     */
    protected function shouldRemember(Agent $agent, AgentPrompt $prompt, AgentResponse $response): bool
    {
        return $this->shouldRememberTurn($agent, $prompt)
            || $response->hasPendingApprovals();
    }

    /**
     * Determine whether this turn belongs to a conversation, however it ended.
     *
     * @param  Agent&RemembersConversations  $agent
     */
    protected function shouldRememberTurn(Agent $agent, AgentPrompt $prompt): bool
    {
        return $agent->hasConversationParticipant()
            || $agent->currentConversation() !== null
            || $prompt->hasApprovalDecisions();
    }

    /**
     * Replace the shortened prompt a conversation was opened under with a generated title.
     */
    protected function retitle(string $conversationId, AgentPrompt $prompt): void
    {
        if ($this->store instanceof RetitlesConversations && $this->generatesTitles()) {
            $this->store->retitleConversation($conversationId, $this->generateTitle($prompt));
        }
    }

    /**
     * Generate a title for the conversation.
     */
    protected function generateTitle(AgentPrompt $prompt): string
    {
        if (! $this->generatesTitles()) {
            return $this->truncatedTitle($prompt);
        }

        $agent = resolve(ConversationTitleAgent::class);

        // A faked conversation must not reach a real provider for its title...
        if (Ai::hasFakeGatewayFor($prompt->agent) && ! $agent::isFaked()) {
            $agent::fake();
        }

        try {
            $response = ParentInvocation::within($prompt->invocationId, null, fn (): AgentResponse => $agent->prompt(
                Str::limit($prompt->prompt, 500),
                provider: $this->provider->name(),
            ));
        } catch (Throwable) {
            return $this->truncatedTitle($prompt);
        }

        return Str::limit(trim($response->text), 100);
    }

    /**
     * The title a conversation carries when no title run names it.
     */
    protected function truncatedTitle(AgentPrompt $prompt): string
    {
        return Str::limit($prompt->prompt, $this->generatesTitles() ? 100 : 50, preserveWords: true);
    }

    /**
     * Determine whether conversations are titled by a title run.
     */
    protected function generatesTitles(): bool
    {
        return (bool) config('ai.conversations.generate_title', true);
    }
}
