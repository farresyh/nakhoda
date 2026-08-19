<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-069 #4. Written by any authenticated agent/leader (their
 * own org auto-fills via BelongsToOrganization, same as Message) — unlike
 * SubscriptionPayment, this is never platform_admin-authored.
 */
#[Fillable(['organization_id', 'agent_id', 'provider', 'model', 'purpose', 'prompt_tokens', 'cached_tokens', 'completion_tokens', 'audio_seconds'])]
class LlmUsageLog extends Model
{
    use BelongsToOrganization, HasFactory;

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }
}
