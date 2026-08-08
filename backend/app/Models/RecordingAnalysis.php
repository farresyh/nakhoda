<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * docs/adr.md ADR-040 #10 — "Analyze a Recording" (On-the-Spot Coach only).
 * status pipeline: uploaded -> transcribing -> ready_for_review -> analyzing
 * -> completed, or failed at any point. object_key is cleared once the audio
 * is deleted post-transcription (ADR-040 #9) — null doesn't mean "never
 * uploaded", check status instead.
 */
#[Fillable([
    'organization_id', 'agent_id', 'label', 'object_key', 'duration_seconds',
    'status', 'transcript', 'analysis_summary', 'analysis_moments', 'error_message',
])]
class RecordingAnalysis extends Model
{
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        return [
            'analysis_moments' => 'array',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }
}
