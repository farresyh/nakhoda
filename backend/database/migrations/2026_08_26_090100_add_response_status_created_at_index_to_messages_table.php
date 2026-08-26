<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-082 #12 — conversation-memory history fetch filters by
 * conversation_id+response_status and sorts by created_at every turn; the
 * existing index is single-column conversation_id only
 * (2026_08_05_120003_create_messages_table.php). Same composite-index
 * pattern as support_ticket_messages(support_ticket_id, created_at)
 * (2026_08_20_090100_create_support_ticket_messages_table.php).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->index(['conversation_id', 'response_status', 'created_at'], 'messages_conversation_status_created_index');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_conversation_status_created_index');
        });
    }
};
