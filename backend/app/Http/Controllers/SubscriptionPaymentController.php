<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\SubscriptionPayment;
use App\Services\PaymentReceiptFiles;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * docs/adr.md ADR-044 #4/#5/#6/#21 — behind /api/platform/* only
 * (EnsurePlatformAdmin). Nested under a specific Organization (route-model
 * bound), never a bare top-level resource — a payment always belongs to one
 * org, there's no cross-org listing use case here.
 */
class SubscriptionPaymentController extends Controller
{
    private const HISTORY_RELATIONS = ['recordedByUser:id,name', 'auditEvents.actor:id,name', 'effect:payment_id,state'];

    public function index(Organization $organization)
    {
        $payments = $organization->subscriptionPayments()
            ->orderByDesc('id')->with(self::HISTORY_RELATIONS)->get();
        $payments->each($this->limitAuditToPaymentRevision(...));

        return response()->json(['subscription_payments' => $payments]);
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
     * Shared tier+quota-setting logic lives in SubscriptionService (ADR-065
     * #10) — the same service PlatformOrganizationController::store() uses
     * for paid-at-creation, so the two never drift apart.
     */
    public function store(Request $request, Organization $organization, SubscriptionService $subscriptions)
    {
        $data = $request->validate([
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'receipt_path' => ['nullable', 'string', 'starts_with:receipts/'],
            'tier_at_payment' => ['required', 'in:1,2,3,custom'],
        ]);

        $payment = $subscriptions->recordPayment($organization, $data, $request->user()->id);

        return response()->json(['subscription_payment' => $this->limitAuditToPaymentRevision($payment->load(self::HISTORY_RELATIONS))], 201);
    }

    public function correct(
        Request $request,
        Organization $organization,
        SubscriptionPayment $subscriptionPayment,
        SubscriptionService $subscriptions,
    ) {
        abort_unless($subscriptionPayment->organization_id === $organization->id, 404);

        $data = $request->validate([
            ...$this->auditInputRules(),
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'tier_at_payment' => ['required', 'in:1,2,3,custom'],
        ]);

        [$payment, $entitlementUpdated] = $subscriptions->correctPayment(
            $organization, $subscriptionPayment, $data, $request->user()->id,
        );

        return response()->json([
            'subscription_payment' => $this->limitAuditToPaymentRevision($payment->load(self::HISTORY_RELATIONS)),
            'organization_entitlement_updated' => $entitlementUpdated,
        ]);
    }

    public function voidPayment(
        Request $request,
        Organization $organization,
        SubscriptionPayment $subscriptionPayment,
        SubscriptionService $subscriptions,
    ) {
        abort_unless($subscriptionPayment->organization_id === $organization->id, 404);

        $data = $request->validate($this->auditInputRules());

        $payment = $subscriptions->voidPayment(
            $organization, $subscriptionPayment, $data, $request->user()->id,
        );

        return response()->json([
            'subscription_payment' => $this->limitAuditToPaymentRevision($payment->load(self::HISTORY_RELATIONS)),
            'organization_entitlement_updated' => false,
        ]);
    }

    public function presignMissingReceipt(
        Request $request, Organization $organization, SubscriptionPayment $subscriptionPayment,
        PaymentReceiptFiles $files, SubscriptionService $subscriptions,
    ) {
        abort_unless($subscriptionPayment->organization_id === $organization->id, 404);
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'extension' => ['required', 'string', Rule::in(array_keys(PaymentReceiptFiles::FORMATS))],
        ]);
        $subscriptions->assertReceiptMissing($subscriptionPayment, (int) $data['expected_revision']);

        return response()->json($files->presign($subscriptionPayment, $request->user()->id, $data['extension']));
    }

    public function attachReceipt(
        Request $request, Organization $organization, SubscriptionPayment $subscriptionPayment,
        SubscriptionService $subscriptions,
    ) {
        abort_unless($subscriptionPayment->organization_id === $organization->id, 404);
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:1'],
            'upload_key' => ['required', 'string', 'max:255'],
        ]);
        $payment = $subscriptions->attachReceipt($organization, $subscriptionPayment, (int) $data['expected_revision'],
            $request->user()->id, $data['upload_key']);

        return response()->json([
            'subscription_payment' => $this->limitAuditToPaymentRevision($payment->load(self::HISTORY_RELATIONS)),
            'organization_entitlement_updated' => false,
        ]);
    }

    private function limitAuditToPaymentRevision(SubscriptionPayment $payment): SubscriptionPayment
    {
        // Eager-loading is a separate query. A second operator may already
        // have appended an event after the payment snapshot was read.
        $payment->setRelation('auditEvents', $payment->auditEvents
            ->where('payment_revision', '<=', $payment->revision)
            // Pre-attachment clients label every non-correction event as a void.
            ->when(! request()->boolean('include_receipt_events'), fn ($events) => $events->where('action', '!=', 'receipt_attached'))
            ->values());
        $payment->setAttribute('can_attach_receipt', $payment->voided_at === null && $payment->receipt_path === null);

        return $payment;
    }

    private function auditInputRules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'expected_revision' => ['required', 'integer', 'min:1'],
        ];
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
