<?php

namespace Tests\Feature;

use App\Models\StoreSetupTour;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsStores;
use Tests\TestCase;

class SetupTourTest extends TestCase
{
    use BuildsStores, RefreshDatabase;

    private function actAs(User $user): void
    {
        Sanctum::actingAs($user, ['store:manage']);
    }

    public function test_owner_reads_own_tour_and_new_draft_store_starts_not_started(): void
    {
        [$owner, $store] = $this->makeStore();
        $this->actAs($owner);

        $this->getJson("/api/my/stores/{$store->id}/setup-tour")
            ->assertOk()
            ->assertJsonPath('store_id', $store->id)
            ->assertJsonPath('status', 'not_started')
            ->assertJsonPath('step', 1)
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('version', 1);
    }

    public function test_already_published_store_does_not_auto_start_the_tour(): void
    {
        [$owner, $store] = $this->makeStore(['status' => 'published', 'published_at' => now()]);
        $this->actAs($owner);

        $this->getJson("/api/my/stores/{$store->id}/setup-tour")
            ->assertOk()->assertJsonPath('status', 'completed');
    }

    public function test_other_owner_cannot_read_or_change_the_tour(): void
    {
        [, $store] = $this->makeStore();
        $other = User::factory()->create();
        $this->actAs($other);

        $this->getJson("/api/my/stores/{$store->id}/setup-tour")->assertNotFound();
        $this->putJson("/api/my/stores/{$store->id}/setup-tour", ['step' => 2, 'status' => 'in_progress', 'version' => 1])->assertNotFound();
    }

    public function test_guest_cannot_use_private_tour_endpoints(): void
    {
        [, $store] = $this->makeStore();

        $this->getJson("/api/my/stores/{$store->id}/setup-tour")->assertUnauthorized();
        $this->getJson('/api/admin/setup-tours')->assertUnauthorized();
    }

    public function test_team_member_needs_store_settings_permission(): void
    {
        [, $store] = $this->makeStore();
        $this->actAs($this->addMember($store, ['catalog.view']));
        $this->getJson("/api/my/stores/{$store->id}/setup-tour")->assertForbidden();

        $this->actAs($this->addMember($store, ['store.settings']));
        $this->getJson("/api/my/stores/{$store->id}/setup-tour")->assertOk();
    }

    public function test_non_superadmin_cannot_use_admin_tour_controls(): void
    {
        [$owner, $store] = $this->makeStore();
        $this->actAs($owner);

        $this->getJson('/api/admin/setup-tours')->assertForbidden();
        $this->putJson("/api/admin/stores/{$store->id}/setup-tour", ['action' => 'restart', 'version' => 1])->assertForbidden();
    }

    public function test_progress_is_saved_and_version_increments(): void
    {
        [$owner, $store] = $this->makeStore();
        $this->actAs($owner);

        $this->putJson("/api/my/stores/{$store->id}/setup-tour", ['step' => 3, 'status' => 'in_progress', 'version' => 1])
            ->assertOk()->assertJsonPath('step', 3)->assertJsonPath('status', 'in_progress')->assertJsonPath('version', 2);
    }

    public function test_stale_version_is_rejected_with_conflict(): void
    {
        [$owner, $store] = $this->makeStore();
        $this->actAs($owner);
        $this->putJson("/api/my/stores/{$store->id}/setup-tour", ['step' => 2, 'status' => 'in_progress', 'version' => 1])->assertOk();

        $this->putJson("/api/my/stores/{$store->id}/setup-tour", ['step' => 4, 'status' => 'in_progress', 'version' => 1])->assertStatus(409);
        $this->assertSame(2, StoreSetupTour::where('store_id', $store->id)->value('step'));
    }

    public function test_completion_requires_final_step_and_explicit_confirmation(): void
    {
        [$owner, $store] = $this->makeStore();
        $this->actAs($owner);
        $url = "/api/my/stores/{$store->id}/setup-tour";

        $this->putJson($url, ['step' => 8, 'status' => 'completed', 'version' => 1])->assertStatus(422);
        $this->putJson($url, ['step' => 5, 'status' => 'completed', 'version' => 1, 'platform_consent' => true])->assertStatus(422);
        $this->assertSame('not_started', StoreSetupTour::where('store_id', $store->id)->value('status'));

        $this->putJson($url, ['step' => 8, 'status' => 'completed', 'version' => 1, 'platform_consent' => true])
            ->assertOk()->assertJsonPath('status', 'completed');
        $this->assertNotNull(StoreSetupTour::where('store_id', $store->id)->value('confirmed_at'));
    }

    public function test_hiding_the_tour_keeps_progress_and_store_data(): void
    {
        [$owner, $store] = $this->makeStore();
        $this->makeProduct($store);
        $this->actAs($owner);

        $this->putJson("/api/my/stores/{$store->id}/setup-tour", ['step' => 4, 'status' => 'skipped', 'version' => 1])
            ->assertOk()->assertJsonPath('status', 'skipped')->assertJsonPath('step', 4);
        $this->assertSame(1, $store->products()->count());
        $this->assertSame('owner@example.com', $store->settings()->first()->contact_email);
    }

    public function test_superadmin_restart_resets_only_the_guide_and_audits_it(): void
    {
        [$owner, $store] = $this->makeStore(['status' => 'published', 'published_at' => now()]);
        $this->makeProduct($store);
        $this->actAs($owner);
        $this->getJson("/api/my/stores/{$store->id}/setup-tour")->assertOk(); // creates the completed row
        StoreSetupTour::where('store_id', $store->id)->update(['confirmed_at' => now()]);
        $settingsBefore = $store->settings()->first()->toArray();
        $legalBefore = $owner->fresh()->only(['terms_version', 'privacy_version', 'legal_accepted_at']);

        $admin = $this->makeSuperadmin();
        $this->actAs($admin);
        $this->putJson("/api/admin/stores/{$store->id}/setup-tour", ['action' => 'restart', 'version' => 1])
            ->assertOk()->assertJsonPath('status', 'not_started')->assertJsonPath('step', 1)->assertJsonPath('enabled', true);

        $this->assertNotNull(StoreSetupTour::where('store_id', $store->id)->value('confirmed_at'));
        $this->assertSame(1, $store->products()->count());
        $this->assertSame($settingsBefore, $store->settings()->first()->toArray());
        $this->assertEquals($legalBefore, $owner->fresh()->only(['terms_version', 'privacy_version', 'legal_accepted_at']));
        $this->assertDatabaseHas('audit_logs', ['action' => 'setup_tour.restart', 'actor_id' => $admin->id]);
    }

    public function test_disabled_tour_cannot_be_updated_by_owner_until_reenabled(): void
    {
        [$owner, $store] = $this->makeStore();
        $this->actAs($owner);
        $this->getJson("/api/my/stores/{$store->id}/setup-tour")->assertOk();

        $this->actAs($this->makeSuperadmin());
        $this->putJson("/api/admin/stores/{$store->id}/setup-tour", ['action' => 'disable', 'version' => 1])->assertOk()->assertJsonPath('enabled', false);

        $this->actAs($owner);
        $this->putJson("/api/my/stores/{$store->id}/setup-tour", ['step' => 2, 'status' => 'in_progress', 'version' => 2])->assertForbidden();
    }

    public function test_admin_control_rejects_stale_version(): void
    {
        [, $store] = $this->makeStore();
        $this->actAs($this->makeSuperadmin());

        $this->putJson("/api/admin/stores/{$store->id}/setup-tour", ['action' => 'enable', 'version' => 1])->assertOk();
        $this->putJson("/api/admin/stores/{$store->id}/setup-tour", ['action' => 'enable', 'version' => 1])->assertStatus(409);
    }

    public function test_admin_list_searches_stores_and_includes_stores_without_a_tour(): void
    {
        $this->makeStore(['name' => 'Alpha Shop']);
        $this->makeStore(['name' => 'Beta Shop']);
        $this->actAs($this->makeSuperadmin());

        $this->getJson('/api/admin/setup-tours?search=alpha')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Alpha Shop')->assertJsonPath('data.0.status', null);
        $this->getJson('/api/admin/setup-tours?search=%25')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_setup_guide_does_not_trigger_payment_email_or_publishing(): void
    {
        Mail::fake();
        Notification::fake();
        Queue::fake();
        [$owner, $store] = $this->makeStore();
        $this->actAs($owner);
        $url = "/api/my/stores/{$store->id}/setup-tour";

        $this->putJson($url, ['step' => 8, 'status' => 'in_progress', 'version' => 1])->assertOk();
        $this->putJson($url, ['step' => 8, 'status' => 'completed', 'version' => 2, 'platform_consent' => true])->assertOk();

        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertSame(0, DB::table('payment_orders')->count());
        $this->assertSame('draft', $store->fresh()->status);
    }
}
