<?php

namespace Tests\Feature;

use App\Jobs\SendOwnerCampaignEmail;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Mail\OwnerCampaignMail;
use App\Models\OwnerEmailCampaign;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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

    private function stores(int $count): array
    {
        Sanctum::actingAs(User::factory()->create(['platform_role'=>'superadmin','email_verified_at'=>now()]),['store:manage']);
        $password=bcrypt('x');
        return array_map(function($i)use($password){
            $owner=User::factory()->create(['password'=>$password,'email_verified_at'=>now()]);
            return Store::create(['owner_id'=>$owner->id,'name'=>"Store {$i}",'slug'=>"store-{$i}",'plan'=>'free','status'=>'draft'])->id;
        },range(1,$count));
    }

    private function work(int $rounds, int $seconds=20): void
    {
        for($i=0;$i<$rounds;$i++){
            Artisan::call('queue:work',['connection'=>'database','--stop-when-empty'=>true,'--tries'=>3,'--sleep'=>0]);
            $this->travel($seconds)->seconds();
        }
    }

    private function statuses(): array
    {
        return DB::table('owner_email_recipients')->selectRaw('status,count(*) n')->groupBy('status')->pluck('n','status')->all();
    }

    public function test_starting_the_worker_late_does_not_fail_emails(): void
    {
        config(['queue.default'=>'database','mail.default'=>'array']);
        $this->freezeTime();
        $this->postJson('/api/admin/email-campaigns',['store_ids'=>$this->stores(40),'subject'=>'Hi','body'=>'Hello'])->assertAccepted();
        $this->travel(1)->hours();
        $this->work(3);
        $this->assertLessThanOrEqual(3,$this->statuses()['sent'],'Never more than three per minute.');
        $this->work(70);
        $this->assertSame(['sent'=>40],$this->statuses());
        $this->assertSame('completed',OwnerEmailCampaign::first()->status);
        $this->assertSame(0,DB::table('failed_jobs')->count());
    }

    public function test_daily_limit_pauses_and_continues_the_next_day(): void
    {
        config(['queue.default'=>'database','mail.default'=>'array','shinekatalog.campaign_daily_limit'=>5]);
        $this->freezeTime();
        $this->postJson('/api/admin/email-campaigns',['store_ids'=>$this->stores(8),'subject'=>'Hi','body'=>'Hello'])->assertAccepted();
        $this->work(30);
        $this->assertSame(['queued'=>3,'sent'=>5],$this->statuses());
        $this->getJson('/api/admin/email-campaigns')->assertOk()->assertJsonPath('data.0.stalled',true)->assertJsonPath('data.0.sent_count',5)->assertJsonPath('limits.per_day',5);
        $this->travel(1)->days();
        $this->work(20);
        $this->assertSame(['sent'=>8],$this->statuses());
    }

    public function test_mail_errors_fail_after_three_tries_and_can_be_retried(): void
    {
        config(['queue.default'=>'database','mail.default'=>'smtp','mail.mailers.smtp.host'=>'127.0.0.1','mail.mailers.smtp.port'=>1,'mail.mailers.smtp.timeout'=>1]);
        $this->freezeTime();
        $id=$this->postJson('/api/admin/email-campaigns',['store_ids'=>$this->stores(1),'subject'=>'Hi','body'=>'Hello'])->assertAccepted()->json('campaign_id');
        $this->work(4,1000);
        $this->assertSame(['failed'=>1],$this->statuses());
        $this->getJson("/api/admin/email-campaigns/{$id}")->assertOk()->assertJsonPath('data.0.status','failed');
        config(['mail.default'=>'array']);
        $this->postJson("/api/admin/email-campaigns/{$id}/retry")->assertAccepted();
        $this->work(2);
        $this->assertSame(['sent'=>1],$this->statuses());
        $this->postJson("/api/admin/email-campaigns/{$id}/retry")->assertUnprocessable();
    }

    public function test_owner_of_several_stores_gets_one_email(): void
    {
        Queue::fake();
        [$first]=$this->stores(1);
        $second=Store::create(['owner_id'=>Store::find($first)->owner_id,'name'=>'Second','slug'=>'second','plan'=>'starter','status'=>'draft']);
        $second->subscription()->create(['status'=>'active','plan'=>'starter','renews_at'=>now()->addDays(3)]);
        $this->postJson('/api/admin/email-campaigns',['store_ids'=>[$first,$second->id],'subject'=>'Hi','body'=>'Hello'])->assertAccepted()->assertJsonPath('recipient_count',1);
        $this->assertDatabaseHas('owner_email_recipients',['store_id'=>$second->id]);
    }

    public function test_too_many_recipients_is_refused_instead_of_cut_short(): void
    {
        Queue::fake();
        config(['shinekatalog.campaign_max_recipients'=>2]);
        $this->postJson('/api/admin/email-campaigns',['store_ids'=>$this->stores(3),'subject'=>'Hi','body'=>'Hello'])->assertUnprocessable();
        Queue::assertNothingPushed();
    }

    public function test_test_email_goes_only_to_the_given_address(): void
    {
        Mail::fake();
        [$store]=$this->stores(1);
        $this->postJson('/api/admin/email-campaigns/test',['email'=>'me@example.test','store_id'=>$store,'subject'=>'About {store_name}','body'=>'Hello'])->assertOk();
        Mail::assertSentCount(1);
        Mail::assertSent(OwnerCampaignMail::class,fn($mail)=>$mail->hasTo('me@example.test')&&$mail->mailSubject==='[Test] About Store 1');
        $this->assertDatabaseCount('owner_email_campaigns',0);
    }

    public function test_store_owners_cannot_use_campaigns(): void
    {
        Sanctum::actingAs(User::factory()->create(['email_verified_at'=>now()]),['store:manage']);
        $this->getJson('/api/admin/email-campaigns')->assertForbidden();
        $this->postJson('/api/admin/email-campaigns/test',['email'=>'me@example.test','subject'=>'x','body'=>'x'])->assertForbidden();
    }
}
