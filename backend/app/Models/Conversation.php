<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * CONV-1 (docs/prd.md §8.4) — one row per chat thread, ChatGPT/Gemini-style
 * (docs/adr.md ADR-023 #2). Deleting a conversation (CONV-2) cascades to its
 * messages and, transitively, their message_sources/answer_feedback.
 */
#[Fillable(['organization_id', 'agent_id', 'title', 'mode'])]
class Conversation extends Model
{
    use BelongsToOrganization, HasFactory;

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    // UQ-12 (docs/adr.md ADR-024 #5/#8) — /chat/history's resolved-question
    // badge reads this; conversation_id is nullOnDelete on the other side,
    // so a deleted conversation simply stops having any to find.
    public function unansweredQuestions(): HasMany
    {
        return $this->hasMany(UnansweredQuestion::class);
    }
}
