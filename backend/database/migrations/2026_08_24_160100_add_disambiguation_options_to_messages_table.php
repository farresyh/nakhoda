<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-080 #2 — when response_status='disambiguation', this holds
 * the candidate chunk options shown to the agent: {id, knowledge_version_id,
 * chunk_source_field, chunk_index, label} per chunk. `label` is the
 * re-ranker's own paraphrase (reRanker.ts's chunk_labels), strictly grounded
 * on that chunk's content — never raw chunk content itself, so the message
 * row never carries anything beyond what the agent is meant to see.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->json('disambiguation_options')->nullable()->after('response_status');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('disambiguation_options');
        });
    }
};
