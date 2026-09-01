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
#[Fillable([
    'organization_id', 'compliance_reminder_text', 'unanswered_similarity_threshold',
    'quick_start_prompts', 'welcome_message', 'fallback_message', 'enabled_languages',
    'chat_memory_turn_window', 'enable_web_search_fallback',
])]
class SystemSetting extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $casts = [
        'quick_start_prompts' => 'array',
        'enabled_languages' => 'array',
        'enable_web_search_fallback' => 'boolean',
    ];
}
