<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Pgvector\Laravel\Schema as PgvectorSchema;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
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
    }
}
