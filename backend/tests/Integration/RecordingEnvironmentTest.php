<?php

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;

final class RecordingEnvironmentTest extends TestCase
{
    public function test_guard_rejects_non_dedicated_targets_before_bootstrap(): void
    {
        require_once __DIR__.'/../Support/recording-guard.php';
        $safe = [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql',
            'DB_DATABASE' => 'nakhoda_recording_test', 'DB_HOST' => 'nakhoda-recording-audit-postgres',
            'REDIS_HOST' => 'nakhoda-recording-audit-redis', 'DB_URL' => '', 'REDIS_URL' => '',
            'ELEVENLABS_API_KEY' => '', 'OPENAI_API_KEY' => '', 'R2_ACCESS_KEY_ID' => '',
            'R2_SECRET_ACCESS_KEY' => '', 'NAKHODA_RECORDING_INTEGRATION' => '1',
            'REDIS_PREFIX' => 'nakhoda-recording-audit:',
        ];
        recordingAssertEnvironment($safe);
        foreach (['APP_ENV' => 'production', 'DB_DATABASE' => 'nakhoda', 'DB_HOST' => 'remote.invalid',
            'REDIS_HOST' => 'remote.invalid', 'DB_URL' => 'pgsql://remote.invalid',
            'ELEVENLABS_API_KEY' => 'not-blank', 'NAKHODA_RECORDING_INTEGRATION' => '0',
            'REDIS_PREFIX' => 'unisolated:'] as $key => $value) {
            try {
                recordingAssertEnvironment([...$safe, $key => $value]);
                $this->fail('Unsafe environment accepted: '.$key);
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('Unsafe recording integration environment', $exception->getMessage());
            }
        }
    }
}
