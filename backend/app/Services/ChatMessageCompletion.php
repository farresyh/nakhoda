<?php

namespace App\Services;

use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** ADR-092: no provider I/O inside the short message completion lock. */
class ChatMessageCompletion
{
    public function complete(Message $message, array $data): Message
    {
        return DB::transaction(function () use ($message, $data) {
            // Keep OrganizationScope, including when re-reading the bound row.
            $locked = Message::query()->lockForUpdate()->findOrFail($message->id);
            abort_if($locked->role !== 'assistant', 422, 'Only an assistant message can be completed.');
            if ($locked->response_status === 'answered' && $data['response_status'] === 'sync_failed') {
                return $locked;
            }

            if ($locked->response_status === 'answered'
                && $locked->content === $data['content']
                && $this->canonicalSources($locked->sources()->get()->toArray()) === $this->canonicalSources($data['sources'])) {
                $this->assertVisibleSources($locked->organization_id, $data['sources']);

                return $locked;
            }

            abort_if($locked->response_status === 'answered', 409, 'Message completion conflicts with the saved answer.');

            if ($data['response_status'] === 'sync_failed') {
                abort_unless(in_array($locked->response_status, ['in_progress', 'sync_failed'], true), 409, 'Message is no longer in progress.');
                $locked->sources()->delete();
                $locked->update(['content' => null, 'response_status' => 'sync_failed']);

                return $locked->fresh();
            }

            abort_if($locked->response_status !== 'in_progress', 409, 'Message is no longer in progress.');

            $this->assertVisibleSources($locked->organization_id, $data['sources']);

            $locked->sources()->delete();
            foreach ($data['sources'] as $source) {
                $locked->sources()->create([
                    ...$source,
                    'organization_id' => $locked->organization_id,
                ]);
            }
            $locked->update(['content' => $data['content'], 'response_status' => $data['response_status']]);

            return $locked->fresh();
        });
    }

    private function assertVisibleSources(int $organizationId, array $sources): void
    {
        $versionIds = collect($sources)->pluck('knowledge_version_id')->unique()->all();
        // Same explicit sharing-group widening as RetrievalController. A
        // legitimately retrieved version may have been archived in flight.
        $visibleOrganizations = [$organizationId, ...Organization::sharingGroupSiblingIds($organizationId)];
        $visibleCount = KnowledgeVersion::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->whereIn('organization_id', $visibleOrganizations)
            ->whereKey($versionIds)
            ->count();
        if ($visibleCount !== count($versionIds)) {
            throw ValidationException::withMessages(['sources' => 'One or more knowledge sources are not accessible.']);
        }
    }

    private function canonicalSources(array $sources): array
    {
        return collect($sources)->map(fn (array $source) => [
            'knowledge_version_id' => (int) $source['knowledge_version_id'],
            'chunk_source_field' => $source['chunk_source_field'],
            'chunk_index' => (int) $source['chunk_index'],
            // Laravel binds floats as PDO::PARAM_STR, using PHP's configured
            // precision. Compare that same representation on both sides of a replay.
            'similarity_score' => (float) (string) (float) $source['similarity_score'],
        ])->sortBy(fn (array $source) => json_encode($source))->values()->all();
    }
}
