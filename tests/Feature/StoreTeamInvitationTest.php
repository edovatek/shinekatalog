<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\TeamInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsStores;
use Tests\TestCase;

class StoreTeamInvitationTest extends TestCase
{
    use BuildsStores, RefreshDatabase;

    private function inviteToken(): string
    {
        $token = null;
        Notification::assertSentTo(new AnonymousNotifiable, TeamInvitation::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        return $token;
    }

    public function test_owner_invites_and_invitee_accepts_with_preset_permissions(): void
    {
        Notification::fake();
        [$owner, $store] = $this->makeStore(['plan' => 'starter']);
        Sanctum::actingAs($owner, ['store:manage']);

        $this->getJson("/api/my/stores/{$store->id}/admins")->assertOk()
            ->assertJsonPath('owner.id', $owner->id)
            ->assertJsonStructure(['members', 'invitations', 'roles' => ['manager', 'catalog_editor', 'marketing', 'support', 'custom'], 'permission_catalog']);

        $permissions = ['overview.view', 'products.edit'];
        $this->postJson("/api/my/stores/{$store->id}/admins", ['email' => 'Helper@Example.com', 'role' => 'catalog_editor', 'permissions' => $permissions])
            ->assertCreated()->assertJsonPath('email', 'helper@example.com');
        $token = $this->inviteToken();

        $this->getJson('/api/public/team-invitations/'.$token)->assertOk()
            ->assertJsonPath('store.id', $store->id)->assertJsonPath('role_label', 'Catalog editor')
            ->assertJsonPath('permissions', $permissions);

        $helper = User::factory()->create(['email' => 'helper@example.com']);
        Sanctum::actingAs($helper, ['store:manage']);
        $this->postJson("/api/team-invitations/{$token}/accept")->assertOk()->assertJsonPath('store_id', $store->id);

        $this->putJson("/api/my/stores/{$store->id}/products/999", [])->assertNotFound(); // has products.edit
        $this->getJson("/api/my/stores/{$store->id}/billing")->assertForbidden();
        $this->postJson("/api/team-invitations/{$token}/accept")->assertNotFound(); // single use
    }

    public function test_invitation_for_another_email_cannot_be_accepted(): void
    {
        Notification::fake();
        [$owner, $store] = $this->makeStore(['plan' => 'starter']);
        Sanctum::actingAs($owner, ['store:manage']);
        $this->postJson("/api/my/stores/{$store->id}/admins", ['email' => 'right@example.com', 'role' => 'support', 'permissions' => ['support.view']])->assertCreated();
        $token = $this->inviteToken();

        Sanctum::actingAs(User::factory()->create(['email' => 'wrong@example.com']), ['store:manage']);
        $this->postJson("/api/team-invitations/{$token}/accept")->assertForbidden();
        $this->assertSame(0, $store->members()->count());
    }

    public function test_expired_revoked_and_resent_invitations(): void
    {
        Notification::fake();
        [$owner, $store] = $this->makeStore(['plan' => 'starter']);
        Sanctum::actingAs($owner, ['store:manage']);
        $id = $this->postJson("/api/my/stores/{$store->id}/admins", ['email' => 'a@example.com', 'role' => 'support', 'permissions' => ['support.view']])->json('id');
        $oldToken = $this->inviteToken();

        DB::table('store_invitations')->where('id', $id)->update(['expires_at' => now()->subMinute()]);
        $this->getJson('/api/public/team-invitations/'.$oldToken)->assertNotFound();

        $this->postJson("/api/my/stores/{$store->id}/invitations/{$id}/resend")->assertOk();
        $this->getJson('/api/public/team-invitations/'.$oldToken)->assertNotFound(); // old link rotated out

        $this->deleteJson("/api/my/stores/{$store->id}/invitations/{$id}")->assertNoContent();
        $this->getJson("/api/my/stores/{$store->id}/admins")->assertJsonCount(0, 'invitations');
    }

    public function test_plan_limit_counts_pending_invitations(): void
    {
        Notification::fake();
        [$owner, $store] = $this->makeStore(['plan' => 'free']);
        Sanctum::actingAs($owner, ['store:manage']);
        $response = $this->postJson("/api/my/stores/{$store->id}/admins", ['email' => 'a@example.com', 'role' => 'support', 'permissions' => ['support.view']]);
        $this->assertGreaterThanOrEqual(400, $response->status());
        Notification::assertNothingSent();
    }

    public function test_teammate_cannot_grant_permissions_they_do_not_have(): void
    {
        Notification::fake();
        [, $store] = $this->makeStore(['plan' => 'starter']);
        $lead = $this->addMember($store, ['team.view', 'team.invite', 'products.edit']);
        Sanctum::actingAs($lead, ['store:manage']);

        $this->postJson("/api/my/stores/{$store->id}/admins", ['email' => 'b@example.com', 'role' => 'custom', 'permissions' => ['billing.manage']])->assertStatus(422);
        $this->postJson("/api/my/stores/{$store->id}/admins", ['email' => 'b@example.com', 'role' => 'custom', 'permissions' => ['products.edit']])->assertCreated();
    }

    public function test_owner_updates_and_removes_member_and_changes_are_audited(): void
    {
        [$owner, $store] = $this->makeStore(['plan' => 'starter']);
        $member = $this->addMember($store, ['overview.view']);
        Sanctum::actingAs($owner, ['store:manage']);

        $this->putJson("/api/my/stores/{$store->id}/members/{$member->id}", ['role' => 'support', 'permissions' => ['support.view', 'reviews.view']])
            ->assertOk()->assertJsonPath('permissions', ['reviews.view', 'support.view']);
        $this->getJson("/api/my/stores/{$store->id}/admins")->assertJsonPath('members.0.role', 'support');

        $this->deleteJson("/api/my/stores/{$store->id}/admins/{$member->id}")->assertNoContent();
        $this->assertSame(0, $store->members()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.update', 'target_id' => $member->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'team.remove', 'target_id' => $member->id]);
    }

    public function test_other_tenants_cannot_see_the_team(): void
    {
        [, $store] = $this->makeStore(['plan' => 'starter']);
        Sanctum::actingAs(User::factory()->create(), ['store:manage']);
        $this->getJson("/api/my/stores/{$store->id}/admins")->assertNotFound();
    }
}
