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

    // docs/adr.md ADR-083 — bulk import. The frontend normalizes CSV rows and
    // previews before submitting; the endpoint re-validates every row and
    // re-derives duplicate classification against records the caller owns.

    private function importPayload(array $records, string $mode = 'create_all'): array
    {
        return ['mode' => $mode, 'records' => $records];
    }

    public function test_import_create_all_inserts_every_row_as_owner(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->user($organization, 'agent');

        $this->actingAs($agent)->postJson('/api/client-records/import', $this->importPayload([
            ['client_name' => 'Ahmad', 'date' => '2026-08-23', 'ic_number' => '820101-10-1234', 'policy_status' => 'inforce'],
            ['client_name' => 'Siti', 'date' => '2026-08-23', 'ic_number' => '830202-11-5678', 'monthly_sen' => 120000, 'payment_status' => 'done'],
        ]))
            ->assertOk()
            ->assertJsonPath('created', 2)
            ->assertJsonPath('updated', 0)
            ->assertJsonPath('duplicates_skipped', 0)
            ->assertJsonCount(0, 'skipped');

        $rows = ClientRecord::query()->orderBy('client_name')->get();
        $this->assertCount(2, $rows);
        $this->assertTrue($rows->every(fn ($r) => $r->created_by === $agent->id));
        $this->assertTrue($rows->every(fn ($r) => $r->organization_id === $organization->id));
    }

    public function test_import_skip_duplicates_keeps_existing_row(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->user($organization, 'agent');
        $this->record($organization, $agent, ['client_name' => 'Existing', 'ic_number' => '820101-10-1234']);

        $this->actingAs($agent)->postJson('/api/client-records/import', $this->importPayload([
            ['client_name' => 'Existing', 'date' => '2026-08-23', 'ic_number' => '820101-10-1234'],
            ['client_name' => 'Fresh', 'date' => '2026-08-23', 'ic_number' => '999999-99-9999'],
        ], 'skip_duplicates'))
            ->assertOk()
            ->assertJsonPath('created', 1)
            ->assertJsonPath('duplicates_skipped', 1);

        $this->assertCount(2, ClientRecord::query()->get());
    }

    public function test_import_overwrite_updates_only_own_existing_record(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->user($organization, 'agent');
        $existing = $this->record($organization, $agent, ['client_name' => 'Old Name', 'ic_number' => '820101-10-1234']);

        $this->actingAs($agent)->postJson('/api/client-records/import', $this->importPayload([
            ['client_name' => 'New Name', 'date' => '2026-08-23', 'ic_number' => '820101-10-1234', 'policy_status' => 'lapsed'],
        ], 'overwrite'))
            ->assertOk()
            ->assertJsonPath('created', 0)
            ->assertJsonPath('updated', 1)
            ->assertJsonPath('duplicates_skipped', 0);

        $this->assertCount(1, ClientRecord::query()->get());
        $this->assertDatabaseHas('client_records', [
            'id' => $existing->id,
            'client_name' => 'New Name',
            'policy_status' => 'lapsed',
        ]);
    }

    public function test_import_leader_overwriting_agents_ic_creates_new_row_not_update(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->user($organization, 'leader');
        $agent = $this->user($organization, 'agent');
        $this->record($organization, $agent, ['client_name' => 'Agent Owns This', 'ic_number' => '820101-10-1234']);

        // Same IC, but the row is owned by the agent — the leader must NOT
        // overwrite it (ADR-077 #2 ownership rule, same bar as update()'s 403).
        $this->actingAs($leader)->postJson('/api/client-records/import', $this->importPayload([
            ['client_name' => 'Leader Duplicate', 'date' => '2026-08-23', 'ic_number' => '820101-10-1234'],
        ], 'overwrite'))
            ->assertOk()
            ->assertJsonPath('created', 1)
            ->assertJsonPath('updated', 0)
            ->assertJsonPath('duplicates_skipped', 0);

        $this->assertCount(2, ClientRecord::query()->get());
        $this->assertDatabaseHas('client_records', ['client_name' => 'Leader Duplicate']);
        $this->assertDatabaseHas('client_records', ['client_name' => 'Agent Owns This']);
    }

    public function test_import_skips_invalid_rows_and_reports_reasons(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->user($organization, 'agent');

        $response = $this->actingAs($agent)->postJson('/api/client-records/import', $this->importPayload([
            ['client_name' => 'Valid One', 'date' => '2026-08-23'],
            ['client_name' => 'Bad Enum', 'date' => '2026-08-23', 'policy_status' => 'paid_off'],
            ['date' => '2026-08-23'],
            ['client_name' => 'Bad Date', 'date' => 'not-a-date'],
        ]))
            ->assertOk()
            ->assertJsonPath('created', 1)
            ->assertJsonCount(3, 'skipped');

        $this->assertCount(1, ClientRecord::query()->get());
        $this->assertEquals([2, 3, 4], array_column($response->json('skipped'), 'row'));
    }

    public function test_import_validates_mode_and_record_limit(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->user($organization, 'agent');

        $this->actingAs($agent)->postJson('/api/client-records/import', $this->importPayload([], 'create_all'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('records');

        $this->actingAs($agent)->postJson('/api/client-records/import', $this->importPayload([
            ['client_name' => 'X', 'date' => '2026-08-23'],
        ], 'rewrite_everything'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('mode');

        $many = array_map(fn () => ['client_name' => 'X', 'date' => '2026-08-23'], range(1, 501));
        $this->actingAs($agent)->postJson('/api/client-records/import', $this->importPayload($many))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('records');
    }

    public function test_import_requires_authentication(): void
    {
        $this->postJson('/api/client-records/import', $this->importPayload([
            ['client_name' => 'X', 'date' => '2026-08-23'],
        ]))->assertUnauthorized();
    }
}
