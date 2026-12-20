<?php

namespace Tests\Feature;

use App\Jobs\SendOwnerCampaignEmail;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OwnerEmailCampaignTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_can_queue_custom_email_for_selected_verified_owners(): void
    {
        Queue::fake();
        $admin=User::factory()->create(['platform_role'=>'superadmin','email_verified_at'=>now()]);
        $owner=User::factory()->create(['email_verified_at'=>now()]);
        $store=Store::create(['owner_id'=>$owner->id,'name'=>'Friendly Store','slug'=>'friendly-store','plan'=>'starter','status'=>'published','published_at'=>now()]);
        $store->subscription()->create(['status'=>'active','plan'=>'starter','renews_at'=>now()->addDays(7)]);
        Sanctum::actingAs($admin,['store:manage']);

        $this->getJson('/api/admin/email-recipients?expiring=1')->assertOk()->assertJsonPath('0.owner.email',$owner->email);
        $this->postJson('/api/admin/email-campaigns',[
            'store_ids'=>[$store->id],
            'subject'=>'Your {store_name} plan reminder',
            'body'=>'Hi {owner_name}, your plan expires on {expiry_date}.',
        ])->assertAccepted()->assertJsonPath('recipient_count',1);

        $this->assertDatabaseHas('owner_email_recipients',['store_id'=>$store->id,'status'=>'queued']);
        Queue::assertPushed(SendOwnerCampaignEmail::class,fn($job)=>$job->recipientId>0);
    }

    public function test_unverified_owner_is_not_queued(): void
    {
        Queue::fake();
        $admin=User::factory()->create(['platform_role'=>'superadmin']);
        $owner=User::factory()->unverified()->create();
        $store=Store::create(['owner_id'=>$owner->id,'name'=>'Unverified Store','slug'=>'unverified-store','plan'=>'free','status'=>'draft']);
        Sanctum::actingAs($admin,['store:manage']);

        $this->postJson('/api/admin/email-campaigns',['store_ids'=>[$store->id],'subject'=>'Hello','body'=>'Welcome to ShineKatalog.'])
            ->assertUnprocessable();
        Queue::assertNothingPushed();
    }
}
