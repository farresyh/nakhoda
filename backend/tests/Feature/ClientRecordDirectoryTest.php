<?php

namespace Tests\Feature;

use App\Models\ClientRecord;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientRecordDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private function user(?Organization $org = null, string $role = 'agent', array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'organization_id' => ($org ?? Organization::factory()->create())->id,
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function record(User $owner, string $name, array $attributes = []): ClientRecord
    {
        return ClientRecord::query()->create($attributes + [
            'organization_id' => $owner->organization_id,
            'created_by' => $owner->id,
            'client_name' => $name,
            'date' => '2026-12-13',
        ]);
    }

    private function directory(array $query = []): string
    {
        return '/api/client-records?'.http_build_query(['directory' => 1] + $query);
    }

    public function test_plain_old_frontend_reads_still_return_the_complete_list_and_zero_is_literal(): void
    {
        $agent = $this->user();
        $this->record($agent, 'Amber');
        $match = $this->record($agent, 'Ruby0');

        $this->actingAs($agent)->getJson('/api/client-records')->assertOk()
            ->assertJsonCount(2, 'client_records')->assertJsonMissingPath('directory');
        $this->actingAs($agent)->getJson('/api/client-records?search=0')->assertOk()
            ->assertJsonCount(1, 'client_records')->assertJsonPath('client_records.0.id', $match->id);
    }

    public function test_directory_filters_the_whole_list_and_limits_renderable_rows_with_stable_order(): void
    {
        $agent = $this->user();
        $ids = [];
        for ($i = 0; $i < 21; $i++) {
            $ids[] = $this->record($agent, 'Same client', ['payment_status' => 'done'])->id;
        }
        $this->record($agent, 'Earliest overdue', ['date' => '2024-01-01', 'payment_status' => 'pending']);
        $this->actingAs($agent)->getJson($this->directory(['page' => 2, 'per_page' => 10]))->assertOk()
            ->assertJsonCount(10, 'client_records')
            ->assertJsonPath('client_records.0.id', $ids[10])
            ->assertJsonPath('client_records.9.id', $ids[1])
            ->assertJsonPath('directory.page', 2)
            ->assertJsonPath('directory.total', 22)
            ->assertJsonPath('directory.last_page', 3);

        $this->actingAs($agent)->getJson($this->directory([
            'filter' => ['payment_status' => 'pending'],
        ]))->assertOk()->assertJsonCount(1, 'client_records')->assertJsonPath('directory.total', 1)
            ->assertJsonPath('client_records.0.client_name', 'Earliest overdue');

        $this->actingAs($agent)->getJson($this->directory(['page' => 4]))->assertOk()
            ->assertJsonPath('directory.last_page', 3)->assertJsonCount(0, 'client_records');
    }

    public function test_search_is_case_insensitive_literal_substring_over_existing_fields(): void
    {
        $agent = $this->user();
        $matches = [
            $this->record($agent, 'Client 100%_Done'),
            $this->record($agent, 'Identifier example', ['ic_number' => 'AA%_bb']),
            $this->record($agent, 'Certificate example', ['certificate_number' => 'cert%_key']),
            $this->record($agent, 'Phone example', ['phone_number' => '01%_x']),
        ];
        $this->record($agent, '100 other Done', ['certificate_number' => 'ceRt-ab-key']);

        foreach ($matches as $i => $match) {
            $term = ['100%_done', 'aa%_BB', 'CERT%_KEY', '01%_X'][$i];
            $this->actingAs($agent)->getJson($this->directory(['filter' => ['search' => $term]]))
                ->assertOk()->assertJsonPath('directory.total', 1)->assertJsonPath('client_records.0.id', $match->id);
        }
    }

    public function test_directory_normal_roles_keep_visibility_and_existing_owner_sort(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->user($org, 'leader', ['name' => 'Zul']);
        $agent = $this->user($org, attributes: ['name' => 'Anis']);
        $foreign = $this->user(attributes: ['name' => 'Amira']);
        $data = ['date' => '2026-12-13', 'policy_status' => 'pending'];
        $agentRow = $this->record($agent, 'Original record', $data);
        $leaderRow = $this->record($leader, 'Supervisor record', $data + ['monthly_sen' => 300]);
        $this->record($foreign, 'Different org', $data);

        $this->actingAs($agent)->getJson($this->directory())->assertOk()
            ->assertJsonPath('directory.total', 1)->assertJsonPath('client_records.0.id', $agentRow->id);
        $this->actingAs($leader)->getJson($this->directory(['sort' => 'owner', 'direction' => 'asc']))
            ->assertOk()->assertJsonPath('directory.total', 2)
            ->assertJsonPath('client_records.0.id', $agentRow->id)
            ->assertJsonPath('client_records.1.id', $leaderRow->id);
        $this->actingAs($leader)->getJson($this->directory(['sort' => 'monthly_sen', 'direction' => 'asc']))
            ->assertOk()->assertJsonPath('client_records.0.id', $leaderRow->id)
            ->assertJsonPath('client_records.1.id', $agentRow->id);
    }

    public function test_directory_validates_page_size_sort_and_filters(): void
    {
        $agent = $this->user();
        $this->actingAs($agent)->getJson($this->directory([
            'page' => -1,
            'per_page' => 500,
            'sort' => 'not_a_column',
            'filter' => ['search' => str_repeat('a', 121)],
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['page', 'per_page', 'sort', 'filter.search']);
    }

    public function test_import_preview_finds_off_page_records_and_uses_the_same_owned_match_on_submit(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->user($org, 'leader');
        $agent = $this->user($org);
        $foreign = $this->user();
        $old = $this->record($leader, 'Previous owned match', ['ic_number' => 'QA-MATCH', 'date' => '2023-01-01']);
        $owned = $this->record($leader, 'Owned match', ['ic_number' => ' QA-MATCH ', 'date' => '2024-01-03']);
        $agentRow = $this->record($agent, 'Agent match', ['ic_number' => 'QA-MATCH']);
        $this->record($agent, 'Visible match', ['ic_number' => 'QA-OTHER']);
        $this->record($foreign, 'Another account', ['ic_number' => 'QA-FOREIGN']);
        ClientRecord::factory()->count(12)->create([
            'organization_id' => $org->id,
            'created_by' => $leader->id,
            'date' => '2026-12-13',
        ]);

        $this->actingAs($leader)->getJson($this->directory())->assertOk()
            ->assertJsonMissing(['id' => $owned->id]);
        $payload = ['ic_numbers' => ['QA-MATCH', 'QA-OTHER', 'QA-FOREIGN', 'QA-MISSING']];
        $this->actingAs($leader)->postJson('/api/client-records/import/preview', $payload)
            ->assertOk()->assertJsonCount(2, 'matches')
            ->assertJsonFragment(['id' => $owned->id, 'created_by' => $leader->id, 'client_name' => 'Owned match', 'ic_number' => 'QA-MATCH'])
            ->assertJsonFragment(['client_name' => 'Visible match'])
            ->assertJsonMissingPath('matches.0.phone_number')->assertJsonMissingPath('matches.0.organization_id')
            ->assertJsonMissing(['client_name' => 'Another account']);
        $this->actingAs($agent)->postJson('/api/client-records/import/preview', ['ic_numbers' => ['QA-MATCH']])
            ->assertOk()->assertJsonCount(1, 'matches')->assertJsonPath('matches.0.id', $agentRow->id);

        $this->actingAs($leader)->postJson('/api/client-records/import', [
            'mode' => 'overwrite',
            'records' => [['client_name' => 'Updated by import', 'ic_number' => 'QA-MATCH', 'date' => '2026-12-13']],
        ])->assertOk()->assertJsonPath('created', 0)->assertJsonPath('updated', 1);
        $this->assertSame('Updated by import', $owned->fresh()->client_name);
        $this->assertSame('Previous owned match', $old->fresh()->client_name);
        $this->assertSame('Agent match', $agentRow->fresh()->client_name);
    }
}
