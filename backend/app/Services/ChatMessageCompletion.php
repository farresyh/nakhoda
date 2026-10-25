<?php

namespace App\Services;

use App\Models\Message;
use App\Models\User;

/**
 * ADR-092's versioned completion entry point, kept as a thin delegating
 * facade: the protocol-1 contract (exact replay, changed-payload conflict,
 * late failure never downgrades, sharing-group sources, tenant isolation) has
 * exactly one implementation. ADR-093 decision 1 moved the write itself into
 * MessageWriter — this class no longer touches a row.
 */
class ChatMessageCompletion
{
    public function __construct(private MessageWriter $writer) {}

    /**
     * The actor is explicit rather than read from the ambient request: the
     * versioned contract must stay callable from a job or test without
     * silently authorising as whoever happens to be logged in.
     */
    public function complete(Message $message, User $actor, array $data): Message
    {
        return $this->writer->complete($message, $actor, $data);
    }
}
