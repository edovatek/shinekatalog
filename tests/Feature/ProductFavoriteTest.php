<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsStores;
use Tests\TestCase;

class ProductFavoriteTest extends TestCase
{
    use BuildsStores, RefreshDatabase;

    public function test_visitor_can_favorite_and_unfavorite_and_status_lists_it(): void
    {
        [, $store] = $this->makeStore(['status' => 'published', 'published_at' => now()]);
        $product = $this->makeProduct($store);
        $visitor = (string) Str::uuid();

        $this->putJson("/api/public/stores/{$store->slug}/products/{$product->id}/favorite", ['visitor_id' => $visitor, 'favorite' => true])
            ->assertOk()->assertJsonPath('favorite', true)->assertJsonPath('count', 1);
        // Repeating the same request is idempotent.
        $this->putJson("/api/public/stores/{$store->slug}/products/{$product->id}/favorite", ['visitor_id' => $visitor, 'favorite' => true])
            ->assertOk()->assertJsonPath('count', 1);

        $this->postJson("/api/public/stores/{$store->slug}/favorites/status", ['visitor_id' => $visitor])
            ->assertOk()->assertJsonPath('product_ids', [$product->id]);
        $this->postJson("/api/public/stores/{$store->slug}/favorites/status", ['visitor_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('product_ids', []);

        $this->putJson("/api/public/stores/{$store->slug}/products/{$product->id}/favorite", ['visitor_id' => $visitor, 'favorite' => false])
            ->assertOk()->assertJsonPath('favorite', false)->assertJsonPath('count', 0);
    }

    public function test_raw_visitor_id_is_never_stored(): void
    {
        [, $store] = $this->makeStore(['status' => 'published', 'published_at' => now()]);
        $product = $this->makeProduct($store);
        $visitor = (string) Str::uuid();

        $this->putJson("/api/public/stores/{$store->slug}/products/{$product->id}/favorite", ['visitor_id' => $visitor, 'favorite' => true])->assertOk();

        $hash = DB::table('product_favorites')->value('visitor_hash');
        $this->assertNotSame($visitor, $hash);
        $this->assertSame(64, strlen($hash));
    }

    public function test_unpublished_store_hidden_and_locked_products_cannot_be_favorited(): void
    {
        [, $draft] = $this->makeStore();
        $draftProduct = $this->makeProduct($draft);
        [, $live] = $this->makeStore(['status' => 'published', 'published_at' => now()]);
        $hidden = $this->makeProduct($live, ['is_active' => false]);
        $locked = $this->makeProduct($live, ['plan_locked' => true]);
        $visitor = (string) Str::uuid();
        $body = ['visitor_id' => $visitor, 'favorite' => true];

        $this->putJson("/api/public/stores/{$draft->slug}/products/{$draftProduct->id}/favorite", $body)->assertNotFound();
        $this->putJson("/api/public/stores/{$live->slug}/products/{$hidden->id}/favorite", $body)->assertNotFound();
        $this->putJson("/api/public/stores/{$live->slug}/products/{$locked->id}/favorite", $body)->assertNotFound();
    }

    public function test_cannot_favorite_another_stores_product(): void
    {
        [, $a] = $this->makeStore(['status' => 'published', 'published_at' => now()]);
        [, $b] = $this->makeStore(['status' => 'published', 'published_at' => now()]);
        $productOfB = $this->makeProduct($b);

        $this->putJson("/api/public/stores/{$a->slug}/products/{$productOfB->id}/favorite", ['visitor_id' => (string) Str::uuid(), 'favorite' => true])->assertNotFound();
    }

    public function test_validation_requires_visitor_id_and_flag(): void
    {
        [, $store] = $this->makeStore(['status' => 'published', 'published_at' => now()]);
        $product = $this->makeProduct($store);

        $this->putJson("/api/public/stores/{$store->slug}/products/{$product->id}/favorite", [])->assertStatus(422);
        $this->postJson("/api/public/stores/{$store->slug}/favorites/status", ['visitor_id' => 'x'])->assertStatus(422);
    }
}
