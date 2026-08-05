<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Local dev seed only — one demo organization in the validated vertical
     * (insurance/takaful, docs/prd.md §1) with one leader and a few agents.
     * Not representative of onboarding flow (USER-1 invite), just enough to
     * develop and manually test Phase 1 auth/RBAC against.
     */
    public function run(): void
    {
        $organization = Organization::create([
            'name' => 'Demo Insurance Agency',
            'code' => 'demo-insurance',
            'vertical' => 'insurance',
            'display_name' => 'Demo Insurance Agency',
            'status' => 'active',
        ]);

        $leader = User::create([
            'organization_id' => $organization->id,
            'name' => 'Leader Demo',
            'email' => 'leader@nakhoda.test',
            'password' => 'password',
            'role' => 'leader',
            'status' => 'active',
            'language_preference' => 'mixed',
        ]);

        foreach (['Agent Ali', 'Agent Beni', 'Agent Chan'] as $name) {
            User::create([
                'organization_id' => $organization->id,
                'name' => $name,
                'email' => strtolower(str_replace(' ', '.', $name)).'@nakhoda.test',
                'password' => 'password',
                'role' => 'agent',
                'status' => 'active',
                'language_preference' => 'mixed',
            ]);
        }

        $this->command?->info("Seeded organization '{$organization->name}' with leader {$leader->email} (password: password) and 3 agents.");
    }
}
