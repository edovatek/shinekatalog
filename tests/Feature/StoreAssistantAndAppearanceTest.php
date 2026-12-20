<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoreAssistantAndAppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_store_does_not_expose_public_chatbox(): void
    {
        [, $store] = $this->store('free');
        $this->getJson("/api/public/stores/{$store->slug}/assistant")
            ->assertOk()->assertJsonPath('enabled', false)->assertJsonCount(0, 'quick_replies');
        $this->postJson("/api/public/stores/{$store->slug}/assistant/respond", [
            'visitor_id' => fake()->uuid(), 'intent' => 'ordering',
        ])->assertForbidden();
    }

    public function test_starter_assistant_answers_from_store_data_and_saves_anonymous_history(): void
    {
        [, $store] = $this->store('starter');
        $store->settings()->update(['ordering_instructions' => 'Choose a product and send your order reference.']);
        $response = $this->postJson("/api/public/stores/{$store->slug}/assistant/respond", [
            'visitor_id' => fake()->uuid(), 'intent' => 'ordering',
        ])->assertOk()->assertJsonPath('resolved', true)
          ->assertJsonPath('reply', fn ($reply) => str_contains($reply, 'Choose a product and send your order reference.'));
        $this->assertDatabaseHas('chat_sessions', ['store_id' => $store->id, 'id' => $response->json('session_id')]);
        $this->assertDatabaseCount('chat_messages', 2);
    }

    public function test_assistant_rejects_product_from_another_tenant(): void
    {
        [, $store] = $this->store('starter');
        [, $other] = $this->store('starter');
        $category = $other->categories()->create(['name'=>'Other','position'=>0]);
        $product = $other->products()->create(['category_id'=>$category->id,'name'=>'Private product','description'=>'Private','price'=>10,'position'=>0]);
        $this->postJson("/api/public/stores/{$store->slug}/assistant/respond", [
            'visitor_id' => fake()->uuid(), 'intent' => 'price', 'product_id' => $product->id,
        ])->assertStatus(422);
    }

    public function test_owner_can_persist_full_appearance_palette(): void
    {
        [$owner, $store] = $this->store('free');
        Sanctum::actingAs($owner, ['store:manage']);
        $this->putJson("/api/my/stores/{$store->id}/settings", [
            'nav_color'=>'#111827','nav_text_color'=>'#FFFFFF','accent_color'=>'#8B5CF6',
            'background_color'=>'#F5F3FF','button_color'=>'#111827','button_text_color'=>'#FFFFFF',
            'button_hover_color'=>'#6D28D9','section_color'=>'#FFFFFF','theme_preset'=>'midnight','template_key'=>'boutique',
            'visible_sections'=>['announcement'=>false,'hero'=>true,'categoryShortcuts'=>false,'storeStory'=>true],
        ])->assertOk()->assertJsonPath('theme_preset', 'midnight')->assertJsonPath('template_key', 'boutique')
          ->assertJsonPath('visible_sections.announcement', false)->assertJsonPath('visible_sections.categoryShortcuts', false);
        $this->assertDatabaseHas('store_settings', ['store_id'=>$store->id,'nav_text_color'=>'#FFFFFF','button_hover_color'=>'#6D28D9','template_key'=>'boutique']);
    }

    public function test_owner_can_publish_privacy_aware_location_and_back_cover_palette(): void
    {
        [$owner, $store] = $this->store('starter');
        Sanctum::actingAs($owner, ['store:manage']);
        $this->putJson("/api/my/stores/{$store->id}/settings", [
            'business_hours'=>'Mon–Sat · 9:00 AM–6:00 PM','location_label'=>'Makati service area',
            'location_visibility'=>'approximate','address'=>'Makati City','map_enabled'=>true,
            'back_cover_background'=>'#211629','back_cover_text'=>'#F9F6FC','back_cover_muted'=>'#CFC5D5',
            'back_cover_accent'=>'#C4A1FF','back_cover_button'=>'#F9F6FC','back_cover_button_text'=>'#211629',
        ])->assertOk()->assertJsonPath('location_visibility','approximate')->assertJsonPath('map_enabled',true);
        $this->getJson("/api/public/stores/{$store->slug}")->assertOk()
            ->assertJsonPath('settings.location_label','Makati service area')
            ->assertJsonPath('settings.back_cover_background','#211629');
    }

    public function test_starter_owner_receives_and_can_edit_preloaded_quick_replies(): void
    {
        [$owner, $store] = $this->store('starter');
        Sanctum::actingAs($owner, ['store:manage']);
        $this->getJson("/api/my/stores/{$store->id}/assistant")
            ->assertOk()->assertJsonPath('settings.product_details_reply', fn ($reply) => str_contains($reply, '{product_name}'));
        $this->putJson("/api/my/stores/{$store->id}/assistant/settings", [
            'price_reply' => 'The price for {product_name} starts at ₱{lowest_price}.',
        ])->assertOk()->assertJsonPath('price_reply', 'The price for {product_name} starts at ₱{lowest_price}.');
        $this->assertDatabaseHas('chat_settings', ['store_id'=>$store->id,'price_reply'=>'The price for {product_name} starts at ₱{lowest_price}.']);
    }

    private function store(string $plan): array
    {
        $owner = User::factory()->create();
        $store = Store::create(['owner_id'=>$owner->id,'name'=>'Test Store','slug'=>'store-'.fake()->unique()->slug(),'plan'=>$plan,'status'=>'published','published_at'=>now()]);
        $store->subscription()->create(['status'=>$plan==='starter'?'active':'free','plan'=>$plan]);
        $store->settings()->create(['contact_email'=>'owner@example.com']);
        return [$owner, $store];
    }
}
