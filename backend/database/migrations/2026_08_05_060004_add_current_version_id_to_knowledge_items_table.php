<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_items', function (Blueprint $table) {
            // The sole enforcement pointer for KNOW-5 (docs/adr.md ADR-021 #1) —
            // a version's current/pending/superseded state is derived from this
            // plus version_number, never stored separately on knowledge_versions.
            $table->foreignId('current_version_id')
                ->nullable()
                ->after('status')
                ->constrained('knowledge_versions')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_version_id');
        });
    }
};
