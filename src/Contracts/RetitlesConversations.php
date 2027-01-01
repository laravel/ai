<?php

namespace Laravel\Ai\Contracts;

interface RetitlesConversations
{
    /**
     * Replace the title of the given conversation.
     */
    public function retitleConversation(string $conversationId, string $title): void;
}
