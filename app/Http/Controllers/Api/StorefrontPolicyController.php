<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Store;
use App\Models\StorePolicyProfile;
use App\Services\StoreAccess;
use App\Services\StorefrontPolicyService as Policies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StorefrontPolicyController extends Controller
{
    public function __construct(private StoreAccess $access, private Policies $policies) {}

    // ------------------------------------------------------------------ public

    public function publicDefaults()
    {
        $d = $this->policies->currentDefaults();

        return [
            'version' => 0,
            'published_at' => $d['updated_at'],
            'template_revision' => $d['revision'],
            'core_documents' => $d['core_documents'],
            'documents' => $d['documents'],
        ];
    }

    public function publicShow(string $slug)
    {
        $store = Store::where('slug', $slug)->where('status', 'published')->with('settings')->firstOrFail();

        return $this->policies->publishedSnapshot($store);
    }

    // ------------------------------------------------------------------- owner

    public function show(Request $request, int $store)
    {
        return $this->policies->profilePayload($this->ownerStore($request, $store));
    }

    public function draft(Request $request, int $store)
    {
        $model = $this->ownerStore($request, $store);
        $this->assertOwnerMayEdit($model);
        $this->policies->saveDraft($model, $this->validatedDraft($request, false), false);

        return $this->policies->profilePayload($model->refresh());
    }

    public function publish(Request $request, int $store)
    {
        $model = $this->ownerStore($request, $store);
        $this->assertOwnerMayEdit($model);

        return $this->doPublish($request, $model);
    }

    public function history(Request $request, int $store, int $version)
    {
        return $this->historyFor($this->ownerStore($request, $store), $version);
    }

    // ------------------------------------------------------------- superadmin

    public function defaults()
    {
        $d = $this->policies->currentDefaults();

        return ['revision' => $d['revision'], 'core_documents' => $d['core_documents'], 'documents' => $d['documents']];
    }

    public function saveDefaults(Request $request)
    {
        $data = $request->validate(
            Policies::documentRules('core_documents') + Policies::documentRules('documents') + ['revision' => ['nullable', 'integer', 'min:1']]
        );
        $before = $this->policies->currentDefaults();
        $after = $this->policies->saveDefaults($data['core_documents'], $data['documents'], $request->user()->id, isset($data['revision']) ? (int) $data['revision'] : null);
        $this->audit($request, 'storefront_policy.defaults_saved', 0, ['revision' => $before['revision']], ['revision' => $after['revision']]);

        return ['revision' => $after['revision'], 'core_documents' => $after['core_documents'], 'documents' => $after['documents']];
    }

    public function index(Request $request)
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = Store::query()
            ->leftJoin('store_policy_profiles as p', 'p.store_id', '=', 'stores.id')
            ->select('stores.id', 'stores.name', 'stores.plan', 'stores.slug', 'p.owner_can_edit')
            ->orderBy('stores.name')->orderBy('stores.id');
        if (! empty($data['search'])) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $data['search']).'%';
            $query->where(fn ($q) => $q->whereRaw("stores.name LIKE ? ESCAPE '!'", [$like])->orWhereRaw("stores.slug LIKE ? ESCAPE '!'", [$like]));
        }
        $page = $query->paginate(20);

        return [
            'data' => $page->getCollection()->map(fn ($r) => [
                'id' => (int) $r->id, 'name' => $r->name, 'plan' => $r->plan, 'slug' => $r->slug,
                'owner_can_edit' => $r->owner_can_edit !== null ? (bool) $r->owner_can_edit : null,
            ])->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ];
    }

    public function adminShow(int $store)
    {
        return $this->policies->profilePayload(Store::with('settings')->findOrFail($store));
    }

    public function adminDraft(Request $request, int $store)
    {
        $model = Store::with('settings')->findOrFail($store);
        $this->policies->saveDraft($model, $this->validatedDraft($request, true), true);

        return $this->policies->profilePayload($model->refresh());
    }

    public function adminPublish(Request $request, int $store)
    {
        return $this->doPublish($request, Store::with('settings')->findOrFail($store));
    }

    public function permission(Request $request, int $store)
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:1'], 'owner_can_edit' => ['required', 'boolean']]);
        $model = Store::with('settings')->findOrFail($store);
        $old = $this->policies->setOwnerCanEdit($model, (int) $data['lock_version'], (bool) $data['owner_can_edit']);
        $this->audit($request, 'storefront_policy.owner_edit_permission', $model->id, ['owner_can_edit' => $old], ['owner_can_edit' => (bool) $data['owner_can_edit']]);

        return $this->policies->profilePayload($model->refresh());
    }

    public function adminHistory(int $store, int $version)
    {
        return $this->historyFor(Store::with('settings')->findOrFail($store), $version);
    }

    // ----------------------------------------------------------------- helpers

    private function ownerStore(Request $request, int $store): Store
    {
        return $this->access->find($request->user(), $store)->load('settings');
    }

    /** Owners edit only when Superadmin has allowed it for their store. */
    private function assertOwnerMayEdit(Store $store): void
    {
        $profile = StorePolicyProfile::where('store_id', $store->id)->first();
        abort_unless($profile && $profile->owner_can_edit, 403, 'Policy editing is managed by ShineKatalog support for this store.');
    }

    private function validatedDraft(Request $request, bool $admin): array
    {
        $rules = Policies::documentRules('documents') + [
            'lock_version' => ['required', 'integer', 'min:1'],
            'privacy_contact_email' => ['nullable', 'email:rfc', 'max:255'],
        ];
        if ($admin) {
            $rules += Policies::documentRules('core_documents', false);
        }

        return $request->validate($rules);
    }

    private function doPublish(Request $request, Store $store)
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:1']]);
        $version = $this->policies->publish($store, (int) $data['lock_version'], $request->user()->id);
        $this->audit($request, 'storefront_policy.published', $store->id, [], ['version' => $version]);

        return $this->policies->profilePayload($store->refresh());
    }

    private function historyFor(Store $store, int $version)
    {
        $snapshot = $this->policies->historySnapshot($store, $version);
        abort_unless($snapshot, 404);

        return $snapshot;
    }

    private function audit(Request $request, string $action, int $storeId, array $old, array $new): void
    {
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'action' => $action,
            'target_type' => Store::class,
            'target_id' => $storeId ?: null,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
        ]);
    }
}
