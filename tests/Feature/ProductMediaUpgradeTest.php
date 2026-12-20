<?php
namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductMediaUpgradeTest extends TestCase {
    use RefreshDatabase;

    public function test_small_valid_photo_is_optimized_without_requiring_600_pixels(): void {
        if(!extension_loaded('gd'))$this->markTestSkipped('GD is required for image conversion.');
        Storage::fake('public');
        $user=User::factory()->create();$store=Store::create(['owner_id'=>$user->id,'name'=>'Small Photos','slug'=>'small-photos','plan'=>'free','status'=>'draft']);
        Sanctum::actingAs($user,['store:manage']);
        $response=$this->postJson("/api/my/stores/{$store->id}/media",['file'=>UploadedFile::fake()->image('small.jpg',300,300),'kind'=>'product','fit'=>'cover','focal_x'=>50,'focal_y'=>50,'zoom'=>1])->assertCreated();
        $this->assertSame(1200,$response->json('width'));
        Storage::disk('public')->assertExists($response->json('path'));
    }

    public function test_free_store_cannot_upload_product_video(): void {
        $user=User::factory()->create();$store=Store::create(['owner_id'=>$user->id,'name'=>'Free Media','slug'=>'free-media','plan'=>'free','status'=>'draft']);
        $product=$store->products()->create(['category_id'=>$store->categories()->create(['name'=>'Items','position'=>0])->id,'name'=>'Item','description'=>'Item description','price'=>10]);
        Sanctum::actingAs($user,['store:manage']);
        $this->postJson("/api/my/stores/{$store->id}/products/{$product->id}/video",['file'=>UploadedFile::fake()->create('clip.mp4',1,'video/mp4')])->assertForbidden();
    }
}
