<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsStores;
use Tests\TestCase;

class CreativeServiceWorkflowTest extends TestCase
{
    use BuildsStores, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function enableQr(User $admin): void
    {
        Sanctum::actingAs($admin, ['store:manage']);
        $this->post('/api/admin/creative-payment-methods/gcash', [
            'recipient_name' => 'ShineKatalog Support', 'active' => 'on',
            'qr' => UploadedFile::fake()->image('qr.png', 400, 400),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('qr_available', true);
    }

    public function test_catalog_and_estimate_apply_rates_and_minimum(): void
    {
        [$owner, $store] = $this->makeStore();
        Sanctum::actingAs($owner, ['store:manage']);

        $codes = collect($this->getJson("/api/my/stores/{$store->id}/creative-services")->assertOk()->json())->pluck('code');
        $this->assertContains('photo_cleanup', $codes);
        $this->assertNotContains('minimum', $codes);

        $this->postJson("/api/my/stores/{$store->id}/creative-estimate", ['services' => ['photo_cleanup', 'background_removal'], 'item_count' => 2])
            ->assertOk()->assertJsonPath('total_centavos', 2 * 4900 + 2 * 7900);
        $this->postJson("/api/my/stores/{$store->id}/creative-estimate", ['services' => ['photo_cleanup'], 'item_count' => 1])
            ->assertOk()->assertJsonPath('total_centavos', 9900)->assertJsonPath('lines.1.code', 'minimum_adjustment');
        $this->postJson("/api/my/stores/{$store->id}/creative-estimate", ['services' => ['made_up'], 'item_count' => 1])->assertStatus(422);
    }

    public function test_full_paid_flow_with_files_messages_unread_and_revision(): void
    {
        [$owner, $store] = $this->makeStore();
        $admin = $this->makeSuperadmin();
        $this->enableQr($admin);
        Sanctum::actingAs($owner, ['store:manage']);
        $base = "/api/my/stores/{$store->id}/creative-requests";

        $id = $this->postJson($base, ['services' => ['photo_cleanup'], 'brief' => 'Clean up two product photos please.', 'item_count' => 2, 'external_processing_consent' => true])
            ->assertCreated()->json('id');
        $this->post("$base/$id/files", ['kind' => 'source', 'file' => UploadedFile::fake()->image('front.jpg', 1600, 1600)], ['Accept' => 'application/json'])->assertCreated();
        $this->post("$base/$id/files", ['kind' => 'receipt', 'file' => UploadedFile::fake()->image('r.jpg')], ['Accept' => 'application/json'])->assertStatus(409);
        $this->postJson("$base/$id/messages", ['body' => 'Keep the real colors.'])->assertCreated();

        Sanctum::actingAs($admin, ['store:manage']);
        $this->getJson('/api/admin/creative-notifications/summary')->assertOk()->assertJsonPath('unread_replies', 1)->assertJsonPath('new_requests', 1);
        $this->getJson('/api/admin/creative-requests?filter=replies')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.has_unread', true);
        $this->getJson("/api/admin/creative-requests/$id/thread")->assertOk()->assertJsonCount(1, 'files');
        $this->getJson('/api/admin/creative-notifications/summary')->assertJsonPath('unread_replies', 0);
        $this->postJson("/api/admin/creative-requests/$id/quote", [
            'quote_scope' => 'Clean up two photos with one revision included.', 'quote_amount_centavos' => 9800,
            'included_revisions' => 1, 'estimated_delivery' => now()->addDays(3)->toDateString(), 'payment_method' => 'gcash',
        ])->assertOk()->assertJsonPath('status', 'quoted');

        Sanctum::actingAs($owner, ['store:manage']);
        $this->getJson($base)->assertJsonPath('0.has_unread', true)->assertJsonPath('0.payment_recipient', 'ShineKatalog Support');
        $this->postJson("$base/$id/accept", ['quote_acceptance' => true])->assertOk();
        $this->get("$base/$id/qr")->assertOk();
        $this->postJson("$base/$id/payment", ['payment_reference' => 'GC-12345'])->assertOk()->assertJsonPath('status', 'payment_submitted');

        Sanctum::actingAs($admin, ['store:manage']);
        $this->postJson("/api/admin/creative-requests/$id/confirm-payment")->assertOk()->assertJsonPath('status', 'paid_ready');
        $this->postJson("/api/admin/creative-requests/$id/status", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/admin/creative-requests/$id/status", ['status' => 'proof_ready'])->assertStatus(422); // no preview yet
        $this->post("/api/admin/creative-requests/$id/files", ['kind' => 'proof', 'file' => UploadedFile::fake()->image('proof.png', 1600, 1600)], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson("/api/admin/creative-requests/$id/status", ['status' => 'proof_ready'])->assertOk();

        Sanctum::actingAs($owner, ['store:manage']);
        $this->postJson("$base/$id/status", ['status' => 'revision_requested', 'revision_action' => 'reframe', 'revision_note' => 'Please center the bottle more.'])
            ->assertOk()->assertJsonPath('revision_count', 1);
        DB::table('creative_service_requests')->where('id', $id)->update(['status' => 'proof_ready']);
        $this->postJson("$base/$id/status", ['status' => 'revision_requested', 'revision_action' => 'other', 'revision_note' => 'One more change please.'])->assertStatus(409);
        $this->postJson("$base/$id/status", ['status' => 'completed'])->assertOk()->assertJsonPath('status', 'completed');
    }

    public function test_instant_quote_needs_consent_uploads_and_enabled_rates(): void
    {
        [$owner, $store] = $this->makeStore();
        $admin = $this->makeSuperadmin();
        $this->enableQr($admin);
        $this->postJson('/api/admin/creative-rates', [
            'code' => 'photo_cleanup', 'label' => 'Photo cleanup', 'price_centavos' => 5000, 'unit' => 'per_item',
            'automation_key' => 'photo_cleanup', 'active' => true, 'auto_quote_enabled' => true,
            'auto_quote_scope' => 'Crop and resize to catalog standard.', 'auto_quote_days' => 2, 'auto_quote_revisions' => 1,
        ])->assertOk();

        Sanctum::actingAs($owner, ['store:manage']);
        $base = "/api/my/stores/{$store->id}/creative-requests";
        $id = $this->postJson($base, ['services' => ['photo_cleanup'], 'brief' => 'Two photos to clean up.', 'item_count' => 2, 'external_processing_consent' => true])->json('id');
        $this->postJson("$base/$id/auto-quote")->assertStatus(422); // no uploads yet
        foreach (['a.jpg', 'b.jpg'] as $name) {
            $this->post("$base/$id/files", ['kind' => 'source', 'file' => UploadedFile::fake()->image($name, 1200, 1200)], ['Accept' => 'application/json'])->assertCreated();
        }
        $this->postJson("$base/$id/auto-quote")->assertOk()->assertJsonPath('status', 'quoted')
            ->assertJsonPath('quote_amount_centavos', 10000)->assertJsonPath('payment_method', 'gcash');
    }

    public function test_setup_help_is_free_and_closed_by_support(): void
    {
        [$owner, $store] = $this->makeStore();
        Sanctum::actingAs($owner, ['store:manage']);
        $id = $this->postJson("/api/my/stores/{$store->id}/setup-help", ['step' => 3, 'brief' => 'I cannot find where to add a category.'])
            ->assertCreated()->assertJsonPath('setup_step', 3)->json('id');

        Sanctum::actingAs($this->makeSuperadmin(), ['store:manage']);
        $this->getJson("/api/admin/creative-requests/$id/thread")->assertJsonCount(1, 'messages');
        $this->postJson("/api/admin/setup-help/$id/complete")->assertOk()->assertJsonPath('status', 'completed');
        $this->postJson("/api/admin/setup-help/$id/complete")->assertStatus(409);
    }

    public function test_requests_files_and_admin_settings_are_isolated(): void
    {
        [$owner, $store] = $this->makeStore();
        Sanctum::actingAs($owner, ['store:manage']);
        $id = $this->postJson("/api/my/stores/{$store->id}/creative-requests", ['services' => ['photo_cleanup'], 'brief' => 'Private request for my store.', 'item_count' => 1])->json('id');
        $file = $this->post("/api/my/stores/{$store->id}/creative-requests/$id/files", ['kind' => 'source', 'file' => UploadedFile::fake()->image('p.jpg', 800, 800)], ['Accept' => 'application/json'])->json('id');

        [$other, $otherStore] = $this->makeStore();
        Sanctum::actingAs($other, ['store:manage']);
        $this->getJson("/api/my/stores/{$otherStore->id}/creative-requests/$id/thread")->assertNotFound();
        $this->get("/api/my/stores/{$otherStore->id}/creative-requests/$id/files/$file")->assertNotFound();
        $this->getJson("/api/my/stores/{$store->id}/creative-requests")->assertNotFound();
        $this->getJson('/api/admin/creative-rates')->assertForbidden();
        $this->getJson('/api/admin/creative-requests')->assertForbidden();
    }
}
