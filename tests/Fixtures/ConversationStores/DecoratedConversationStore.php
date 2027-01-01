<?php

namespace Tests\Fixtures\ConversationStores;

use Illuminate\Support\Collection;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\AgentResponse;
use Throwable;

class DecoratedConversationStore implements ConversationStore
{
    public function __construct(protected ConversationStore $store) {}

    public function latestConversationId(string $participantType, string|int $participantId, string $agent): ?string
    {
        return $this->store->latestConversationId($participantType, $participantId, $agent);
    }

    public function storeConversation(?string $participantType, string|int|null $participantId, string $title, ?string $id = null): string
    {
        return $this->store->storeConversation($participantType, $participantId, $title, $id);
    }

    public function storeUserMessage(string $conversationId, ?string $participantType, string|int|null $participantId, string $agent, UserMessage $message): string
    {
        return $this->store->storeUserMessage($conversationId, $participantType, $participantId, $agent, $message);
    }

    public function storeAssistantMessage(string $conversationId, ?string $participantType, string|int|null $participantId, AgentPrompt $prompt, AgentResponse $response, ?Throwable $exception = null): ?string
    {
        return $this->store->storeAssistantMessage($conversationId, $participantType, $participantId, $prompt, $response, $exception);
    }

    public function getLatestConversationMessages(string $conversationId, int $limit): Collection
    {
        return $this->store->getLatestConversationMessages($conversationId, $limit);
    }

    public function storeApprovalResults(string $conversationId, array $toolResults): void
    {
        $this->store->storeApprovalResults($conversationId, $toolResults);
    }
}
