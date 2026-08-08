<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * CONV-4/5/6 (docs/prd.md §8.4), pulled into Phase 4 per docs/adr.md
 * ADR-023 #9. An `incorrect` feedback_type row IS the leader review item
 * (review_status=pending on creation) — no separate table (CONV-6).
 */
#[Fillable(['organization_id', 'message_id', 'agent_id', 'feedback_type', 'reason', 'review_status', 'reviewed_by', 'reviewed_at', 'internal_note'])]
class AnswerFeedback extends Model
{
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
