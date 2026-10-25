<?php

namespace App\Jobs;

use App\Models\KnowledgeVersion;
use App\Services\KnowledgeChunkingService;
use App\Support\RetrievableKnowledge;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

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

    public function __construct(private readonly KnowledgeVersion $knowledgeVersion) {}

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

        $chunkingService->chunkAndEmbed($version);
    }
}
