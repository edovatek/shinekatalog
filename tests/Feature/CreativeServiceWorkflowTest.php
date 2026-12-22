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

    public function test_owner_cannot_accept_a_quote_that_changed_after_they_opened_it(): void
    {
        [$owner, $store] = $this->makeStore();
        $admin = $this->makeSuperadmin();
        $this->enableQr($admin);
        $base = "/api/my/stores/{$store->id}/creative-requests";
        Sanctum::actingAs($owner, ['store:manage']);
        $id = $this->postJson($base, ['services' => ['photo_cleanup'], 'brief' => 'Clean up two product photos please.', 'item_count' => 2])->assertCreated()->json('id');
        $quote = fn (int $amount) => $this->postJson("/api/admin/creative-requests/$id/quote", [
            'quote_scope' => 'Clean up two photos with one revision included.', 'quote_amount_centavos' => $amount,
            'included_revisions' => 1, 'estimated_delivery' => now()->addDays(3)->toDateString(), 'payment_method' => 'gcash',
        ])->assertOk();

        Sanctum::actingAs($admin, ['store:manage']);
        $quote(9900);
        Sanctum::actingAs($owner, ['store:manage']);
        $seen = $this->getJson($base)->json('0');
        $accept = ['quote_acceptance' => true, 'quote_amount_centavos' => $seen['quote_amount_centavos'], 'quoted_at' => $seen['quoted_at']];

        $this->travel(5)->minutes();
        Sanctum::actingAs($admin, ['store:manage']);
        $quote(50000);
        Sanctum::actingAs($owner, ['store:manage']);
        $this->postJson("$base/$id/accept", $accept)->assertStatus(409);
        $this->assertSame('quoted', DB::table('creative_service_requests')->where('id', $id)->value('status'));

        // Same price but new terms must be read again too.
        $this->postJson("$base/$id/accept", ['quote_amount_centavos' => 50000] + $accept)->assertStatus(409);

        $now = $this->getJson($base)->json('0');
        $this->postJson("$base/$id/accept", ['quote_acceptance' => true, 'quote_amount_centavos' => $now['quote_amount_centavos'], 'quoted_at' => $now['quoted_at']])
            ->assertOk()->assertJsonPath('status', 'accepted_awaiting_payment');
    }

    public function test_opening_files_does_not_mark_messages_as_read(): void
    {
        [$owner, $store] = $this->makeStore();
        $base = "/api/my/stores/{$store->id}/creative-requests";
        Sanctum::actingAs($owner, ['store:manage']);
        $id = $this->postJson($base, ['services' => ['photo_cleanup'], 'brief' => 'Clean up two product photos please.', 'item_count' => 2])->assertCreated()->json('id');
        $this->postJson("$base/$id/messages", ['body' => 'Hello support.'])->assertCreated();

        Sanctum::actingAs($this->makeSuperadmin(), ['store:manage']);
        $this->getJson("/api/admin/creative-requests/$id/thread?view=files")->assertOk();
        $this->getJson('/api/admin/creative-notifications/summary')->assertJsonPath('unread_replies', 1);
        $this->getJson("/api/admin/creative-requests/$id/thread?view=conversation")->assertOk();
        $this->getJson('/api/admin/creative-notifications/summary')->assertJsonPath('unread_replies', 0);
        $this->postJson("/api/admin/creative-requests/$id/messages", ['body' => 'Hello owner.'])->assertCreated();

        Sanctum::actingAs($owner, ['store:manage']);
        $this->getJson("$base/$id/thread?view=files")->assertOk();
        $this->getJson($base)->assertJsonPath('0.unread_message_count', 1);
        $this->getJson("$base/$id/thread")->assertOk();
        $this->getJson($base)->assertJsonPath('0.unread_message_count', 0);
    }

    public function test_overview_counts_plan_payments_waiting_for_verification(): void
    {
        [, $store] = $this->makeStore();
        $order = ['store_id' => $store->id, 'plan_code' => 'starter', 'regular_amount_centavos' => 29900, 'charged_amount_centavos' => 29900, 'created_at' => now(), 'updated_at' => now()];
        DB::table('payment_orders')->insert(['payment_method' => 'qr', 'status' => 'pending_verification'] + $order);
        DB::table('payment_orders')->insert(['payment_method' => 'qr', 'status' => 'paid'] + $order);
        Sanctum::actingAs($this->makeSuperadmin(), ['store:manage']);
        $this->getJson('/api/admin/overview')->assertOk()->assertJsonPath('pending_plan_payments', 1);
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
