<?php

namespace Tests\Feature;

use App\Models\ProductReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsStores;
use Tests\TestCase;

class OwnerActivityTest extends TestCase
{
    use BuildsStores, RefreshDatabase;

    private function review($store, $product, string $email, string $status, bool $verified): void
    {
        ProductReview::create([
            'store_id' => $store->id, 'product_id' => $product->id, 'customer_name' => 'Customer', 'customer_email' => $email,
            'email_hash' => hash('sha256', $email), 'rating' => 5, 'status' => $status,
            'email_verified_at' => $verified ? now() : null,
        ]);
    }

    private function request($store, $owner, string $status): void
    {
        DB::table('creative_service_requests')->insert([
            'store_id' => $store->id, 'user_id' => $owner->id, 'service' => 'photo_editing', 'brief' => 'Clean backgrounds',
            'item_count' => 3, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_counts_only_verified_pending_reviews_and_quoted_requests_of_this_store(): void
    {
        [$owner, $store] = $this->makeStore();
        $product = $this->makeProduct($store);
        $this->review($store, $product, 'a@example.com', 'pending', true);
        $this->review($store, $product, 'b@example.com', 'pending', false);   // not verified yet
        $this->review($store, $product, 'c@example.com', 'approved', true);   // already handled
        $this->request($store, $owner, 'quoted');
        $this->request($store, $owner, 'requested');
        $this->request($store, $owner, 'paid_ready');

        [$otherOwner, $otherStore] = $this->makeStore();
        $this->request($otherStore, $otherOwner, 'quoted');

        Sanctum::actingAs($owner, ['store:manage']);
        $this->getJson("/api/my/stores/{$store->id}/activity-summary")->assertOk()
            ->assertJsonPath('pending_review_count', 1)
            ->assertJsonPath('unread_support_count', 1)
            ->assertJsonCount(1, 'reviews')
            ->assertJsonCount(1, 'support_requests')
            ->assertJsonPath('support_requests.0.status', 'quoted');
    }

    public function test_requires_authentication_tenant_ownership_and_overview_permission(): void
    {
        [, $store] = $this->makeStore();
        $this->getJson("/api/my/stores/{$store->id}/activity-summary")->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create(), ['store:manage']);
        $this->getJson("/api/my/stores/{$store->id}/activity-summary")->assertNotFound();

        Sanctum::actingAs($this->addMember($store, ['catalog.view']), ['store:manage']);
        $this->getJson("/api/my/stores/{$store->id}/activity-summary")->assertForbidden();

        Sanctum::actingAs($this->addMember($store, ['overview.view']), ['store:manage']);
        $this->getJson("/api/my/stores/{$store->id}/activity-summary")->assertOk();
    }
}
