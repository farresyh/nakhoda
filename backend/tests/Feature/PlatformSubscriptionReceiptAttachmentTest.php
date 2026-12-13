<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPaymentAuditEvent;
use App\Models\User;
use App\Services\PaymentReceiptFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

class PlatformSubscriptionReceiptAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.7\n1 0 obj <<>> endobj\n%%EOF\n";

    private Organization $org;

    private User $actor;

    private SubscriptionPayment $payment;

    protected function setUp(): void
    {
        parent::setUp();
        $disk = Storage::fake('r2');
        $disk->buildTemporaryUploadUrlsUsing(fn ($key) => ['url' => 'https://storage.example.test/put', 'headers' => []]);
        $this->org = Organization::factory()->create(['status' => 'inactive', 'subscription_status' => 'overdue', 'tier' => 'custom']);
        $this->actor = $this->admin();
        $this->payment = $this->org->subscriptionPayments()->create([
            'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'tier_at_payment' => '1',
            'amount' => '199.00', 'recorded_by' => $this->admin()->id,
        ])->fresh();
        $this->actingAs($this->actor);
    }

    private function admin(): User
    {
        return User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active']);
    }

    private function url(string $operation, ?Organization $org = null, ?SubscriptionPayment $payment = null): string
    {
        return '/api/platform/organizations/'.($org ?? $this->org)->id.'/subscription-payments/'.($payment ?? $this->payment)->id.$operation;
    }

    private function ticket(): string
    {
        return $this->postJson($this->url('/receipt-upload'), ['expected_revision' => 1, 'extension' => 'pdf'])
            ->assertOk()->json('upload_key');
    }

    private function attach(string $key, int $revision = 1)
    {
        return $this->postJson($this->url('/receipt?include_receipt_events=1'), [
            'upload_key' => $key, 'expected_revision' => $revision,
            'amount' => 0, 'tier_at_payment' => 'custom', 'period_end' => '2027-12-01',
        ]);
    }

    public function test_attach_preserves_payment_and_account_and_seals_one_private_receipt_with_a_revisioned_audit(): void
    {
        $key = $this->ticket();
        $before = $this->payment->getRawOriginal();
        $orgBefore = $this->org->fresh()->getRawOriginal();
        Storage::disk('r2')->put($key, self::PDF);
        $reply = $this->attach($key)->assertOk()
            ->assertJsonPath('organization_entitlement_updated', false)->assertJsonPath('subscription_payment.revision', 2)
            ->assertJsonPath('subscription_payment.can_attach_receipt', false)
            ->assertJsonPath('subscription_payment.audit_events.0.action', 'receipt_attached')
            ->assertJsonPath('subscription_payment.audit_events.0.before.has_receipt', false)
            ->assertJsonPath('subscription_payment.audit_events.0.after.has_receipt', true)
            ->assertJsonPath('subscription_payment.audit_events.0.actor.id', $this->actor->id);
        $final = $reply->json('subscription_payment.receipt_path');
        $this->assertStringStartsWith("receipts/{$this->org->id}/attached/{$this->payment->id}/", $final);
        Storage::disk('r2')->assertMissing($key);
        // A still-valid original browser PUT can only rewrite staging, never evidence.
        Storage::disk('r2')->put($key, 'changed staging bytes');
        $this->assertSame(self::PDF, Storage::disk('r2')->get($final));
        foreach (array_diff_key($before, array_flip(['revision', 'receipt_path', 'updated_at'])) as $k => $v) {
            $this->assertSame($v, $this->payment->fresh()->getRawOriginal($k));
        }
        $this->assertSame($orgBefore, $this->org->fresh()->getRawOriginal());
        $this->assertDatabaseCount('subscription_payments', 1);
        $this->assertDatabaseCount('subscription_payment_audit_events', 1);
        $audit = SubscriptionPaymentAuditEvent::sole()->toJson();
        $this->assertStringNotContainsString('receipts/', $audit);
        $this->assertStringNotContainsString('receipt-uploads/', $audit);
        $this->attach($key)->assertConflict();
        $this->attach($key, 2)->assertConflict()->assertJsonPath('code', 'receipt_already_attached');
        $this->assertDatabaseCount('subscription_payment_audit_events', 1);
        $history = "/api/platform/organizations/{$this->org->id}/subscription-payments";
        $this->getJson($history)->assertOk()->assertJsonCount(0, 'subscription_payments.0.audit_events');
        $this->getJson($history.'?include_receipt_events=1')->assertOk()->assertJsonCount(1, 'subscription_payments.0.audit_events');
    }

    public function test_scope_and_permissions_are_enforced_before_storage_or_writes(): void
    {
        $key = $this->ticket();
        $other = Organization::factory()->create();
        $this->postJson($this->url('/receipt-upload', $other))->assertNotFound();
        $this->postJson($this->url('/receipt', $other))->assertNotFound();
        $this->attach("receipts/{$this->org->id}/legacy.pdf")->assertForbidden();
        $this->actingAs($this->admin());
        $this->attach($key)->assertForbidden();
        $leader = User::factory()->create(['role' => 'leader', 'organization_id' => $other->id]);
        $this->actingAs($leader);
        $this->postJson($this->url('/receipt-upload'))->assertForbidden();
        $this->attach($key)->assertForbidden();
        $this->assertNull($this->payment->fresh()->receipt_path);
        $this->assertDatabaseCount('subscription_payment_audit_events', 0);
    }

    public function test_missing_invalid_mismatched_or_oversized_file_never_creates_a_payment_event(): void
    {
        $this->postJson($this->url('/receipt-upload'), ['expected_revision' => 1, 'extension' => 'txt'])
            ->assertUnprocessable();
        $key = $this->ticket();
        $this->attach($key)->assertUnprocessable();
        Storage::disk('r2')->put($key, 'text instead of a receipt');
        $this->attach($key)->assertUnprocessable();
        Storage::disk('r2')->put($key, self::PDF.str_repeat('0', PaymentReceiptFiles::MAX_BYTES));
        $this->attach($key)->assertUnprocessable();
        $this->postJson($this->url('/receipt'), ['upload_key' => $key])->assertUnprocessable();
        $this->assertDatabaseCount('subscription_payment_audit_events', 0);
        $this->assertNull($this->payment->fresh()->receipt_path);
    }

    public function test_voided_payments_are_not_attachable(): void
    {
        $key = $this->ticket();
        $this->payment->forceFill(['voided_at' => now(), 'voided_by' => $this->actor->id])->save();
        $this->attach($key)->assertConflict()->assertJsonPath('code', 'payment_voided');
        $this->postJson($this->url('/receipt-upload'), ['expected_revision' => 1, 'extension' => 'pdf'])
            ->assertConflict()->assertJsonPath('code', 'payment_voided');
    }

    public function test_a_concurrent_operator_correction_after_upload_wins_and_the_unlinked_copy_is_removed(): void
    {
        $key = $this->ticket();
        Storage::disk('r2')->put($key, self::PDF);
        $files = new PaymentReceiptFiles;
        $this->partialMock(PaymentReceiptFiles::class, function (MockInterface $mock) use ($files) {
            $mock->shouldReceive('seal')->once()->andReturnUsing(function ($payment, $actor, $key) use ($files) {
                $path = $files->seal($payment, $actor, $key);
                // Exact ordering boundary: another operator committed while the
                // original request was waiting for object storage.
                $this->patchJson($this->url(''), ['period_start' => '2026-12-02', 'period_end' => '2026-12-31',
                    'tier_at_payment' => '1', 'reason' => 'Correct start', 'expected_revision' => 1])->assertOk();

                return $path;
            });
        });
        $this->attach($key)->assertConflict()->assertJsonPath('code', 'payment_revision_conflict');
        $this->assertCount(0, Storage::disk('r2')->allFiles('receipts'));
        $this->assertNull($this->payment->fresh()->receipt_path);
        $this->assertSame('corrected', SubscriptionPaymentAuditEvent::sole()->action);
    }

    public function test_two_competing_receipts_preserve_only_the_winner_and_one_audit_revision(): void
    {
        $firstKey = $this->ticket();
        $secondKey = $this->ticket();
        $disk = Storage::disk('r2');
        $disk->put($firstKey, self::PDF.'first');
        $disk->put($secondKey, self::PDF.'second');
        $files = new PaymentReceiptFiles;
        $this->partialMock(PaymentReceiptFiles::class, function (MockInterface $mock) use ($files, $secondKey) {
            $mock->shouldReceive('seal')->once()->andReturnUsing(function ($payment, $actor, $key) use ($files, $secondKey) {
                $path = $files->seal($payment, $actor, $key);
                app()->instance(PaymentReceiptFiles::class, $files);
                $this->attach($secondKey)->assertOk();

                return $path;
            });
        });
        $this->attach($firstKey)->assertConflict();
        $final = $this->payment->fresh()->receipt_path;
        $this->assertSame(self::PDF.'second', $disk->get($final));
        $this->assertSame([$final], $disk->allFiles('receipts'));
        $this->assertDatabaseCount('subscription_payments', 1);
        $this->assertDatabaseCount('subscription_payment_audit_events', 1);
    }

    public function test_a_scoped_upload_for_one_payment_is_not_accepted_on_another_payment_in_the_same_org(): void
    {
        $key = $this->ticket();
        $second = $this->org->subscriptionPayments()->create([
            'period_start' => '2027-01-01', 'period_end' => '2027-01-31', 'tier_at_payment' => '1',
        ]);
        $this->postJson($this->url('/receipt', $this->org, $second),
            ['expected_revision' => 1, 'upload_key' => $key])->assertForbidden();
        $this->assertDatabaseCount('subscription_payment_audit_events', 0);
        $this->assertNull($second->fresh()->receipt_path);
    }

    public function test_audit_schema_upgrade_preserves_history_and_refuses_downgrade_after_a_receipt_event(): void
    {
        $migration = require database_path('migrations/2026_12_12_000002_allow_receipt_attachment_audit_events.php');
        $migration->down();
        $this->patchJson($this->url(''), ['period_start' => '2026-12-02', 'period_end' => '2026-12-31',
            'tier_at_payment' => '1', 'reason' => 'Correct historical date', 'expected_revision' => 1])->assertOk();
        $prior = DB::table('subscription_payment_audit_events')->first();
        $migration->up();
        $this->assertEquals($prior, DB::table('subscription_payment_audit_events')->first());
        $key = $this->postJson($this->url('/receipt-upload'), ['expected_revision' => 2, 'extension' => 'pdf'])->assertOk()->json('upload_key');
        Storage::disk('r2')->put($key, self::PDF);
        $this->attach($key, 2)->assertOk();
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_expired_stage_cleanup_never_touches_final_receipts_or_fresh_uploads(): void
    {
        $disk = Storage::disk('r2');
        $old = now('UTC')->subDays(3)->toDateString();
        $young = now('UTC')->subDay()->toDateString();
        $file = "/{$this->org->id}/{$this->payment->id}/{$this->actor->id}/fixture.pdf";
        foreach (["receipt-uploads/$old", "receipt-uploads/$young", "receipts/{$this->org->id}", 'unrelated'] as $prefix) {
            $disk->put($prefix.$file, self::PDF);
        }
        $this->artisan('receipts:prune-uploads')->assertSuccessful();
        $disk->assertMissing("receipt-uploads/$old".$file);
        foreach (["receipt-uploads/$young", "receipts/{$this->org->id}", 'unrelated'] as $prefix) {
            $disk->assertExists($prefix.$file);
        }
    }
}
