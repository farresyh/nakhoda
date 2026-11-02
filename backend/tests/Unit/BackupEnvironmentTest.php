<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BackupEnvironmentTest extends TestCase
{
    public function test_postgres_backup_suite_refuses_unsafe_environment_before_bootstrap(): void
    {
        require_once __DIR__.'/../Support/backup-guard.php';
        $safe = ['APP_ENV' => 'testing', 'APP_KEY' => 'synthetic-test-key',
            'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'nakhoda_backup_test',
            'DB_HOST' => '127.0.0.1', 'DB_URL' => '', 'NAKHODA_BACKUP_INTEGRATION' => '1'];
        backupAssertEnvironment($safe);
        foreach (['APP_ENV' => 'production', 'APP_KEY' => '', 'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => 'nakhoda', 'DB_HOST' => 'remote.invalid', 'NAKHODA_BACKUP_INTEGRATION' => '0',
            'DB_URL' => 'not-empty', 'DATABASE_URL' => 'not-empty', 'OPENAI_API_KEY' => 'not-empty',
            'OPENAI_ROLEPLAY_API_KEY' => 'not-empty', 'OPENAI_TRANSCRIBE_API_KEY' => 'not-empty',
            'DEEPSEEK_API_KEY' => 'not-empty', 'ELEVENLABS_API_KEY' => 'not-empty',
            'R2_ACCESS_KEY_ID' => 'not-empty', 'R2_SECRET_ACCESS_KEY' => 'not-empty',
            'AWS_ACCESS_KEY_ID' => 'not-empty', 'AWS_SECRET_ACCESS_KEY' => 'not-empty'] as $key => $value) {
            try {
                backupAssertEnvironment([...$safe, $key => $value]);
                $this->fail('unsafe environment accepted: '.$key);
            } catch (RuntimeException $exception) {
                $this->assertStringStartsWith('Unsafe backup integration environment:', $exception->getMessage());
            }
        }
    }

    public function test_db_url_must_be_explicitly_empty_before_bootstrap(): void
    {
        require_once __DIR__.'/../Support/backup-guard.php';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unsafe backup integration environment: DB_URL');
        backupAssertEnvironment(['APP_ENV' => 'testing', 'APP_KEY' => 'synthetic-test-key',
            'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'nakhoda_backup_test',
            'DB_HOST' => '127.0.0.1', 'NAKHODA_BACKUP_INTEGRATION' => '1']);
    }

    #[DataProvider('unsafeCheckoutFiles')]
    public function test_nonempty_dotenv_and_cached_config_are_refused_before_bootstrap(string $relative): void
    {
        require_once __DIR__.'/../Support/backup-guard.php';
        $root = sys_get_temp_dir().'/backup-guard-'.bin2hex(random_bytes(8));
        $path = $root.'/'.$relative;
        mkdir(dirname($path), 0777, true);
        file_put_contents($path, 'synthetic data only');
        $bootstraps = 0;
        try {
            try {
                backupAssertDisposableCheckout($root);
                $bootstraps++;
            } catch (RuntimeException $exception) {
                $this->assertSame('Unsafe backup integration checkout', $exception->getMessage());
            }
            $this->assertSame(0, $bootstraps, 'unsafe checkout accepted before bootstrap: '.$relative);
        } finally {
            unlink($path);
            if (str_contains($relative, '/')) {
                rmdir($root.'/bootstrap/cache');
                rmdir($root.'/bootstrap');
            }
            rmdir($root);
        }
    }

    public static function unsafeCheckoutFiles(): array
    {
        return [
            'default dotenv' => ['.env'],
            'Laravel testing dotenv' => ['.env.testing'],
            'alternate dotenv' => ['.env.staging'],
            'nested dotenv suffix' => ['.env.testing.local'],
            'default config cache' => ['bootstrap/cache/config.php'],
        ];
    }

    #[DataProvider('alternateConfigCachePaths')]
    public function test_config_cache_override_is_refused_before_bootstrap(string $path): void
    {
        require_once __DIR__.'/../Support/backup-guard.php';
        $bootstraps = 0;
        try {
            backupAssertEnvironment(['APP_ENV' => 'testing', 'APP_KEY' => 'synthetic-test-key',
                'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'nakhoda_backup_test',
                'DB_HOST' => '127.0.0.1', 'DB_URL' => '', 'NAKHODA_BACKUP_INTEGRATION' => '1',
                'APP_CONFIG_CACHE' => $path]);
            $bootstraps++;
        } catch (RuntimeException $exception) {
            $this->assertSame('Unsafe backup integration environment: APP_CONFIG_CACHE', $exception->getMessage());
        }
        $this->assertSame(0, $bootstraps, 'alternate cached config must be rejected even if it does not exist');
    }

    public static function alternateConfigCachePaths(): array
    {
        return [
            'relative' => ['synthetic-config.php'],
            'absolute' => [sys_get_temp_dir().'/synthetic-config.php'],
        ];
    }
}
