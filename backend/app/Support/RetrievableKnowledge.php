<?php

namespace App\Support;

use App\Models\KnowledgeVersion;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one definition of "content the assistant may serve".
 *
 * ADR-023 #5 states a chunk exists only while its version is published AND
 * current; ADR-094 adds that a soft-deleted item is never visible. Until now
 * the read path inferred that invariant from the mere presence of chunk rows,
 * so it was only as true as the code that creates and deletes them — and chunk
 * creation is a queued job while deletion is an immediate controller action.
 *
 * Two consumers share this definition:
 *  - retrieval (RetrievalController: main chunk search and gatekeeper layer 3),
 *  - the chunking job (ChunkKnowledgeVersion), which re-checks before writing.
 *
 * Deliberately NOT shared with MessageWriter's source check: its own-org branch
 * accepts any version on purpose, so a version archived between retrieval and
 * completion can still be cited (ADR-094 decision 1). Sharing this predicate
 * there would turn an in-flight race into a lost answer.
 */
final class RetrievableKnowledge
{
    public const SERVING_STATUS = 'published';

    /**
     * Apply the serving predicate to a query that already joins both
     * `knowledge_items` and `knowledge_versions` under those exact names.
     */
    public static function applyTo(Builder $query): Builder
    {
        return $query
            ->whereNull('knowledge_items.deleted_at')
            ->where('knowledge_items.status', self::SERVING_STATUS)
            ->whereColumn('knowledge_items.current_version_id', 'knowledge_versions.id');
    }

    /**
     * Point-in-time check for a single version, used before a queued job acts
     * on state captured at dispatch time.
     */
    public static function servesVersion(KnowledgeVersion $version): bool
    {
        $item = $version->knowledgeItem()->withTrashed()->first();

        return $item !== null
            && $item->deleted_at === null
            && $item->status === self::SERVING_STATUS
            && (int) $item->current_version_id === (int) $version->id;
    }
}
