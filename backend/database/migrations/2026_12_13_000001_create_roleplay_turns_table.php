<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The additive foreign keys briefly lock their referenced tables.
        // On PostgreSQL, fail the deployment instead of queueing writes
        // behind a migration that is waiting on a busy parent table.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }

        Schema::create('roleplay_turns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('roleplay_session_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_turn_id');
            $table->string('message_hash', 64);
            $table->enum('state', ['pending', 'ready', 'completed', 'discarded']);
            $table->text('agent_text')->nullable();
            $table->text('staged_reply')->nullable();
            $table->uuid('lease_token')->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            // A replay after code rollback must not append a reply to stale history.
            $table->unsignedBigInteger('history_message_id')->nullable();
            $table->foreignId('agent_message_id')->nullable()->constrained('roleplay_messages')->cascadeOnDelete();
            $table->foreignId('reply_message_id')->nullable()->constrained('roleplay_messages')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['roleplay_session_id', 'client_turn_id']);
            $table->index(['roleplay_session_id', 'state']);
            $table->index('organization_id');
        });
    }

    public function down(): void
    {
        if (DB::table('roleplay_turns')->exists()) {
            throw new RuntimeException('Retain the nonempty roleplay turn ledger; roll back code only.');
        }

        Schema::dropIfExists('roleplay_turns');
    }
};
