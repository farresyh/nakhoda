<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-070 #8 — R2 presign pattern (RecordingAnalysis/
 * SubscriptionPayment), but the first of that family to actually store
 * filename/mime_type/size (needed to render a generic downloadable
 * attachment correctly — unlike RecordingAnalysis's audio-only object_key).
 * Belongs to one message, not the ticket directly (attachment rides along
 * with whichever reply carried it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_ticket_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_message_id')->constrained()->cascadeOnDelete();
            $table->string('object_key');
            $table->string('filename');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_attachments');
    }
};
