<?php

namespace App\Http\Controllers;

use App\Services\SubscriptionExpiryPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PlatformSubscriptionExpiryPreviewController extends Controller
{
    public function __invoke(Request $request, SubscriptionExpiryPreview $preview): JsonResponse
    {
        $input = $request->validate([
            'grace_days' => ['sometimes', 'integer', 'between:0,30'],
            'page' => ['sometimes', 'integer', 'between:1,100000'],
            'filter' => ['sometimes', 'string', Rule::in(['all', ...SubscriptionExpiryPreview::STATUSES])],
        ]);

        return response()->json($preview->page(
            (int) ($input['grace_days'] ?? SubscriptionExpiryPreview::DEFAULT_GRACE_DAYS),
            (int) ($input['page'] ?? 1),
            $input['filter'] ?? 'all',
        ))->header('Cache-Control', 'private, no-store');
    }
}
