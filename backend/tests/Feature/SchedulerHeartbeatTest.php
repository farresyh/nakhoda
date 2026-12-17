<?php

namespace Tests\Feature;

use App\Support\SchedulerHeartbeat as Beat;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Tests\TestCase;

final class SchedulerHeartbeatTest extends TestCase
{
    private string $directory;

    private string $token;

    private const URL = '/api/ops/scheduler-health';

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/nakhoda-heartbeat-test-'.bin2hex(random_bytes(12));
        $this->token = bin2hex(random_bytes(32));
        config(['scheduler_monitor.directory' => $this->directory, 'scheduler_monitor.token' => $this->token,
            'billing.paid_subscription_expiry_enabled' => true]);
        $this->travelTo(Carbon::parse('2026-12-17 12:01:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function events(): array
    {
        $schedule = new Schedule;
        ScheduleFacade::swap($schedule);
        require base_path('routes/console.php');

        return $schedule->events();
    }

    private function probe()
    {
        return $this->getJson(self::URL, ['Authorization' => 'Bearer '.$this->token]);
    }

    public function test_disabled_or_misconfigured_has_no_extra_event_or_writes_and_cannot_be_probed(): void
    {
        foreach (['', 'too-short', null] as $token) {
            config(['scheduler_monitor.token' => $token]);
            app(Beat::class)->completed(Beat::TICK);
            $this->assertDirectoryDoesNotExist($this->directory);
            $this->assertFalse(collect($this->events())->contains(fn ($e) => $e->description === 'ops:scheduler-heartbeat'));
            $this->probe()->assertNotFound()->assertExactJson(['message' => 'Not found.']);
        }
    }

    public function test_probe_is_authenticated_and_all_outcomes_bypass_caches(): void
    {
        foreach ([null, 'Bearer nope', 'Bearer '.$this->token.'x'] as $header) {
            $response = $this->getJson(self::URL, $header === null ? [] : ['Authorization' => $header]);
            $response->assertNotFound()->assertExactJson(['message' => 'Not found.']);
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
        $response = $this->probe();
        $response->assertServiceUnavailable()->assertJsonPath('healthy', false)
            ->assertExactJson(['healthy' => false, 'lanes' => ['scheduler' => 'stale', 'renewals' => 'stale', 'paid_expiry' => 'stale']]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_only_successful_command_completion_refreshes_each_required_lane(): void
    {
        $events = collect($this->events());
        $renewals = $events->first(fn ($e) => str_contains($e->command ?? '', 'platform:apply-subscription-periods'));
        $expiry = $events->first(fn ($e) => str_contains($e->command ?? '', 'platform:reconcile-paid-subscriptions'));
        $tick = $events->last();
        $this->assertSame('ops:scheduler-heartbeat', $tick->description);
        $tick->run($this->app);
        $renewals->finish($this->app, 1);
        $expiry->finish($this->app, 0);
        $this->probe()->assertServiceUnavailable()->assertJsonPath('lanes.scheduler', 'ok')
            ->assertJsonPath('lanes.renewals', 'stale')->assertJsonPath('lanes.paid_expiry', 'ok');
        $renewals->finish($this->app, 0);
        $response = $this->probe()->assertOk()->assertJsonPath('healthy', true);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->travel(179)->seconds();
        $this->probe()->assertOk();
        $this->travel(1)->second();
        $tick->run($this->app);
        $expiry->finish($this->app, 0);
        // An overlap-skipped command neither ran nor succeeded.
        $this->assertTrue($renewals->mutex->create($renewals));
        $renewals->run($this->app);
        $this->probe()->assertServiceUnavailable()->assertJsonPath('lanes.renewals', 'stale')
            ->assertJsonPath('lanes.scheduler', 'ok')->assertJsonPath('lanes.paid_expiry', 'ok');
    }

    public function test_disabled_paid_expiry_is_not_a_required_lane_but_renewals_still_are(): void
    {
        config(['billing.paid_subscription_expiry_enabled' => false, 'billing.service_period_enrollment' => false]);
        $this->assertFalse(collect($this->events())->contains(fn ($e) => str_contains($e->command ?? '', 'platform:reconcile-paid-subscriptions')));
        $beat = app(Beat::class);
        $beat->completed(Beat::TICK);
        $this->probe()->assertServiceUnavailable()->assertJsonPath('lanes.paid_expiry', 'disabled');
        $beat->completed(Beat::RENEWALS);
        $this->probe()->assertOk()->assertJsonPath('lanes.paid_expiry', 'disabled');
    }

    public function test_missing_corrupt_future_or_unwritable_markers_fail_closed_for_monitor_only(): void
    {
        mkdir($this->directory);
        $beat = app(Beat::class);
        $path = $this->directory.'/scheduler.ok';
        file_put_contents($path, 'not a timestamp');
        $this->probe()->assertServiceUnavailable()->assertJsonPath('lanes.scheduler', 'stale');
        unlink($path);
        touch($path, now()->getTimestamp() + 1000);
        $this->probe()->assertServiceUnavailable()->assertJsonPath('lanes.scheduler', 'stale');
        config(['scheduler_monitor.directory' => $path.'/not-a-dir']);
        $beat->completed(Beat::RENEWALS);
        $this->probe()->assertServiceUnavailable()->assertJsonPath('lanes.renewals', 'stale');
    }
}
