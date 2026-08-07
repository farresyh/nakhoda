<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-029 #12/#13, ADR-032 #6. `tier` is a label only —
 * enforcement always reads the numeric columns directly, never derives
 * them from the enum (ADR-029 #13). Column defaults encode Tier 1's
 * numbers (ADR-029 #12) since that's what any newly-created real org
 * should start on; `demo-insurance` is backfilled below to tier=custom
 * with high limits so it never trips real caps during ordinary dev/manual
 * testing (ADR-032 #6) — any other org existing at migration time would
 * get the same real Tier 1 treatment as a genuine new org, which is
 * correct (there are none besides demo-insurance as of this migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->enum('tier', ['1', '2', '3', 'custom'])->default('1')->after('knowledge_sharing_group_id');
            $table->unsignedInteger('agent_limit')->default(5)->after('tier');
            $table->unsignedInteger('monthly_message_quota')->default(300)->after('agent_limit');
            $table->unsignedInteger('monthly_roleplay_quota')->default(10)->after('monthly_message_quota');
            $table->unsignedInteger('per_agent_fair_use_pct')->default(40)->after('monthly_roleplay_quota');
        });

        DB::table('organizations')->where('code', 'demo-insurance')->update([
            'tier' => 'custom',
            'agent_limit' => 99999,
            'monthly_message_quota' => 99999,
            'monthly_roleplay_quota' => 99999,
        ]);
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn([
                'tier',
                'agent_limit',
                'monthly_message_quota',
                'monthly_roleplay_quota',
                'per_agent_fair_use_pct',
            ]);
        });
    }
};
