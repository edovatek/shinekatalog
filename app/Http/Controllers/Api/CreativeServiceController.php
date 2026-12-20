<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StoreAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CreativeServiceController extends Controller {
    public function __construct(private StoreAccess $access) {}
    public function index(Request $request,int $store) {
        $owned=$this->access->find($request->user(),$store);
        return DB::table('creative_service_requests')->where('store_id',$owned->id)->latest()->get();
    }
    public function store(Request $request,int $store) {
        $owned=$this->access->find($request->user(),$store,true);
        $data=$request->validate(['service'=>['required','in:photo_editing,product_setup,catalog_design,other'],'brief'=>['required','string','min:10','max:4000'],'item_count'=>['required','integer','min:1','max:1000']]);
        $id=DB::table('creative_service_requests')->insertGetId([...$data,'store_id'=>$owned->id,'user_id'=>$request->user()->id,'status'=>'requested','created_at'=>now(),'updated_at'=>now()]);
        return response()->json(DB::table('creative_service_requests')->find($id),201);
    }
    public function accept(Request $request,int $store,int $serviceRequest) {
        $owned=$this->access->find($request->user(),$store,true);
        $data=$request->validate(['quote_acceptance'=>['accepted']]);
        $quote=DB::table('creative_service_requests')->where('store_id',$owned->id)->where('id',$serviceRequest)->first();
        abort_unless($quote,404);
        abort_unless($quote->status==='quoted'&&$quote->quote_amount_centavos!==null&&$quote->quote_scope,409,'A complete written quote is required before acceptance.');
        DB::table('creative_service_requests')->where('id',$quote->id)->where('status','quoted')->update(['status'=>'accepted_awaiting_payment','accepted_at'=>now(),'updated_at'=>now()]);
        return DB::table('creative_service_requests')->find($quote->id);
    }
    public function adminIndex() { return DB::table('creative_service_requests')->latest()->limit(200)->get(); }
    public function quote(Request $request,int $serviceRequest) {
        $data=$request->validate(['quote_scope'=>['required','string','min:20','max:6000'],'quote_amount_centavos'=>['required','integer','min:1'],'included_revisions'=>['required','integer','min:0','max:20'],'estimated_delivery'=>['required','date','after_or_equal:today']]);
        $item=DB::table('creative_service_requests')->find($serviceRequest); abort_unless($item,404);
        abort_unless($item->status==='requested',409,'This request has already been quoted or accepted.');
        DB::table('creative_service_requests')->where('id',$serviceRequest)->update([...$data,'status'=>'quoted','quoted_at'=>now(),'updated_at'=>now()]);
        return DB::table('creative_service_requests')->find($serviceRequest);
    }
    public function confirmPayment(int $serviceRequest) {
        $item=DB::table('creative_service_requests')->find($serviceRequest); abort_unless($item,404);
        abort_unless($item->status==='accepted_awaiting_payment',409,'The owner must accept the quote first.');
        DB::table('creative_service_requests')->where('id',$serviceRequest)->update(['status'=>'paid_ready','payment_confirmed_at'=>now(),'updated_at'=>now()]);
        return DB::table('creative_service_requests')->find($serviceRequest);
    }
}
