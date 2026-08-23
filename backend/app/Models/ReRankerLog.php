<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-038 follow-up #52. Written once per reRankChunks() call,
 * from Next.js's completion.ts, regardless of sufficient/insufficient
 * outcome — see the migration docblock for why this needs to be a separate
 * table rather than folded into unanswered_questions or message_sources.
 */
#[Fillable([
    'organization_id', 'message_id', 'question_text', 'model',
    'sufficient', 'relevant_chunk_indices', 'reasoning', 'chunk_similarity_scores',
])]
class ReRankerLog extends Model
{
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        return [
            'sufficient' => 'boolean',
            'relevant_chunk_indices' => 'array',
            'chunk_similarity_scores' => 'array',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
