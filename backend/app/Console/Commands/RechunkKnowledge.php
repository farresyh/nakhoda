<?php

namespace App\Console\Commands;

use App\Models\KnowledgeVersion;
use App\Services\KnowledgeChunkingService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * ADR-096 decision 6 — selector and reporter, not a second chunker.
 *
 * The granularity policy lives in KnowledgeChunkingService's public constants;
 * this command never takes --target or --overlap, so a run can never produce an
 * index that disagrees with the code (a mixed 600/2,000 index would be
 * undetectable and would silently revert on the next publish).
 *
 * Dry-run is the default: a rebuild costs embedding calls and rewrites chunk ids.
 */
class RechunkKnowledge extends Command
{
    protected $signature = 'knowledge:rechunk
        {--knowledge-version= : Rebuild one knowledge version id (spot checks only, not evidence)}
        {--apply : Write the rebuild; without this flag the command is a dry run}';

    protected $description = 'Rebuild knowledge chunks under the current chunking policy (ADR-096).';

    public function handle(KnowledgeChunkingService $chunker): int
    {
        $apply = (bool) $this->option('apply');

        $versions = $this->versions();

        if ($versions->isEmpty()) {
            $this->error('No serving knowledge versions matched.');

            return self::FAILURE;
        }

        $this->line(sprintf(
            'knowledge rechunk — policy target=%d overlap=%d versions=%d mode=%s',
            KnowledgeChunkingService::CHUNK_TARGET_CHARS,
            KnowledgeChunkingService::CHUNK_OVERLAP_CHARS,
            $versions->count(),
            $apply ? 'apply' : 'dry-run',
        ));

        $applied = 0;
        $skipped = 0;
        $before = 0;
        $after = 0;

        foreach ($versions as $version) {
            $planned = $chunker->plannedChunkCount($version);
            $current = $version->chunks()->count();
            $before += $current;

            if (! $apply) {
                $this->line(sprintf(
                    'version=%d expected=%d current=%d delta=%+d',
                    $version->id,
                    $planned,
                    $current,
                    $planned - $current,
                ));
                $after += $planned;

                continue;
            }

            if (! $chunker->rebuildIfServing($version)) {
                $skipped++;
                $this->line(sprintf('version=%d skipped=not-serving', $version->id));

                continue;
            }

            $written = $version->chunks()->count();
            $after += $written;
            $applied++;
            $this->line(sprintf('version=%d applied=%d', $version->id, $written));
        }

        $this->line(sprintf(
            'totals versions=%d applied=%d skipped=%d chunks_before=%d chunks_after=%d',
            $versions->count(),
            $applied,
            $skipped,
            $before,
            $after,
        ));

        if (! $apply) {
            $this->line('dry-run: nothing was written; re-run with --apply to rebuild');
        }

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, KnowledgeVersion>
     */
    private function versions()
    {
        $query = KnowledgeVersion::query()
            ->join('knowledge_items', 'knowledge_items.id', '=', 'knowledge_versions.knowledge_item_id')
            ->where('knowledge_items.status', 'published')
            ->whereNull('knowledge_items.deleted_at')
            ->whereColumn('knowledge_items.current_version_id', 'knowledge_versions.id')
            ->select('knowledge_versions.*')
            ->orderBy('knowledge_versions.id');

        if ($id = $this->option('knowledge-version')) {
            $query->where('knowledge_versions.id', (int) $id);
        }

        return $query->get();
    }
}
