<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Store;
use App\Models\StoreSetupTour;
use App\Services\StoreAccess;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Owner setup guide. Progress is per store and versioned so two browser tabs
 * cannot overwrite each other. The guide only stores its own progress: it never
 * publishes, pays, sends email, or changes products, settings or legal records.
 */
class SetupTourController extends Controller
{
    private const FINAL_STEP = 8;

    public function __construct(private StoreAccess $access) {}

    public function show(Request $request, int $store)
    {
        $model = $this->access->find($request->user(), $store);

        return $this->payload($this->tourFor($model));
    }

    public function update(Request $request, int $store)
    {
        $model = $this->access->find($request->user(), $store);
        $data = $request->validate([
            'step' => ['required', 'integer', 'between:1,'.self::FINAL_STEP],
            'status' => ['required', Rule::in(['in_progress', 'skipped', 'completed'])],
            'version' => ['required', 'integer', 'min:1'],
            'platform_consent' => ['sometimes', 'boolean'],
        ]);

        // Create the row outside the transaction: a rejected update rolls back,
        // and must not take the freshly created tour row with it.
        $this->tourFor($model);

        return DB::transaction(function () use ($request, $model, $data) {
            $tour = StoreSetupTour::where('store_id', $model->id)->lockForUpdate()->firstOrFail();

            abort_unless($tour->enabled, 403, 'Setup guidance is not enabled for this store.');
            abort_unless((int) $tour->version === (int) $data['version'], 409, 'The setup guide changed in another window. It has been reloaded.');

            if ($data['status'] === 'completed' && ((int) $data['step'] !== self::FINAL_STEP || ! $request->boolean('platform_consent'))) {
                throw ValidationException::withMessages(['platform_consent' => ['Complete the final step and confirm it to finish setup.']]);
            }

            $wasCompleted = $tour->status === 'completed';
            $tour->step = (int) $data['step'];
            $tour->status = $data['status'];
            $tour->version = $tour->version + 1;
            $tour->updated_by = $request->user()->id;
            if ($data['status'] === 'in_progress' && ! $tour->started_at) {
                $tour->started_at = now();
            }
            if ($data['status'] === 'completed') {
                $tour->completed_at = now();
                $tour->confirmed_at = $tour->confirmed_at ?: now();
            } elseif ($wasCompleted) {
                $tour->completed_at = null; // replaying a finished guide; earlier confirmation evidence is kept
            }
            $tour->save();

            return $this->payload($tour);
        });
    }

    public function adminIndex(Request $request)
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);

        $query = Store::query()
            ->leftJoin('store_setup_tours as t', 't.store_id', '=', 'stores.id')
            ->select('stores.id', 'stores.name', 'stores.status as store_status', 't.status', 't.step', 't.enabled', 't.version')
            ->orderBy('stores.name')->orderBy('stores.id');
        if (! empty($data['search'])) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $data['search']).'%';
            $query->whereRaw("stores.name LIKE ? ESCAPE '!'", [$like]);
        }
        $page = $query->paginate(20);

        return [
            'data' => $page->getCollection()->map(fn ($r) => [
                'id' => (int) $r->id,
                'name' => $r->name,
                'store_status' => $r->store_status,
                'status' => $r->status,
                'step' => $r->step !== null ? (int) $r->step : null,
                'enabled' => $r->enabled !== null ? (bool) $r->enabled : null,
                'version' => $r->version !== null ? (int) $r->version : null,
            ])->values(),
            'last_page' => $page->lastPage(),
        ];
    }

    public function control(Request $request, int $store)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['enable', 'disable', 'restart'])],
            'version' => ['required', 'integer', 'min:1'],
        ]);
        $model = Store::findOrFail($store);
        $this->tourFor($model);

        return DB::transaction(function () use ($request, $model, $data) {
            $tour = StoreSetupTour::where('store_id', $model->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $tour->version === (int) $data['version'], 409, 'The setup guide changed. Reload the list and try again.');

            $old = $tour->only(['step', 'status', 'enabled', 'version']);
            if ($data['action'] === 'disable') {
                $tour->enabled = false;
            } else {
                $tour->enabled = true;
                $tour->offered_at = now();
                if ($data['action'] === 'restart') {
                    // Only the guide's own progress resets. confirmed_at (legal evidence), products and settings are untouched.
                    $tour->step = 1;
                    $tour->status = 'not_started';
                    $tour->started_at = null;
                    $tour->completed_at = null;
                }
            }
            $tour->version = $tour->version + 1;
            $tour->updated_by = $request->user()->id;
            $tour->save();

            AuditLog::create([
                'actor_id' => $request->user()->id,
                'action' => 'setup_tour.'.$data['action'],
                'target_type' => StoreSetupTour::class,
                'target_id' => $tour->id,
                'old_values' => $old,
                'new_values' => $tour->only(['step', 'status', 'enabled', 'version']),
                'ip_address' => $request->ip(),
            ]);

            return $this->payload($tour);
        });
    }

    /** First read creates the row. Stores that are already published start as completed so the guide never auto-opens for them. */
    private function tourFor(Store $store): StoreSetupTour
    {
        $existing = StoreSetupTour::where('store_id', $store->id)->first();
        if ($existing) {
            return $existing;
        }
        $published = $store->status === 'published';
        try {
            return StoreSetupTour::create([
                'store_id' => $store->id,
                'version' => 1,
                'step' => $published ? self::FINAL_STEP : 1,
                'status' => $published ? 'completed' : 'not_started',
                'enabled' => true,
                'completed_at' => $published ? now() : null,
            ]);
        } catch (QueryException) {
            return StoreSetupTour::where('store_id', $store->id)->firstOrFail();
        }
    }

    private function payload(StoreSetupTour $tour): array
    {
        return [
            'store_id' => (int) $tour->store_id,
            'step' => (int) $tour->step,
            'status' => $tour->status,
            'enabled' => (bool) $tour->enabled,
            'version' => (int) $tour->version,
            'confirmed_at' => $tour->confirmed_at?->toIso8601String(),
            'offered_at' => $tour->offered_at?->toIso8601String(),
        ];
    }
}
