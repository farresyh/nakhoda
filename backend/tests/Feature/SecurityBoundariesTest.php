<?php

namespace Tests\Feature;

use App\Jobs\ChunkKnowledgeVersion;
use App\Models\ClientRecord;
use App\Models\FaraidCase;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeSharingGroup;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\SupportTicket;
use App\Models\UnansweredQuestion;
use App\Models\User;
use App\Support\OrgSequenceNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SecurityBoundariesTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'organization_id' => null,
            'role' => 'platform_admin',
            'status' => 'active',
        ]);
    }

    public function test_platform_admin_is_blocked_from_organization_scoped_routes(): void
    {
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        ClientRecord::factory()->create(['organization_id' => $organization->id, 'created_by' => $agent->id]);
        SupportTicket::create([
            'organization_id' => $organization->id,
            'created_by' => $agent->id,
            'subject' => 'Tenant ticket',
            'category' => 'bug',
            'status' => 'open',
        ]);

        $admin = $this->platformAdmin();
        config(['internal.api_secret' => 'test-internal-secret']);

        $this->actingAs($admin)->getJson('/api/client-records')->assertStatus(403);
        $this->actingAs($admin)->getJson('/api/support-tickets')->assertStatus(403);
        $this->actingAs($admin)->getJson('/api/dashboard')->assertStatus(403);
        $this->actingAs($admin)->getJson('/api/products')->assertStatus(403);
        $this->actingAs($admin)->getJson('/api/roleplay-scenarios')->assertStatus(403);
        $this->actingAs($admin)->getJson('/api/system-settings')->assertStatus(403);
        $this->actingAs($admin)->getJson('/api/usage/check')->assertStatus(403);
        $this->actingAs($admin)->getJson('/api/faraid/rules')->assertStatus(403);
        $this->actingAs($admin)->postJson('/api/retrieve', ['query' => 'test'])->assertStatus(403);
        $this->actingAs($admin)
            ->withHeader('X-Internal-Api-Secret', 'test-internal-secret')
            ->getJson('/api/llm-credentials')
            ->assertStatus(403);
    }

    public function test_platform_admin_retains_access_to_shared_account_and_notification_routes(): void
    {
        $admin = $this->platformAdmin();
        Notification::factory()->create([
            'organization_id' => null,
            'user_id' => $admin->id,
            'type' => 'support_ticket_created',
            'title' => 'New ticket',
        ]);

        $this->actingAs($admin)->getJson('/api/me')->assertOk();
        $this->actingAs($admin)
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'notifications');
        $this->actingAs($admin)->getJson('/api/platform/organizations')->assertOk();
    }

    public function test_reset_password_route_is_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/reset-password', [
                'token' => 'invalid-token',
                'email' => 'missing@example.com',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])->assertStatus(422);
        }

        $this->postJson('/api/reset-password', [
            'token' => 'invalid-token',
            'email' => 'missing@example.com',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertStatus(429);
    }

    public function test_resolve_via_publish_stamps_published_at_for_sharing_group_visibility(): void
    {
        Queue::fake();

        $group = KnowledgeSharingGroup::create(['name' => 'Test Group']);
        $authorOrg = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $siblingOrg = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $leader = User::factory()->create(['organization_id' => $authorOrg->id, 'role' => 'leader', 'status' => 'active']);
        $agent = User::factory()->create(['organization_id' => $authorOrg->id, 'role' => 'agent', 'status' => 'active']);
        $siblingAgent = User::factory()->create(['organization_id' => $siblingOrg->id, 'role' => 'agent', 'status' => 'active']);

        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $authorOrg->id,
            'agent_id' => $agent->id,
            'status' => 'pending_review',
            'question_text' => 'What is the waiting period for critical illness?',
        ]);

        $this->actingAs($leader)
            ->postJson("/api/leader/unanswered-questions/{$question->id}/resolve", [
                'mode' => 'publish',
                'title' => 'Critical illness waiting period',
                'approved_content' => 'The waiting period is 60 days from policy inception.',
                'confirm_pii_removed' => true,
            ])
            ->assertOk();

        $item = KnowledgeItem::withoutGlobalScopes()->where('organization_id', $authorOrg->id)->firstOrFail();
        $this->assertSame('published', $item->status);
        $this->assertNotNull($item->published_at);
        Queue::assertPushed(ChunkKnowledgeVersion::class);

        $chunk = KnowledgeChunk::factory()->create([
            'organization_id' => $authorOrg->id,
            'knowledge_version_id' => $item->current_version_id,
            'chunk_source_field' => 'approved_content',
            'chunk_index' => 0,
            'content' => 'The waiting period is 60 days from policy inception.',
        ]);

        $this->actingAs($siblingAgent)
            ->getJson("/api/knowledge-chunks/{$chunk->id}")
            ->assertOk();
    }

    public function test_faraid_case_numbers_do_not_collide_after_deletion(): void
    {
        $organization = Organization::factory()->create([
            'enabled_modules' => ['faraid_calculator', 'faraid_estate'],
        ]);
        $agent = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);

        $first = $this->actingAs($agent)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE'])
            ->assertCreated()
            ->json('faraid_case');
        $second = $this->actingAs($agent)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'FEMALE'])
            ->assertCreated()
            ->json('faraid_case');

        $this->assertSame('FRD-00001', $first['case_number']);
        $this->assertSame('FRD-00002', $second['case_number']);

        $this->actingAs($agent)
            ->deleteJson("/api/faraid/cases/{$first['id']}")
            ->assertNoContent();

        $third = $this->actingAs($agent)
            ->postJson('/api/faraid/cases', ['deceased_gender' => 'MALE'])
            ->assertCreated()
            ->json('faraid_case');

        $this->assertSame('FRD-00003', $third['case_number']);
    }

    public function test_org_sequence_number_recovers_from_unique_collision_inside_transaction(): void
    {
        $organization = Organization::factory()->create();
        $agent = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);

        FaraidCase::create([
            'organization_id' => $organization->id,
            'owner_id' => $agent->id,
            'case_number' => 'FRD-00001',
            'status' => 'draft',
            'mode' => 'quick',
            'deceased_gender' => 'MALE',
            'rule_profile_key' => 'selangor_mais_syafii_v1',
            'net_estate_status' => 'unresolved',
            'wasiat_validation_status' => 'NONE',
            'wasiat_beneficiary_is_heir' => 'UNKNOWN',
            'wasiat_heirs_consented' => 'UNKNOWN',
            'harta_sepencarian_claim_status' => 'NONE',
        ]);

        $attempts = 0;
        $created = DB::transaction(function () use ($organization, $agent, &$attempts) {
            return OrgSequenceNumber::createWithNextNumber(
                FaraidCase::class,
                $organization->id,
                'case_number',
                'FRD',
                function (string $candidate) use ($organization, $agent, &$attempts) {
                    $attempts++;
                    $forced = $attempts === 1 ? 'FRD-00001' : $candidate;

                    return FaraidCase::create([
                        'organization_id' => $organization->id,
                        'owner_id' => $agent->id,
                        'case_number' => $forced,
                        'status' => 'draft',
                        'mode' => 'quick',
                        'deceased_gender' => 'MALE',
                        'rule_profile_key' => 'selangor_mais_syafii_v1',
                        'net_estate_status' => 'unresolved',
                        'wasiat_validation_status' => 'NONE',
                        'wasiat_beneficiary_is_heir' => 'UNKNOWN',
                        'wasiat_heirs_consented' => 'UNKNOWN',
                        'harta_sepencarian_claim_status' => 'NONE',
                    ]);
                },
            );
        });

        $this->assertSame(2, $attempts);
        $this->assertSame('FRD-00003', $created->case_number);
    }
}
