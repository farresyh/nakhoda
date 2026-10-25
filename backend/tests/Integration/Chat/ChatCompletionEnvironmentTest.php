<?php

namespace Tests\Integration\Chat;

use PHPUnit\Framework\TestCase;

/**
 * Guard coverage for the opt-in chat PostgreSQL integration suite (ADR-092/093
 * follow-up). The guard must refuse any target that is not the disposable
 * chat-test database, before Laravel or the database is touched.
 */
final class ChatCompletionEnvironmentTest extends TestCase
{
    public function test_guard_rejects_non_dedicated_targets_before_bootstrap(): void
    {
        require_once __DIR__.'/../../Support/chat-guard.php';
        $safe = [
            'APP_ENV' => 'testing',
            'APP_KEY' => 'base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=',
            'DB_CONNECTION' => 'pgsql',
            'DB_DATABASE' => 'nakhoda_chat_test',
            'DB_HOST' => 'nakhoda-chat-audit-postgres',
            'DB_URL' => '',
            'DATABASE_URL' => '',
            'NAKHODA_CHAT_INTEGRATION' => '1',
            'OPENAI_API_KEY' => '',
            'DEEPSEEK_API_KEY' => '',
            'ELEVENLABS_API_KEY' => '',
            'R2_ACCESS_KEY_ID' => '',
            'R2_SECRET_ACCESS_KEY' => '',
        ];

        chatAssertEnvironment($safe);

        $unsafe = [
            'APP_ENV' => 'production',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => 'nakhoda',
            'DB_HOST' => 'remote.invalid',
            'DB_URL' => 'pgsql://remote.invalid/nakhoda',
            'DATABASE_URL' => 'pgsql://remote.invalid/nakhoda',
            'NAKHODA_CHAT_INTEGRATION' => '0',
            'OPENAI_API_KEY' => 'not-blank',
            'DEEPSEEK_API_KEY' => 'not-blank',
            'ELEVENLABS_API_KEY' => 'not-blank',
            'R2_ACCESS_KEY_ID' => 'not-blank',
            'R2_SECRET_ACCESS_KEY' => 'not-blank',
        ];

        foreach ($unsafe as $key => $value) {
            try {
                chatAssertEnvironment([...$safe, $key => $value]);
                $this->fail('Unsafe environment accepted: '.$key);
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('Unsafe chat integration environment', $exception->getMessage());
            }
        }
    }
}
