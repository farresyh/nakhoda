<?php

namespace App\Support;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Scopes\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one definition of "content the assistant may serve".
 *
 * Published/current/undeleted state, not the presence of an index row,
 * determines visibility. Previously replaced rows may remain until a new
 * index commits, but never qualify as current answer evidence (ADR-110).
 *
 * Two consumers share this definition:
 *  - retrieval (FAQ, vector search and a selected option re-read),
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

    // Unicode spacing plus common invisible formatting marks from pasted text.
    // Use the same set before the SQL ranking limit and when building chunks.
    private const BLANK_CHARACTERS = " \n\r\t\v\f\u{0085}\u{00A0}\u{1680}\u{2000}\u{2001}\u{2002}\u{2003}\u{2004}\u{2005}\u{2006}\u{2007}\u{2008}\u{2009}\u{200A}\u{200B}\u{200C}\u{200D}\u{2028}\u{2029}\u{202F}\u{205F}\u{2060}\u{3000}\u{FEFF}";

    /**
     * Apply the serving predicate to a query that already joins both
     * `knowledge_items` and `knowledge_versions` under those exact names.
     */
    public static function applyTo(Builder $query): Builder
    {
        return $query
            ->whereNull('knowledge_items.deleted_at')
            ->where('knowledge_items.status', self::SERVING_STATUS)
            ->whereColumn('knowledge_items.organization_id', 'knowledge_versions.organization_id')
            ->whereColumn('knowledge_items.current_version_id', 'knowledge_versions.id');
    }

    /** The approved answer units, not phrasing-only hints. */
    public static function chunksFor(array $organizationIds): Builder
    {
        $query = self::applyTo(KnowledgeChunk::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->select([
                'knowledge_chunks.id', 'knowledge_chunks.knowledge_version_id',
                'knowledge_chunks.chunk_source_field', 'knowledge_chunks.chunk_index',
                'knowledge_chunks.content', 'knowledge_chunks.is_official_fact',
            ])
            ->join('knowledge_versions', 'knowledge_versions.id', '=', 'knowledge_chunks.knowledge_version_id')
            ->join('knowledge_items', 'knowledge_items.id', '=', 'knowledge_versions.knowledge_item_id')
            ->whereIn('knowledge_chunks.organization_id', $organizationIds)
            ->whereColumn('knowledge_chunks.organization_id', 'knowledge_versions.organization_id')
            ->whereIn('knowledge_chunks.chunk_source_field', ['approved_content', 'customer_response_example']));

        return self::whereHasText($query, 'knowledge_chunks.content');
    }

    public static function whereHasText(Builder $query, string $column): Builder
    {
        $trim = $query->getConnection()->getDriverName() === 'pgsql' ? 'btrim' : 'trim';
        $column = $query->getQuery()->getGrammar()->wrap($column);

        return $query->whereRaw("{$trim}({$column}, ?) <> ''", [self::BLANK_CHARACTERS]);
    }

    public static function hasText(?string $content): bool
    {
        return $content !== null && mb_trim($content, self::BLANK_CHARACTERS) !== '';
    }

    /** When accepting a write, pass the actual locked parent, not a relation cache. */
    public static function serves(?KnowledgeItem $item, KnowledgeVersion $version): bool
    {
        return $item !== null
            && $item->deleted_at === null
            && $item->status === self::SERVING_STATUS
            && (int) $item->id === (int) $version->knowledge_item_id
            && (int) $item->organization_id === (int) $version->organization_id
            && (int) $item->current_version_id === (int) $version->id;
    }

    /** A cheap preflight before preparing any embeddings. The writer checks again. */
    public static function servesVersion(KnowledgeVersion $version): bool
    {
        return self::serves($version->knowledgeItem()->first(), $version);
    }
}
