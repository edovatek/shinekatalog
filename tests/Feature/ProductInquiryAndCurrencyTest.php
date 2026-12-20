<?php

namespace Tests\Feature;

use App\Mail\ProductInquiryMail;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductInquiryAndCurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_inquiry_is_saved_and_emailed_to_store_owner(): void
    {
        Mail::fake();
        [$owner, $store, $product, $variation] = $this->storeFixture('starter');
        $store->settings()->update(['contact_email' => 'orders@example.com', 'currency_symbol' => '₱']);

        $this->postJson("/api/public/stores/{$store->slug}/inquiries", [
            'product_id' => $product->id,
            'variation_id' => $variation->id,
            'customer_name' => 'Catalog Customer',
            'customer_email' => 'customer@example.com',
            'message' => 'Is this available for delivery tomorrow?',
            'privacy_acknowledged' => true,
        ])->assertAccepted()->assertJsonPath('message', 'Your inquiry was sent to the store owner.');

        $this->assertDatabaseHas('product_inquiries', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'customer_email' => 'customer@example.com',
            'status' => 'sent',
            'currency_symbol' => '₱',
        ]);
        Mail::assertSent(ProductInquiryMail::class, fn (ProductInquiryMail $mail) =>
            $mail->hasTo('orders@example.com') && $mail->details['product_name'] === $product->name
        );
    }

    public function test_owner_can_change_currency_and_public_store_receives_it(): void
    {
        [$owner, $store] = $this->storeFixture('free');
        Sanctum::actingAs($owner, ['store:manage']);

        $this->putJson("/api/my/stores/{$store->id}/settings", ['currency_symbol' => '$'])
            ->assertOk()->assertJsonPath('currency_symbol', '$');
        $this->getJson("/api/public/stores/{$store->slug}")
            ->assertOk()->assertJsonPath('settings.currency_symbol', '$');
    }

    public function test_direct_contact_configuration_is_hidden_from_free_store(): void
    {
        [, $store] = $this->storeFixture('free');
        $store->chatSettings()->create(['whatsapp_number' => '+639171234567', 'messenger_url' => 'https://m.me/test-store']);

        $this->getJson("/api/public/stores/{$store->slug}/assistant")
            ->assertOk()
            ->assertJsonPath('direct_contact_enabled', false)
            ->assertJsonPath('handoff.whatsapp_number', null)
            ->assertJsonPath('handoff.messenger_url', null);
    }

    private function storeFixture(string $plan): array
    {
        $owner = User::factory()->create();
        $store = Store::create([
            'owner_id' => $owner->id, 'name' => 'Test Store',
            'slug' => 'test-store-'.fake()->unique()->slug(), 'plan' => $plan,
            'status' => 'published', 'published_at' => now(),
        ]);
        $store->subscription()->create(['status' => $plan === 'starter' ? 'active' : 'free', 'plan' => $plan]);
        $store->settings()->create(['contact_email' => 'owner@example.com']);
        $category = $store->categories()->create(['name' => 'Stationery', 'position' => 0]);
        $product = $store->products()->create([
            'category_id' => $category->id, 'name' => 'Focus Notebook',
            'description' => 'A notebook for focused work.', 'price' => 25, 'position' => 0,
        ]);
        $variation = $product->variations()->create(['name' => 'Standard', 'price' => 25, 'position' => 0]);

        return [$owner, $store, $product, $variation];
    }
}
