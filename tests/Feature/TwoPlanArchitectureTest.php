<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Store;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TwoPlanArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_generator_creates_suggested_categories_and_six_free_products(): void
    {
        $user=User::factory()->create(); Sanctum::actingAs($user,['store:manage']);
        $response=$this->postJson('/api/my/stores/generate',['name'=>'School Corner'])->assertCreated();
        $response->assertJsonCount(12,'categories')->assertJsonCount(6,'products')->assertJsonPath('entitlements.products',9)->assertJsonPath('entitlements.images_per_product',3);
    }

    public function test_free_plan_has_unlimited_categories_but_only_nine_live_product_slots(): void
    {
        [$user,$store,$category]=$this->storeFixture('free'); Sanctum::actingAs($user,['store:manage']);
        for($i=1;$i<=9;$i++)$this->product($store,$category,"Product {$i}");
        $this->postJson("/api/my/stores/{$store->id}/categories",['name'=>'Extra category'])->assertCreated();
        $this->postJson("/api/my/stores/{$store->id}/products",$this->productPayload($category,'Product 10'))->assertStatus(422)->assertJsonPath('code','PLAN_LIMIT');
    }

    public function test_downgrade_locks_excess_products_and_renewal_restores_them(): void
    {
        [, $store,$category]=$this->storeFixture('starter');
        for($i=1;$i<=10;$i++)$this->product($store,$category,"Product {$i}");
        $plans=app(PlanService::class); $plans->applyDowngrade($store);
        $this->assertSame(9,$store->products()->where('plan_locked',false)->count());
        $this->assertSame(1,$store->products()->where('plan_locked',true)->count());
        $plans->activateStarter($store);
        $this->assertSame(10,$store->products()->where('plan_locked',false)->count());
    }

    public function test_public_store_hides_locked_products_and_extra_free_images(): void
    {
        [, $store,$category]=$this->storeFixture('free'); $store->update(['status'=>'published']);
        $visible=$this->product($store,$category,'Visible'); $visible->images()->createMany([['disk'=>'external','path'=>'https://example.com/one.jpg','position'=>0],['disk'=>'external','path'=>'https://example.com/two.jpg','position'=>1],['disk'=>'external','path'=>'https://example.com/three.jpg','position'=>2],['disk'=>'external','path'=>'https://example.com/four.jpg','position'=>3]]);
        $locked=$this->product($store,$category,'Locked'); $locked->update(['plan_locked'=>true]);
        $response=$this->getJson("/api/public/stores/{$store->slug}")->assertOk()->assertJsonCount(1,'products')->assertJsonCount(3,'products.0.images');
        $response->assertJsonPath('products.0.name','Visible');
    }

    public function test_only_superadmin_can_use_platform_endpoints(): void
    {
        $regular=User::factory()->create(); Sanctum::actingAs($regular,['store:manage']); $this->getJson('/api/admin/overview')->assertForbidden();
        $admin=User::factory()->create(['platform_role'=>'superadmin']); Sanctum::actingAs($admin,['store:manage']); $this->getJson('/api/admin/overview')->assertOk();
    }

    public function test_superadmin_can_change_each_plan_image_limit(): void
    {
        $admin=User::factory()->create(['platform_role'=>'superadmin']); Sanctum::actingAs($admin,['store:manage']);
        $this->patchJson('/api/admin/plans/free',['images_per_product'=>2])->assertOk()->assertJsonPath('images_per_product',2);
        $this->patchJson('/api/admin/plans/starter',['images_per_product'=>8])->assertOk()->assertJsonPath('images_per_product',8);
        $this->assertSame(2,(int)app(PlanService::class)->catalog()[0]['limits']['images_per_product']);
    }

    public function test_superadmin_can_change_product_limits_and_starter_regular_price(): void
    {
        $admin=User::factory()->create(['platform_role'=>'superadmin']); Sanctum::actingAs($admin,['store:manage']);
        $this->patchJson('/api/admin/plans/free',['product_limit'=>8])->assertOk()->assertJsonPath('product_limit',8);
        $this->patchJson('/api/admin/plans/starter',['product_limit'=>75,'amount_centavos'=>34900])->assertOk()->assertJsonPath('amount_centavos',34900);
        $catalog=collect(app(PlanService::class)->catalog())->keyBy('code');
        $this->assertSame(8,$catalog['free']['limits']['products']);
        $this->assertSame(75,$catalog['starter']['limits']['products']);
        $this->assertSame(34900,$catalog['starter']['amount_centavos']);
    }

    public function test_starter_sale_can_be_activated_without_changing_regular_price(): void
    {
        $promotion=Promotion::where('plan_code','starter')->firstOrFail(); $promotion->update(['is_active'=>true]);
        $quote=app(PlanService::class)->quote('starter');
        $this->assertSame(29900,$quote['regular']); $this->assertSame(14900,$quote['charged']); $this->assertSame(15000,$quote['discount']);
    }

    public function test_shopee_links_are_starter_only_and_hidden_after_downgrade(): void
    {
        [$freeOwner,$free,$freeCategory]=$this->storeFixture('free'); Sanctum::actingAs($freeOwner,['store:manage']);
        $this->postJson("/api/my/stores/{$free->id}/products",array_merge($this->productPayload($freeCategory,'Free affiliate'),[
            'sales_channel'=>'shopee','external_purchase_url'=>'https://shopee.ph/product/example','external_button_label'=>'Buy on Shopee',
        ]))->assertForbidden();

        [$owner,$store,$category]=$this->storeFixture('starter'); Sanctum::actingAs($owner,['store:manage']);
        $this->postJson("/api/my/stores/{$store->id}/products",array_merge($this->productPayload($category,'Consent required'),[
            'sales_channel'=>'both','external_purchase_url'=>'https://s.shopee.ph/example',
        ]))->assertForbidden();
        $version=$this->getJson("/api/my/stores/{$store->id}/affiliate/status")->assertOk()->json('version');
        $this->postJson("/api/my/stores/{$store->id}/affiliate/accept",[
            'version'=>$version,'approved_account'=>true,'eligible_media'=>true,'own_links'=>true,
            'content_rights'=>true,'compliance_acknowledged'=>true,
        ])->assertOk()->assertJsonPath('requires_acceptance',false);
        $created=$this->postJson("/api/my/stores/{$store->id}/products",array_merge($this->productPayload($category,'Starter affiliate'),[
            'sales_channel'=>'both','external_purchase_url'=>'https://s.shopee.ph/example','external_button_label'=>'Buy on Shopee',
        ]))->assertCreated()->json();
        $store->update(['status'=>'published']);
        $this->getJson("/api/public/stores/{$store->slug}")->assertJsonPath('products.0.external_purchase_url','https://s.shopee.ph/example');

        app(PlanService::class)->applyDowngrade($store->fresh());
        $this->getJson("/api/public/stores/{$store->slug}")->assertJsonPath('products.0.external_purchase_url',null)->assertJsonPath('products.0.sales_channel','catalog');
        $this->assertSame('https://s.shopee.ph/example',Product::findOrFail($created['id'])->external_purchase_url);
    }

    public function test_public_map_and_custom_domain_are_starter_features(): void
    {
        [$owner,$store]=$this->storeFixture('free'); Sanctum::actingAs($owner,['store:manage']);
        $store->update(['status'=>'published']);
        $this->putJson("/api/my/stores/{$store->id}/settings",['address'=>'Makati City','location_visibility'=>'approximate','map_enabled'=>true])->assertForbidden();
        $this->postJson("/api/my/stores/{$store->id}/domains",['hostname'=>'store.example.com','ownership_confirmed'=>true])->assertForbidden();

        app(PlanService::class)->activateStarter($store->fresh());
        $this->putJson("/api/my/stores/{$store->id}/settings",['address'=>'Makati City','location_visibility'=>'approximate','map_enabled'=>true])->assertOk();
        $this->getJson("/api/public/stores/{$store->slug}")->assertJsonPath('settings.map_enabled',true);
    }

    public function test_existing_custom_domain_stops_resolving_after_downgrade(): void
    {
        [, $store]=$this->storeFixture('starter'); $store->update(['status'=>'published']);
        $domain=$store->customDomains()->create(['hostname'=>'starter.example.com','status'=>'active','verification_token'=>'test-token','verified_at'=>now()]);
        $this->getJson("/api/public/domains/{$domain->hostname}")->assertOk();
        app(PlanService::class)->applyDowngrade($store->fresh());
        $this->getJson("/api/public/domains/{$domain->hostname}")->assertNotFound();
    }

    public function test_superadmin_can_manage_channel_feature_entitlements(): void
    {
        $admin=User::factory()->create(['platform_role'=>'superadmin']); Sanctum::actingAs($admin,['store:manage']);
        $this->patchJson('/api/admin/plans/starter',['features'=>['shopee_links'=>false,'public_location_map'=>true,'custom_domains'=>true]])
            ->assertOk()->assertJsonPath('features.shopee_links',false);
        [, $store]=$this->storeFixture('starter');
        $this->assertFalse(app(PlanService::class)->enabled($store,'shopee_links'));
    }

    private function storeFixture(string $plan): array
    {
        $user=User::factory()->create(); $store=Store::create(['owner_id'=>$user->id,'name'=>'Test Store','slug'=>'test-store-'.uniqid(),'plan'=>$plan,'status'=>'draft']);
        $store->subscription()->create(['status'=>$plan==='starter'?'active':'free','plan'=>$plan]); $store->settings()->create([]);
        $category=$store->categories()->create(['name'=>'T-Shirts','position'=>0]); return [$user,$store,$category];
    }

    private function product(Store $store,Category $category,string $name): Product
    {
        $product=$store->products()->create(['category_id'=>$category->id,'name'=>$name,'description'=>'Description','price'=>10,'position'=>$store->products()->count()]);
        $product->variations()->create(['name'=>'Standard','price'=>10,'position'=>0]); return $product;
    }

    private function productPayload(Category $category,string $name): array
    {
        return ['category_id'=>$category->id,'name'=>$name,'description'=>'Description','price'=>10,'images'=>[['path'=>'https://example.com/product.jpg']],'variations'=>[['name'=>'Standard','price'=>10]]];
    }
}
