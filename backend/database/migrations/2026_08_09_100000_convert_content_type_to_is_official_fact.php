<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-036 #3 — replaces the 3-value enum content_type
 * (product_fact/sales_guidance/general) with a single boolean
 * is_official_fact. product_fact → TRUE, everything else → FALSE.
 * ADR-013 (which originally created content_type) is superseded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_versions', function (Blueprint $table) {
            $table->boolean('is_official_fact')->default(false)->after('creation_method');
        });

        Schema::table('knowledge_chunks', function (Blueprint $table) {
            $table->boolean('is_official_fact')->default(false)->after('chunk_index');
        });

        DB::table('knowledge_versions')
            ->where('content_type', 'product_fact')
            ->update(['is_official_fact' => true]);

        DB::table('knowledge_chunks')
            ->where('content_type', 'product_fact')
            ->update(['is_official_fact' => true]);

        Schema::table('knowledge_chunks', function (Blueprint $table) {
            $table->dropColumn('content_type');
        });

        Schema::table('knowledge_versions', function (Blueprint $table) {
            $table->dropColumn('content_type');
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_versions', function (Blueprint $table) {
            $table->enum('content_type', ['product_fact', 'sales_guidance', 'general'])
                ->default('general')
                ->after('is_official_fact');
        });

        Schema::table('knowledge_chunks', function (Blueprint $table) {
            $table->enum('content_type', ['product_fact', 'sales_guidance', 'general'])
                ->after('is_official_fact');
        });

        DB::table('knowledge_versions')
            ->where('is_official_fact', true)
            ->update(['content_type' => 'product_fact']);

        DB::table('knowledge_chunks')
            ->where('is_official_fact', true)
            ->update(['content_type' => 'product_fact']);

        Schema::table('knowledge_versions', function (Blueprint $table) {
            $table->dropColumn('is_official_fact');
        });

        Schema::table('knowledge_chunks', function (Blueprint $table) {
            $table->dropColumn('is_official_fact');
        });
    }
};
