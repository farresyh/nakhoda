<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-035 #1 — `llm_mode` lands on `organizations`, not
 * `system_settings`, because UsageService::isBypassed() (ADR-032) already
 * reads this exact column name/location, written before the column existed.
 * Two BYOK keys (not one) since the platform itself already splits
 * DeepSeek (completion) from OpenAI (embedding + roleplay GPT-4o) —
 * `encrypted` cast (Eloquent, AES via APP_KEY) applied in the model, not
 * here; migration just declares plain nullable text columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->enum('llm_mode', ['platform', 'byok'])->default('platform')->after('per_agent_fair_use_pct');
            $table->text('byok_deepseek_api_key_encrypted')->nullable()->after('llm_mode');
            $table->text('byok_openai_api_key_encrypted')->nullable()->after('byok_deepseek_api_key_encrypted');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['llm_mode', 'byok_deepseek_api_key_encrypted', 'byok_openai_api_key_encrypted']);
        });
    }
};
