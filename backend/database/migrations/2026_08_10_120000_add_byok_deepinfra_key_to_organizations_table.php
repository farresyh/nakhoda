<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-042 — supersedes ADR-040 #2's Groq pick (PAYG blocked,
 * enterprise-contact-only). Same llm_mode toggle as every other provider,
 * not a new flag. byok_groq_api_key_encrypted stays on the table as a
 * rollback path until the DeepInfra swap is verified stable in production.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->text('byok_deepinfra_api_key_encrypted')->nullable()->after('byok_groq_api_key_encrypted');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('byok_deepinfra_api_key_encrypted');
        });
    }
};
