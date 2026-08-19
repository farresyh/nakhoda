<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-070 — Support Ticket. `created_by` is the sole ownership
 * boundary for edit/delete (#5/#6); `status` is founder-controlled only (#2),
 * `category`/`priority` are small fixed enums (#7), matching
 * unanswered_questions.status's DB-enum + model-constant convention rather
 * than notifications.type's open-string one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->string('subject');
            $table->enum('category', ['bug', 'feature_request', 'other'])->default('other');
            $table->enum('priority', ['low', 'medium', 'high'])->default('medium');
            $table->enum('status', ['open', 'in_progress', 'on_hold', 'solved'])->default('open');
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_tickets');
    }
};
