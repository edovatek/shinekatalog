<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsStores;
use Tests\TestCase;

class ProductVisibilityTest extends TestCase
{
    use BuildsStores, RefreshDatabase;

    public function test_owner_hides_and_shows_a_product_and_its_variations_are_kept(): void
    {
        [$owner, $store] = $this->makeStore();
        $product = $this->makeProduct($store);
        $product->variations()->create(['name' => 'Small', 'price' => 30, 'position' => 0]);
        Sanctum::actingAs($owner, ['store:manage']);

        $this->patchJson("/api/my/stores/{$store->id}/products/{$product->id}/visibility", ['is_active' => false])
            ->assertOk()->assertJsonPath('is_active', false);
        $this->assertSame(1, $product->variations()->count());
        $this->patchJson("/api/my/stores/{$store->id}/products/{$product->id}/visibility", ['is_active' => true])
            ->assertOk()->assertJsonPath('is_active', true);
    }

    public function test_plan_locked_product_cannot_be_made_visible(): void
    {
        [$owner, $store] = $this->makeStore();
        $product = $this->makeProduct($store, ['plan_locked' => true, 'is_active' => false]);
        Sanctum::actingAs($owner, ['store:manage']);

        $this->patchJson("/api/my/stores/{$store->id}/products/{$product->id}/visibility", ['is_active' => true])->assertForbidden();
        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_permission_and_tenant_checks(): void
    {
        [, $store] = $this->makeStore();
        $product = $this->makeProduct($store);
        $url = "/api/my/stores/{$store->id}/products/{$product->id}/visibility";

        Sanctum::actingAs($this->addMember($store, ['products.edit']), ['store:manage']);
        $this->patchJson($url, ['is_active' => false])->assertForbidden();
        Sanctum::actingAs($this->addMember($store, ['products.visibility']), ['store:manage']);
        $this->patchJson($url, ['is_active' => false])->assertOk();
        Sanctum::actingAs(User::factory()->create(), ['store:manage']);
        $this->patchJson($url, ['is_active' => true])->assertNotFound();
    }
}
