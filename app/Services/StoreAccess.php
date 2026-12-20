<?php

namespace App\Services;

use App\Models\Store;
use App\Models\User;

class StoreAccess
{
    public function find(User $user, int $id, bool $ownerOnly = false): Store
    {
        $query = Store::query()->whereKey($id);
        $query->where(function ($q) use ($user, $ownerOnly) {
            $q->where('owner_id', $user->id);
            if (! $ownerOnly) $q->orWhereHas('members', fn ($m) => $m->where('users.id', $user->id));
        });
        return $query->firstOrFail();
    }
}
