<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Services\PlanService;
use App\Services\StoreAccess;
use App\Services\ImageOptimizer;
use App\Models\Product;
use App\Models\LegalDocument;

class ProductController extends Controller
{
    public function __construct(private StoreAccess $access, private PlanService $plans, private ImageOptimizer $images) {}
    public function store(Request $request, int $store)
    {
        $owned = $this->access->find($request->user(), $store);
        $data = $this->validated($request, $owned->id);
        $category = $owned->categories()->findOrFail($data['category_id']);
        $totalLimit=$this->plans->limit($owned,'products');
        if ($totalLimit!==null && $owned->products()->where('plan_locked',false)->count()>=$totalLimit)
            return $this->plans->limitResponse($owned,"The {$owned->plan} plan product limit has been reached.");
        $product = DB::transaction(fn()=> $this->saveRelations($owned->products()->create($this->productData($data)), $data));
        return response()->json($product->load(['category','images','variations','video']), 201);
    }

    public function update(Request $request, int $store, int $product)
    {
        $owned = $this->access->find($request->user(), $store);
        $item = $owned->products()->findOrFail($product);
        abort_if($item->plan_locked,403,'This product is safely stored. Renew Starter or choose it as one of your available Free storefront products before editing.');
        $data = $this->validated($request, $owned->id, $item);
        $category = $owned->categories()->findOrFail($data['category_id']);
        $imageLimit = $this->plans->limit($owned, 'images_per_product') ?? 5;
        $preserveStoredExtras = $owned->plan === 'free' && $item->images()->count() > $imageLimit;
        $oldImages = $item->images()->pluck('path')->all();
        DB::transaction(function() use($item,$data,$imageLimit,$preserveStoredExtras){
            $item->update($this->productData($data));
            if ($preserveStoredExtras) {
                $item->images()->where('position', '<', $imageLimit)->delete();
            } else {
                $item->images()->delete();
            }
            $item->variations()->delete();
            $this->saveRelations($item,$data);
        });
        $kept = $item->images()->pluck('path')->all();
        foreach (array_diff($oldImages, $kept) as $removed) $this->images->deleteManagedReference($removed);
        return $item->fresh()->load(['category','images','variations','video']);
    }

    /** V40: hide or show one product. Media and variations are kept; plan-locked products stay hidden. */
    public function visibility(Request $request, int $store, int $product)
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $owned = $this->access->find($request->user(), $store);
        $item = $owned->products()->findOrFail($product);
        abort_if($data['is_active'] && $item->plan_locked, 403, 'This product is stored safely but is over your plan limit. Renew Starter or choose it as one of your Free storefront products to show it.');
        $item->update(['is_active' => (bool) $data['is_active']]);

        return ['id' => $item->id, 'is_active' => $item->is_active, 'plan_locked' => $item->plan_locked];
    }

    public function destroy(Request $request, int $store, int $product)
    {
        $owned=$this->access->find($request->user(), $store); $item=$owned->products()->findOrFail($product); $paths=$item->images()->pluck('path')->all(); $video=$item->video;
        if($video){if($video->source_path)\Illuminate\Support\Facades\Storage::disk('local')->delete($video->source_path);\Illuminate\Support\Facades\Storage::disk($video->disk)->delete(array_filter([$video->path,$video->poster_path]));}
        $item->delete(); foreach($paths as $path)$this->images->deleteManagedReference($path); return response()->noContent();
    }

    private function validated(Request $request, int $storeId, ?Product $existing=null): array
    {
        $store = $this->access->find($request->user(), $storeId);
        $imageLimit = $this->plans->limit($store,'images_per_product') ?? 5;
        $data=$request->validate([
            'category_id'=>['required','integer',Rule::exists('categories','id')->where('store_id',$storeId)],
            'name'=>['required','string','max:160'], 'description'=>['required','string','max:5000'],
            'highlights'=>['nullable','string','max:3000'],
            'vendor'=>['nullable','string','max:160'], 'brand'=>['nullable','string','max:160'],
            'price'=>['required','numeric','min:0','max:9999999999.99'],
            'badge'=>['nullable',Rule::in(['New','Bestseller','Limited','Featured','Sale'])],
            'availability'=>['sometimes',Rule::in(['in_stock','low_stock','out_of_stock','preorder'])],
            'sales_channel'=>['sometimes',Rule::in(['catalog','shopee','both'])],
            'external_purchase_url'=>['nullable','url:https','max:2048',function($attribute,$value,$fail){
                if(!$value)return; $host=strtolower((string)parse_url($value,PHP_URL_HOST));
                if($host!=='shopee.ph'&&!str_ends_with($host,'.shopee.ph')&&$host!=='shope.ee'&&!str_ends_with($host,'.shope.ee')) $fail('Enter a valid Shopee Philippines product or affiliate link.');
            }],
            'external_button_label'=>['nullable','string','max:80'],
            'is_active'=>['sometimes','boolean'],
            'reviews_enabled'=>['sometimes','boolean'],'ratings_visible'=>['sometimes','boolean'],'reviews_visible'=>['sometimes','boolean'],'reviews_require_approval'=>['sometimes','boolean'],
            'images'=>['sometimes','array','max:'.$imageLimit], 'images.*.path'=>['required_with:images','string','max:2048'], 'images.*.alt_text'=>['nullable','string','max:180'],
            'variations'=>['required','array','min:1','max:50'], 'variations.*.name'=>['required','string','max:120'], 'variations.*.price'=>['required','numeric','min:0'], 'variations.*.sku'=>['nullable','string','max:80'],
        ],[
            'images.*.path.required_with'=>'One of the product photos did not upload. Remove it, add the photo again, then save.',
            'images.max'=>"Your plan allows up to {$imageLimit} photos per product.",
        ]);
        $channel=$data['sales_channel']??'catalog';
        if(in_array($channel,['shopee','both'],true)){
            $preservingLockedLink=$existing&&$existing->sales_channel===$channel&&$existing->external_purchase_url===($data['external_purchase_url']??null);
            abort_unless($this->plans->enabled($store,'shopee_links')||$preservingLockedLink,403,'Shopee product links require the Starter plan.');
            validator($data,['external_purchase_url'=>['required']])->validate();
            if (!$preservingLockedLink) {
                $version=LegalDocument::where('slug','marketplace-affiliate')->where('is_active',true)->firstOrFail()->version;
                abort_unless(DB::table('affiliate_acceptances')->where('store_id',$store->id)->where('terms_version',$version)->exists(),403,'Accept the current affiliate addendum before publishing a Shopee link.');
            }
        }
        return $data;
    }
    private function productData(array $data): array { return collect($data)->only(['category_id','name','description','highlights','vendor','brand','price','badge','availability','sales_channel','external_purchase_url','external_button_label','is_active','reviews_enabled','ratings_visible','reviews_visible','reviews_require_approval'])->all(); }
    private function saveRelations($product,array $data) {
        foreach($data['images']??[] as $i=>$image) $product->images()->create(['disk'=>'public','path'=>$image['path'],'alt_text'=>$image['alt_text']??null,'position'=>$i]);
        foreach($data['variations'] as $i=>$variation) $product->variations()->create(['name'=>$variation['name'],'price'=>$variation['price'],'sku'=>$variation['sku']??null,'position'=>$i]);
        return $product;
    }
}
