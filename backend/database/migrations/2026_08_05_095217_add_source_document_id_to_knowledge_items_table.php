<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('knowledge_items', function (Blueprint $table) {
            // DOC-7 — preserves the item<->source-document relationship across
            // the item's whole lifecycle (not just its first version), so
            // nullOnDelete rather than cascade: losing the source document
            // shouldn't take the knowledge item down with it.
            $table->foreignId('source_document_id')->nullable()->after('product_id')
                ->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('knowledge_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_document_id');
        });
    }
};
