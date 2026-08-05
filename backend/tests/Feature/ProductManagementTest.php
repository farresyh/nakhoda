<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    private function leader(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);
    }

    public function test_leader_can_create_list_and_update_a_product(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $create = $this->actingAs($leader)->postJson('/api/leader/products', [
            'name' => 'Takaful Plan A',
            'product_code' => 'TPA-01',
        ]);

        $create->assertCreated();
        $create->assertJsonPath('product.name', 'Takaful Plan A');
        $create->assertJsonPath('product.status', 'active');

        $productId = $create->json('product.id');

        $this->actingAs($leader)->getJson('/api/leader/products')
            ->assertOk()
            ->assertJsonPath('products.0.id', $productId);

        $this->actingAs($leader)->putJson("/api/leader/products/{$productId}", [
            'name' => 'Takaful Plan A (Renamed)',
        ])
            ->assertOk()
            ->assertJsonPath('product.name', 'Takaful Plan A (Renamed)');
    }

    public function test_leader_can_activate_and_deactivate_a_product(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $product = Product::factory()->create(['organization_id' => $organization->id]);

        $this->actingAs($leader)->postJson("/api/leader/products/{$product->id}/deactivate")
            ->assertOk()
            ->assertJsonPath('product.status', 'inactive');

        $this->actingAs($leader)->postJson("/api/leader/products/{$product->id}/activate")
            ->assertOk()
            ->assertJsonPath('product.status', 'active');
    }

    public function test_agent_cannot_manage_products(): void
    {
        $organization = Organization::factory()->create();
        $agent = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);

        $this->actingAs($agent)->getJson('/api/leader/products')->assertForbidden();
    }

    public function test_leader_cannot_see_or_modify_another_organizations_product(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);
        $productB = Product::factory()->create(['organization_id' => $orgB->id]);

        $this->actingAs($leaderA)->getJson('/api/leader/products')
            ->assertOk()
            ->assertJsonCount(0, 'products');

        $this->actingAs($leaderA)->putJson("/api/leader/products/{$productB->id}", [
            'name' => 'Hijacked',
        ])->assertNotFound();

        $this->assertDatabaseHas('products', [
            'id' => $productB->id,
            'name' => $productB->name,
        ]);
    }
}
