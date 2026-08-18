<?php

namespace Tests\Feature;

use App\Mail\AccountCredentialsMail;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * docs/adr.md ADR-065 #1/#2/#5/#6 — shared credential-delivery service,
 * exercised via the three call sites that use it (org creation, agent
 * creation, admin-mediated reset). Mail::fake() throughout — no real send
 * ever happens from the test suite (ADR-065 #8).
 */
class CredentialDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
    {
        return User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active']);
    }

    private function leader(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
    }

    public function test_creating_an_organization_emails_the_new_leader_a_temporary_password(): void
    {
        Mail::fake();
        $admin = $this->platformAdmin();

        $response = $this->actingAs($admin)->postJson('/api/platform/organizations', [
            'name' => 'JW Agency',
            'code' => 'jw-agency',
            'leader_name' => 'JW Leader',
            'leader_email' => 'leader@jw.test',
            'trial_duration_days' => 14,
        ]);

        $response->assertCreated();
        $response->assertJsonStructure(['leader', 'temporary_password']);

        $leader = User::where('email', 'leader@jw.test')->firstOrFail();
        $this->assertTrue($leader->must_change_password);

        Mail::assertSent(AccountCredentialsMail::class, function (AccountCredentialsMail $mail) use ($leader, $response) {
            return $mail->hasTo($leader->email)
                && $mail->user->is($leader)
                && $mail->temporaryPassword === $response->json('temporary_password');
        });
    }

    public function test_creating_an_agent_emails_the_new_agent_a_temporary_password(): void
    {
        Mail::fake();
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $response = $this->actingAs($leader)->postJson('/api/leader/agents', [
            'name' => 'New Agent',
            'email' => 'agent@jw.test',
        ]);

        $response->assertCreated();

        $agent = User::where('email', 'agent@jw.test')->firstOrFail();
        $this->assertTrue($agent->must_change_password);

        Mail::assertSent(AccountCredentialsMail::class, fn (AccountCredentialsMail $mail) => $mail->hasTo($agent->email));
    }

    public function test_leader_can_reset_password_for_an_agent_in_their_own_organization(): void
    {
        Mail::fake();
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $originalHash = $agent->password;

        $response = $this->actingAs($leader)->postJson("/api/leader/agents/{$agent->id}/reset-password");

        $response->assertOk();
        $response->assertJsonStructure(['agent', 'temporary_password']);

        $agent->refresh();
        $this->assertTrue($agent->must_change_password);
        $this->assertNotSame($originalHash, $agent->password);

        Mail::assertSent(AccountCredentialsMail::class, fn (AccountCredentialsMail $mail) => $mail->hasTo($agent->email));
    }

    public function test_leader_cannot_reset_password_for_an_agent_in_another_organization(): void
    {
        Mail::fake();
        $leader = $this->leader(Organization::factory()->create());
        $otherOrgAgent = User::factory()->create(['organization_id' => Organization::factory()->create()->id, 'role' => 'agent', 'status' => 'active']);

        $response = $this->actingAs($leader)->postJson("/api/leader/agents/{$otherOrgAgent->id}/reset-password");

        $response->assertNotFound();
        Mail::assertNothingSent();
    }

    public function test_leader_cannot_reset_password_for_another_leader(): void
    {
        Mail::fake();
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $otherLeader = $this->leader($organization);

        $response = $this->actingAs($leader)->postJson("/api/leader/agents/{$otherLeader->id}/reset-password");

        $response->assertNotFound();
        Mail::assertNothingSent();
    }

    public function test_platform_admin_can_reset_password_for_any_user_across_organizations(): void
    {
        Mail::fake();
        $admin = $this->platformAdmin();
        $leader = $this->leader(Organization::factory()->create());

        $response = $this->actingAs($admin)->postJson("/api/platform/users/{$leader->id}/reset-password");

        $response->assertOk();
        $response->assertJsonStructure(['user', 'temporary_password']);

        $leader->refresh();
        $this->assertTrue($leader->must_change_password);

        Mail::assertSent(AccountCredentialsMail::class, fn (AccountCredentialsMail $mail) => $mail->hasTo($leader->email));
    }
}
