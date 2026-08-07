<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'name', 'code', 'vertical', 'provider_reference', 'display_name', 'status', 'knowledge_sharing_group_id',
    'tier', 'agent_limit', 'monthly_message_quota', 'monthly_roleplay_quota', 'per_agent_fair_use_pct',
])]
class Organization extends Model
{
    use HasFactory;

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    // docs/adr.md ADR-030 — PM-manual membership only (ADR-030 #8).
    public function knowledgeSharingGroup(): BelongsTo
    {
        return $this->belongsTo(KnowledgeSharingGroup::class);
    }

    /**
     * Other organizations sharing this one's knowledge_sharing_group, empty
     * when ungrouped. The single lookup every VisibleAcrossSharingGroup
     * caller goes through — never re-derive this membership query elsewhere.
     */
    public static function sharingGroupSiblingIds(int $organizationId): array
    {
        $groupId = static::query()->whereKey($organizationId)->value('knowledge_sharing_group_id');

        if (! $groupId) {
            return [];
        }

        return static::query()
            ->where('knowledge_sharing_group_id', $groupId)
            ->whereKeyNot($organizationId)
            ->pluck('id')
            ->all();
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function knowledgeCategories(): HasMany
    {
        return $this->hasMany(KnowledgeCategory::class);
    }

    public function knowledgeItems(): HasMany
    {
        return $this->hasMany(KnowledgeItem::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function systemSetting(): HasOne
    {
        return $this->hasOne(SystemSetting::class);
    }

    public function unansweredQuestions(): HasMany
    {
        return $this->hasMany(UnansweredQuestion::class);
    }

    // ADR-024 #7 — every new unanswered question notifies all of these,
    // there being no assignee yet to target more specifically.
    public function leaders(): HasMany
    {
        return $this->users()->where('role', 'leader');
    }

    public function roleplayTrainingTypes(): HasMany
    {
        return $this->hasMany(RoleplayTrainingType::class);
    }

    public function roleplayScenarios(): HasMany
    {
        return $this->hasMany(RoleplayScenario::class);
    }

    public function roleplaySessions(): HasMany
    {
        return $this->hasMany(RoleplaySession::class);
    }

    protected static function booted(): void
    {
        // ADR-026 #6 — every organization gets the 6 default training types
        // the moment it's created. The only creation path today is
        // DatabaseSeeder; a real onboarding flow (Future Phase) gets this
        // for free by going through Organization::create() rather than
        // needing to remember to call it separately.
        static::created(function (Organization $organization) {
            RoleplayTrainingType::seedDefaultsFor($organization);
        });
    }
}
