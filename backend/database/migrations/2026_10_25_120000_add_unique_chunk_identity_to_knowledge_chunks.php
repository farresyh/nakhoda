<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-096 decision 4 — two writers can now touch one version (the publish queue
 * job and the operator rebuild). A duplicate (version, field, index) row is not
 * a cosmetic problem: retrieval scores identical text identically, so both rows
 * occupy top-5 slots and the answer wastes half its context. This index is the
 * only structural guarantee against that.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_chunks', function (Blueprint $table) {
            $table->unique(
                ['knowledge_version_id', 'chunk_source_field', 'chunk_index'],
                'knowledge_chunks_version_field_index_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_chunks', function (Blueprint $table) {
            $table->dropUnique('knowledge_chunks_version_field_index_unique');
        });
    }
};
