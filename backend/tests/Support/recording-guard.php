<?php

/** Fail before Laravel loads dotenv, opens a DB or starts a worker. */
function recordingAssertEnvironment(array $env): void
{
    $required = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql',
        'DB_DATABASE' => 'nakhoda_recording_test', 'NAKHODA_RECORDING_INTEGRATION' => '1',
        'REDIS_PREFIX' => 'nakhoda-recording-audit:'];
    foreach ($required as $name => $value) {
        if (($env[$name] ?? null) !== $value) {
            throw new RuntimeException('Unsafe recording integration environment: '.$name);
        }
    }
    foreach (['DB_HOST' => ['127.0.0.1', 'localhost', 'nakhoda-recording-audit-postgres'],
        'REDIS_HOST' => ['127.0.0.1', 'localhost', 'nakhoda-recording-audit-redis']] as $name => $hosts) {
        if (! in_array($env[$name] ?? '', $hosts, true)) {
            throw new RuntimeException('Unsafe recording integration environment: '.$name);
        }
    }
    foreach (['DB_URL', 'DATABASE_URL', 'REDIS_URL', 'REDIS_PASSWORD', 'ELEVENLABS_API_KEY',
        'OPENAI_API_KEY', 'DEEPSEEK_API_KEY', 'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY',
        'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY'] as $name) {
        if (($env[$name] ?? '') !== '') {
            throw new RuntimeException('Unsafe recording integration environment: '.$name);
        }
    }
}
