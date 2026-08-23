<?php

namespace Tests\Feature;

use App\Models\ClientRecord;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-077 — Client Tracker. Per-owner visibility split (#2):
 * agent = own records only (CUD), leader = whole org but agent-owned rows
 * are view-only (403 on update/delete). Org isolation via OrganizationScope
 * (cross-org records 404 on route binding). Filters: search/policy_status/
 * payment_status (#5).
 */
class ClientRecordTest extends TestCase
{
    use RefreshDatabase;

    private function user(Organization $organization, string $role): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function record(Organization $organization, User $owner, array $overrides = []): ClientRecord
    {
        return ClientRecord::factory()->create(array_merge([
            'organization_id' => $organization->id,
            'created_by' => $owner->id,
        ], $overrides));
    }

    public function test_agent_can_create_list_update_and_delete_own_record(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->user($organization, 'agent');

        $create = $this->actingAs($agent)->postJson('/api/client-records', [
            'client_name' => 'Ahmad bin Ali',
            'date' => '2026-08-23',
            'ic_number' => '820101-10-1234',
            'monthly_sen' => 120000,
            'policy_status' => 'inforce',
        ]);

        $create->assertCreated();
        $create->assertJsonPath('client_record.client_name', 'Ahmad bin Ali');
        $create->assertJsonPath('client_record.date', '2026-08-23');
        $create->assertJsonPath('client_record.monthly_sen', 120000);
        $create->assertJsonPath('client_record.created_by', $agent->id);

        $recordId = $create->json('client_record.id');

        $this->actingAs($agent)->getJson('/api/client-records')
            ->assertOk()
            ->assertJsonPath('client_records.0.id', $recordId);

        $this->actingAs($agent)->putJson("/api/client-records/{$recordId}", [
            'client_name' => 'Ahmad bin Ali (Renamed)',
        ])
            ->assertOk()
            ->assertJsonPath('client_record.client_name', 'Ahmad bin Ali (Renamed)');

        $this->actingAs($agent)->deleteJson("/api/client-records/{$recordId}")
            ->assertNoContent();

        $this->actingAs($agent)->getJson('/api/client-records')
            ->assertOk()
            ->assertJsonCount(0, 'client_records');
    }

    public function test_agent_only_sees_own_records(): void
    {
        $organization = Organization::factory()->create();
        $agentA = $this->user($organization, 'agent');
        $agentB = $this->user($organization, 'agent');

        $this->record($organization, $agentA, ['client_name' => 'Agent A Client']);
        $this->record($organization, $agentB, ['client_name' => 'Agent B Client']);

        $this->actingAs($agentA)->getJson('/api/client-records')
            ->assertOk()
            ->assertJsonCount(1, 'client_records')
            ->assertJsonPath('client_records.0.client_name', 'Agent A Client');
    }

    public function test_agent_cannot_edit_or_delete_another_agents_record(): void
    {
        $organization = Organization::factory()->create();
        $agentA = $this->user($organization, 'agent');
        $agentB = $this->user($organization, 'agent');
        $record = $this->record($organization, $agentB, ['client_name' => 'Agent B Client']);

        $this->actingAs($agentA)->putJson("/api/client-records/{$record->id}", ['client_name' => 'Hijacked'])
            ->assertForbidden();

        $this->actingAs($agentA)->deleteJson("/api/client-records/{$record->id}")
            ->assertForbidden();
    }

    public function test_leader_sees_whole_org_including_owner(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->user($organization, 'leader');
        $agent = $this->user($organization, 'agent');

        $agentRecord = $this->record($organization, $agent, ['client_name' => 'Agent B Client']);
        $this->record($organization, $leader, ['client_name' => 'Leader Own Client']);

        $this->actingAs($leader)->getJson('/api/client-records')
            ->assertOk()
            ->assertJsonCount(2, 'client_records');

        // Both rows are present and the agent-owned one carries the owner
        // (rows are date-ordered, not creation-ordered, so assert by lookup).
        $rows = collect($this->actingAs($leader)->getJson('/api/client-records')->json('client_records'));
        $this->assertTrue($rows->contains('client_name', 'Agent B Client'));
        $this->assertTrue($rows->contains('client_name', 'Leader Own Client'));
        $this->assertEquals($agent->id, $rows->firstWhere('client_name', 'Agent B Client')['creator']['id']);
    }

    public function test_leader_cannot_edit_or_delete_an_agents_record_but_can_own(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->user($organization, 'leader');
        $agent = $this->user($organization, 'agent');

        $agentRecord = $this->record($organization, $agent, ['client_name' => 'Agent B Client']);
        $leaderRecord = $this->record($organization, $leader, ['client_name' => 'Leader Own Client']);

        // View-only on the agent's record — 403, server-enforced (ADR-077 #2).
        $this->actingAs($leader)->putJson("/api/client-records/{$agentRecord->id}", ['client_name' => 'Nope'])
            ->assertForbidden();
        $this->actingAs($leader)->deleteJson("/api/client-records/{$agentRecord->id}")
            ->assertForbidden();

        // Full control over the leader's own record.
        $this->actingAs($leader)->putJson("/api/client-records/{$leaderRecord->id}", ['client_name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('client_record.client_name', 'Renamed');
        $this->actingAs($leader)->deleteJson("/api/client-records/{$leaderRecord->id}")
            ->assertNoContent();
    }

    public function test_org_isolation_cross_org_records_404_and_lists_never_leak(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $agentA = $this->user($orgA, 'agent');
        $agentB = $this->user($orgB, 'agent');

        $recordA = $this->record($orgA, $agentA, ['client_name' => 'Org A Client']);

        // Org B user cannot reach Org A's record by id (route-model binding 404).
        $this->actingAs($agentB)->getJson('/api/client-records')->assertOk()->assertJsonCount(0, 'client_records');
        $this->actingAs($agentB)->putJson("/api/client-records/{$recordA->id}", ['client_name' => 'X'])->assertNotFound();
        $this->actingAs($agentB)->deleteJson("/api/client-records/{$recordA->id}")->assertNotFound();
    }

    public function test_index_filters_search_and_statuses(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->user($organization, 'agent');

        $this->record($organization, $agent, ['client_name' => 'Ahmad Ali', 'policy_status' => 'inforce', 'payment_status' => 'done', 'ic_number' => '820101-10-1234']);
        $this->record($organization, $agent, ['client_name' => 'Siti Aminah', 'policy_status' => 'lapsed', 'payment_status' => 'pending']);
        $this->record($organization, $agent, ['client_name' => 'Ahmad Zul', 'policy_status' => 'pending', 'payment_status' => 'done']);

        // search matches client_name / ic_number / phone / certificate.
        $this->actingAs($agent)->getJson('/api/client-records?search=Ahmad')
            ->assertOk()
            ->assertJsonCount(2, 'client_records');
        $this->actingAs($agent)->getJson('/api/client-records?search=820101')
            ->assertOk()
            ->assertJsonCount(1, 'client_records');

        $this->actingAs($agent)->getJson('/api/client-records?policy_status=lapsed')
            ->assertOk()
            ->assertJsonCount(1, 'client_records')
            ->assertJsonPath('client_records.0.client_name', 'Siti Aminah');

        $this->actingAs($agent)->getJson('/api/client-records?payment_status=done')
            ->assertOk()
            ->assertJsonCount(2, 'client_records');

        // Combined search + status (both "Ahmad" records are payment_status=done).
        $this->actingAs($agent)->getJson('/api/client-records?search=Ahmad&payment_status=done')
            ->assertOk()
            ->assertJsonCount(2, 'client_records');
    }

    public function test_store_requires_client_name_and_date(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->user($organization, 'agent');

        $this->actingAs($agent)->postJson('/api/client-records', ['client_name' => 'No Date Here'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');

        $this->actingAs($agent)->postJson('/api/client-records', ['date' => '2026-08-23'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_name');
    }

    public function test_store_rejects_invalid_enum_values(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->user($organization, 'agent');

        $this->actingAs($agent)->postJson('/api/client-records', [
            'client_name' => 'X',
            'date' => '2026-08-23',
            'policy_status' => 'paid_off',
            'payment_status' => 'maybe',
            'payment_method' => 'cash',
            'payment_collected' => 5,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['policy_status', 'payment_status', 'payment_method', 'payment_collected']);
    }

    public function test_dates_serialize_as_yyyymmdd(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->user($organization, 'leader');

        $record = $this->record($organization, $leader, [
            'client_name' => 'Serialized Dates',
            'date' => '2026-08-23',
            'due_date' => '2026-09-23',
            'issue_date' => '2026-08-20',
            'birthday' => '1990-01-01',
        ]);

        $this->actingAs($leader)->getJson('/api/client-records')
            ->assertOk()
            ->assertJsonPath('client_records.0.date', '2026-08-23')
            ->assertJsonPath('client_records.0.due_date', '2026-09-23')
            ->assertJsonPath('client_records.0.issue_date', '2026-08-20')
            ->assertJsonPath('client_records.0.birthday', '1990-01-01');
    }
}
