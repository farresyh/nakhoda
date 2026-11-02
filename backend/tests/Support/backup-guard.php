<?php

/** Refuse unsafe targets before Laravel can load dotenv or connect. */
function backupAssertEnvironment(array $env): void
{
    foreach (['APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql',
        'DB_DATABASE' => 'nakhoda_backup_test', 'DB_URL' => '', 'NAKHODA_BACKUP_INTEGRATION' => '1'] as $key => $value) {
        if (($env[$key] ?? null) !== $value) {
            throw new RuntimeException('Unsafe backup integration environment: '.$key);
        }
    }

    if (($env['APP_KEY'] ?? '') === '' || ! in_array($env['DB_HOST'] ?? '', ['127.0.0.1', 'localhost'], true)) {
        throw new RuntimeException('Unsafe backup integration environment: key or host');
    }

    foreach (['APP_CONFIG_CACHE', 'DATABASE_URL', 'OPENAI_API_KEY', 'OPENAI_ROLEPLAY_API_KEY',
        'OPENAI_TRANSCRIBE_API_KEY', 'DEEPSEEK_API_KEY', 'ELEVENLABS_API_KEY',
        'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY'] as $key) {
        if (($env[$key] ?? '') !== '') {
            throw new RuntimeException('Unsafe backup integration environment: '.$key);
        }
    }
}

function backupAssertDisposableCheckout(string $root): void
{
    foreach (glob($root.'/.env*') ?: [] as $path) {
        if (is_file($path) && filesize($path) > 0) {
            throw new RuntimeException('Unsafe backup integration checkout');
        }
    }
    if (is_file($root.'/bootstrap/cache/config.php')) {
        throw new RuntimeException('Unsafe backup integration checkout');
    }
}

function backupAssertRuntimeDatabase(PDO $pdo): void
{
    if ($pdo->query('SELECT current_database()')->fetchColumn() !== 'nakhoda_backup_test') {
        throw new RuntimeException('Unsafe backup integration database');
    }
}
