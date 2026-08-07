<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 3 (docs/adr.md ADR-035, build order) — NOTI-5's bulk mark-read.
 */
class NotificationBulkMarkReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_mark_read_flips_every_unread_notification_for_the_caller_only(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $otherUser = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);

        $mine1 = Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $user->id, 'read_at' => null]);
        $mine2 = Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $user->id, 'read_at' => null]);
        $alreadyRead = Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $user->id, 'read_at' => now()->subDay()]);
        $othersUnread = Notification::factory()->create(['organization_id' => $organization->id, 'user_id' => $otherUser->id, 'read_at' => null]);

        $this->actingAs($user)->putJson('/api/notifications/read-all')->assertOk();

        $this->assertNotNull($mine1->fresh()->read_at);
        $this->assertNotNull($mine2->fresh()->read_at);
        $originalReadAt = $alreadyRead->read_at->toDateTimeString();
        $this->assertSame($originalReadAt, $alreadyRead->fresh()->read_at->toDateTimeString());
        $this->assertNull($othersUnread->fresh()->read_at);
    }
}
