<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProductFavorite;
use App\Models\Store;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

/** Anonymous "save for later" hearts on a public storefront. The browser id is stored only as a keyed hash. */
class ProductFavoriteController extends Controller
{
    private const MAX_PER_VISITOR = 200;

    public function index(Request $request, string $slug)
    {
        $data = $request->validate(['visitor_id' => ['required', 'string', 'min:16', 'max:100']]);
        $store = $this->publishedStore($slug);

        $ids = ProductFavorite::where('store_id', $store->id)
            ->where('visitor_hash', $this->hash($data['visitor_id']))
            ->whereHas('product', fn ($q) => $q->where('is_active', true)->where('plan_locked', false))
            ->pluck('product_id')->map(fn ($id) => (int) $id)->values();

        return ['product_ids' => $ids];
    }

    public function toggle(Request $request, string $slug, int $product)
    {
        $data = $request->validate([
            'visitor_id' => ['required', 'string', 'min:16', 'max:100'],
            'favorite' => ['required', 'boolean'],
        ]);
        $store = $this->publishedStore($slug);
        $item = $store->products()->where('is_active', true)->where('plan_locked', false)->findOrFail($product);
        $hash = $this->hash($data['visitor_id']);
        $scope = ProductFavorite::where('store_id', $store->id)->where('visitor_hash', $hash);

        if ($data['favorite']) {
            if (! (clone $scope)->where('product_id', $item->id)->exists()) {
                abort_if((clone $scope)->count() >= self::MAX_PER_VISITOR, 422, 'You have saved the maximum number of favorites.');
                try {
                    ProductFavorite::create(['store_id' => $store->id, 'product_id' => $item->id, 'visitor_hash' => $hash]);
                } catch (QueryException) {
                    // A parallel request already saved it; the result is the same.
                }
            }
        } else {
            (clone $scope)->where('product_id', $item->id)->delete();
        }

        return [
            'favorite' => (bool) $data['favorite'],
            'count' => ProductFavorite::where('product_id', $item->id)->count(),
        ];
    }

    private function publishedStore(string $slug): Store
    {
        return Store::where('slug', $slug)->where('status', 'published')->firstOrFail();
    }

    private function hash(string $visitorId): string
    {
        return hash_hmac('sha256', $visitorId, (string) config('app.key'));
    }
}
