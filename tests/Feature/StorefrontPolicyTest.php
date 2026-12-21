<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsStores;
use Tests\TestCase;

class StorefrontPolicyTest extends TestCase
{
    use BuildsStores, RefreshDatabase;

    private function actAs(User $user): void
    {
        Sanctum::actingAs($user, ['store:manage']);
    }

    private function block(string $text, string $type = 'paragraph'): array
    {
        return ['type' => $type, 'line_spacing' => 1.5, 'runs' => [['text' => $text, 'bold' => false]]];
    }

    private function docs(string $terms = 'Our own terms.'): array
    {
        return ['terms' => [$this->block($terms)], 'privacy' => [], 'cookies' => []];
    }

    public function test_public_defaults_and_published_store_policy_are_readable(): void
    {
        [, $store] = $this->makeStore(['status' => 'published', 'published_at' => now(), 'name' => 'Glow Shop']);

        $this->getJson('/api/public/storefront-policy-defaults')->assertOk()
            ->assertJsonPath('version', 0)->assertJsonStructure(['core_documents' => ['terms', 'privacy', 'cookies'], 'documents', 'template_revision', 'published_at']);
        $this->getJson("/api/public/stores/{$store->slug}/policies")->assertOk()
            ->assertJsonPath('version', 0)->assertJsonPath('store_name', 'Glow Shop');
    }

    public function test_unpublished_store_policy_is_not_public(): void
    {
        [, $store] = $this->makeStore();

        $this->getJson("/api/public/stores/{$store->slug}/policies")->assertNotFound();
    }

    public function test_owner_can_read_but_not_edit_until_superadmin_allows_it(): void
    {
        [$owner, $store] = $this->makeStore();
        $this->actAs($owner);

        $profile = $this->getJson("/api/my/stores/{$store->id}/policies")->assertOk()
            ->assertJsonPath('owner_can_edit', false)->assertJsonPath('draft', null)->assertJsonPath('published.version', 0)->json();

        $this->putJson("/api/my/stores/{$store->id}/policies/draft", ['lock_version' => $profile['lock_version'], 'documents' => $this->docs()])->assertForbidden();
        $this->postJson("/api/my/stores/{$store->id}/policies/publish", ['lock_version' => $profile['lock_version']])->assertForbidden();
    }

    public function test_full_flow_superadmin_allows_owner_who_drafts_and_publishes(): void
    {
        [$owner, $store] = $this->makeStore(['status' => 'published', 'published_at' => now()]);
        $admin = $this->makeSuperadmin();

        $this->actAs($admin);
        $lock = $this->getJson("/api/admin/stores/{$store->id}/policies")->assertOk()->json('lock_version');
        $lock = $this->patchJson("/api/admin/stores/{$store->id}/policies/permission", ['lock_version' => $lock, 'owner_can_edit' => true])
            ->assertOk()->assertJsonPath('owner_can_edit', true)->json('lock_version');

        $this->actAs($owner);
        $draft = $this->putJson("/api/my/stores/{$store->id}/policies/draft", ['lock_version' => $lock, 'documents' => $this->docs('Owner terms v1'), 'privacy_contact_email' => 'privacy@example.com'])
            ->assertOk()->assertJsonPath('draft.version', 1)->assertJsonPath('draft.documents.terms.0.runs.0.text', 'Owner terms v1')->json();

        // Public policy is unchanged until the draft is published.
        $this->getJson("/api/public/stores/{$store->slug}/policies")->assertOk()->assertJsonPath('version', 0);

        $this->postJson("/api/my/stores/{$store->id}/policies/publish", ['lock_version' => $draft['lock_version']])
            ->assertOk()->assertJsonPath('published.version', 1)->assertJsonPath('draft', null)->assertJsonPath('history.0.version', 1);

        $this->getJson("/api/public/stores/{$store->slug}/policies")->assertOk()
            ->assertJsonPath('version', 1)->assertJsonPath('documents.terms.0.runs.0.text', 'Owner terms v1');
        $this->assertSame('privacy@example.com', $store->settings()->first()->privacy_contact_email);
        $this->getJson("/api/my/stores/{$store->id}/policies/history/1")->assertOk()->assertJsonPath('version', 1);
        $this->getJson("/api/my/stores/{$store->id}/policies/history/9")->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'storefront_policy.published']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'storefront_policy.owner_edit_permission']);
    }

    public function test_owner_cannot_change_shared_core_clauses_but_superadmin_can(): void
    {
        [$owner, $store] = $this->makeStore();
        $admin = $this->makeSuperadmin();
        $this->actAs($admin);
        $profile = $this->getJson("/api/admin/stores/{$store->id}/policies")->json();
        $lock = $this->patchJson("/api/admin/stores/{$store->id}/policies/permission", ['lock_version' => $profile['lock_version'], 'owner_can_edit' => true])->json('lock_version');
        $coreBefore = $profile['published']['core_documents'];

        $this->actAs($owner);
        $evil = ['terms' => [$this->block('Owner rewrote the platform clause')], 'privacy' => [], 'cookies' => []];
        $res = $this->putJson("/api/my/stores/{$store->id}/policies/draft", ['lock_version' => $lock, 'documents' => $this->docs(), 'core_documents' => $evil])->assertOk();
        $this->assertSame($coreBefore, $res->json('draft.core_documents'));

        $this->actAs($admin);
        $res = $this->putJson("/api/admin/stores/{$store->id}/policies/draft", ['lock_version' => $res->json('lock_version'), 'documents' => $this->docs(), 'core_documents' => $evil])->assertOk();
        $this->assertSame('Owner rewrote the platform clause', $res->json('draft.core_documents.terms.0.runs.0.text'));
    }

    public function test_stale_lock_version_returns_conflict(): void
    {
        [, $store] = $this->makeStore();
        $this->actAs($this->makeSuperadmin());
        $lock = $this->getJson("/api/admin/stores/{$store->id}/policies")->json('lock_version');

        $this->putJson("/api/admin/stores/{$store->id}/policies/draft", ['lock_version' => $lock, 'documents' => $this->docs()])->assertOk();
        $this->putJson("/api/admin/stores/{$store->id}/policies/draft", ['lock_version' => $lock, 'documents' => $this->docs('late')])->assertStatus(409);
    }

    public function test_publish_without_a_draft_is_rejected(): void
    {
        [, $store] = $this->makeStore();
        $this->actAs($this->makeSuperadmin());
        $lock = $this->getJson("/api/admin/stores/{$store->id}/policies")->json('lock_version');

        $this->postJson("/api/admin/stores/{$store->id}/policies/publish", ['lock_version' => $lock])->assertStatus(422);
    }

    public function test_markup_unknown_documents_and_bad_blocks_are_rejected(): void
    {
        [, $store] = $this->makeStore();
        $this->actAs($this->makeSuperadmin());
        $lock = $this->getJson("/api/admin/stores/{$store->id}/policies")->json('lock_version');
        $url = "/api/admin/stores/{$store->id}/policies/draft";

        $this->putJson($url, ['lock_version' => $lock, 'documents' => $this->docs('<script>alert(1)</script>')])->assertStatus(422);
        $this->putJson($url, ['lock_version' => $lock, 'documents' => $this->docs('<img src=x onerror=alert(1)>')])->assertStatus(422);
        $this->putJson($url, ['lock_version' => $lock, 'documents' => $this->docs() + ['shipping' => []]])->assertStatus(422);
        $bad = $this->docs();
        $bad['terms'][0]['type'] = 'html';
        $this->putJson($url, ['lock_version' => $lock, 'documents' => $bad])->assertStatus(422);

        // Plain comparison symbols are fine.
        $this->putJson($url, ['lock_version' => $lock, 'documents' => $this->docs('Orders of 5 < 10 items ship free')])->assertOk();
    }

    public function test_tenant_isolation_and_team_permissions(): void
    {
        [, $store] = $this->makeStore();
        $this->actAs(User::factory()->create());
        $this->getJson("/api/my/stores/{$store->id}/policies")->assertNotFound();

        $this->actAs($this->addMember($store, ['catalog.view']));
        $this->getJson("/api/my/stores/{$store->id}/policies")->assertForbidden();

        $this->actAs($this->addMember($store, ['policies.view']));
        $this->getJson("/api/my/stores/{$store->id}/policies")->assertOk();
    }

    public function test_admin_routes_are_superadmin_only_and_defaults_are_versioned(): void
    {
        [$owner] = $this->makeStore();
        $this->actAs($owner);
        $this->getJson('/api/admin/storefront-policies/defaults')->assertForbidden();
        $this->getJson('/api/admin/storefront-policies')->assertForbidden();

        $this->actAs($this->makeSuperadmin());
        $defaults = $this->getJson('/api/admin/storefront-policies/defaults')->assertOk()->json();
        $saved = $this->putJson('/api/admin/storefront-policies/defaults', [
            'revision' => $defaults['revision'], 'core_documents' => $defaults['core_documents'], 'documents' => $this->docs('New default'),
        ])->assertOk()->assertJsonPath('revision', $defaults['revision'] + 1)->json();
        $this->assertSame('New default', $saved['documents']['terms'][0]['runs'][0]['text']);

        $this->putJson('/api/admin/storefront-policies/defaults', [
            'revision' => $defaults['revision'], 'core_documents' => $defaults['core_documents'], 'documents' => $this->docs(),
        ])->assertStatus(409);
        $this->getJson('/api/public/storefront-policy-defaults')->assertOk()->assertJsonPath('template_revision', $defaults['revision'] + 1);
    }

    public function test_admin_store_list_searches_and_reports_owner_permission(): void
    {
        $this->makeStore(['name' => 'Alpha Shop']);
        $this->makeStore(['name' => 'Beta Shop']);
        $this->actAs($this->makeSuperadmin());

        $this->getJson('/api/admin/storefront-policies?search=alpha')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Alpha Shop')->assertJsonPath('data.0.owner_can_edit', null);
    }
}
