<?php

namespace Tests\Feature;

use App\Contracts\PendingMigrations;
use App\Services\Backup\MigratorPendingMigrations;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ADR-100 decision 3 — "no pending migration" is the only answer that skips a checkpoint,
 * so every ambiguous or unreadable state has to answer yes. A gate that skips a dump
 * because it could not read the repository is worse than no gate: it reports safety it
 * never confirmed.
 */
class PendingMigrationsTest extends TestCase
{
    public function test_it_reports_pending_when_the_migration_repository_is_absent(): void
    {
        $this->assertFalse(app('migrator')->repositoryExists(), 'precondition: no repository table');

        $this->assertTrue(app(PendingMigrations::class)->hasPending());
    }

    public function test_it_reports_pending_when_migration_files_have_not_run(): void
    {
        $this->createEmptyRepository();

        $this->assertTrue(app(PendingMigrations::class)->hasPending());
    }

    public function test_it_reports_nothing_pending_when_every_file_is_recorded(): void
    {
        $this->createEmptyRepository();

        $migrator = app('migrator');
        $ran = [];

        foreach (array_merge($migrator->paths(), [database_path('migrations')]) as $path) {
            foreach (glob($path.'/*_*.php') ?: [] as $file) {
                $ran[] = ['migration' => basename($file, '.php'), 'batch' => 1];
            }
        }

        $this->assertNotSame([], $ran, 'precondition: the app ships migrations');
        DB::table(config('database.migrations.table'))->insert($ran);

        $this->assertFalse(app(PendingMigrations::class)->hasPending());
    }

    public function test_pending_detection_does_not_load_migration_files(): void
    {
        // A migration file that would throw if included. Detection must compare names, so
        // booting it would be a defect the gate discovers on the release it is protecting.
        $this->createEmptyRepository();

        $path = storage_path('app/testing-migrations');
        @mkdir($path, 0700, true);
        file_put_contents($path.'/9999_09_09_999999_exploding_probe.php', '<?php throw new \RuntimeException("migration PHP was loaded");');

        try {
            app('migrator')->path($path);

            $this->assertTrue(app(PendingMigrations::class)->hasPending());
        } finally {
            @unlink($path.'/9999_09_09_999999_exploding_probe.php');
            @rmdir($path);
        }
    }

    public function test_the_implementation_is_the_bound_default(): void
    {
        $this->assertInstanceOf(MigratorPendingMigrations::class, app(PendingMigrations::class));
    }

    private function createEmptyRepository(): void
    {
        Schema::create(config('database.migrations.table'), function (Blueprint $table) {
            $table->increments('id');
            $table->string('migration');
            $table->integer('batch');
        });
    }
}
