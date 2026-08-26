<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CHAT-14 (docs/prd.md §8.3, docs/adr.md ADR-023 #11) — read-only from the
 * API's point of view until Phase 8's Settings UI exists.
 */
class SystemSettingTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    public function test_returns_null_when_the_organization_has_not_customized_it(): void
    {
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->agent($organization))->getJson('/api/system-settings')->assertOk();

        $this->assertNull($response->json('compliance_reminder_text'));
    }

    public function test_returns_the_organizations_customized_text(): void
    {
        $organization = Organization::factory()->create();
        SystemSetting::factory()->create([
            'organization_id' => $organization->id,
            'compliance_reminder_text' => 'Never share full IC numbers in chat.',
        ]);

        $response = $this->actingAs($this->agent($organization))->getJson('/api/system-settings')->assertOk();

        $this->assertSame('Never share full IC numbers in chat.', $response->json('compliance_reminder_text'));
    }

    public function test_returns_the_organizations_chat_memory_turn_window(): void
    {
        $organization = Organization::factory()->create();
        SystemSetting::factory()->create([
            'organization_id' => $organization->id,
            'chat_memory_turn_window' => 5,
        ]);

        $response = $this->actingAs($this->agent($organization))->getJson('/api/system-settings')->assertOk();

        $this->assertSame(5, $response->json('chat_memory_turn_window'));
    }

    public function test_agent_only_sees_their_own_organizations_setting(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        SystemSetting::factory()->create(['organization_id' => $orgB->id, 'compliance_reminder_text' => 'Org B only.']);

        $response = $this->actingAs($this->agent($orgA))->getJson('/api/system-settings')->assertOk();

        $this->assertNull($response->json('compliance_reminder_text'));
    }
}
