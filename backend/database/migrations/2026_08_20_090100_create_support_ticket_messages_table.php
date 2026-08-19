<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-070 #4 — one row per thread message, real `author_id` FK
 * (agent/leader/platform_admin), NOT the role-enum shape Message/RoleplayMessage
 * use for AI-chat turns. Messages are immutable once posted (no update route)
 * — clarify via a new reply, same audit-trail principle as Knowledge Audit Log.
 * organization_id is denormalized onto the child row, same reasoning as
 * messages.organization_id relative to conversations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users');
            $table->text('body');
            $table->timestamps();

            $table->index(['support_ticket_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_messages');
    }
};
