<?php

namespace Laravel\Ai\Contracts;

interface GeneratesConversationIds
{
    /**
     * Generate the ID for a new conversation.
     */
    public function newConversationId(): string;
}
