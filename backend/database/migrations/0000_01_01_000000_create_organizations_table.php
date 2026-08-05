<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            // docs/prd.md §4 — Vertical & White-Label Design: informational, drives
            // default compliance-reminder templates and role-play scenario seeds.
            $table->string('vertical')->default('insurance');
            $table->string('provider_reference')->nullable();
            $table->string('display_name');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
