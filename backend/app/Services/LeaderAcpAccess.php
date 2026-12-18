<?php

namespace App\Services;

use App\Models\LeaderAcpGrantEvent;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** One authority for the ACP session capability; an individual grant never mutates org modules. */
class LeaderAcpAccess
{
    public function allows(User $user): bool
    {
        $org = $user->organization;
        if (! $org || $org->status !== 'active' || $user->status !== 'active'
            || $user->must_change_password || (! $user->isLeader() && ! $user->isAgent())) {
            return false;
        }

        $modules = $org->enabled_modules ?? [];
        if (in_array('jw_calculators', $modules, true) && in_array('majestic_acp', $modules, true)) {
            return true;
        }

        return $user->isLeader() && $org->knowledge_sharing_group_id !== null
            && ($user->latestAcpDecision?->grantsAccessIn($org) ?? false);
    }

    public function assignment(User $user, Organization $organization): array
    {
        $event = $user->latestAcpDecision;

        return [
            'assigned' => $event?->grantsAccessIn($organization) ?? false,
            'revision' => $event?->id ?? 0,
        ];
    }

    /** Explicit desired state for a single platform-authorized user and the exact group displayed. */
    public function decide(int $organizationId, int $userId, int $groupId, int $expectedRevision, bool $grant, int $actorId): array
    {
        return DB::transaction(function () use ($organizationId, $userId, $groupId, $expectedRevision, $grant, $actorId) {
            // Same lock order as group reassignment: serialize decisions with changes of membership.
            $org = Organization::lockForUpdate()->findOrFail($organizationId);
            $user = $org->users()->lockForUpdate()->findOrFail($userId);
            abort_unless($org->knowledge_sharing_group_id === $groupId, 409, 'Sharing group changed. Reload before deciding.');
            abort_if($grant && ! $user->isLeader(), 422, 'Only a named leader can receive individual ACP access.');

            $current = $this->assignment($user, $org);
            if ($current['assigned'] === $grant) {
                return $current;
            }
            abort_unless($current['revision'] === $expectedRevision, 409, 'ACP assignment changed. Reload before deciding.');

            $event = $this->record($user, $org, $grant, $actorId);

            return ['assigned' => $grant, 'revision' => $event->id];
        }, 3);
    }

    /** Called only under the organization lock, before an actual group change. Returning later must not revive old grants. */
    public function endGroupMembership(Organization $organization, int $actorId): void
    {
        if ($organization->knowledge_sharing_group_id === null) {
            return;
        }

        $organization->users()->whereHas('latestAcpDecision', function ($query) use ($organization) {
            $query->where('granted', true)->where('sharing_group_id', $organization->knowledge_sharing_group_id)
                ->where('leader_acp_grant_events.organization_id', $organization->id);
        })->eachById(fn (User $user) => $this->record($user, $organization, false, $actorId));
    }

    private function record(User $user, Organization $organization, bool $grant, int $actorId): LeaderAcpGrantEvent
    {
        return LeaderAcpGrantEvent::create([
            'user_id' => $user->id,
            'organization_id' => $organization->id,
            'sharing_group_id' => $organization->knowledge_sharing_group_id,
            'granted' => $grant,
            'recorded_by' => $actorId,
            'created_at' => now(),
        ]);
    }
}
