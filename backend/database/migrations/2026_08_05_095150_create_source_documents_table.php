<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->enum('source_type', ['upload', 'paste']);
            // Null for source_type=paste — there's no file, just pasted text
            // that goes straight into extracted_text below.
            $table->string('original_filename')->nullable();
            $table->string('file_path')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            // pending: queued: processing: extraction job running; extracted:
            // Peringkat 1 (Laravel) done, awaiting Peringkat 2 (Next.js AI
            // suggestion, ADR-022 #5); completed: draft knowledge_item
            // enriched; failed: extraction failed (e.g. scanned/no text
            // layer PDF), never reaches the AI step (docs/adr.md ADR-022 #1).
            $table->enum('status', ['pending', 'processing', 'extracted', 'completed', 'failed'])->default('pending');
            $table->text('error_message')->nullable();
            $table->longText('extracted_text')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_documents');
    }
};
