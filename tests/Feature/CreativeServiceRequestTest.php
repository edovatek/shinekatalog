<?php
namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CreativeServiceRequestTest extends TestCase {
    use RefreshDatabase;

    public function test_quote_requires_owner_acceptance_before_admin_can_confirm_payment(): void {
        $owner=User::factory()->create();
        $store=Store::create(['owner_id'=>$owner->id,'name'=>'Creative Test','slug'=>'creative-test','plan'=>'free','status'=>'draft']);
        Sanctum::actingAs($owner,['store:manage']);
        $id=$this->postJson("/api/my/stores/{$store->id}/creative-requests",[
            'service'=>'photo_editing','brief'=>'Please clean backgrounds for product photos.','item_count'=>3,
        ])->assertCreated()->json('id');
        $this->postJson("/api/my/stores/{$store->id}/creative-requests/{$id}/accept",['quote_acceptance'=>true])->assertStatus(409);
        $admin=User::factory()->create(['platform_role'=>'superadmin']); Sanctum::actingAs($admin,['store:manage']);
        $this->postJson("/api/admin/creative-requests/{$id}/confirm-payment")->assertStatus(409);
        $this->postJson("/api/admin/creative-requests/{$id}/quote",[
            'quote_scope'=>'Clean three backgrounds; one revision; pay through quoted instructions.',
            'quote_amount_centavos'=>150000,'included_revisions'=>1,'estimated_delivery'=>now()->addDays(5)->toDateString(),
        ])->assertOk()->assertJsonPath('status','quoted');
        Sanctum::actingAs($owner,['store:manage']);
        $this->postJson("/api/my/stores/{$store->id}/creative-requests/{$id}/accept",['quote_acceptance'=>true])->assertOk()->assertJsonPath('status','accepted_awaiting_payment');
        Sanctum::actingAs($admin,['store:manage']);
        $this->postJson("/api/admin/creative-requests/{$id}/confirm-payment")->assertOk()->assertJsonPath('status','paid_ready');
    }
}
