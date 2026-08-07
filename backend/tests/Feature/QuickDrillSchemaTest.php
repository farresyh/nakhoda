<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\RoleplayMessage;
use App\Models\RoleplaySession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 0 (docs/adr.md ADR-033, build order) — the two new columns
 * (roleplay_sessions.mode, roleplay_messages.round_feedback). No new
 * tables (ADR-033 #2) — Quick Drill reuses roleplay_sessions/messages
 * entirely, so there's nothing else to verify org-isolation for here;
 * both models already inherit BelongsToOrganization unchanged.
 */
class QuickDrillSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_roleplay_session_defaults_to_full_scenario_mode(): void
    {
        $session = RoleplaySession::factory()->create()->fresh();

        $this->assertSame('full_scenario', $session->mode);
    }

    public function test_roleplay_session_mode_is_mass_assignable(): void
    {
        $organization = Organization::factory()->create();
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'mode' => 'quick_drill',
        ]);

        $this->assertSame('quick_drill', $session->fresh()->mode);
    }

    public function test_roleplay_message_round_feedback_defaults_null_and_is_mass_assignable(): void
    {
        $organization = Organization::factory()->create();
        $withoutFeedback = RoleplayMessage::factory()->create(['organization_id' => $organization->id]);
        $this->assertNull($withoutFeedback->fresh()->round_feedback);

        $withFeedback = RoleplayMessage::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'round_feedback' => 'Good, but ask a discovery question before pitching the add-on.',
        ]);
        $this->assertSame(
            'Good, but ask a discovery question before pitching the add-on.',
            $withFeedback->fresh()->round_feedback
        );
    }
}
