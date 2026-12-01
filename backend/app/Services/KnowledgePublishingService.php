<?php

namespace App\Services;

use App\Jobs\ChunkKnowledgeVersion;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use Illuminate\Support\Facades\DB;

/**
 * Single authoritative path for publishing a KnowledgeItem version.
 * Shared by KnowledgeItemController::publish() and
 * UnansweredQuestionController::resolveViaPublish() so status transitions,
 * ADR-094 `published_at` stamping, chunking dispatch, and audit logs never drift.
 */
class KnowledgePublishingService
{
    public function __construct(private readonly AuditLogService $auditLog) {}

    public function publishExisting(
        KnowledgeItem $knowledgeItem,
        KnowledgeVersion $versionToPublish,
        ?KnowledgeVersion $previousVersion = null,
    ): KnowledgeItem {
        DB::transaction(function () use ($knowledgeItem, $versionToPublish) {
            $versionToPublish->update([
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);

            $knowledgeItem->update([
                'status' => 'published',
                'current_version_id' => $versionToPublish->id,
                // ADR-094 — stamped once and never cleared: unpublish/restore move
                // status back to draft, but "was ever shared" must survive.
                'published_at' => $knowledgeItem->published_at ?? now(),
            ]);
        });

        // docs/adr.md ADR-023 #5 — chunks for the superseded version are deleted
        // by the job *after* it writes the replacement.
        ChunkKnowledgeVersion::dispatch($versionToPublish, $previousVersion?->id);
        $this->auditLog->record('published', $knowledgeItem, ['version_id' => $versionToPublish->id]);

        return $knowledgeItem;
    }

    /**
     * Create a new KnowledgeItem + approved v1 KnowledgeVersion and publish it
     * atomically (used when resolving an unanswered question into knowledge).
     *
     * @param  array<string, mixed>  $itemAttributes
     * @param  array<string, mixed>  $versionAttributes
     */
    public function createAndPublish(array $itemAttributes, array $versionAttributes): KnowledgeItem
    {
        $knowledgeItem = DB::transaction(function () use ($itemAttributes, $versionAttributes) {
            $now = now();

            $item = KnowledgeItem::create([
                ...$itemAttributes,
                'status' => 'draft',
                'created_by' => $itemAttributes['created_by'] ?? auth()->id(),
            ]);

            $version = KnowledgeVersion::create([
                ...$versionAttributes,
                'knowledge_item_id' => $item->id,
                'version_number' => 1,
                'created_by' => $versionAttributes['created_by'] ?? auth()->id(),
                'approved_by' => auth()->id(),
                'approved_at' => $now,
            ]);

            $item->update([
                'status' => 'published',
                'current_version_id' => $version->id,
                'published_at' => $now,
            ]);

            return $item;
        });

        ChunkKnowledgeVersion::dispatch($knowledgeItem->currentVersion);
        $this->auditLog->record('created', $knowledgeItem);
        $this->auditLog->record('published', $knowledgeItem, ['version_id' => $knowledgeItem->current_version_id]);

        return $knowledgeItem;
    }
}
