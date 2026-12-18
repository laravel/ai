<?php

namespace Laravel\Ai\Contracts;

use Laravel\Ai\Exceptions\ApprovalMismatchException;

interface ClaimsApprovals
{
    /**
     * Claim the paused turn's tool calls for one resume before any of them runs, so a concurrent resume cannot run them again.
     *
     * @param  array<int, string>  $toolCallIds
     *
     * @throws ApprovalMismatchException when another resume already claimed or answered the calls
     */
    public function claimApprovals(string $conversationId, array $toolCallIds): void;
}
