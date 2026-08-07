<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pgvector\Laravel\Vector;

/**
 * Regenerable embedding artifact, not source-of-truth data — hard-deleted
 * (never soft-deleted) whenever its knowledge_version stops being
 * published+current (docs/adr.md ADR-023 #5). The chunking job that creates
 * this runs with no authenticated user (queued, dispatched on publish), so
 * pass organization_id explicitly rather than relying on
 * BelongsToOrganization's auth()-based auto-fill — same reason
 * SourceDocumentDraftService does (ADR-022).
 */
#[Fillable([
    'organization_id', 'knowledge_version_id', 'is_official_fact',
    'chunk_source_field', 'chunk_index', 'content', 'embedding',
])]
class KnowledgeChunk extends Model
{
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        // Pgvector\Laravel\Vector (de)serializes as the bracketed-array
        // string form ("[0.1,0.2,...]"), which is the same wire format
        // pgsql's `vector` type and sqlite's fallback `text` column both
        // store — the cast is driver-agnostic, only the column type differs
        // (docs/adr.md ADR-023 #1, migration guard).
        return ['is_official_fact' => 'boolean', 'embedding' => Vector::class];
    }

    public function knowledgeVersion(): BelongsTo
    {
        return $this->belongsTo(KnowledgeVersion::class);
    }
}
