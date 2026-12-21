<?php

namespace Tests\Concerns;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;

trait BuildsStores
{
    /** @return array{0: User, 1: Store} */
    protected function makeStore(array $attrs = [], ?User $owner = null): array
    {
        $owner ??= User::factory()->create();
        $store = Store::create(array_merge([
            'owner_id' => $owner->id,
            'name' => 'Test Store',
            'slug' => 'store-'.fake()->unique()->slug(),
            'plan' => 'free',
            'status' => 'draft',
        ], $attrs));
        $store->subscription()->create(['status' => 'free', 'plan' => 'free']);
        $store->settings()->create(['contact_email' => 'owner@example.com']);

        return [$owner, $store];
    }

    protected function makeProduct(Store $store, array $attrs = []): Product
    {
        $category = $store->categories()->first() ?? $store->categories()->create(['name' => 'Featured', 'position' => 0]);

        return $store->products()->create(array_merge([
            'category_id' => $category->id,
            'name' => 'Glow Set',
            'description' => 'A complete daily set.',
            'price' => 35,
            'position' => 0,
        ], $attrs));
    }

    protected function makeSuperadmin(): User
    {
        return User::factory()->create(['platform_role' => 'superadmin']);
    }

    protected function addMember(Store $store, array $permissions): User
    {
        $member = User::factory()->create();
        $store->members()->attach($member->id, ['role' => 'custom', 'permissions' => json_encode($permissions)]);

        return $member;
    }
}
