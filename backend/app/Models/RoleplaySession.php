<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * docs/prd.md §8.5, docs/adr.md ADR-026. scenario_title/training_type_name/
 * product_id/customer_personality/difficulty/situation_brief are a
 * snapshot taken at creation (ADR-026 #9) — read these, not a live join
 * through scenario(), when displaying a past session or its coaching report.
 * status: active (no timeout, leaving-and-returning is how pause/resume
 * works — ADR-026 #2) / ended (coaching_* filled in) / abandoned (Restart,
 * ADR-026 #2 — no coaching report).
 */
#[Fillable([
    'organization_id', 'agent_id', 'roleplay_scenario_id', 'mode', 'practice_preset',
    'scenario_title', 'training_type_name', 'product_id', 'customer_personality',
    'difficulty', 'situation_brief', 'status',
    'coaching_strengths', 'coaching_improvement_areas', 'coaching_missed_concerns',
    'coaching_better_response_example', 'coaching_recommended_next_step', 'coaching_score',
    'ended_at',
])]
class RoleplaySession extends Model
{
    use BelongsToOrganization, HasFactory;

    protected function casts(): array
    {
        return [
            'coaching_strengths' => 'array',
            'coaching_improvement_areas' => 'array',
            'coaching_missed_concerns' => 'array',
            'ended_at' => 'datetime',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(RoleplayScenario::class, 'roleplay_scenario_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function turns(): HasMany
    {
        return $this->hasMany(RoleplayTurn::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(RoleplayMessage::class)->orderBy('id');
    }
}
