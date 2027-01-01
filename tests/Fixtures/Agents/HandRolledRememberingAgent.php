<?php

namespace Tests\Fixtures\Agents;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Contracts\RemembersConversations;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Promptable;

class HandRolledRememberingAgent implements Agent, RemembersConversations
{
    use Promptable;

    protected ?string $thread = null;

    protected ?object $owner = null;

    public function instructions(): string
    {
        return 'You are a helpful assistant.';
    }

    public function forParticipant(object $participant): static
    {
        $this->thread = null;
        $this->owner = $participant;

        return $this;
    }

    public function forUser(object $user): static
    {
        return $this->forParticipant($user);
    }

    public function continue(string $conversationId, ?object $as = null): static
    {
        $this->thread = $conversationId;
        $this->owner = $as;

        return $this;
    }

    public function continueOrStart(?string $conversationId, object $as): static
    {
        return $conversationId === null ? $this->forParticipant($as) : $this->continue($conversationId, $as);
    }

    public function continueLastConversation(object $as): static
    {
        $this->owner = $as;

        $this->thread = resolve(ConversationStore::class)
            ->latestConversationId(Conversation::participantType($as), Conversation::participantKey($as), static::class);

        return $this;
    }

    public function messages(): iterable
    {
        return $this->thread === null
            ? []
            : resolve(ConversationStore::class)->getLatestConversationMessages($this->thread, 20)->all();
    }

    public function currentConversation(): ?string
    {
        return $this->thread;
    }

    public function hasConversationParticipant(): bool
    {
        return $this->owner !== null;
    }

    public function conversationParticipant(): ?object
    {
        return $this->owner;
    }
}
