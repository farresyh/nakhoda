<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeItem;
use App\Services\KnowledgeChunkingService;
use App\Services\KnowledgePublishingService;
use App\Services\UsageService;
use App\Support\SavedDraftPreview;
use Illuminate\Http\Request;

class KnowledgeDraftPreviewController extends Controller
{
    public function __invoke(Request $request, KnowledgeItem $knowledgeItem, KnowledgePublishingService $lifecycle,
        KnowledgeChunkingService $chunker, UsageService $usage)
    {
        $data = $request->validate([
            'version_id' => ['required', 'integer', 'min:1'],
            'revision' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
            'verify_only' => ['sometimes', 'boolean'],
        ]);
        $org = $request->user()->organization;
        abort_unless($org && $knowledgeItem->organization_id === $org->id, 404);

        return $lifecycle->withLockedItem($knowledgeItem, function (KnowledgeItem $item) use ($data, $org, $chunker, $usage) {
            $version = $item->latestVersion();
            $revision = SavedDraftPreview::revision($item, $version);
            abort_unless($revision && (int) $data['version_id'] === $version->id && hash_equals($revision, $data['revision']),
                409, 'The saved draft changed. Reload the editor and test again.');

            if ($data['verify_only'] ?? false) {
                return response()->noContent()->header('Cache-Control', 'private, no-store');
            }

            abort_if(mb_strlen($version->approved_content ?? '') > SavedDraftPreview::MAX_CONTENT_CHARS,
                422, 'This saved draft exceeds the 12,000 character preview limit. No partial answer was generated.');
            abort_if(! $usage->isBypassed($org) && $usage->poolStatus($org, 'chat')['status'] === 'blocked',
                429, 'Your team has reached its chat usage limit.');

            return response()->json([
                'title' => $item->title,
                'version_number' => $version->version_number,
                'is_official_fact' => $version->is_official_fact,
                'excerpts' => $chunker->approvedContentSpecs($version),
            ])->header('Cache-Control', 'private, no-store');
        });
    }
}
