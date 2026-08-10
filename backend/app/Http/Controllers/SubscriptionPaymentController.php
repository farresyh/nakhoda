<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\SubscriptionPayment;
use App\Support\SubscriptionTierDefaults;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * docs/adr.md ADR-044 #4/#5/#6/#21 — behind /api/platform/* only
 * (EnsurePlatformAdmin). Nested under a specific Organization (route-model
 * bound), never a bare top-level resource — a payment always belongs to one
 * org, there's no cross-org listing use case here.
 */
class SubscriptionPaymentController extends Controller
{
    public function index(Organization $organization)
    {
        return response()->json([
            'subscription_payments' => $organization->subscriptionPayments()->with('recordedByUser:id,name')->get(),
        ]);
    }

    /**
     * Mirrors RecordingAnalysisController::presignUpload's pattern (ADR-040)
     * — reuses the same 'r2' disk, a receipts/ prefix instead of a separate
     * bucket (ADR-044 #5), so recording a payment needs no new external
     * provisioning step.
     */
    public function presignReceiptUpload(Request $request, Organization $organization)
    {
        $data = $request->validate([
            'extension' => ['required', 'string', 'max:10', 'regex:/^[a-zA-Z0-9]+$/'],
        ]);

        $objectKey = sprintf('receipts/%d/%s.%s', $organization->id, Str::uuid(), $data['extension']);

        $presigned = Storage::disk('r2')->temporaryUploadUrl($objectKey, now()->addMinutes(15));

        return response()->json([
            'upload_url' => $presigned['url'],
            'headers' => $presigned['headers'],
            'receipt_path' => $objectKey,
        ]);
    }

    /**
     * Recording a payment is also the moment tier is (re)confirmed
     * (ADR-044 #21) and the org's billing state moves to `active` — whether
     * it was previously `trial` (converted) or `overdue` (caught up).
     */
    public function store(Request $request, Organization $organization)
    {
        $data = $request->validate([
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'receipt_path' => ['nullable', 'string', 'starts_with:receipts/'],
            'tier_at_payment' => ['required', 'in:1,2,3,custom'],
        ]);

        if (! empty($data['receipt_path'])) {
            $expectedPrefix = sprintf('receipts/%d/', $organization->id);
            abort_unless(str_starts_with($data['receipt_path'], $expectedPrefix), 403, 'Invalid receipt reference.');
        }

        $payment = SubscriptionPayment::create([
            'organization_id' => $organization->id,
            'period_start' => $data['period_start'],
            'period_end' => $data['period_end'],
            'amount' => $data['amount'] ?? null,
            'receipt_path' => $data['receipt_path'] ?? null,
            'tier_at_payment' => $data['tier_at_payment'],
            'recorded_by' => $request->user()->id,
        ]);

        // ADR-044 #10 — tier and its quota numbers are always set together,
        // never drift apart. Still editable after the fact (a direct update
        // to organizations.*_quota) — this just sets the default.
        $organization->update([
            'tier' => $data['tier_at_payment'],
            'subscription_status' => 'active',
            ...SubscriptionTierDefaults::quotaFor($data['tier_at_payment']),
        ]);

        return response()->json(['subscription_payment' => $payment], 201);
    }

    // Receipts persist (unlike recording audio, ADR-040 #9 — nothing here
    // deletes them), so a platform admin needs to view one again later, not
    // just upload it once. Same presigned-URL approach as the upload side,
    // GET instead of PUT.
    public function downloadReceipt(Organization $organization, SubscriptionPayment $subscriptionPayment)
    {
        abort_if($subscriptionPayment->organization_id !== $organization->id, 404);
        abort_if(! $subscriptionPayment->receipt_path, 404);

        $url = Storage::disk('r2')->temporaryUrl($subscriptionPayment->receipt_path, now()->addMinutes(10));

        return response()->json(['url' => $url]);
    }
}
