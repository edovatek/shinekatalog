<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StoreAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Bell-icon summary for the owner dashboard: things that need the owner's attention.
 * "Support" means a creative-service request that has been quoted and is waiting for the owner to respond.
 */
class OwnerActivityController extends Controller
{
    public function __construct(private StoreAccess $access) {}

    public function index(Request $request, int $store)
    {
        $model = $this->access->find($request->user(), $store);

        $support = DB::table('creative_service_requests')
            ->where('store_id', $model->id)->where('status', 'quoted')
            ->orderByDesc('updated_at')->orderByDesc('id');
        $reviews = DB::table('product_reviews')
            ->where('store_id', $model->id)->where('status', 'pending')->whereNotNull('email_verified_at')
            ->orderByDesc('created_at')->orderByDesc('id');

        return [
            'unread_support_count' => (clone $support)->count(),
            'pending_review_count' => (clone $reviews)->count(),
            'support_requests' => (clone $support)->limit(10)->get(['id', 'service', 'status', 'updated_at'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'service' => $r->service, 'status' => $r->status, 'updated_at' => $r->updated_at])->values(),
            'reviews' => (clone $reviews)->limit(10)->get(['id', 'product_id', 'rating', 'created_at'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'product_id' => (int) $r->product_id, 'rating' => (int) $r->rating, 'created_at' => $r->created_at])->values(),
        ];
    }
}
