<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-031 (Phase 9 Slice 7 analysis) — Postgres does not
 * auto-index a foreignId()->constrained() column the way MySQL does, so
 * every OrganizationScope query on these 10 tables was doing a sequential
 * scan filtered by organization_id. knowledge_chunks/roleplay_sessions/
 * roleplay_scenarios/unanswered_questions/notifications/answer_feedback/
 * roleplay_training_types already had this index from their own create
 * migration — this migration only covers the ones that didn't.
 *
 * The HNSW/gin_trgm indexes use raw DB::statement (no Schema::index()
 * equivalent) and are pgsql-only, guarded the same way as
 * enable_vector_extension/enable_pg_trgm_extension — sqlite tests never
 * exercise real similarity search so there's nothing to guard for on that
 * side.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->index('organization_id'));
        Schema::table('knowledge_categories', fn (Blueprint $table) => $table->index('organization_id'));
        Schema::table('knowledge_items', function (Blueprint $table) {
            $table->index('organization_id');
            $table->index('status');
            $table->index('product_id');
            $table->index('category_id');
        });
        Schema::table('knowledge_versions', fn (Blueprint $table) => $table->index('organization_id'));
        Schema::table('knowledge_audit_logs', fn (Blueprint $table) => $table->index('organization_id'));
        Schema::table('source_documents', fn (Blueprint $table) => $table->index('organization_id'));
        Schema::table('conversations', function (Blueprint $table) {
            $table->index('organization_id');
            $table->index('agent_id');
        });
        Schema::table('messages', function (Blueprint $table) {
            $table->index('organization_id');
            $table->index(['organization_id', 'role', 'response_status', 'created_at']);
        });
        Schema::table('roleplay_messages', fn (Blueprint $table) => $table->index('organization_id'));
        Schema::table('users', fn (Blueprint $table) => $table->index('organization_id'));

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX IF NOT EXISTS knowledge_chunks_embedding_hnsw ON knowledge_chunks USING hnsw (embedding vector_cosine_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS knowledge_items_title_trgm ON knowledge_items USING gin (title gin_trgm_ops)');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS knowledge_items_title_trgm');
            DB::statement('DROP INDEX IF EXISTS knowledge_chunks_embedding_hnsw');
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropIndex(['organization_id']));
        Schema::table('roleplay_messages', fn (Blueprint $table) => $table->dropIndex(['organization_id']));
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'role', 'response_status', 'created_at']);
            $table->dropIndex(['organization_id']);
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex(['agent_id']);
            $table->dropIndex(['organization_id']);
        });
        Schema::table('source_documents', fn (Blueprint $table) => $table->dropIndex(['organization_id']));
        Schema::table('knowledge_audit_logs', fn (Blueprint $table) => $table->dropIndex(['organization_id']));
        Schema::table('knowledge_versions', fn (Blueprint $table) => $table->dropIndex(['organization_id']));
        Schema::table('knowledge_items', function (Blueprint $table) {
            $table->dropIndex(['category_id']);
            $table->dropIndex(['product_id']);
            $table->dropIndex(['status']);
            $table->dropIndex(['organization_id']);
        });
        Schema::table('knowledge_categories', fn (Blueprint $table) => $table->dropIndex(['organization_id']));
        Schema::table('products', fn (Blueprint $table) => $table->dropIndex(['organization_id']));
    }
};
