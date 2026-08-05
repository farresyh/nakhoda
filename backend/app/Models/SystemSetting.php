<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Minimal, deliberately incomplete — see migration docblock and
 * docs/adr.md ADR-023 #11. Only compliance_reminder_text and
 * retrieval_similarity_threshold exist until Phase 8's Settings UI extends
 * this table.
 */
#[Fillable(['organization_id', 'compliance_reminder_text', 'retrieval_similarity_threshold'])]
class SystemSetting extends Model
{
    use BelongsToOrganization, HasFactory;
}
