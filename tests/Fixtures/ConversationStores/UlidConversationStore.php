<?php

namespace Tests\Fixtures\ConversationStores;

use Illuminate\Support\Str;
use Laravel\Ai\Storage\DatabaseConversationStore;

class UlidConversationStore extends DatabaseConversationStore
{
    public function newConversationId(): string
    {
        return (string) Str::ulid();
    }

    protected function newMessageId(): string
    {
        return (string) Str::ulid();
    }
}
