<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeItem;
use App\Support\RenewalReceiptDeadline;
use App\Support\RetrievableKnowledge;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class KnowledgeDeadlineController extends Controller
{
    public function index(Request $request)
    {
        $input = $request->validate(['after_id' => ['sometimes', 'integer', 'min:1']]);
        $rows = $this->visibleRules($request)
            ->when(isset($input['after_id']), fn (Builder $query) => $query->where('knowledge_items.id', '>', $input['after_id']))
            ->orderBy('knowledge_items.id')->limit(26)->get();
        $page = $rows->take(25);

        return response()->json([
            'items' => $page->map(fn (KnowledgeItem $item) => $this->describe($item))->values(),
            'next_after_id' => $rows->count() > 25 ? $page->last()->id : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function check(Request $request, int $item)
    {
        $date = ['bail', 'nullable', 'string', function ($attribute, $value, $fail) {
            if (! RenewalReceiptDeadline::dateIsValid($value)) {
                $fail('Enter a valid calendar date (YYYY-MM-DD).');
            }
        }];
        $input = $request->validate([
            'version_id' => ['required', 'integer', 'min:1'],
            'provider_received_on' => $date,
            'policy_expires_on' => $date,
        ]);
        $source = $this->visibleRules($request)->where('knowledge_items.id', $item)->firstOrFail();
        if ($source->current_version_id !== (int) $input['version_id']) {
            return response()->json(['message' => 'The approved rule changed. Pick the current rule and check again.'], 409)
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->json([
            ...RenewalReceiptDeadline::assess(
                $source->renewal_receipt_days,
                $input['provider_received_on'] ?? null,
                $input['policy_expires_on'] ?? null,
            ),
            'source' => $this->describe($source),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function visibleRules(Request $request): Builder
    {
        return RetrievableKnowledge::applyTo(
            KnowledgeItem::visibleToOrganization($request->user()->organization_id)
                ->join('knowledge_versions', 'knowledge_items.current_version_id', '=', 'knowledge_versions.id')
                ->whereNotNull('knowledge_versions.renewal_receipt_days')
                ->whereNotNull('knowledge_versions.approved_at')
                ->select(['knowledge_items.id', 'knowledge_items.title', 'knowledge_items.current_version_id',
                    'knowledge_versions.version_number', 'knowledge_versions.renewal_receipt_days', 'knowledge_versions.approved_content'])
        );
    }

    private function describe(KnowledgeItem $item): array
    {
        return [
            'id' => $item->id,
            'title' => $item->title,
            'version_id' => $item->current_version_id,
            'version_number' => $item->version_number,
            'minimum_days' => $item->renewal_receipt_days,
            'rule_text' => $item->approved_content,
        ];
    }
}
