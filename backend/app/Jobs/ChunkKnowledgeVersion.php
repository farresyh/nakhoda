<?php

namespace App\Jobs;

use App\Models\KnowledgeVersion;
use App\Services\KnowledgeChunkingService;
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
        $chunkingService->chunkAndEmbed($this->knowledgeVersion);
    }
}
