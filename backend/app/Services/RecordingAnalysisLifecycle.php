<?php

namespace App\Services;

use App\Jobs\TranscribeRecordingAnalysis;
use App\Models\Organization;
use App\Models\RecordingAnalysis;
use App\Models\Scopes\OrganizationScope;
use App\Models\User;
use App\Support\RecordingProcessingPolicy as Policy;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** ADR-091: the recording lifecycle's database ownership boundary. */
class RecordingAnalysisLifecycle
{
    /** @return array{0: RecordingAnalysis, 1: bool} */
    public function confirmUpload(User $agent, array $data, Closure $enforceQuota): array
    {
        [$recording, $created] = DB::transaction(function () use ($agent, $data, $enforceQuota) {
            // Quota is organization-wide. Keep the check and winning insert in
            // one short critical section; never hold this lock during I/O.
            Organization::query()->whereKey($agent->organization_id)->lockForUpdate()->firstOrFail();
            $hash = hash('sha256', $data['object_key']);
            $existing = RecordingAnalysis::query()
                ->where('organization_id', $agent->organization_id)->where('agent_id', $agent->id)
                ->where(function ($query) use ($hash, $data) {
                    $query->where('upload_key_hash', $hash)->orWhere('object_key', $data['object_key']);
                })->oldest('id')->first();

            if ($existing) {
                return [$existing, false];
            }

            $enforceQuota();

            return [RecordingAnalysis::create([
                'organization_id' => $agent->organization_id,
                'agent_id' => $agent->id,
                'label' => $data['label'] ?? null,
                'object_key' => $data['object_key'],
                'upload_key_hash' => $hash,
                'duration_seconds' => $data['duration_seconds'] ?? null,
                'status' => 'uploaded', 'analysis_version' => 0,
                'processing_token' => (string) Str::uuid(),
                'processing_expires_at' => now()->addSeconds(Policy::QUEUED_SECONDS),
            ]), true];
        }, 3);

        // A replay never dispatches. The persisted queued state is the recovery
        // cursor if the process dies after commit but before dispatch.
        if ($created) {
            try {
                TranscribeRecordingAnalysis::dispatch($recording)->afterCommit();
            } catch (Throwable $exception) {
                $this->forRecord($recording)->where('status', 'uploaded')
                    ->where('processing_token', $recording->processing_token)->update([
                        'status' => 'failed', 'processing_expires_at' => null,
                        'error_message' => 'The recording could not be queued. Please upload again.',
                    ]);
                $this->cleanupAudio($recording);
                Log::warning('Recording dispatch failed', ['recording_id' => $recording->id, 'exception_class' => $exception::class]);
                abort(503, 'The recording could not be queued. Please try again.');
            }
        }

        return [$recording, $created];
    }

    private function forRecord(RecordingAnalysis $recording): Builder
    {
        // Jobs/sweeps have no authenticated tenant. Use the persisted identity
        // explicitly rather than silently relying on an optional auth scope.
        return RecordingAnalysis::withoutGlobalScope(OrganizationScope::class)
            ->whereKey($recording->id)->where('organization_id', $recording->organization_id)
            ->where('agent_id', $recording->agent_id);
    }

    public function claimTranscription(RecordingAnalysis $recording, string $token): ?RecordingAnalysis
    {
        $claimed = $this->forRecord($recording)->where('status', 'uploaded')->where('processing_token', $token)
            ->whereNotNull('object_key')->where('processing_expires_at', '>', now())->update([
                'status' => 'transcribing', 'processing_expires_at' => now()->addSeconds(Policy::LEASE_SECONDS),
                'error_message' => null,
            ]);

        return $claimed === 1 ? $this->forRecord($recording)->first() : null;
    }

    private function active(RecordingAnalysis $recording, string $status, string $token): Builder
    {
        return $this->forRecord($recording)->where('status', $status)->where('processing_token', $token)
            ->where('processing_expires_at', '>', now());
    }

    public function startAnalysis(RecordingAnalysis $recording, string $token, int $expectedVersion): RecordingAnalysis
    {
        $claimed = $this->forRecord($recording)->where('status', 'ready_for_review')
            ->where('analysis_version', $expectedVersion)->update([
                'status' => 'analyzing', 'processing_token' => $token,
                'processing_expires_at' => now()->addSeconds(Policy::ANALYSIS_SECONDS),
                'analysis_version' => $expectedVersion + 1, 'error_message' => null,
            ]);
        abort_unless($claimed === 1, 409, 'This recording has changed or analysis is already running. Refresh before trying again.');

        return $this->forRecord($recording)->firstOrFail();
    }

    public function editTranscript(RecordingAnalysis $recording, array $data): RecordingAnalysis
    {
        $updated = $this->forRecord($recording)->where('status', 'ready_for_review')
            ->where('analysis_version', $recording->analysis_version)->update($data);
        abort_unless($updated === 1, 409, 'This recording has changed. Refresh before editing.');

        return $this->forRecord($recording)->firstOrFail();
    }

    public function finishTranscription(RecordingAnalysis $recording, string $token, string $transcript): bool
    {
        $updated = $this->active($recording, 'transcribing', $token)->update([
            'status' => 'ready_for_review', 'transcript' => $transcript,
            'processing_expires_at' => null, 'error_message' => null,
        ]);
        if ($updated === 1) {
            $this->cleanupAudio($recording);
        }

        return $updated === 1;
    }

    public function finishAnalysis(RecordingAnalysis $recording, string $token, int $version, array $data): RecordingAnalysis
    {
        if (! empty($data['analysis_error'])) {
            $update = ['status' => 'ready_for_review', 'error_message' => $data['analysis_error']];
        } else {
            $update = [
                'status' => 'completed', 'analysis_summary' => $data['analysis_summary'],
                'analysis_moments' => json_encode($data['analysis_moments'], JSON_THROW_ON_ERROR),
                'error_message' => null,
            ];
            if (! empty($data['transcript'])) {
                $update['transcript'] = $data['transcript'];
            }
        }
        $updated = $this->active($recording, 'analyzing', $token)->where('analysis_version', $version)
            ->update([...$update, 'processing_expires_at' => null]);
        if ($updated !== 1) {
            $settled = $this->forRecord($recording)->where('processing_token', $token)
                ->where('analysis_version', $version)->whereNull('processing_expires_at')
                ->where(function ($query) use ($data) {
                    $query->where('status', 'completed');
                    if (! empty($data['analysis_error'])) {
                        $query->orWhere('status', 'ready_for_review');
                    }
                })->first();
            abort_unless($settled, 409, 'This analysis attempt is no longer active. Refresh the recording.');

            return $settled;
        }

        return $this->forRecord($recording)->firstOrFail();
    }

    public function failTranscription(RecordingAnalysis $recording, string $token): void
    {
        $updated = $this->active($recording, 'transcribing', $token)->update([
            'status' => 'failed', 'processing_expires_at' => null,
            'error_message' => 'Transcription failed or its outcome is uncertain. Please upload again; it has not been retried automatically.',
        ]);
        if ($updated === 1) {
            $this->cleanupAudio($recording);
        }
    }

    public function audioDisk(int $timeout = 30): FilesystemAdapter
    {
        $disk = Storage::disk('r2');
        if ($disk instanceof AwsS3V3Adapter) {
            // Per-recording I/O bounds; do not change other R2 consumers' config.
            return Storage::build(array_replace(config('filesystems.disks.r2'), [
                'http' => ['connect_timeout' => min(10, $timeout), 'timeout' => $timeout, 'read_timeout' => $timeout],
            ]));
        }

        return $disk;
    }

    public function cleanupAudio(RecordingAnalysis $recording, int $timeout = 30): bool
    {
        $current = $this->forRecord($recording)->first();
        if (! $current || ! $current->object_key) {
            return true;
        }
        if (in_array($current->status, ['uploaded', 'transcribing'], true)) {
            return false;
        }
        try {
            if (! $this->audioDisk($timeout)->delete($current->object_key)) {
                $this->deferCleanup($current);
                Log::warning('Recording audio cleanup pending', ['recording_id' => $current->id, 'error_code' => 'delete_not_confirmed']);

                return false;
            }
            $this->forRecord($current)->where('object_key', $current->object_key)
                ->whereNotIn('status', ['uploaded', 'transcribing'])->update(['object_key' => null, 'audio_cleanup_after' => null]);

            return true;
        } catch (Throwable $exception) {
            $this->deferCleanup($current);
            Log::warning('Recording audio cleanup pending', ['recording_id' => $current->id, 'exception_class' => $exception::class]);

            return false;
        }
    }

    private function deferCleanup(RecordingAnalysis $recording): void
    {
        try {
            $this->forRecord($recording)->where('object_key', $recording->object_key)
                ->whereNotIn('status', ['uploaded', 'transcribing'])->update([
                    'audio_cleanup_after' => now()->addSeconds(Policy::CLEANUP_RETRY_SECONDS),
                ]);
        } catch (Throwable $exception) {
            // Cleanup/its retry metadata must not undo a persisted transcript.
            Log::warning('Recording cleanup scheduling pending', ['recording_id' => $recording->id, 'exception_class' => $exception::class]);
        }
    }

    /** @return array{recovered: int, cleaned: int} */
    public function reconcile(): array
    {
        // Intentional cross-org operational discovery, followed by per-row
        // explicit org/agent fencing. No content/secret leaves this command.
        $expired = RecordingAnalysis::withoutGlobalScope(OrganizationScope::class)
            ->whereNotNull('processing_token')->where('processing_expires_at', '<=', now())
            ->whereIn('status', ['uploaded', 'transcribing', 'analyzing'])
            ->orderBy('processing_expires_at')->limit(100)->get();
        $recovered = 0;
        foreach ($expired as $recording) {
            $analysis = $recording->status === 'analyzing';
            $recovered += $this->forRecord($recording)->where('status', $recording->status)
                ->where('processing_token', $recording->processing_token)
                ->where('analysis_version', $recording->analysis_version)
                ->where('processing_expires_at', '<=', now())->update([
                    'status' => $analysis ? 'ready_for_review' : 'failed', 'processing_expires_at' => null,
                    'error_message' => $analysis
                        ? 'The previous analysis outcome is uncertain. Review the recording before deliberately trying again; it has not been regenerated automatically.'
                        : 'Recording processing expired or its outcome is uncertain. It has not been retried automatically. Please upload again.',
                ]);
        }
        $cleanup = RecordingAnalysis::withoutGlobalScope(OrganizationScope::class)
            ->whereNotNull('processing_token')->whereNotNull('object_key')
            ->where(fn ($query) => $query->whereNull('audio_cleanup_after')->orWhere('audio_cleanup_after', '<=', now()))
            ->whereIn('status', ['ready_for_review', 'analyzing', 'completed', 'failed'])
            // Explicit NULL-first ordering keeps unattempted audio ahead of a saturated retry backlog on every database.
            ->orderByRaw('CASE WHEN audio_cleanup_after IS NULL THEN 0 ELSE 1 END')
            ->orderBy('audio_cleanup_after')->orderBy('id')->limit(100)->get();
        $cleaned = 0;
        $cleanupDeadline = microtime(true) + 20;
        foreach ($cleanup as $recording) {
            $remaining = (int) floor($cleanupDeadline - microtime(true));
            if ($remaining < 1) {
                break;
            }
            $cleaned += $this->cleanupAudio($recording, min(5, $remaining)) ? 1 : 0;
        }

        return ['recovered' => $recovered, 'cleaned' => $cleaned];
    }

    public function deleteRecording(RecordingAnalysis $recording): void
    {
        $current = $this->forRecord($recording)->firstOrFail();
        abort_if(in_array($current->status, ['uploaded', 'transcribing', 'analyzing'], true), 409,
            'This recording is being processed. Wait for processing or recovery before deleting it.');
        abort_unless($this->cleanupAudio($current), 503, 'Audio cleanup could not be confirmed. The recording has been retained; please try again.');
        $deleted = $this->forRecord($current)->where('status', $current->status)
            ->where('analysis_version', $current->analysis_version)->delete();
        abort_unless($deleted === 1, 409, 'This recording changed while deleting. Refresh before trying again.');
    }
}
