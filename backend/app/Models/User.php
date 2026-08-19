<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Mail\ResetPasswordMail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['organization_id', 'name', 'email', 'password', 'role', 'status', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function isLeader(): bool
    {
        return $this->role === 'leader';
    }

    public function isAgent(): bool
    {
        return $this->role === 'agent';
    }

    // docs/adr.md ADR-044 #1 — org_id is null for this role only.
    public function isPlatformAdmin(): bool
    {
        return $this->role === 'platform_admin';
    }

    // Deliberately not named notifications() — this class already has
    // Laravel's Notifiable trait (unused so far), whose own notifications()
    // relation points at the framework's polymorphic DatabaseNotification
    // table, not App\Models\Notification (docs/adr.md ADR-024 #7).
    public function appNotifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    // Phase 7 (docs/adr.md ADR-028 #12) — USER-4's per-agent summary on the
    // Team list. These four exist only for AgentController::index()'s
    // withCount/withAvg enrichment, not as general-purpose relations.
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'agent_id');
    }

    public function roleplaySessions(): HasMany
    {
        return $this->hasMany(RoleplaySession::class, 'agent_id');
    }

    public function endedRoleplaySessions(): HasMany
    {
        return $this->hasMany(RoleplaySession::class, 'agent_id')->where('status', 'ended');
    }

    public function unansweredQuestionsSubmitted(): HasMany
    {
        return $this->hasMany(UnansweredQuestion::class, 'agent_id');
    }

    // docs/adr.md ADR-068 #5 — override Laravel's default broker
    // notification (which would otherwise use its own generic Notification
    // class) to send our own branded ResetPasswordMail via the app's
    // established Mail::to()->send() pattern (same as CredentialDeliveryService).
    public function sendPasswordResetNotification($token): void
    {
        Mail::to($this->email)->send(new ResetPasswordMail($this, $token));
    }
}
