<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roleplay_sessions', function (Blueprint $table) {
            $table->string('practice_preset', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('roleplay_sessions', function (Blueprint $table) {
            $table->dropColumn('practice_preset');
        });
    }
};
