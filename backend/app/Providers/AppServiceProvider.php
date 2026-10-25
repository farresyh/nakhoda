<?php

namespace App\Providers;

use App\Contracts\ChatTurnSummarizer;
use App\Services\ChatTurnMetricsReport;
use Illuminate\Database\Eloquent\Model;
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
