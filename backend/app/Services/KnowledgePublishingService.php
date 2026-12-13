<?php

namespace App\Services;

use App\Jobs\ChunkKnowledgeVersion;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Single authoritative path for publishing a KnowledgeItem version.
 * Shared by KnowledgeItemController::publish() and
 * UnansweredQuestionController::resolveViaPublish() so status transitions,
 * ADR-094 `published_at` stamping, chunking dispatch, and audit logs never drift.
 */
class KnowledgePublishingService
{
    public function __construct(
        private readonly AuditLogService $auditLog,
        private readonly KnowledgeChunkingService $chunker,
    ) {}

    /** Keep lifecycle decisions and edits under the same parent lock as index writes. */
    public function withLockedItem(KnowledgeItem $item, Closure $work): mixed
    {
        return DB::transaction(fn () => $work(KnowledgeItem::query()
            ->where('organization_id', $item->organization_id)
            ->lockForUpdate()
            ->findOrFail($item->id)));
    }

    public function publishExisting(KnowledgeItem $knowledgeItem): void
    {
        [$version, $previousId] = $this->withLockedItem($knowledgeItem, function (KnowledgeItem $locked) {
            abort_if($locked->status === 'archived', 422, 'Restore this item before publishing it.');
            $version = $locked->status === 'draft' ? $locked->latestVersion() : $locked->pendingVersion();
            abort_if(! $version, 422, 'No pending changes to publish.');
            $previousId = $locked->current_version_id;

            $version->update(['approved_by' => auth()->id(), 'approved_at' => now()]);
            $locked->update([
                'status' => 'published',
                'current_version_id' => $version->id,
                // The first publication stays recorded after withdrawal or restore.
                'published_at' => $locked->published_at ?? now(),
            ]);
            $this->auditLog->record('published', $locked, ['version_id' => $version->id]);

            return [$version, $previousId];
        });

        // Only the current publication becomes retrievable. The job cleans
        // up older artifacts with the swap, never from its queued prior id.
        ChunkKnowledgeVersion::dispatch($version, $previousId)->afterCommit();
    }

    public function unpublish(KnowledgeItem $item): void
    {
        $this->withLockedItem($item, function (KnowledgeItem $locked) {
            abort_if($locked->status !== 'published', 422, 'Only a published item can be unpublished.');
            $this->retire($locked, 'draft', 'unpublished');
        });
    }

    public function archive(KnowledgeItem $item): void
    {
        $this->withLockedItem($item, function (KnowledgeItem $locked) {
            abort_if($locked->status === 'archived', 422, 'This item is already archived.');
            $this->retire($locked, 'archived', 'archived');
        });
    }

    private function retire(KnowledgeItem $locked, string $status, string $auditAction): void
    {
        $locked->update(['status' => $status]);
        $this->chunker->deleteChunksForItem($locked);
        $this->auditLog->record($auditAction, $locked);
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

        ChunkKnowledgeVersion::dispatch($knowledgeItem->currentVersion)->afterCommit();
        $this->auditLog->record('created', $knowledgeItem);
        $this->auditLog->record('published', $knowledgeItem, ['version_id' => $knowledgeItem->current_version_id]);

        return $knowledgeItem;
    }
}
