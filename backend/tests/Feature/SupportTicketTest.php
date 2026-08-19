<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Organization;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-070 — org-side (agent+leader). #1's visibility split
 * (agent=own only, leader=org-wide, but no edit/delete on someone else's
 * ticket), #2's founder-only status, #3's auto-reopen, #6's delete-only-
 * while-open.
 */
class SupportTicketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'filesystems.disks.r2.key' => 'test-access-key',
            'filesystems.disks.r2.secret' => 'test-secret-key',
            'filesystems.disks.r2.bucket' => 'test-bucket',
            'filesystems.disks.r2.endpoint' => 'https://test-account.r2.cloudflarestorage.com',
        ]);
    }

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    private function leader(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
    }

    private function platformAdmin(): User
    {
        return User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active']);
    }

    public function test_agent_can_create_a_ticket_with_an_initial_message_and_it_notifies_platform_admins(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $admin = $this->platformAdmin();

        // priority deliberately sent by the submitter anyway (ADR-070 #7,
        // corrected) — must be silently ignored, not just absent from the UI.
        $response = $this->actingAs($agent)->postJson('/api/support-tickets', [
            'subject' => 'Chat button tak jalan',
            'category' => 'bug',
            'priority' => 'high',
            'body' => 'Bila saya tekan hantar, takde apa berlaku.',
        ])->assertCreated();

        $ticketId = $response->json('support_ticket.id');
        $this->assertNull($response->json('support_ticket.priority'));
        $this->assertDatabaseHas('support_tickets', [
            'id' => $ticketId,
            'organization_id' => $organization->id,
            'created_by' => $agent->id,
            'category' => 'bug',
            'priority' => null,
            'status' => 'open',
        ]);
        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticketId,
            'organization_id' => $organization->id,
            'author_id' => $agent->id,
        ]);
        $this->assertSame(1, Notification::where('user_id', $admin->id)->where('type', 'support_ticket_created')->count());
    }

    public function test_agent_index_only_returns_their_own_tickets(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $this->createTicket($organization, $agent);
        $this->createTicket($organization, $otherAgent);

        $response = $this->actingAs($agent)->getJson('/api/support-tickets')->assertOk();

        $this->assertCount(1, $response->json('support_tickets.data'));
        $this->assertSame(1, $response->json('counts.total'));
    }

    public function test_leader_index_returns_all_org_tickets(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $leader = $this->leader($organization);
        $this->createTicket($organization, $agent);
        $this->createTicket($organization, $leader);

        $response = $this->actingAs($leader)->getJson('/api/support-tickets')->assertOk();

        $this->assertCount(2, $response->json('support_tickets.data'));
    }

    public function test_agent_cannot_view_another_agents_ticket(): void
    {
        $organization = Organization::factory()->create();
        $owner = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $ticket = $this->createTicket($organization, $owner);

        $this->actingAs($otherAgent)->getJson("/api/support-tickets/{$ticket->id}")->assertForbidden();
    }

    public function test_a_leader_from_another_organization_cannot_reach_the_ticket_at_all(): void
    {
        // Tenant isolation (AGENTS.md's non-negotiable rule) — cross-org
        // route-model binding is scoped out entirely by OrganizationScope,
        // so this is a 404 (never found), not a 403 (found but forbidden).
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $foreignLeader = $this->leader($otherOrganization);
        $ticket = $this->createTicket($organization, $agent);

        $this->actingAs($foreignLeader)->getJson("/api/support-tickets/{$ticket->id}")->assertNotFound();
        $this->actingAs($foreignLeader)
            ->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'x'])
            ->assertNotFound();
    }

    public function test_leader_can_view_and_reply_to_an_agents_ticket_but_cannot_edit_or_delete_it(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $leader = $this->leader($organization);
        $ticket = $this->createTicket($organization, $agent);

        $this->actingAs($leader)->getJson("/api/support-tickets/{$ticket->id}")->assertOk();
        $this->actingAs($leader)
            ->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Saya tambah konteks sikit.'])
            ->assertCreated();
        $this->assertDatabaseHas('support_ticket_messages', ['support_ticket_id' => $ticket->id, 'author_id' => $leader->id]);

        $this->actingAs($leader)
            ->putJson("/api/support-tickets/{$ticket->id}", ['subject' => 'Cuba tukar'])
            ->assertForbidden();
        $this->actingAs($leader)
            ->deleteJson("/api/support-tickets/{$ticket->id}")
            ->assertForbidden();
    }

    public function test_creator_can_edit_subject_and_category_but_not_status_or_priority(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $ticket = $this->createTicket($organization, $agent);

        // status and priority deliberately sent anyway (ADR-070 #2/#7) —
        // both founder-only, must be silently ignored here.
        $response = $this->actingAs($agent)
            ->putJson("/api/support-tickets/{$ticket->id}", [
                'subject' => 'Tajuk baharu',
                'category' => 'feature_request',
                'status' => 'solved',
                'priority' => 'low',
            ])
            ->assertOk();

        $this->assertSame('Tajuk baharu', $response->json('support_ticket.subject'));
        $this->assertSame('feature_request', $response->json('support_ticket.category'));
        $this->assertSame('open', $response->json('support_ticket.status'));
        $this->assertNull($response->json('support_ticket.priority'));
    }

    public function test_creator_can_delete_ticket_only_while_status_is_open(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $openTicket = $this->createTicket($organization, $agent);
        $inProgressTicket = $this->createTicket($organization, $agent, 'in_progress');

        $this->actingAs($agent)->deleteJson("/api/support-tickets/{$inProgressTicket->id}")->assertStatus(422);
        $this->assertDatabaseHas('support_tickets', ['id' => $inProgressTicket->id]);

        $this->actingAs($agent)->deleteJson("/api/support-tickets/{$openTicket->id}")->assertNoContent();
        $this->assertDatabaseMissing('support_tickets', ['id' => $openTicket->id]);
    }

    public function test_reply_on_a_solved_ticket_auto_reopens_it(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $ticket = $this->createTicket($organization, $agent, 'solved');

        $this->actingAs($agent)
            ->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Masih belum settle sebenarnya.'])
            ->assertCreated();

        $this->assertSame('open', $ticket->fresh()->status);
    }

    public function test_presign_attachment_returns_url_scoped_to_requester_and_rejects_disallowed_extension(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);

        $response = $this->actingAs($agent)
            ->postJson('/api/support-tickets/attachments/presign', ['extension' => 'png'])
            ->assertOk();
        $this->assertStringStartsWith("support-tickets/{$organization->id}/{$agent->id}/", $response->json('object_key'));

        $this->actingAs($agent)
            ->postJson('/api/support-tickets/attachments/presign', ['extension' => 'exe'])
            ->assertStatus(422);
    }

    public function test_attaching_a_foreign_object_key_to_a_reply_is_rejected(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $ticket = $this->createTicket($organization, $agent);
        $foreignKey = "support-tickets/{$organization->id}/{$otherAgent->id}/".fake()->uuid().'.png';

        $this->actingAs($agent)
            ->postJson("/api/support-tickets/{$ticket->id}/messages", [
                'body' => 'Ada screenshot',
                'attachments' => [[
                    'object_key' => $foreignKey,
                    'filename' => 'screenshot.png',
                    'mime_type' => 'image/png',
                    'size' => 1024,
                ]],
            ])
            ->assertForbidden();
    }

    public function test_download_attachment_returns_a_signed_url_and_is_scoped_to_the_owning_ticket(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $ticket = $this->createTicket($organization, $agent);
        // Owned by the same agent (so authorizeView passes), but the
        // attachment below belongs to a DIFFERENT ticket's message.
        $otherTicket = $this->createTicket($organization, $agent);
        $message = $ticket->messages()->first();
        $attachment = $message->attachments()->create([
            'object_key' => "support-tickets/{$organization->id}/{$agent->id}/file.png",
            'filename' => 'file.png',
            'mime_type' => 'image/png',
            'size' => 1024,
        ]);

        $this->actingAs($agent)
            ->getJson("/api/support-tickets/{$ticket->id}/attachments/{$attachment->id}/download")
            ->assertOk()
            ->assertJsonStructure(['url']);

        // Right ticket owner, but attachment doesn't belong to THIS ticket.
        $this->actingAs($agent)
            ->getJson("/api/support-tickets/{$otherTicket->id}/attachments/{$attachment->id}/download")
            ->assertNotFound();
    }

    private function createTicket(Organization $organization, User $creator, string $status = 'open'): SupportTicket
    {
        $ticket = SupportTicket::create([
            'organization_id' => $organization->id,
            'created_by' => $creator->id,
            'subject' => 'Test ticket',
            'category' => 'bug',
            'status' => $status,
        ]);

        $ticket->messages()->create([
            'organization_id' => $organization->id,
            'author_id' => $creator->id,
            'body' => 'Initial message',
        ]);

        return $ticket;
    }
}
