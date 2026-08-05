<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/notifications, PUT /api/notifications/{id}/read (docs/adr.md
 * ADR-016, ADR-024 #7/#9). Agent+leader accessible — a user only ever
 * sees/marks their own notifications, never a colleague's in the same org.
 */
class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    private function leader(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
    }

    public function test_a_user_only_sees_their_own_notifications(): void
    {
        $organization = Organization::factory()->create();
        $leaderA = $this->leader($organization);
        $leaderB = $this->leader($organization);
        Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $leaderA->id]);
        Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $leaderB->id]);

        $response = $this->actingAs($leaderA)->getJson('/api/notifications')->assertOk();

        $this->assertCount(1, $response->json('notifications'));
    }

    public function test_unread_count_only_counts_notifications_without_read_at(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $leader->id, 'read_at' => null]);
        Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $leader->id, 'read_at' => now()]);

        $response = $this->actingAs($leader)->getJson('/api/notifications')->assertOk();

        $response->assertJsonPath('unread_count', 1);
    }

    public function test_most_recent_notifications_come_first(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $older = Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $leader->id, 'title' => 'Older', 'created_at' => now()->subHour()]);
        $newer = Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $leader->id, 'title' => 'Newer', 'created_at' => now()]);

        $response = $this->actingAs($leader)->getJson('/api/notifications')->assertOk();

        $this->assertSame($newer->id, $response->json('notifications.0.id'));
        $this->assertSame($older->id, $response->json('notifications.1.id'));
    }

    public function test_a_user_can_mark_their_own_notification_read(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $notification = Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $leader->id]);

        $response = $this->actingAs($leader)
            ->putJson("/api/notifications/{$notification->id}/read")
            ->assertOk();

        $this->assertNotNull($response->json('notification.read_at'));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_a_user_cannot_mark_another_users_notification_read(): void
    {
        $organization = Organization::factory()->create();
        $leaderA = $this->leader($organization);
        $leaderB = $this->leader($organization);
        $notification = Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $leaderB->id]);

        $this->actingAs($leaderA)
            ->putJson("/api/notifications/{$notification->id}/read")
            ->assertStatus(403);
    }

    public function test_an_agent_can_read_their_own_notifications_too(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $agent->id]);

        $this->actingAs($agent)->getJson('/api/notifications')->assertOk();
    }
}
