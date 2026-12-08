<?php

namespace Laravel\Ai\Contracts;

interface GeneratesConversationIds
{
    /**
     * Generate an ID for a new conversation that fits 36 characters and sorts as a string in creation order.
     */
    public function newConversationId(): string;
}
