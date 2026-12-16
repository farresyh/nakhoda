<?php

namespace App\Providers;

use App\Contracts\BackupCatalog;
use App\Contracts\ChatTurnSummarizer;
use App\Contracts\PdfPageRenderer;
use App\Contracts\PendingMigrations;
use App\Services\Backup\BackupArtifactCreator;
use App\Services\Backup\BackupLock;
use App\Services\Backup\BackupPath;
use App\Services\Backup\BackupStore;
use App\Services\Backup\MigratorPendingMigrations;
use App\Services\Backup\PgBackupCatalog;
use App\Services\ChatTurnMetricsReport;
use App\Services\ImagickPdfPageRenderer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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

        // ADR-090 — rendering PDF pages needs Imagick, which is not installed
        // everywhere. The contract is what lets the ingestion path be tested on a
        // host without the extension, and what lets the job tell "this host
        // cannot scan" apart from "this document has no text".
        $this->app->bind(PdfPageRenderer::class, ImagickPdfPageRenderer::class);
        $this->app->bind(BackupStore::class, fn ($app) => new BackupStore(
            Storage::build(array_replace(config('filesystems.disks.r2'), ['throw' => true])),
            $app->make(BackupPath::class),
        ));

        // ADR-100 — one mutex for every backup entry point, and one producer of a verified
        // artifact. The gate resolves both from the container so a test can hold the lock
        // and prove contention, and so neither command decides the rule itself.
        $this->app->bind(BackupLock::class, fn () => new BackupLock((string) config('backup.lock_path')));

        $this->app->bind(PendingMigrations::class, MigratorPendingMigrations::class);

        $this->app->bind(BackupArtifactCreator::class, fn ($app) => new BackupArtifactCreator(
            $app->make(BackupPath::class),
            $app->make(BackupStore::class),
            $app->make(BackupCatalog::class),
            (string) config('backup.staging'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('knowledge-preview', static fn (Request $request) => $request->boolean('verify_only')
            ? Limit::perMinute(60)->by('verify:'.$request->user()->id)
            : [Limit::perMinute(12)->by('start:'.$request->user()->id),
                Limit::perDay(120)->by('org:'.$request->user()->organization_id)]);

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
