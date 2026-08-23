<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-077 — Client Tracker (generic, default for every org, not
 * module-gated). `created_by` is the sole ownership boundary (#2/#3): agent
 * sees own only, leader sees the whole org but agent-owned rows are
 * view-only. All columns except client_name/date are nullable. There is no
 * "No" column — the auto-increment id is the displayed serial number (#4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->string('client_name');
            $table->date('date');
            $table->string('ic_number')->nullable();
            $table->string('certificate_number')->nullable();
            $table->string('phone_number')->nullable();
            $table->enum('payment_status', ['done', 'pending'])->nullable();
            $table->integer('monthly_sen')->nullable();
            $table->integer('payment_collected')->nullable();
            $table->enum('payment_method', ['biro_angkasa', 'card', 'bank'])->nullable();
            $table->date('due_date')->nullable();
            $table->date('issue_date')->nullable();
            $table->enum('policy_status', ['inforce', 'lapsed', 'pending'])->nullable();
            $table->boolean('wasiat')->nullable();
            $table->date('birthday')->nullable();
            $table->string('area')->nullable();
            $table->string('school_name')->nullable();
            $table->boolean('retired')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_by']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_records');
    }
};
