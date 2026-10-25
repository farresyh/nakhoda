<?php

/**
 * Fail before Laravel loads dotenv or opens a database connection.
 *
 * The chat integration suite is destructive (migrate:fresh on real PostgreSQL),
 * so it only runs against the disposable chat-test database.
 */
function chatAssertEnvironment(array $env): void
{
    $required = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql',
        'DB_DATABASE' => 'nakhoda_chat_test', 'NAKHODA_CHAT_INTEGRATION' => '1'];

    foreach ($required as $name => $value) {
        if (($env[$name] ?? null) !== $value) {
            throw new RuntimeException('Unsafe chat integration environment: '.$name);
        }
    }

    if (($env['APP_KEY'] ?? '') === '') {
        throw new RuntimeException('Unsafe chat integration environment: APP_KEY');
    }

    $allowedHosts = ['127.0.0.1', 'localhost', 'nakhoda-chat-audit-postgres'];
    if (! in_array($env['DB_HOST'] ?? '', $allowedHosts, true)) {
        throw new RuntimeException('Unsafe chat integration environment: DB_HOST');
    }

    foreach (['DB_URL', 'DATABASE_URL', 'OPENAI_API_KEY', 'DEEPSEEK_API_KEY', 'ELEVENLABS_API_KEY',
        'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY'] as $name) {
        if (($env[$name] ?? '') !== '') {
            throw new RuntimeException('Unsafe chat integration environment: '.$name);
        }
    }
}

/** Refuse a real .env file or a cached Laravel config: both can smuggle production targets. */
function chatAssertDisposableCheckout(string $backendRoot): void
{
    $envFile = $backendRoot.'/.env';
    if (is_file($envFile) && filesize($envFile) > 0) {
        throw new RuntimeException('Unsafe chat integration environment: non-empty .env');
    }

    if (is_file($backendRoot.'/bootstrap/cache/config.php')) {
        throw new RuntimeException('Unsafe chat integration environment: cached config');
    }
}

/** The live connection must be the dedicated database, not merely configured to be. */
function chatAssertRuntimeDatabase(PDO $pdo): void
{
    $name = $pdo->query('SELECT current_database()')->fetchColumn();
    if ($name !== 'nakhoda_chat_test') {
        throw new RuntimeException('Unsafe chat integration environment: connected database '.var_export($name, true));
    }
}
