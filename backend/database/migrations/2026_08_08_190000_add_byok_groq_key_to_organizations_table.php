<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-040 #13 — Groq (voice transcription) joins the same
 * `llm_mode` toggle as DeepSeek/OpenAI (2026_08_08_160000_...) rather than
 * getting its own flag: an org is either full self-key or full platform,
 * never per-provider granularity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->text('byok_groq_api_key_encrypted')->nullable()->after('byok_openai_api_key_encrypted');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('byok_groq_api_key_encrypted');
        });
    }
};
