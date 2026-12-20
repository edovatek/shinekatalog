<?php

namespace Tests\Feature;

use App\Models\ProductReview;
use App\Models\Store;
use App\Models\User;
use App\Notifications\VerifyProductReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_verifies_review_and_owner_approves_and_replies(): void
    {
        Notification::fake();
        [$owner, $store, $product] = $this->storeFixture();

        $this->postJson("/api/public/stores/{$store->slug}/products/{$product->id}/reviews", [
            'customer_name' => 'Catalog Customer',
            'customer_email' => 'customer@example.com',
            'rating' => 5,
            'comment' => 'Beautiful quality and very easy to order.',
            'consent' => true,
        ])->assertAccepted();

        $review = ProductReview::firstOrFail();
        Notification::assertSentOnDemand(VerifyProductReview::class, function ($notification) use (&$token) {
            $token = $notification->token;
            return true;
        });
        $this->getJson("/api/public/stores/{$store->slug}/products/{$product->id}/reviews")
            ->assertOk()->assertJsonPath('summary.count', 0);

        $this->postJson('/api/public/reviews/verify', ['token' => $token])
            ->assertOk()->assertJsonPath('product_id', $product->id);

        Sanctum::actingAs($owner, ['store:manage']);
        $this->patchJson("/api/my/stores/{$store->id}/reviews/{$review->id}", [
            'status' => 'approved',
            'owner_reply' => 'Thank you for supporting our store!',
        ])->assertOk()->assertJsonPath('status', 'approved');

        $this->getJson("/api/public/stores/{$store->slug}/products/{$product->id}/reviews")
            ->assertOk()
            ->assertJsonPath('summary.count', 1)
            ->assertJsonPath('summary.average', 5)
            ->assertJsonPath('reviews.0.owner_reply', 'Thank you for supporting our store!');
    }

    public function test_same_email_can_review_a_product_only_once(): void
    {
        Notification::fake();
        [, $store, $product] = $this->storeFixture();
        $payload = ['customer_name'=>'Customer','customer_email'=>'same@example.com','rating'=>4,'comment'=>'A useful and well made product.','consent'=>true];

        $this->postJson("/api/public/stores/{$store->slug}/products/{$product->id}/reviews", $payload)->assertAccepted();
        $this->postJson("/api/public/stores/{$store->slug}/products/{$product->id}/reviews", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('customer_email');
    }

    private function storeFixture(): array
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $store = Store::create(['owner_id'=>$owner->id,'name'=>'Review Store','slug'=>'review-store-'.fake()->unique()->slug(),'plan'=>'free','status'=>'published','published_at'=>now()]);
        $store->subscription()->create(['status'=>'free','plan'=>'free']);
        $store->settings()->create(['contact_email'=>'owner@example.com']);
        $category = $store->categories()->create(['name'=>'Featured','position'=>0]);
        $product = $store->products()->create(['category_id'=>$category->id,'name'=>'Glow Set','description'=>'A complete daily set.','price'=>35,'position'=>0]);

        return [$owner, $store, $product];
    }
}
