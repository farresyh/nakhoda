<?php

namespace App\Providers;

use App\Contracts\BackupCatalog;
use App\Contracts\ChatTurnSummarizer;
use App\Services\Backup\BackupPath;
use App\Services\Backup\BackupStore;
use App\Services\Backup\PgBackupCatalog;
use App\Services\ChatTurnMetricsReport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Pgvector\Laravel\Schema as PgvectorSchema;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // ADR-095 — the artisan report and any future platform report endpoint
        // depend on the summariser contract, not on the concrete query
        // implementation.
        $this->app->bind(ChatTurnSummarizer::class, ChatTurnMetricsReport::class);

        // ADR-099 — the backup path must fail loudly, so it gets its own disk instance
        // built `throw => true` instead of the shared `r2` disk, whose `'throw' => false`
        // is how a failed upload used to report success. Same pattern as
        // RecordingAnalysisLifecycle::audioDisk(): one configuration changed for one
        // consumer, every other R2 reader untouched.
        $this->app->bind(BackupCatalog::class, PgBackupCatalog::class);
        $this->app->bind(BackupStore::class, fn ($app) => new BackupStore(
            Storage::build(array_replace(config('filesystems.disks.r2'), ['throw' => true])),
            $app->make(BackupPath::class),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // pgvector/pgvector's own service provider is excluded from
        // auto-discovery (composer.json "dont-discover") because it also
        // auto-loads an un-guarded "CREATE EXTENSION vector" migration that
        // breaks every sqlite test (docs/adr.md ADR-023 #1) — same class of
        // problem the pg_trgm migration already guards against. Registering
        // the schema macro directly here (needed for $table->vector() in our
        // own guarded migration) without the package's service provider
        // avoids that side effect.
        PgvectorSchema::register();

        // docs/adr.md ADR-031 item B#8 — dev/test-only guard, throws on any
        // lazy-loaded relation so N+1s surface immediately instead of only
        // showing up as a slow endpoint once real data volume exists. Fully
        // off in production — zero runtime overhead, never touches queue
        // workers.
        Model::preventLazyLoading(! app()->isProduction());
    }
}
