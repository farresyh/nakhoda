<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Organization;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-070 — founder-side. Cross-org listing (OrganizationScope
 * no-ops for a platform_admin's null organization_id) and #2's founder-only
 * status control.
 */
class PlatformSupportTicketTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
    {
        return User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active']);
    }

    private function ticket(Organization $organization, User $creator, string $status = 'open'): SupportTicket
    {
        $ticket = SupportTicket::create([
            'organization_id' => $organization->id,
            'created_by' => $creator->id,
            'subject' => 'Test ticket',
            'category' => 'bug',
            'status' => $status,
        ]);
        $ticket->messages()->create(['organization_id' => $organization->id, 'author_id' => $creator->id, 'body' => 'Initial message']);

        return $ticket;
    }

    public function test_index_lists_tickets_across_every_organization(): void
    {
        $admin = $this->platformAdmin();
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $agentA = User::factory()->create(['organization_id' => $orgA->id, 'role' => 'agent', 'status' => 'active']);
        $agentB = User::factory()->create(['organization_id' => $orgB->id, 'role' => 'agent', 'status' => 'active']);
        $this->ticket($orgA, $agentA);
        $this->ticket($orgB, $agentB);

        $response = $this->actingAs($admin)->getJson('/api/platform/support-tickets')->assertOk();

        $this->assertCount(2, $response->json('support_tickets.data'));
        $this->assertSame(2, $response->json('counts.total'));
    }

    public function test_founder_can_change_status_and_org_side_cannot(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $ticket = $this->ticket($organization, $agent);

        $this->actingAs($admin)
            ->putJson("/api/platform/support-tickets/{$ticket->id}/status", ['status' => 'in_progress'])
            ->assertOk()
            ->assertJsonPath('support_ticket.status', 'in_progress');

        // Org-side controller has no status route at all.
        $this->actingAs($agent)
            ->putJson("/api/support-tickets/{$ticket->id}", ['status' => 'solved'])
            ->assertOk();
        $this->assertSame('in_progress', $ticket->fresh()->status);
    }

    public function test_founder_reply_notifies_only_the_ticket_creator(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $leader = User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
        $ticket = $this->ticket($organization, $agent);

        $this->actingAs($admin)
            ->postJson("/api/platform/support-tickets/{$ticket->id}/messages", ['body' => 'Dah kami tengok, tengah fix.'])
            ->assertCreated();

        $this->assertSame(1, Notification::where('user_id', $agent->id)->where('type', 'support_ticket_reply')->count());
        $this->assertSame(0, Notification::where('user_id', $leader->id)->count());
        // A founder reply never auto-changes status.
        $this->assertSame('open', $ticket->fresh()->status);
    }

    public function test_founder_can_download_any_orgs_attachment(): void
    {
        config([
            'filesystems.disks.r2.key' => 'test-access-key',
            'filesystems.disks.r2.secret' => 'test-secret-key',
            'filesystems.disks.r2.bucket' => 'test-bucket',
            'filesystems.disks.r2.endpoint' => 'https://test-account.r2.cloudflarestorage.com',
        ]);
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $ticket = $this->ticket($organization, $agent);
        $attachment = $ticket->messages()->first()->attachments()->create([
            'object_key' => "support-tickets/{$organization->id}/{$agent->id}/file.png",
            'filename' => 'file.png',
            'mime_type' => 'image/png',
            'size' => 1024,
        ]);

        $this->actingAs($admin)
            ->getJson("/api/platform/support-tickets/{$ticket->id}/attachments/{$attachment->id}/download")
            ->assertOk()
            ->assertJsonStructure(['url']);
    }

    public function test_founder_can_set_priority_and_filter_the_list_by_it(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $urgent = $this->ticket($organization, $agent);
        $routine = $this->ticket($organization, $agent);

        $this->actingAs($admin)
            ->putJson("/api/platform/support-tickets/{$urgent->id}/priority", ['priority' => 'high'])
            ->assertOk()
            ->assertJsonPath('support_ticket.priority', 'high');
        $this->assertNull($routine->fresh()->priority);

        $response = $this->actingAs($admin)
            ->getJson('/api/platform/support-tickets?priority=high')
            ->assertOk();
        $this->assertCount(1, $response->json('support_tickets.data'));
        $this->assertSame($urgent->id, $response->json('support_tickets.data.0.id'));
    }

    public function test_support_ticket_routes_are_not_reachable_by_a_leader(): void
    {
        $organization = Organization::factory()->create();
        $leader = User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);

        $this->actingAs($leader)->getJson('/api/platform/support-tickets')->assertForbidden();
    }
}
