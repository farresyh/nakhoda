<?php

namespace App\Jobs;

use App\Models\KnowledgeVersion;
use App\Services\KnowledgeChunkingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * docs/adr.md ADR-023 #5 — dispatched by KnowledgePublishingService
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
         * The prior version id is retained for queued-payload compatibility
         * and diagnostics. The atomic swap derives cleanup under the item
         * lock, never by blindly applying this value from a delayed job.
         */
        public readonly ?int $supersededVersionId = null,
    ) {}

    public function handle(KnowledgeChunkingService $chunkingService): void
    {
        if ($version = $this->knowledgeVersion->fresh()) {
            $chunkingService->rebuildIfServing($version);
        }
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
