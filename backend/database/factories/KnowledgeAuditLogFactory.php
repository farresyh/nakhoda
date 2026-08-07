<?php

namespace Database\Factories;

use App\Models\KnowledgeAuditLog;
use App\Models\KnowledgeItem;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KnowledgeAuditLog>
 */
class KnowledgeAuditLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'user_id' => User::factory(),
            'action' => 'created',
            'auditable_type' => KnowledgeItem::class,
            'auditable_id' => KnowledgeItem::factory(),
            'metadata' => [],
        ];
    }
}
