<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('knowledge_item_id')->constrained()->cascadeOnDelete();
            // Denormalized rather than reached only via knowledge_item_id —
            // Phase 4's retrieval/chunking queries filter directly on this
            // column (docs/prd.md §10), no join required.
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->longText('approved_content');
            $table->string('language')->default('mixed');
            $table->json('tags')->nullable();
            // Also the gatekeeper's exact-match cache source (docs/adr.md ADR-012).
            $table->text('question_variations')->nullable();
            $table->text('customer_response_example')->nullable();
            // ADR-013 — lets KNOW-12 prioritise product facts over sales guidance.
            $table->enum('content_type', ['product_fact', 'sales_guidance', 'general'])->default('general');
            // ADR-015 — traceability across all four creation paths, not just
            // the AI Knowledge Builder (Phase 8).
            $table->enum('creation_method', [
                'manual', 'document_upload', 'ai_knowledge_builder', 'unanswered_question_resolution',
            ])->default('manual');
            $table->date('effective_date')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['knowledge_item_id', 'version_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_versions');
    }
};
