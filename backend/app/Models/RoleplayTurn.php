<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'organization_id', 'client_turn_id', 'message_hash', 'state', 'agent_text', 'staged_reply',
    'lease_token', 'lease_expires_at', 'history_message_id', 'agent_message_id', 'reply_message_id',
])]
final class RoleplayTurn extends Model
{
    use BelongsToOrganization;

    public const PENDING = 'pending';

    public const READY = 'ready';

    public const COMPLETED = 'completed';

    public const DISCARDED = 'discarded';

    protected function casts(): array
    {
        return [
            'lease_expires_at' => 'immutable_datetime',
            'history_message_id' => 'integer',
        ];
    }

    public function agentMessage(): BelongsTo
    {
        return $this->belongsTo(RoleplayMessage::class);
    }

    public function replyMessage(): BelongsTo
    {
        return $this->belongsTo(RoleplayMessage::class);
    }
}
