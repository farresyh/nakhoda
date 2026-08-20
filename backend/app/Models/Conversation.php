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

    // ADR-074 #2/Consequence #1 — inverse of KnowledgeVersion/RoleplayScenario's
    // source_conversation_id. Used by index()'s "no successful draft yet"
    // filter for Builder Sessions; a row existing here means this Builder
    // conversation already has a discoverable home elsewhere (Knowledge
    // Library / roleplay-scenarios), so it's excluded from the pending list.
    public function knowledgeVersions(): HasMany
    {
        return $this->hasMany(KnowledgeVersion::class, 'source_conversation_id');
    }

    public function roleplayScenarios(): HasMany
    {
        return $this->hasMany(RoleplayScenario::class, 'source_conversation_id');
    }
}
