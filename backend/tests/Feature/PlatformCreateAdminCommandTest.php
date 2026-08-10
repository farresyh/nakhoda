<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * docs/adr.md ADR-044 #13 — the one-time bootstrap command for the first
 * platform_admin account.
 */
class PlatformCreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_platform_admin_account(): void
    {
        $this->artisan('platform:create-admin', [
            'name' => 'Farres',
            'email' => 'farres@nakhoda.test',
            'password' => 'a-secure-password',
        ])->assertSuccessful();

        $admin = User::where('email', 'farres@nakhoda.test')->firstOrFail();

        $this->assertSame('platform_admin', $admin->role);
        $this->assertNull($admin->organization_id);
        $this->assertTrue(Hash::check('a-secure-password', $admin->password));
    }

    public function test_rejects_a_duplicate_email(): void
    {
        User::factory()->create(['email' => 'taken@nakhoda.test']);

        $this->artisan('platform:create-admin', [
            'name' => 'Second Admin',
            'email' => 'taken@nakhoda.test',
            'password' => 'a-secure-password',
        ])->assertFailed();
    }
}
