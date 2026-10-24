<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recording_analyses', function (Blueprint $table) {
            $table->string('upload_key_hash', 64)->nullable();
            $table->uuid('processing_token')->nullable();
            $table->timestampTz('processing_expires_at')->nullable();
            $table->timestampTz('audio_cleanup_after')->nullable();
            $table->index(['status', 'audio_cleanup_after'], 'recordings_audio_cleanup_due_index');
            $table->unsignedInteger('analysis_version')->default(0);
            $table->index(['status', 'processing_expires_at'], 'recordings_processing_expiry_index');
            $table->unique(['organization_id', 'agent_id', 'upload_key_hash'], 'recordings_upload_identity_unique');
        });

        // Preserve duplicate history: only the oldest still-known object key
        // becomes canonical. Cleared historical keys cannot be reconstructed.
        DB::table('recording_analyses')->whereNotNull('object_key')->orderBy('id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $hash = hash('sha256', $row->object_key);
                    $canonical = DB::table('recording_analyses')
                        ->where('organization_id', $row->organization_id)
                        ->where('agent_id', $row->agent_id)
                        ->where('upload_key_hash', $hash)->exists();
                    if (! $canonical) {
                        DB::table('recording_analyses')->where('id', $row->id)->update(['upload_key_hash' => $hash]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('recording_analyses', function (Blueprint $table) {
            $table->dropUnique('recordings_upload_identity_unique');
            $table->dropIndex('recordings_processing_expiry_index');
            $table->dropIndex('recordings_audio_cleanup_due_index');
            $table->dropColumn(['upload_key_hash', 'processing_token', 'processing_expires_at', 'audio_cleanup_after', 'analysis_version']);
        });
    }
};
