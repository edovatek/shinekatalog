<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Store;
use App\Models\User;
use App\Notifications\VerifyOwnerEmail;
use Database\Seeders\SuperadminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VerifiedRegistrationAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_is_only_created_after_email_verification(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/register', [
            'name' => 'New Owner',
            'email' => 'owner@example.com',
            'password' => 'StrongPass!123',
            'password_confirmation' => 'StrongPass!123',
            'store_name' => 'Bright School Shop',
            'legal_consent' => true,
        ])->assertStatus(202)->assertJsonPath('verification_required', true);

        $owner = User::where('email', 'owner@example.com')->firstOrFail();
        $this->assertNull($owner->email_verified_at);
        $this->assertSame('2026-09-26', $owner->terms_version);
        $this->assertNotNull($owner->legal_accepted_at);
        $this->assertDatabaseCount('stores', 0);
        $this->assertDatabaseHas('pending_store_claims', ['user_id' => $owner->id, 'store_name' => 'Bright School Shop']);

        $verificationToken = null;
        Notification::assertSentTo($owner, VerifyOwnerEmail::class, function (VerifyOwnerEmail $notification) use (&$verificationToken) {
            $verificationToken = $notification->token;
            return true;
        });

        $response = $this->postJson('/api/auth/verify-email', ['token' => $verificationToken])
            ->assertOk()
            ->assertJsonStructure(['user' => ['id', 'email', 'email_verified_at'], 'token']);

        $this->assertNotEmpty($response->json('token'));
        $this->assertNotNull($owner->fresh()->email_verified_at);
        $store = Store::where('owner_id', $owner->id)->firstOrFail();
        $this->assertSame('draft', $store->status);
        $this->assertSame(6, $store->products()->count());
        $this->assertDatabaseMissing('pending_store_claims', ['user_id' => $owner->id]);
    }

    public function test_registration_requires_a_first_store_name(): void
    {
        $this->postJson('/api/auth/register', [
            'name'=>'Owner Without Store','email'=>'no-store@example.com',
            'password'=>'StrongPass!123','password_confirmation'=>'StrongPass!123',
        ])->assertUnprocessable()->assertJsonValidationErrors('store_name');
        $this->assertDatabaseMissing('users',['email'=>'no-store@example.com']);
    }

    public function test_pending_registration_opens_resend_path_instead_of_duplicate_validation(): void
    {
        Notification::fake();
        $payload=['name'=>'Pending Owner','email'=>'pending@example.com','password'=>'StrongPass!123','password_confirmation'=>'StrongPass!123','store_name'=>'Pending Store','legal_consent'=>true];
        $this->postJson('/api/auth/register',$payload)->assertAccepted();
        $this->postJson('/api/auth/register',$payload)
            ->assertStatus(409)
            ->assertJsonPath('code','EMAIL_PENDING_VERIFICATION')
            ->assertJsonPath('email','pending@example.com');
        $this->postJson('/api/auth/resend-verification',['email'=>'pending@example.com'])->assertOk();
        $owner=User::where('email','pending@example.com')->firstOrFail();
        Notification::assertSentToTimes($owner,VerifyOwnerEmail::class,2);
    }

    public function test_refresh_and_repeat_product_click_are_deduplicated_per_device_per_day(): void
    {
        $owner = User::factory()->create();
        $store = Store::create(['owner_id' => $owner->id, 'name' => 'Analytics Store', 'slug' => 'analytics-store', 'plan' => 'starter', 'status' => 'published']);
        $store->subscription()->create(['status' => 'active', 'plan' => 'starter']);
        $store->settings()->create([]);
        $category = Category::create(['store_id' => $store->id, 'name' => 'T-Shirts', 'position' => 0]);
        $product = $store->products()->create(['category_id' => $category->id, 'name' => 'Tee', 'description' => 'Test', 'price' => 10, 'position' => 0]);
        $visitor = 'a8f39d21-1234-4abc-8def-123456789012';

        $page = ['event' => 'page_view', 'visitor_id' => $visitor, 'path' => '/store/analytics-store'];
        $this->postJson('/api/public/stores/analytics-store/events', $page)->assertAccepted()->assertJsonPath('recorded', true);
        $this->postJson('/api/public/stores/analytics-store/events', $page)->assertAccepted()->assertJsonPath('deduplicated', true);

        $click = ['event' => 'product_view', 'visitor_id' => $visitor, 'product_id' => $product->id];
        $this->postJson('/api/public/stores/analytics-store/events', $click)->assertAccepted()->assertJsonPath('recorded', true);
        $this->postJson('/api/public/stores/analytics-store/events', $click)->assertAccepted()->assertJsonPath('deduplicated', true);

        $this->assertDatabaseCount('store_analytics_events', 2);
        Sanctum::actingAs($owner, ['store:manage']);
        $this->getJson("/api/my/stores/{$store->id}/analytics")
            ->assertOk()
            ->assertJsonPath('unique_visitors', 1)
            ->assertJsonPath('product_views', 1);
    }

    public function test_store_cannot_be_published_until_its_owner_email_is_verified(): void
    {
        $owner = User::factory()->unverified()->create();
        $store = Store::create(['owner_id'=>$owner->id,'name'=>'Draft Store','slug'=>'draft-store','plan'=>'free','status'=>'draft']);
        Sanctum::actingAs($owner, ['store:manage']);

        $this->postJson("/api/my/stores/{$store->id}/publish", ['merchant_certification'=>true])
            ->assertForbidden()
            ->assertJsonPath('message', 'The storefront owner must confirm their email before this store can be published.');

        $owner->markEmailAsVerified();
        $this->postJson("/api/my/stores/{$store->id}/publish", ['merchant_certification'=>true])
            ->assertOk()
            ->assertJsonPath('status', 'published');
    }

    public function test_local_superadmin_seeder_creates_a_verified_platform_admin(): void
    {
        $this->seed(SuperadminSeeder::class);
        $admin = User::where('email', 'admin@shinekatalog.local')->firstOrFail();

        $this->assertTrue($admin->hasVerifiedEmail());
        $this->assertTrue($admin->isSuperadmin());
        $this->assertSame('active', $admin->account_status);
    }
}
