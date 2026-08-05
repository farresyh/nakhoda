<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notification infra minimum (docs/adr.md ADR-016, ADR-024 #7) — pulled
 * forward from Phase 8 only far enough to satisfy UQ-11/NOTI-2/NOTI-3
 * (Mandatory). Full NOTI-1..6 (announcements, preferences, bulk actions)
 * stays Phase 8.
 *
 * `type` is a plain string, not a DB enum/check-constraint, unlike
 * unanswered_questions.status — deliberately, since NOTI-2/NOTI-4 already
 * name Phase 8 event types (incorrect-answer reports, announcements) that
 * will reuse this same table (ADR-024 #7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('body')->nullable();
            // Relative in-app path the notification opens when clicked
            // (ADR-024 #8) — e.g. /leader/unanswered-questions/5.
            $table->string('link')->nullable();
            $table->foreignId('unanswered_question_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
