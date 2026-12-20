<?php

namespace App\Http\Middleware;

use App\Services\StoreAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStorePermission
{
    public function __construct(private StoreAccess $access)
    {
    }

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        abort_unless($user, 401);

        $storeId = $request->route('store');
        abort_unless($storeId !== null && is_numeric($storeId), 404);

        // StoreAccess scopes the lookup to the owner or an accepted team member,
        // returning 404 for accounts with no relationship to this store.
        $store = $this->access->find($user, (int) $storeId);

        if ((int) $store->owner_id === (int) $user->id) {
            return $next($request);
        }

        $member = $store->members()->whereKey($user->id)->first();
        $granted = $member?->pivot?->permissions ?? [];
        if (is_string($granted)) {
            $granted = json_decode($granted, true) ?: [];
        }

        abort_unless(is_array($granted) && in_array($permission, $granted, true), 403, 'You do not have permission to perform this action.');

        return $next($request);
    }
}
