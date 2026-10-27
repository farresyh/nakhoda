<?php

namespace App\Jobs;

use App\Models\KnowledgeVersion;
use App\Models\Scopes\OrganizationScope;
use App\Services\KnowledgeChunkingService;
use App\Support\RetrievableKnowledge;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * docs/adr.md ADR-023 #5 — dispatched from KnowledgeItemController::publish()
 * for the version that just became current. Never dispatched for an edit
 * that only touches a draft/pending version — chunking only ever happens on
 * publish.
 */
class ChunkKnowledgeVersion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * docs/adr.md ADR-031 item B#10 — explicit retry policy rather than
     * relying on the queue connection's implicit default. A transient
     * OpenAI embeddings failure shouldn't leave a just-published version
     * with no chunks and no retry.
     */
    public int $tries = 3;

    public array $backoff = [10, 30, 60];

    /**
     * ADR-096 — a publish now produces ~3x the chunks it used to (600-char
     * target instead of 2,000), so the job makes three times the provider calls.
     * Without an explicit timeout it can be released by retry_after and run
     * twice concurrently; the unique (version, field, index) index would then
     * reject the second insert rather than duplicate rows, but the wasted work
     * is avoidable.
     */
    public int $timeout = 120;

    public function __construct(
        private readonly KnowledgeVersion $knowledgeVersion,
        /**
         * The version this publish superseded, if any. Its chunks are deleted
         * here, after the replacement has been written — never by the
         * controller, because a queued job that then fails would leave the item
         * published with nothing to serve.
         *
         * Public because it is the job's payload — the publish test asserts the
         * right version was handed over, and the queue serializes it anyway.
         */
        public readonly ?int $supersededVersionId = null,
    ) {}

    public function handle(KnowledgeChunkingService $chunkingService): void
    {
        // ADR-023 #5 — re-check at execution time, not dispatch time. The
        // controller deletes a version's chunks the moment it stops being
        // published+current, but this job may already be queued (or on one of
        // its three retries), so writing here would recreate servable rows for
        // content the assistant must no longer answer from.
        $version = $this->knowledgeVersion->fresh();

        if ($version === null || ! RetrievableKnowledge::servesVersion($version)) {
            return;
        }

        // ADR-096 decision 3 — the same atomic, servability-gated write path the
        // operator rebuild uses, so publish and rebuild cannot disagree.
        if (! $chunkingService->rebuildIfServing($version)) {
            return;
        }

        $this->deleteSupersededChunks($version);
    }

    private function deleteSupersededChunks(KnowledgeVersion $version): void
    {
        if ($this->supersededVersionId === null || $this->supersededVersionId === $version->id) {
            return;
        }

        // Explicit organization filter, like the chunker: the job runs with no
        // authenticated user, so the tenant scope cannot be relied on to narrow
        // this query.
        KnowledgeVersion::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $version->organization_id)
            ->whereKey($this->supersededVersionId)
            ->first()
            ?->chunks()
            ->delete();
    }

    /**
     * Without this, an exhausted-retry publish leaves no durable trace naming
     * the item: `failed_jobs` records the job class and payload, and nothing
     * else says which knowledge item is now published with no chunks.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('knowledge.chunk_failed', [
            'knowledge_version_id' => $this->knowledgeVersion->id,
            'knowledge_item_id' => $this->knowledgeVersion->knowledge_item_id,
            'organization_id' => $this->knowledgeVersion->organization_id,
            'superseded_version_id' => $this->supersededVersionId,
            'exception_class' => $exception::class,
        ]);
    }
}
