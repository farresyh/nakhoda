<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Minimal, deliberately incomplete — see migration docblocks and
 * docs/adr.md ADR-023 #11/ADR-024 #3. Phase 8's Settings UI will extend
 * this table further, not replace it.
 */
#[Fillable(['organization_id', 'compliance_reminder_text', 'retrieval_similarity_threshold', 'unanswered_similarity_threshold'])]
class SystemSetting extends Model
{
    use BelongsToOrganization, HasFactory;
}
