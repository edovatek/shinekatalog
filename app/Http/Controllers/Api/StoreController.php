<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\StoreAccess;
use App\Services\PlanService;
use App\Services\StoreGenerator;
use App\Models\LegalDocument;

class StoreController extends Controller
{
    public function __construct(private StoreAccess $access,private PlanService $plans,private StoreGenerator $generator) {}

    public function index(Request $request) {
        return Store::query()->where('owner_id',$request->user()->id)
            ->orWhereHas('members',fn($q)=>$q->where('users.id',$request->user()->id))->latest()->get();
    }

    public function generate(Request $request)
    {
        $data = $request->validate(['name'=>['required','string','max:120']]);
        if ($request->user()->stores()->where('plan','free')->exists()) {
            return response()->json(['code'=>'FREE_STORE_LIMIT','message'=>'The Free plan includes one store. Upgrade to create another store.','upgrade_available'=>true], 422);
        }

        $store = $this->generator->create($request->user(), $data['name']);
        return response()->json($this->loadStore($store, true), 201);
    }

    public function show(Request $request, int $store) { $item=$this->owned($request,$store); $item->setAttribute('access_role',$item->owner_id===$request->user()->id?'owner':'admin'); return $this->loadStore($item, true); }
    public function publicShow(string $slug) { return $this->loadStore(Store::where('slug',$slug)->where('status','published')->firstOrFail(), false); }
    public function publish(Request $request, int $store) { $request->validate(['merchant_certification'=>['accepted']]); $owned=$this->owned($request,$store); $owned->loadMissing('owner'); abort_unless($owned->owner?->hasVerifiedEmail(),403,'The storefront owner must confirm their email before this store can be published.'); $version=LegalDocument::where('slug','merchant-terms')->where('is_active',true)->value('version') ?: '2026-09-26'; $owned->update(['status'=>'published','published_at'=>now(),'merchant_certified_at'=>now(),'merchant_certified_by'=>$request->user()->id,'merchant_terms_version'=>$version]); $owned->setAttribute('access_role',$owned->owner_id===$request->user()->id?'owner':'admin'); return $this->loadStore($owned, true); }
    public function unpublish(Request $request, int $store) { $owned=$this->owned($request,$store); $owned->update(['status'=>'draft','published_at'=>null]); $owned->setAttribute('access_role',$owned->owner_id===$request->user()->id?'owner':'admin'); return $this->loadStore($owned, true); }

    private function owned(Request $request, int $id): Store { return $this->access->find($request->user(),$id); }
    public function selectFreeProducts(Request $request,int $store){
        $owned=$this->access->find($request->user(),$store,true); abort_unless($owned->plan==='free',422,'Free catalog selection is only needed on the Free plan.');
        $limit=$this->plans->limit($owned,'products')??6;
        $data=$request->validate(['product_ids'=>['required','array','max:'.$limit],'product_ids.*'=>['integer','distinct']]);
        $ids=$owned->products()->whereIn('id',$data['product_ids'])->pluck('id'); abort_unless($ids->count()===count($data['product_ids']),422,'One or more products do not belong to this store.');
        $required=min($limit,$owned->products()->count()); abort_unless($ids->count()===$required,422,"Choose exactly {$required} product".($required===1?'':'s')." for the Free storefront.");
        DB::transaction(function()use($owned,$ids){$owned->products()->update(['plan_locked'=>true]);if($ids->isNotEmpty())$owned->products()->whereIn('id',$ids)->update(['plan_locked'=>false]);});
        return $this->loadStore($owned->fresh(),true);
    }

    private function loadStore(Store $store, bool $private): Store {
        $store->load(['categories','products.category','products.images','products.video','products.variations','heroSlides','settings']);
        if($private) $store->load(['subscription','customDomains']);
        $entitlements=$this->plans->entitlements($store);
        if(!$private && ($entitlements['shopee_links']??false)) {
            $affiliateVersion=LegalDocument::where('slug','marketplace-affiliate')->where('is_active',true)->value('version');
            if(!$affiliateVersion || !DB::table('affiliate_acceptances')->where('store_id',$store->id)->where('terms_version',$affiliateVersion)->exists()) $entitlements['shopee_links']=false;
        }
        if(!$private){
            $visible=$store->products->filter(fn($product)=>$product->is_active&&!$product->plan_locked)->take($entitlements['products']);
            $visible->each(function($product)use($entitlements,$store){
                $product->setRelation('images',$product->images->take($entitlements['images_per_product'])->values());
                if($store->plan!=='starter'||$product->video?->status!=='ready') $product->setRelation('video',null);
                if(!($entitlements['shopee_links']??false)){
                    $product->setAttribute('sales_channel','catalog');
                    $product->setAttribute('external_purchase_url',null);
                    $product->setAttribute('external_button_label',null);
                }
            });
            $store->setRelation('products',$visible->values());
            $categoryIds=$visible->pluck('category_id')->unique();
            $store->setRelation('categories',$store->categories->whereIn('id',$categoryIds)->values());
        }
        if(!($entitlements['public_location_map']??false)&&$store->settings) $store->settings->setAttribute('map_enabled',false);
        $store->setAttribute('entitlements',$entitlements);
        return $store;
    }
}
