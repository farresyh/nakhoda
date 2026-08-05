<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * CHAT-10 (docs/prd.md §8.3) — internal traceability record, never shown to
 * agents as a citation (CHAT-9). See docs/adr.md ADR-023 #6 for why this
 * references knowledge_version_id rather than knowledge_chunk_id.
 */
#[Fillable([
    'organization_id', 'message_id', 'knowledge_version_id',
    'chunk_source_field', 'chunk_index', 'similarity_score',
])]
class MessageSource extends Model
{
    use BelongsToOrganization, HasFactory;

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function knowledgeVersion(): BelongsTo
    {
        return $this->belongsTo(KnowledgeVersion::class);
    }
}
