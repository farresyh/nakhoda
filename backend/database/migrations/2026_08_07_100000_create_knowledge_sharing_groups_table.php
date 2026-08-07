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
        // docs/adr.md ADR-030 — PM-manual membership only (no self-serve UI,
        // ADR-030 #8), so this table is deliberately just a label row; the
        // FK on organizations.knowledge_sharing_group_id is what actually
        // does the work.
        Schema::create('knowledge_sharing_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('knowledge_sharing_groups');
    }
};
