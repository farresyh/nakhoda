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
        Schema::table('organizations', function (Blueprint $table) {
            // docs/adr.md ADR-046 #1 — array of App\Support\FeatureModules keys,
            // toggled from the Platform Admin panel, not a per-module boolean.
            $table->json('enabled_modules')->nullable()->after('knowledge_sharing_group_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('enabled_modules');
        });
    }
};
