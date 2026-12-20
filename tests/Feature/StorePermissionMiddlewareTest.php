<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StorePermissionMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_load_store_dashboard_details(): void
    {
        [$owner, $store] = $this->createStore();
        Sanctum::actingAs($owner, ['store:manage']);

        $this->getJson("/api/my/stores/{$store->id}")
            ->assertOk()
            ->assertJsonPath('id', $store->id);
    }

    public function test_team_member_must_have_the_permission_for_the_requested_store_action(): void
    {
        [$owner, $store] = $this->createStore();
        $member = User::factory()->create();
        $store->members()->attach($member->id, [
            'role' => 'manager',
            'permissions' => json_encode(['overview.view']),
        ]);

        Sanctum::actingAs($member, ['store:manage']);
        $this->getJson("/api/my/stores/{$store->id}")->assertOk();

        $store->members()->updateExistingPivot($member->id, [
            'permissions' => json_encode(['catalog.view']),
        ]);
        $this->getJson("/api/my/stores/{$store->id}")->assertForbidden();
    }

    private function createStore(): array
    {
        $owner = User::factory()->create();
        $store = Store::create([
            'owner_id' => $owner->id,
            'name' => 'Middleware Test Store',
            'slug' => 'store-'.fake()->unique()->slug(),
            'plan' => 'free',
            'status' => 'draft',
        ]);
        $store->subscription()->create(['status' => 'free', 'plan' => 'free']);
        $store->settings()->create(['contact_email' => 'owner@example.com']);

        return [$owner, $store];
    }
}
