<?php

namespace Laravel\Ai\Exceptions;

use Illuminate\Support\Collection;
use Laravel\Ai\Approvals\PendingApproval;

class ApprovalNotResumableException extends AiException
{
    /**
     * Create a new approval not resumable exception.
     */
    public static function make(): self
    {
        return new self('Tool approval requires a conversational agent so pending tool calls can be resumed from history.');
    }

    /**
     * Create a new exception for a sub-agent that paused to request tool approval.
     *
     * @param  Collection<int, PendingApproval>  $pendingApprovals
     */
    public static function forSubAgent(string $agent, Collection $pendingApprovals): self
    {
        return new self(sprintf(
            'The [%s] sub-agent paused to request approval for [%s]. Tool approvals inside a sub-agent cannot be resumed through its parent agent.',
            $agent,
            $pendingApprovals->pluck('tool')->unique()->implode(', '),
        ));
    }
}
