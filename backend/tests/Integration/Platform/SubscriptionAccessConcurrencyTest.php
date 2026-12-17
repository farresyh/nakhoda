<?php

namespace Tests\Integration\Platform;

use App\Models\Organization;
use App\Models\PaidSubscriptionAccessEvent;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\SubscriptionPeriodEntitlements;
use App\Services\SubscriptionService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/** Real committed PostgreSQL sessions, deliberately not wrapped in RefreshDatabase. */
final class SubscriptionAccessConcurrencyTest extends TestCase
{
    private const SESSION = 'console_payment_session';

    protected function setUp(): void
    {
        $this->assertDisposableEnvironment();
        parent::setUp();

        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
        $this->assertSame('nakhoda_console_test', DB::selectOne('select current_database() as name')->name);
        Http::preventStrayRequests();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->travelTo(Carbon::parse('2026-12-13 16:00:00 UTC'));
    }

    public function test_a_payment_committed_after_candidate_read_wins_and_the_unpaid_row_is_locked(): void
    {
        $reader = DB::connection();
        config(['database.connections.'.self::SESSION => [...$reader->getConfig(), 'name' => self::SESSION]]);
        $writer = DB::connection(self::SESSION);
        $this->assertSame('nakhoda_console_test', $writer->selectOne('select current_database() as name')->name);
        $this->assertNotSame($reader->selectOne('select pg_backend_pid() as pid')->pid, $writer->selectOne('select pg_backend_pid() as pid')->pid);
        // A faulty change must fail, not hang on the writer from a synchronous test hook.
        $writer->statement("set lock_timeout = '2s'");

        $admin = $paid = $unpaid = null;

        try {
            $admin = User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active']);
            $candidate = ['status' => 'active', 'subscription_status' => 'trial', 'trial_ends_at' => now()->subSecond()];
            $paid = Organization::factory()->create($candidate);
            $unpaid = Organization::factory()->create($candidate);
            $paidAfterRead = $lockObserved = false;

            Organization::retrieved(function (Organization $seen) use ($paid, $admin, $reader, $writer, &$paidAfterRead): void {
                if ($seen->id !== $paid->id || $paidAfterRead) {
                    return;
                }

                // First hydration of this candidate by the real command. Pause
                // it here while the independent writer records and commits.
                $paidAfterRead = true;
                DB::setDefaultConnection(self::SESSION);
                try {
                    app(SubscriptionService::class)->recordPayment(Organization::findOrFail($seen->id), [
                        'period_start' => '2026-12-13',
                        'period_end' => '2027-01-12',
                        'tier_at_payment' => '2',
                    ], $admin->id);
                    $this->assertSame(0, $writer->transactionLevel());
                } finally {
                    DB::setDefaultConnection($reader->getName());
                }
            });

            Organization::updating(function (Organization $updated) use ($unpaid, $writer, &$lockObserved): void {
                if ($updated->id !== $unpaid->id) {
                    return;
                }

                try {
                    $writer->transaction(fn () => $writer->table('organizations')->where('id', $updated->id)->lock('for update nowait')->first());
                } catch (QueryException $e) {
                    // SQLSTATE lock_not_available: expiry already holds the
                    // same organization row lock that payment writers require.
                    $this->assertSame('55P03', $e->errorInfo[0] ?? null);
                    $lockObserved = true;
                }
            });

            $this->artisan('platform:expire-trials')
                ->doesntExpectOutputToContain("Suspended (trial expired, no payment recorded): {$paid->name}")
                ->expectsOutputToContain("Suspended (trial expired, no payment recorded): {$unpaid->name}")
                ->assertSuccessful();

            $this->assertTrue($paidAfterRead, 'The payment must commit after the candidate read.');
            $this->assertTrue($lockObserved, 'Expiry must hold the organization lock before writing.');
            $this->assertSame('active', $paid->fresh()->status);
            $this->assertSame('active', $paid->fresh()->subscription_status);
            $this->assertSame(1, $paid->subscriptionPayments()->count());
            $this->assertSame('inactive', $unpaid->fresh()->status);
            $this->assertSame('overdue', $unpaid->fresh()->subscription_status);
        } finally {
            $paid?->delete();
            $unpaid?->delete();
            $admin?->delete();
            DB::purge(self::SESSION);
        }
    }

    public function test_paid_sweep_rechecks_a_new_payment_and_operator_choices_after_candidate_read(): void
    {
        config(['billing.paid_subscription_expiry_enabled' => true]);
        $this->travelTo(Carbon::parse('2026-12-12 16:00:00 UTC'));
        $reader = DB::connection();
        config(['database.connections.'.self::SESSION => [...$reader->getConfig(), 'name' => self::SESSION]]);
        $writer = DB::connection(self::SESSION);
        $this->assertSame('nakhoda_console_test', $writer->selectOne('select current_database() as name')->name);
        $this->assertNotSame($reader->selectOne('select pg_backend_pid() as pid')->pid, $writer->selectOne('select pg_backend_pid() as pid')->pid);
        $writer->statement("set lock_timeout = '2s'");

        $admin = null;
        $fixtures = [];
        try {
            $admin = User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active']);
            foreach (['paid', 'renewal_taken_over', 'manual_restore', 'untouched'] as $key) {
                $org = $fixtures[$key] = Organization::factory()->create(['status' => 'active', 'subscription_status' => 'active']);
                $org->subscriptionPayments()->create([
                    'period_start' => '2026-12-01', 'period_end' => '2026-12-12', 'tier_at_payment' => '1',
                ]);
            }
            $service = app(SubscriptionService::class);
            $owned = $fixtures['renewal_taken_over'];
            $this->assertSame('suspend', $service->reconcilePaidAccess($owned->id));
            $currentPeriod = ['period_start' => '2026-12-14', 'period_end' => '2027-01-12', 'tier_at_payment' => '1'];
            $service->recordPayment($owned, $currentPeriod, $admin->id);
            $this->assertSame('inactive', $owned->fresh()->status);
            $this->travelTo(Carbon::parse('2026-12-13 16:00:00 UTC'));

            $writerCommitted = false;
            DB::listen(function (QueryExecuted $query) use (
                $fixtures, $reader, $writer, $currentPeriod, $admin, $service, &$writerCommitted,
            ): void {
                if ($writerCommitted || $query->connection !== $reader || ! str_contains($query->sql, 'SELECT id, access_action FROM classified')) {
                    return;
                }
                // These normal operator transitions commit on another
                // PostgreSQL session after the stale scan, before row recheck.
                $writerCommitted = true;
                DB::setDefaultConnection(self::SESSION);
                try {
                    $service->recordPayment(Organization::findOrFail($fixtures['paid']->id), $currentPeriod, $admin->id);
                    $service->setManualAccess(Organization::findOrFail($fixtures['renewal_taken_over']->id), false, $admin->id);
                    $service->setManualAccess(Organization::findOrFail($fixtures['manual_restore']->id), true, $admin->id);
                    $this->assertSame(0, $writer->transactionLevel());
                } finally {
                    DB::setDefaultConnection($reader->getName());
                }
            });

            $this->artisan('platform:reconcile-paid-subscriptions', ['--apply' => true])
                ->expectsOutput('Applied: suspended 1, restored 0, skipped 3.')
                ->assertSuccessful();

            $this->assertTrue($writerCommitted);
            $this->assertSame('active', $fixtures['paid']->fresh()->status);
            $this->assertSame('inactive', $owned->fresh()->status);
            $this->assertSame('active', $fixtures['manual_restore']->fresh()->status);
            $this->assertSame('inactive', $fixtures['untouched']->fresh()->status);
            $this->assertSame([
                PaidSubscriptionAccessEvent::EXPIRED,
                PaidSubscriptionAccessEvent::MANUAL_SUSPENDED,
            ], PaidSubscriptionAccessEvent::query()->where('organization_id', $owned->id)->orderBy('id')->pluck('action')->all());
            $this->assertSame(PaidSubscriptionAccessEvent::MANUAL_RESTORED, PaidSubscriptionAccessEvent::query()
                ->where('organization_id', $fixtures['manual_restore']->id)->sole()->action);
            $this->assertFalse(PaidSubscriptionAccessEvent::query()->where('organization_id', $fixtures['paid']->id)->exists());
        } finally {
            $ids = array_map(fn (Organization $org) => $org->id, $fixtures);
            DB::table('paid_subscription_access_events')->whereIn('organization_id', $ids)->delete();
            foreach ($fixtures as $org) {
                $org->delete();
            }
            $admin?->delete();
            DB::purge(self::SESSION);
        }
    }

    public function test_a_busy_subscription_is_skipped_without_losing_the_next_tick(): void
    {
        config(['billing.paid_subscription_expiry_enabled' => true]);
        $reader = DB::connection();
        config(['database.connections.'.self::SESSION => [...$reader->getConfig(), 'name' => self::SESSION]]);
        $writer = DB::connection(self::SESSION);
        $this->assertSame('nakhoda_console_test', $writer->selectOne('select current_database() as name')->name);
        $reader->statement("set lock_timeout = '2s'");

        $org = Organization::factory()->create(['status' => 'active', 'subscription_status' => 'active']);
        $org->subscriptionPayments()->create([
            'period_start' => '2026-12-01', 'period_end' => '2026-12-12', 'tier_at_payment' => '1',
        ]);
        try {
            $writer->beginTransaction();
            $this->assertNotNull($writer->table('organizations')->where('id', $org->id)->lockForUpdate()->first());

            $this->artisan('platform:reconcile-paid-subscriptions', ['--apply' => true])
                ->expectsOutput('Applied: suspended 0, restored 0, skipped 1.')->assertSuccessful();
            $this->assertSame('active', $org->fresh()->status);
            $writer->commit();

            $this->artisan('platform:reconcile-paid-subscriptions', ['--apply' => true])
                ->expectsOutput('Applied: suspended 1, restored 0, skipped 0.')->assertSuccessful();
            $this->assertSame('inactive', $org->fresh()->status);
        } finally {
            if ($writer->transactionLevel() > 0) {
                $writer->rollBack();
            }
            DB::table('paid_subscription_access_events')->where('organization_id', $org->id)->delete();
            $org->delete();
            DB::purge(self::SESSION);
        }
    }

    public function test_additive_paid_access_migration_fails_closed_when_parent_is_busy_and_retries_cleanly(): void
    {
        $reader = DB::connection();
        config(['database.connections.'.self::SESSION => [...$reader->getConfig(), 'name' => self::SESSION]]);
        $writer = DB::connection(self::SESSION);
        $this->assertSame('nakhoda_console_test', $writer->selectOne('select current_database() as name')->name);
        $org = Organization::factory()->create(['status' => 'active', 'subscription_status' => 'active']);
        $payment = $org->subscriptionPayments()->create([
            'period_start' => '2026-12-01', 'period_end' => '2026-12-12', 'tier_at_payment' => '1',
        ]);
        $organizationBefore = $org->fresh()->getRawOriginal();
        $paymentBefore = $payment->fresh()->getRawOriginal();
        $table = 'paid_subscription_access_events';
        $migration = require database_path('migrations/2026_12_13_000002_create_paid_subscription_access_events.php');

        try {
            // Match the transaction Laravel's PostgreSQL migrator supplies.
            $reader->transaction(fn () => $migration->down());
            $this->assertFalse(Schema::hasTable($table));
            $writer->beginTransaction();
            // An ordinary concurrent update takes this parent-table lock.
            $writer->statement('LOCK TABLE organizations IN ROW EXCLUSIVE MODE');
            $reader->statement("SET statement_timeout = '8s'");
            try {
                $reader->transaction(fn () => $migration->up());
                $this->fail('A busy parent must stop the migration at the lock timeout.');
            } catch (QueryException $e) {
                $this->assertSame('55P03', $e->errorInfo[0] ?? null);
            }

            $this->assertFalse(Schema::hasTable($table), 'A failed migration must not leave a partial schema.');
            $writer->commit();
            $reader->transaction(fn () => $migration->up());
            $this->assertTrue(Schema::hasTable($table));
            $this->assertDatabaseCount($table, 0);
            $this->assertSame($organizationBefore, $org->fresh()->getRawOriginal());
            $this->assertSame($paymentBefore, $payment->fresh()->getRawOriginal());
        } finally {
            if ($writer->transactionLevel() > 0) {
                $writer->rollBack();
            }
            $reader->statement('RESET statement_timeout');
            if (! Schema::hasTable($table)) {
                $reader->transaction(fn () => $migration->up());
            }
            $payment->delete();
            $org->delete();
            DB::purge(self::SESSION);
        }
    }

    public function test_due_tier_skips_a_locked_agency_then_observes_the_operators_committed_reschedule(): void
    {
        config(['billing.service_period_enrollment' => true]);
        $reader = DB::connection();
        config(['database.connections.'.self::SESSION => [...$reader->getConfig(), 'name' => self::SESSION]]);
        $writer = DB::connection(self::SESSION);
        $this->assertNotSame($reader->selectOne('select pg_backend_pid() as pid')->pid, $writer->selectOne('select pg_backend_pid() as pid')->pid);
        $reader->statement("set lock_timeout = '2s'");
        $admin = User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active']);
        $org = Organization::factory()->create(['subscription_status' => 'active', 'status' => 'active']);
        try {
            $service = app(SubscriptionService::class);
            $service->recordPayment($org, ['period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'tier_at_payment' => 'custom'], $admin->id);
            $next = $service->recordPayment($org, ['period_start' => '2027-01-01', 'period_end' => '2027-01-31', 'tier_at_payment' => '1'], $admin->id);
            $this->travelTo(Carbon::parse('2027-01-01 00:00:00 UTC'));
            $candidate = app(SubscriptionPeriodEntitlements::class)->due(100);
            $this->assertContains($next->id, array_column($candidate, 'id'));
            $writer->beginTransaction();
            DB::setDefaultConnection(self::SESSION);
            try {
                $service->correctPayment(Organization::findOrFail($org->id), SubscriptionPayment::findOrFail($next->id), [
                    'period_start' => '2027-02-01', 'period_end' => '2027-02-28', 'tier_at_payment' => '2',
                    'expected_revision' => 1, 'reason' => 'Synthetic operator reschedule',
                ], $admin->id);
            } finally {
                DB::setDefaultConnection($reader->getName());
            }
            $this->assertNull($service->applyDuePeriod($org->id, $next->id), 'Busy agency is skipped without blocking.');
            $writer->commit();
            $this->assertNull($service->applyDuePeriod($org->id, $next->id), 'A stale candidate must not apply the original tier.');
            $this->assertSame('custom', $org->fresh()->tier);
            $this->travelTo(Carbon::parse('2027-02-01 00:00:00 UTC'));
            $this->assertSame('applied', $service->applyDuePeriod($org->id, $next->id));
            $this->assertNull($service->applyDuePeriod($org->id, $next->id));
            $this->assertSame('2', $org->fresh()->tier);
            $this->assertSame(1, $next->fresh()->auditEvents()->count());
        } finally {
            if ($writer->transactionLevel() > 0) {
                $writer->rollBack();
            }
            DB::table('subscription_payment_audit_events')->whereIn('subscription_payment_id', $org->subscriptionPayments()->pluck('id'))->delete();
            $org->delete();
            $admin->delete();
            DB::purge(self::SESSION);
        }
    }

    private function assertDisposableEnvironment(): void
    {
        $env = $_SERVER + getenv();
        $required = [
            'NAKHODA_CONSOLE_INTEGRATION' => '1',
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => '127.0.0.1',
            'DB_DATABASE' => 'nakhoda_console_test',
            'DB_USERNAME' => 'console_test',
            'DB_URL' => '',
        ];
        foreach ($required as $name => $value) {
            if (($env[$name] ?? null) !== $value) {
                throw new RuntimeException('Unsafe console integration environment: '.$name);
            }
        }
        foreach (['DATABASE_URL', 'APP_CONFIG_CACHE', 'OPENAI_API_KEY', 'DEEPSEEK_API_KEY',
            'ELEVENLABS_API_KEY', 'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY'] as $name) {
            if (($env[$name] ?? '') !== '') {
                throw new RuntimeException('Unsafe console integration environment: '.$name);
            }
        }
        $root = dirname(__DIR__, 3);
        foreach (['.env', '.env.testing', 'bootstrap/cache/config.php'] as $path) {
            if (is_file($root.'/'.$path) && filesize($root.'/'.$path) > 0) {
                throw new RuntimeException('Unsafe console integration configuration: '.$path);
            }
        }
    }
}
