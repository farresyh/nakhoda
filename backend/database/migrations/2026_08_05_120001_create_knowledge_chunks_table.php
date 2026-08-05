<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (docs/prd.md §10, docs/adr.md ADR-023 #3/#5). One row per embedded
 * chunk — `approved_content` may be split into several rows (chunk_index >
 * 0) when it exceeds the ~2,000 char soft-cap; `question_variations` and
 * `customer_response_example` are each always exactly one row (never split).
 *
 * Lifecycle is deliberately NOT soft-delete (ADR-023 #5): a chunk only
 * exists while its knowledge_version is `published` AND still
 * `current_version_id` on its parent item. Any transition away from that
 * (republish superseding it, unpublish, archive) hard-deletes its chunks —
 * they're a regenerable embedding artifact, not source-of-truth data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_chunks', function (Blueprint $table) {
            $table->id();
            // Denormalized rather than reached only via knowledge_version_id
            // — /api/retrieve's mandatory organization_id scope (docs/prd.md
            // §10) needs to filter directly on this column, no join required
            // (same reasoning as knowledge_versions.organization_id).
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('knowledge_version_id')->constrained()->cascadeOnDelete();
            // Denormalized from knowledge_versions.content_type at chunk-creation
            // time — lets /api/retrieve order product_fact chunks first (KNOW-12)
            // without a join back to knowledge_versions on every query.
            $table->enum('content_type', ['product_fact', 'sales_guidance', 'general']);
            $table->enum('chunk_source_field', ['approved_content', 'question_variations', 'customer_response_example']);
            $table->unsignedInteger('chunk_index')->default(0);
            $table->text('content');
            $table->timestamps();

            $table->index('organization_id');
        });

        // pgvector's vector type has no sqlite equivalent (tests, phpunit.xml)
        // — same guard pattern as enable_vector_extension. Real cosine-distance
        // search only ever runs on pgsql (ADR-005); sqlite tests store the
        // embedding as plain JSON text so factories/model tests can still
        // create/read rows without a live similarity search.
        if (DB::connection()->getDriverName() === 'pgsql') {
            Schema::table('knowledge_chunks', function (Blueprint $table) {
                $table->vector('embedding', 1536);
            });
        } else {
            Schema::table('knowledge_chunks', function (Blueprint $table) {
                $table->text('embedding');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_chunks');
    }
};
