<?php

namespace Tests\Integration\Backup;

use App\Contracts\BackupCatalog;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Real PostgreSQL, synthetic rows, two independent sessions; no dump or remote I/O. */
final class PgBackupCatalogTest extends TestCase
{
    private Connection $source;

    private Connection $peer;

    private BackupCatalog $catalog;

    /** Pure lifecycle tests supply their own empty checkout without reading repo env. */
    private ?string $checkoutRoot = null;

    private bool $ownsProbeTable = false;

    private bool $ownsPeerConnection = false;

    protected function setUp(): void
    {
        require_once __DIR__.'/../../Support/backup-guard.php';
        backupAssertEnvironment($_SERVER + getenv());
        backupAssertDisposableCheckout($this->checkoutRoot ?? dirname(__DIR__, 3));
        parent::setUp();

        Http::preventStrayRequests();
        $source = DB::connection('pgsql');
        backupAssertRuntimeDatabase($source->getPdo());
        if ($source->transactionLevel() !== 0 || isset(DB::getConnections()['backup_peer'])) {
            throw new \RuntimeException('Unsafe backup integration fixture: caller-owned resources');
        }
        $this->source = $source;
        config(['database.connections.backup_peer' => $this->source->getConfig()]);
        $peer = DB::connection('backup_peer');
        $this->ownsPeerConnection = true;
        backupAssertRuntimeDatabase($peer->getPdo());
        $this->peer = $peer;
        if (! $this->source->statement('CREATE TABLE backup_snapshot_probe (id integer PRIMARY KEY)')) {
            throw new \RuntimeException('Backup integration probe creation failed');
        }
        $this->ownsProbeTable = true;
        $this->source->table('backup_snapshot_probe')->insert(['id' => 1]);
        $this->catalog = app(BackupCatalog::class);
    }

    protected function tearDown(): void
    {
        if (isset($this->catalog)) {
            $this->catalog->close();
        }
        if ($this->ownsPeerConnection && isset($this->peer) && $this->peer->transactionLevel() > 0) {
            $this->peer->rollBack();
        }
        if ($this->ownsProbeTable && isset($this->source)) {
            while ($this->source->transactionLevel() > 0) {
                $this->source->rollBack();
            }
            $this->source->statement('DROP TABLE IF EXISTS backup_snapshot_probe');
        }
        if ($this->ownsPeerConnection) {
            DB::purge('backup_peer');
        }
        parent::tearDown();
    }

    public function test_catalog_refuses_counts_without_an_open_snapshot(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('backup snapshot is not open');
        $this->catalog->describe();
    }

    public function test_catalog_does_not_nest_inside_a_callers_transaction(): void
    {
        $this->source->beginTransaction();
        try {
            $this->catalog->open();
            $this->fail('backup must own the source transaction');
        } catch (\RuntimeException $exception) {
            $this->assertSame('backup requires its own transaction', $exception->getMessage());
            $this->catalog->close();
            $this->assertSame(1, $this->source->transactionLevel());
        }
    }

    public function test_catalog_uses_url_resolved_settings_for_its_real_postgres_session(): void
    {
        $config = $this->source->getConfig();
        $url = 'postgres://'.rawurlencode($config['username']).':'.rawurlencode($config['password'])
            .'@127.0.0.1:'.$config['port'].'/nakhoda_backup_test?sslmode=disable';
        config(['database.connections.pgsql.url' => $url,
            'database.connections.pgsql.host' => 'raw-target.invalid']);
        DB::purge('pgsql');

        $resolved = $this->catalog->configuration();
        $this->assertSame('127.0.0.1', $resolved['host']);
        $this->assertSame('disable', $resolved['sslmode']);
        $this->assertNotEmpty($this->catalog->open());
        $this->assertSame(1, $this->catalog->describe()['tables']['backup_snapshot_probe']);
    }

    public function test_snapshot_uses_the_explicit_postgres_source_not_the_default_connection(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        $snapshot = $this->catalog->open();
        $this->assertNotEmpty($snapshot, 'backup source is PostgreSQL even when the app default is different');
        $this->assertSame(1, $this->catalog->describe()['tables']['backup_snapshot_probe']);
        $this->assertSame(1, $this->source->transactionLevel());
    }

    public function test_manifest_counts_stay_at_the_exported_snapshot_after_a_live_commit(): void
    {
        $snapshot = $this->catalog->open();
        $this->assertNotEmpty($snapshot);
        $this->peer->table('backup_snapshot_probe')->insert(['id' => 2]);
        $this->assertSame(2, $this->peer->table('backup_snapshot_probe')->count());

        // pg_dump imports this same snapshot. Verify its view on a real second session.
        $this->peer->beginTransaction();
        $this->peer->unprepared('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->peer->unprepared('SET TRANSACTION SNAPSHOT '.$this->peer->getPdo()->quote($snapshot));
        $dumpView = $this->peer->table('backup_snapshot_probe')->count();
        $this->assertSame(1, $dumpView, 'the exported snapshot predates the committed row');
        $this->assertSame($dumpView, $this->catalog->describe()['tables']['backup_snapshot_probe'],
            'the manifest must describe the dump, not newer live data');
        $this->peer->rollBack();
        $this->catalog->close();
        $this->assertSame(0, $this->source->transactionLevel());
        $this->assertSame(2, $this->source->table('backup_snapshot_probe')->count());
    }
}
