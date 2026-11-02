<?php

namespace Tests\Unit;

use App\Contracts\BackupCatalog;
use App\Services\Backup\PgBackupCatalog;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Facade;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Tests\Integration\Backup\PgBackupCatalogTest;

/** Exercise the real fixture lifecycle with instrumented, never-connected sessions. */
final class BackupFixtureSafetyTest extends TestCase
{
    private array $server;

    private string $checkoutRoot;

    private ?Container $container;

    private mixed $facadeApplication;

    protected function setUp(): void
    {
        $this->checkoutRoot = sys_get_temp_dir().'/backup-lifecycle-'.bin2hex(random_bytes(8));
        mkdir($this->checkoutRoot, 0700, true);
        $this->server = $_SERVER;
        $this->container = Container::getInstance();
        $this->facadeApplication = Facade::getFacadeApplication();
        $_SERVER = ['APP_ENV' => 'testing', 'APP_KEY' => 'synthetic-test-key',
            'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'nakhoda_backup_test',
            'DB_HOST' => '127.0.0.1', 'NAKHODA_BACKUP_INTEGRATION' => '1'];
        foreach (['DB_URL', 'DATABASE_URL', 'APP_CONFIG_CACHE', 'OPENAI_API_KEY',
            'OPENAI_ROLEPLAY_API_KEY', 'OPENAI_TRANSCRIBE_API_KEY', 'DEEPSEEK_API_KEY',
            'ELEVENLABS_API_KEY', 'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY',
            'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY'] as $key) {
            $_SERVER[$key] = '';
        }
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->facadeApplication);
        Container::setInstance($this->container);
        rmdir($this->checkoutRoot);
    }

    public function test_instrumented_fixture_still_rejects_its_own_nonempty_dotenv(): void
    {
        $path = $this->checkoutRoot.'/.env.testing';
        file_put_contents($path, 'SYNTHETIC=true');
        try {
            $source = new BackupSafetyConnection;
            [$fixture] = $this->fixture($source);
            $failure = $this->openThenClose($fixture);
            $this->assertSame('Unsafe backup integration checkout', $failure?->getMessage());
            $this->assertSame([], $source->writes);
        } finally {
            unlink($path);
        }
    }

    public function test_rejected_source_identity_cannot_authorize_any_cleanup_sql(): void
    {
        $source = new BackupSafetyConnection('wrong_database');
        [$fixture, $manager] = $this->fixture($source);
        $failure = $this->openThenClose($fixture);

        $this->assertSame('Unsafe backup integration database', $failure?->getMessage());
        $this->assertSame([], $source->writes, 'rejected source must receive ZERO destructive statements');
        $this->assertSame([], $manager->purges, 'no peer was acquired');
    }

    public function test_failed_create_cannot_authorize_drop_of_a_preexisting_probe(): void
    {
        $source = new BackupSafetyConnection;
        $source->failCreate = true;
        [$fixture] = $this->fixture($source);
        $failure = $this->openThenClose($fixture);

        $this->assertSame('synthetic preexisting table', $failure?->getMessage());
        $this->assertSame(['CREATE TABLE backup_snapshot_probe (id integer PRIMARY KEY)'], $source->writes,
            'failed creation does not own the existing table and must never DROP it');
    }

    public function test_unsuccessful_create_result_does_not_authorize_drop(): void
    {
        $source = new BackupSafetyConnection;
        $source->createReturnsFalse = true;
        [$fixture] = $this->fixture($source);
        $failure = $this->openThenClose($fixture);

        $this->assertSame(['CREATE TABLE backup_snapshot_probe (id integer PRIMARY KEY)'], $source->writes,
            'only a successful CREATE result can authorize cleanup');
        $this->assertInstanceOf(RuntimeException::class, $failure);
    }

    public function test_preexisting_source_transaction_is_not_rolled_back_or_modified(): void
    {
        $source = new BackupSafetyConnection;
        $source->beginTransaction();
        [$fixture] = $this->fixture($source);
        $failure = $this->openThenClose($fixture);

        $this->assertInstanceOf(RuntimeException::class, $failure);
        $this->assertSame(1, $source->transactionLevel(), 'caller transaction must survive rejected setup and teardown');
        $this->assertSame([], $source->writes);
    }

    public function test_preexisting_peer_is_not_reconfigured_rolled_back_or_purged(): void
    {
        $source = new BackupSafetyConnection;
        $peer = new BackupSafetyConnection;
        $peer->beginTransaction();
        [$fixture, $manager, $app] = $this->fixture($source, $peer, true);
        $failure = $this->openThenClose($fixture);

        $this->assertInstanceOf(RuntimeException::class, $failure);
        $this->assertSame(1, $peer->transactionLevel());
        $this->assertSame([], $peer->writes);
        $this->assertSame([], $manager->purges);
        $this->assertSame(['sentinel' => 'caller-owned'], $app['config']->get('database.connections.backup_peer'));
    }

    public function test_owned_probe_and_peer_are_cleaned_up_after_successful_setup(): void
    {
        $source = new BackupSafetyConnection;
        $peer = new BackupSafetyConnection;
        [$fixture, $manager] = $this->fixture($source, $peer);
        $this->invoke($fixture, 'setUp');
        $peer->beginTransaction();
        $this->invoke($fixture, 'tearDown');

        $this->assertSame(['CREATE TABLE backup_snapshot_probe (id integer PRIMARY KEY)',
            'INSERT probe', 'DROP TABLE IF EXISTS backup_snapshot_probe'], $source->writes);
        $this->assertSame(0, $peer->transactionLevel());
        $this->assertSame(['backup_peer'], $manager->purges);
    }

    public function test_close_after_rejected_nested_catalog_open_preserves_caller_transaction(): void
    {
        $source = new BackupSafetyConnection;
        [$fixture] = $this->fixture($source);
        $this->invoke($fixture, 'setUp');
        $catalog = (new ReflectionProperty($fixture, 'catalog'))->getValue($fixture);
        $source->beginTransaction();
        try {
            $catalog->open();
            $this->fail('nested catalog open must be rejected');
        } catch (RuntimeException $exception) {
            $this->assertSame('backup requires its own transaction', $exception->getMessage());
            $catalog->close();
            $this->assertSame(1, $source->transactionLevel());
        } finally {
            $this->invoke($fixture, 'tearDown');
        }
    }

    private function fixture(BackupSafetyConnection $source, ?BackupSafetyConnection $peer = null, bool $peerExists = false): array
    {
        $peer ??= new BackupSafetyConnection;
        $manager = new class($source, $peer, $peerExists)
        {
            public array $purges = [];

            public array $connections;

            public function __construct(private Connection $source, private Connection $peer, bool $peerExists)
            {
                $this->connections = ['pgsql' => $source];
                if ($peerExists) {
                    $this->connections['backup_peer'] = $peer;
                }
            }

            public function connection(string $name): Connection
            {
                return $this->connections[$name] ??= $this->peer;
            }

            public function getConnections(): array
            {
                return $this->connections;
            }

            public function purge(string $name): void
            {
                $this->purges[] = $name;
                unset($this->connections[$name]);
            }
        };
        $app = new Container;
        $app->instance('config', new Repository(['database' => ['connections' => [
            'backup_peer' => ['sentinel' => 'caller-owned'],
        ]]]));
        $app->instance('db', $manager);
        $app->instance(Factory::class, new Factory);
        $app->bind(BackupCatalog::class, fn () => new PgBackupCatalog);
        Container::setInstance($app);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        $fixture = new PgBackupCatalogTest('test_catalog_refuses_counts_without_an_open_snapshot');
        // Skip only Laravel's parent bootstrap/teardown; invoke the real fixture methods.
        (new ReflectionProperty($fixture, 'withoutBootingFramework'))->setValue($fixture, true);
        (new ReflectionProperty($fixture, 'checkoutRoot'))->setValue($fixture, $this->checkoutRoot);

        return [$fixture, $manager, $app];
    }

    private function openThenClose(PgBackupCatalogTest $fixture): ?RuntimeException
    {
        $failure = null;
        try {
            $this->invoke($fixture, 'setUp');
        } catch (RuntimeException $exception) {
            $failure = $exception;
        } finally {
            $this->invoke($fixture, 'tearDown');
        }

        return $failure;
    }

    private function invoke(PgBackupCatalogTest $fixture, string $method): void
    {
        (new \ReflectionMethod($fixture, $method))->invoke($fixture);
    }
}

final class BackupSafetyConnection extends Connection
{
    public array $writes = [];

    public bool $failCreate = false;

    public bool $createReturnsFalse = false;

    public function __construct(string $database = 'nakhoda_backup_test')
    {
        $pdo = new class($database) extends PDO
        {
            public function __construct(private string $database) {}

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                if ($query !== 'SELECT current_database()') {
                    throw new RuntimeException('unexpected identity query');
                }

                return new class($this->database) extends PDOStatement
                {
                    public function __construct(private string $database) {}

                    public function fetchColumn(int $column = 0): mixed
                    {
                        return $this->database;
                    }
                };
            }
        };
        parent::__construct($pdo, $database, '', ['driver' => 'pgsql']);
    }

    public function statement($query, $bindings = [])
    {
        $this->writes[] = $query;
        if ($this->failCreate && str_starts_with($query, 'CREATE TABLE')) {
            throw new RuntimeException('synthetic preexisting table');
        }
        if ($this->createReturnsFalse && str_starts_with($query, 'CREATE TABLE')) {
            return false;
        }

        return true;
    }

    public function insert($query, $bindings = [])
    {
        $this->writes[] = 'INSERT probe';

        return true;
    }

    public function beginTransaction()
    {
        $this->transactions++;
    }

    public function rollBack($toLevel = null)
    {
        $this->transactions = $toLevel ?? $this->transactions - 1;
    }
}
