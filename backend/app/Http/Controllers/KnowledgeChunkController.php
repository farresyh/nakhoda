<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeChunk;
use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;

/**
 * docs/adr.md ADR-080 #3 — backs the disambiguation "agent picked a chunk"
 * flow. completion.ts never trusts client-echoed chunk content (a
 * prompt-injection/knowledge-poisoning risk — the client only ever received
 * a `label`, never raw `content`, from the disambiguation response), so it
 * re-fetches the chosen chunk here by id before building the answer prompt.
 *
 * Visibility mirrors RetrievalController::retrieve() exactly — own org plus
 * any knowledge_sharing_group siblings (ADR-030 #7) — a disambiguation
 * option surfaced from a shared sibling org's chunk must still be
 * fetchable, not silently 404.
 */
class KnowledgeChunkController extends Controller
{
    public function show(int $id)
    {
        $visibleOrganizationIds = [
            auth()->user()->organization_id,
            ...Organization::sharingGroupSiblingIds(auth()->user()->organization_id),
        ];

        $chunk = KnowledgeChunk::withoutGlobalScope(OrganizationScope::class)->findOrFail($id);

        abort_unless(in_array($chunk->organization_id, $visibleOrganizationIds, true), 404);

        return response()->json(['chunk' => [
            'id' => $chunk->id,
            'knowledge_version_id' => $chunk->knowledge_version_id,
            'chunk_source_field' => $chunk->chunk_source_field,
            'chunk_index' => $chunk->chunk_index,
            'content' => $chunk->content,
            'is_official_fact' => $chunk->is_official_fact,
        ]]);
    }
}
