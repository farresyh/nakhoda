<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * docs/adr.md ADR-044 #13. Chicken-egg bootstrap: the platform admin panel
 * can't create the first platform_admin account (nobody with that role can
 * log in yet to use it), so this is a one-time console command instead. No
 * multi-admin management UI is built for MVP — a second admin, if one is
 * ever needed, is bootstrapped the same way, not through a screen.
 */
class PlatformCreateAdmin extends Command
{
    protected $signature = 'platform:create-admin {name} {email} {password}';

    protected $description = 'Bootstrap a platform_admin account (organization_id=null) — one-time setup, not a repeatable onboarding flow';

    public function handle(): int
    {
        $validator = Validator::make($this->arguments(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $admin = User::create([
            'organization_id' => null,
            'name' => $this->argument('name'),
            'email' => $this->argument('email'),
            'password' => Hash::make($this->argument('password')),
            'role' => 'platform_admin',
            'status' => 'active',
        ]);

        $this->info("platform_admin account created: {$admin->email} (id={$admin->id})");

        return self::SUCCESS;
    }
}
