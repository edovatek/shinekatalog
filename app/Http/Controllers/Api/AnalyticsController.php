<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\PlanService;
use App\Services\StoreAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller {
    public function __construct(private StoreAccess $access, private PlanService $plans) {}
    public function record(Request $request,string $slug) {
        $store=Store::where('slug',$slug)->where('status','published')->firstOrFail();
        if(!$this->plans->enabled($store,'analytics')) return response()->noContent();
        $data=$request->validate(['event'=>['required','in:page_view,product_view,inquiry_click,shopee_click'],'visitor_id'=>['required','uuid'],'product_id'=>['nullable','required_unless:event,page_view','integer'],'path'=>['nullable','string','max:500'],'referrer'=>['nullable','url','max:1000']]);
        $productId=null;
        if(!empty($data['product_id'])) $productId=$store->products()->whereKey($data['product_id'])->value('id');
        if($data['event']!=='page_view'&&!$productId) return response()->json(['message'=>'The selected product is unavailable.'],422);
        $referrerHost=!empty($data['referrer'])?parse_url($data['referrer'],PHP_URL_HOST):null;
        $visitorHash=hash_hmac('sha256',$data['visitor_id'],config('app.key'));
        $eventDate=now()->toDateString();
        $dedupeKey=hash('sha256',implode('|',[$store->id,$data['event'],$productId??0,$visitorHash,$eventDate]));
        $recorded=DB::table('store_analytics_events')->insertOrIgnore(['store_id'=>$store->id,'event'=>$data['event'],'product_id'=>$productId,'visitor_hash'=>$visitorHash,'referrer_host'=>$referrerHost,'path'=>$data['path']??null,'occurred_at'=>now(),'event_date'=>$eventDate,'dedupe_key'=>$dedupeKey]);
        return response()->json(['recorded'=>$recorded===1,'deduplicated'=>$recorded===0],202);
    }
    public function show(Request $request,int $store) {
        $owned=$this->access->find($request->user(),$store); abort_unless($this->plans->enabled($owned,'analytics'),403,'Analytics requires Starter.');
        $days=min(max((int)$request->query('days',30),1),365); $since=now()->subDays($days);
        $base=DB::table('store_analytics_events')
            ->where('store_analytics_events.store_id',$owned->id)
            ->where('store_analytics_events.occurred_at','>=',$since);

        $topProducts=(clone $base)
            ->where('store_analytics_events.event','product_view')
            ->whereNotNull('store_analytics_events.product_id')
            ->join('products',function($join){
                $join->on('products.id','=','store_analytics_events.product_id')
                    ->on('products.store_id','=','store_analytics_events.store_id');
            })
            ->select('products.id','products.name',DB::raw('COUNT(DISTINCT store_analytics_events.visitor_hash) as views'),DB::raw('COUNT(DISTINCT store_analytics_events.visitor_hash) as unique_views'))
            ->groupBy('products.id','products.name')
            ->orderByDesc('views')
            ->limit(5)
            ->get();

        $uniqueVisitors=(clone $base)->where('store_analytics_events.event','page_view')->distinct()->count('store_analytics_events.visitor_hash');
        $uniqueProductInteractions=DB::query()->fromSub(
            (clone $base)->where('store_analytics_events.event','product_view')->whereNotNull('store_analytics_events.product_id')->select('store_analytics_events.visitor_hash','store_analytics_events.product_id')->distinct(),
            'unique_product_interactions'
        )->count();
        $uniqueInquiryInteractions=DB::query()->fromSub(
            (clone $base)->where('store_analytics_events.event','inquiry_click')->whereNotNull('store_analytics_events.product_id')->select('store_analytics_events.visitor_hash','store_analytics_events.product_id')->distinct(),
            'unique_inquiry_interactions'
        )->count();
        $uniqueShopeeInteractions=DB::query()->fromSub(
            (clone $base)->where('store_analytics_events.event','shopee_click')->whereNotNull('store_analytics_events.product_id')->select('store_analytics_events.visitor_hash','store_analytics_events.product_id')->distinct(),
            'unique_shopee_interactions'
        )->count();

        return [
            'days'=>$days,
            'page_views'=>$uniqueVisitors,
            'unique_visitors'=>$uniqueVisitors,
            'product_views'=>$uniqueProductInteractions,
            'unique_product_viewers'=>(clone $base)->where('store_analytics_events.event','product_view')->distinct('store_analytics_events.visitor_hash')->count('store_analytics_events.visitor_hash'),
            'inquiry_clicks'=>$uniqueInquiryInteractions,
            'shopee_clicks'=>$uniqueShopeeInteractions,
            'unique_shopee_clickers'=>(clone $base)->where('store_analytics_events.event','shopee_click')->distinct('store_analytics_events.visitor_hash')->count('store_analytics_events.visitor_hash'),
            'unique_inquiry_clickers'=>(clone $base)->where('store_analytics_events.event','inquiry_click')->distinct('store_analytics_events.visitor_hash')->count('store_analytics_events.visitor_hash'),
            'raw_page_events'=>(clone $base)->where('store_analytics_events.event','page_view')->count(),
            'raw_product_events'=>(clone $base)->where('store_analytics_events.event','product_view')->count(),
            'raw_inquiry_events'=>(clone $base)->where('store_analytics_events.event','inquiry_click')->count(),
            'raw_shopee_events'=>(clone $base)->where('store_analytics_events.event','shopee_click')->count(),
            'top_products'=>$topProducts,
        ];
    }
}
