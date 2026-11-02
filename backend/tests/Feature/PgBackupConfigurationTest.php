<?php

namespace Tests\Feature;

use App\Services\Backup\PgBackupCatalog;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** No connection opened: verify the same settings Laravel's connector consumes. */
final class PgBackupConfigurationTest extends TestCase
{
    public function test_effective_database_and_port_follow_connector_overrides(): void
    {
        config(['database.connections.pgsql.connect_via_database' => 'effective-db',
            'database.connections.pgsql.connect_via_port' => 6544]);
        DB::purge('pgsql');
        $configuration = app(PgBackupCatalog::class)->configuration();
        $this->assertSame('effective-db', $configuration['database']);
        $this->assertSame(6544, $configuration['port']);
    }

    public function test_ambiguous_host_lists_are_refused_instead_of_dumping_a_different_server(): void
    {
        config(['database.connections.pgsql.host' => ['first.invalid', 'second.invalid']]);
        DB::purge('pgsql');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('backup source requires one explicit host');
        app(PgBackupCatalog::class)->configuration();
    }

    public function test_database_connection_strings_are_not_allowed_to_override_the_dump_target(): void
    {
        config(['database.connections.pgsql.database' => 'host=other.invalid dbname=other']);
        DB::purge('pgsql');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('backup source requires a literal database name');
        app(PgBackupCatalog::class)->configuration();
    }
}
