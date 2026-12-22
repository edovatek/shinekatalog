<?php
namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductPhotoSaveTest extends TestCase
{
    use RefreshDatabase;

    private function store(string $plan = 'free'): array
    {
        $user = User::factory()->create();
        $store = Store::create(['owner_id' => $user->id, 'name' => 'Photo Store', 'slug' => 'photo-store', 'plan' => $plan, 'status' => 'draft']);
        $category = $store->categories()->create(['name' => 'My own category', 'position' => 0]);
        Sanctum::actingAs($user, ['store:manage']);

        return [$store, ['category_id' => $category->id, 'name' => 'Item', 'description' => 'Item description', 'price' => 10, 'variations' => [['name' => 'Standard', 'price' => 10]]]];
    }

    public function test_product_can_be_added_without_a_photo(): void
    {
        [$store, $body] = $this->store();
        $this->postJson("/api/my/stores/{$store->id}/products", $body + ['images' => []])->assertCreated()->assertJsonCount(0, 'images');
    }

    public function test_photo_without_a_path_gets_a_readable_message(): void
    {
        [$store, $body] = $this->store();
        $this->postJson("/api/my/stores/{$store->id}/products", $body + ['images' => [['alt_text' => 'Item']]])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'One of the product photos did not upload. Remove it, add the photo again, then save.');
    }

    public function test_missing_ffmpeg_is_not_blamed_on_the_video(): void
    {
        config(['queue.default' => 'database', 'shinekatalog.ffprobe_binary' => base_path('missing-folder/ffprobe.exe')]);
        [$store, $body] = $this->store('starter');
        $id = $this->postJson("/api/my/stores/{$store->id}/products", $body)->assertCreated()->json('id');
        $this->postJson("/api/my/stores/{$store->id}/products/{$id}/video", ['file' => UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')])
            ->assertStatus(503)
            ->assertJsonPath('message', fn ($message) => str_contains($message, 'FFmpeg') || str_contains($message, 'FFprobe'));
    }
}
