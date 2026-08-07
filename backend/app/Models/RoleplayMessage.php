<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/prd.md §8.5, docs/adr.md ADR-026 #1/#3. role=simulated_customer, not
 * "assistant" — the AI plays the customer throughout, never a coach
 * (ROLE-5). No response_status/gatekeeper fields; Phase 4's gatekeeper does
 * not apply to role-play turns.
 */
#[Fillable(['organization_id', 'roleplay_session_id', 'role', 'content', 'round_feedback'])]
class RoleplayMessage extends Model
{
    use BelongsToOrganization, HasFactory;

    public function session(): BelongsTo
    {
        return $this->belongsTo(RoleplaySession::class, 'roleplay_session_id');
    }
}
