<?php

namespace Laravel\Ai\Middleware;

use Laravel\Ai\Messages\Message;

/**
 * @internal
 */
class OpenedTurn
{
    /**
     * Create a new opened turn instance.
     *
     * @param  array<array-key, Message>  $history  the remembered messages read before the prompt was stored
     */
    public function __construct(
        public readonly string $conversationId,
        public readonly string $userMessageId,
        public readonly bool $startedConversation,
        public readonly array $history,
    ) {}
}
