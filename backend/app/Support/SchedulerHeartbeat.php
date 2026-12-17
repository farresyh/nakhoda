<?php

namespace App\Support;

use App\Services\PaidSubscriptionAccess;
use Throwable;

/**
 * Pull-based monitoring: scheduled jobs never call a remote service and have
 * no dependency on the observer. Each empty marker's mtime is its last success.
 */
final class SchedulerHeartbeat
{
    public const TICK = 'scheduler';

    public const RENEWALS = 'renewals';

    public const EXPIRY = 'paid_expiry';

    public const STALE_AFTER_SECONDS = 180;

    public function enabled(): bool
    {
        $token = config('scheduler_monitor.token');

        return is_string($token) && preg_match('/\A[0-9a-f]{64}\z/', $token) === 1;
    }

    public function authorized(?string $header): bool
    {
        return $this->enabled() && is_string($header)
            && hash_equals('Bearer '.config('scheduler_monitor.token'), $header);
    }

    public function completed(string $lane): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            $directory = config('scheduler_monitor.directory');
            if (! is_dir($directory) && ! @mkdir($directory, 0750, true) && ! is_dir($directory)) {
                return;
            }

            // touch updates mtime in one filesystem operation; no partially written payload.
            $path = $directory.'/'.$lane.'.ok';
            if (! is_link($path)) {
                @touch($path, now()->getTimestamp());
            }
        } catch (Throwable) {
            // Fail open for the scheduler, fail closed for monitoring when the marker ages out.
            // Reporting through remote logging here would put network I/O back in the job.
        }
    }

    /** No IDs, timestamps, customer data, URLs, credentials, or worker output leave the host. */
    public function lanes(): array
    {
        $now = now()->getTimestamp();

        return [
            self::TICK => $this->state(self::TICK, $now),
            self::RENEWALS => $this->state(self::RENEWALS, $now),
            self::EXPIRY => PaidSubscriptionAccess::enabled() ? $this->state(self::EXPIRY, $now) : 'disabled',
        ];
    }

    private function state(string $lane, int $now): string
    {
        $path = config('scheduler_monitor.directory').'/'.$lane.'.ok';
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['size'] !== 0) {
            return 'stale';
        }
        $age = $now - $stat['mtime'];

        return $age >= 0 && $age < self::STALE_AFTER_SECONDS ? 'ok' : 'stale';
    }
}
