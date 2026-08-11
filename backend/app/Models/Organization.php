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
    'subscription_status', 'trial_ends_at', 'enabled_modules',
    'llm_mode', 'byok_deepseek_api_key_encrypted', 'byok_openai_api_key_encrypted',
    'byok_groq_api_key_encrypted', 'byok_deepinfra_api_key_encrypted',
])]
class Organization extends Model
{
    use HasFactory;

    /**
     * Real bug caught during ADR-035 slice 3's browser verification, not by
     * inspection: Eloquent's `encrypted` cast decrypts on serialization too,
     * not just on direct attribute access — without this, GET /api/me
     * (`$request->user()->load('organization')`, called on every session)
     * was sending the DECRYPTED plaintext BYOK keys to every authenticated
     * user's browser, agent or leader. `LlmCredentialsController` (the one
     * legitimate place a decrypted key should leave the server) reads these
     * columns directly off the model instance, which still works fine —
     * `$hidden` only affects `toArray()`/`toJson()` serialization, never
     * direct property access.
     */
    protected $hidden = [
        'byok_deepseek_api_key_encrypted', 'byok_openai_api_key_encrypted', 'byok_groq_api_key_encrypted',
        'byok_deepinfra_api_key_encrypted',
    ];

    protected function casts(): array
    {
        return [
            // docs/adr.md ADR-035 #1 — AES via APP_KEY, decrypted only ever
            // server-side (GET /api/llm-credentials, never sent to the browser).
            'byok_deepseek_api_key_encrypted' => 'encrypted',
            'byok_openai_api_key_encrypted' => 'encrypted',
            // docs/adr.md ADR-040 #13 — same encrypted-at-rest treatment.
            'byok_groq_api_key_encrypted' => 'encrypted',
            // docs/adr.md ADR-042 — supersedes ADR-040 #2's Groq pick.
            'byok_deepinfra_api_key_encrypted' => 'encrypted',
            // docs/adr.md ADR-044 #12/#19 — per-org trial window.
            'trial_ends_at' => 'datetime',
            // docs/adr.md ADR-046 #1 — array of App\Support\FeatureModules keys.
            'enabled_modules' => 'array',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    // docs/adr.md ADR-044 #4 — history, newest period first.
    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class)->latest('period_start');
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
