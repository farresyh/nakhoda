<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One row per turn (docs/prd.md §8.3). The role=assistant row is write-ahead
 * — created with response_status='in_progress' and content=null before
 * streaming starts, filled in after (docs/adr.md ADR-023 #7). The queued
 * reliability sweep job that detects stuck in_progress rows runs with no
 * authenticated user, same reasoning as KnowledgeChunk.
 */
#[Fillable(['organization_id', 'conversation_id', 'role', 'content', 'response_status', 'disambiguation_options', 'web_search_sources'])]
class Message extends Model
{
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        // docs/adr.md ADR-080 #2 — array of {id, knowledge_version_id,
        // chunk_source_field, chunk_index, label}, only meaningful when
        // response_status='disambiguation'.
        // docs/adr.md ADR-087 #1 — array of {title, url} citations.
        return [
            'disambiguation_options' => 'array',
            'web_search_sources' => 'array',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(MessageSource::class);
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(AnswerFeedback::class);
    }
}
