<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Promotion;
use App\Models\Store;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Models\PlanDefinition;
use App\Jobs\SendOwnerCampaignEmail;
use App\Models\OwnerEmailCampaign;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;
class SuperadminController extends Controller {
    public function overview(){return ['owners'=>User::whereHas('stores')->count(),'stores'=>Store::count(),'published_stores'=>Store::where('status','published')->count(),'starter_stores'=>Store::where('plan','starter')->count(),'free_stores'=>Store::where('plan','free')->count(),'active_subscriptions'=>DB::table('subscriptions')->where('status','active')->count()];}
    public function users(Request $r){$q=User::query()->whereHas('stores')->withCount('stores')->when($r->string('search')->toString(),fn($q,$s)=>$q->where(fn($x)=>$x->where('name','like',"%{$s}%")->orWhere('email','like',"%{$s}%")))->orderByDesc('id');return $q->paginate(min(100,max(10,(int)$r->input('per_page',25))));}
    public function stores(Request $r){return Store::query()->with(['owner:id,name,email','subscription:id,store_id,status,renews_at'])->withCount('products')->when($r->input('plan'),fn($q,$p)=>$q->where('plan',$p))->when($r->input('status'),fn($q,$s)=>$q->where('status',$s))->latest()->paginate(min(100,max(10,(int)$r->input('per_page',25))));}
    public function setUserStatus(Request $r,int $user){$target=User::findOrFail($user);$data=$r->validate(['account_status'=>['required',Rule::in(['active','suspended'])]]);abort_if($target->id===$r->user()->id&&$data['account_status']==='suspended',422,'You cannot suspend your own account.');$old=$target->only('account_status');$target->update($data);if($data['account_status']==='suspended')$target->tokens()->delete();$this->audit($r,'user.status_changed',$target,$old,$data);return $target;}
    public function setStorePlan(Request $r,int $store,PlanService $plans){$target=Store::findOrFail($store);$data=$r->validate(['plan'=>['required',Rule::in(['free','starter'])]]);$old=['plan'=>$target->plan];if($data['plan']==='starter'){$start=now();$anchor=$start->day;$month=$start->copy()->startOfMonth()->addMonthNoOverflow();$end=$month->copy()->setDay(min($anchor,$month->daysInMonth))->setTime($start->hour,$start->minute,$start->second);$plans->activateStarter($target);$target->subscription()->updateOrCreate([],['status'=>'active','plan'=>'starter','renews_at'=>$end,'billing_anchor_day'=>$anchor,'expired_at'=>null]);}else{$plans->applyDowngrade($target);$target->subscription()->updateOrCreate([],['status'=>'free','plan'=>'free','renews_at'=>null,'expired_at'=>now()]);}$this->audit($r,'store.plan_changed',$target,$old,$data);return $target->fresh()->load('subscription');}
    public function plans(){return PlanDefinition::query()->orderBy('amount_centavos')->get()->map(function($plan){$plan->setAttribute('features',DB::table('plan_features')->where('plan_code',$plan->code)->pluck('enabled','feature_code')->map(fn($enabled)=>(bool)$enabled));return $plan;});}
    public function updatePlan(Request $r,string $plan){
        $target=PlanDefinition::findOrFail($plan);
        $data=$r->validate(['images_per_product'=>['sometimes','integer','min:1','max:20'],'product_limit'=>['sometimes','integer','min:1','max:1000'],'amount_centavos'=>['sometimes','integer','min:0','max:10000000'],'features'=>['sometimes','array'],'features.shopee_links'=>['sometimes','boolean'],'features.public_location_map'=>['sometimes','boolean'],'features.custom_domains'=>['sometimes','boolean']]);
        abort_if(!$data,422,'Provide at least one plan setting.'); if($plan==='free'&&isset($data['amount_centavos']))$data['amount_centavos']=0;
        $features=$data['features']??[];unset($data['features']);$old=$target->only(array_keys($data));$old['features']=DB::table('plan_features')->where('plan_code',$plan)->pluck('enabled','feature_code')->all();
        DB::transaction(function()use($target,$data,$features,$plan){$target->update($data);foreach($features as $code=>$enabled)DB::table('plan_features')->updateOrInsert(['plan_code'=>$plan,'feature_code'=>$code],['enabled'=>(bool)$enabled,'updated_at'=>now(),'created_at'=>now()]);});
        $new=$data;$new['features']=$features;$this->audit($r,'plan.updated',$target,$old,$new);$fresh=$target->fresh();$fresh->setAttribute('features',DB::table('plan_features')->where('plan_code',$plan)->pluck('enabled','feature_code')->map(fn($enabled)=>(bool)$enabled));return $fresh;
    }
    public function promotions(){return Promotion::orderByDesc('id')->get();}
    public function billingSettings(){
        $raw=PlatformSetting::valueFor('subscription_payment_methods');$methods=is_string($raw)?json_decode($raw,true):$raw;
        $methods=array_merge(['paymongo_enabled'=>true,'paymongo_message'=>'PayMongo checkout is temporarily unavailable. Please use QR payment.','qr_enabled'=>false,'qr_recipient'=>'','qr_instructions'=>'Pay the exact total shown and submit the transaction reference for verification.','qr_path'=>null],is_array($methods)?$methods:[]);
        $current=DB::table('subscription_tax_rates')->where('effective_at','<=',now())->orderByDesc('effective_at')->orderByDesc('id')->first();
        $scheduled=DB::table('subscription_tax_rates')->where('effective_at','>',now())->orderBy('effective_at')->first();
        $editable=$scheduled ?: $current;
        $qrPath=$methods['qr_path']??null;$qrUrl=$qrPath&&Storage::disk('public')->exists($qrPath)?Storage::disk('public')->url($qrPath):null;$qrReady=(bool)$methods['qr_enabled']&&(bool)$qrUrl;
        return ['payments'=>['paymongo_enabled'=>(bool)$methods['paymongo_enabled'],'paymongo_message'=>$methods['paymongo_message'],'qr_enabled'=>(bool)$methods['qr_enabled'],'qr_ready'=>$qrReady,'qr_recipient'=>$methods['qr_recipient'],'qr_instructions'=>$methods['qr_instructions'],'qr_url'=>$qrUrl],
            'tax'=>['enabled'=>(bool)($editable->enabled??false),'label'=>$editable->label??'Tax','rate_percent'=>number_format(($editable->rate_basis_points??0)/100,2,'.',''),'prices_include_tax'=>(bool)($editable->prices_include_tax??false),'effective_at'=>Carbon::parse($editable->effective_at??now())->format('Y-m-d'),'currently_applied'=>['enabled'=>(bool)($current->enabled??false),'label'=>$current->label??'Tax','rate_percent'=>number_format(($current->rate_basis_points??0)/100,2,'.',''),'prices_include_tax'=>(bool)($current->prices_include_tax??false),'effective_at'=>$current?->effective_at]]];
    }
    public function updateBillingSettings(Request $r){
        $data=$r->validate(['paymongo_enabled'=>['required','boolean'],'paymongo_message'=>['required','string','min:8','max:300'],'qr_enabled'=>['required','boolean'],'qr_recipient'=>['nullable','string','max:160'],'qr_instructions'=>['nullable','string','max:1200'],'tax_enabled'=>['required','boolean'],'tax_label'=>['required_if:tax_enabled,1','nullable','string','max:40'],'tax_rate_percent'=>['required_if:tax_enabled,1','nullable','numeric','min:0','max:100'],'prices_include_tax'=>['required','boolean'],'tax_effective_at'=>['required','date_format:Y-m-d']]);
        $raw=PlatformSetting::valueFor('subscription_payment_methods');$methods=is_string($raw)?json_decode($raw,true):$raw;$methods=is_array($methods)?$methods:[];
        $methods=array_merge($methods,['paymongo_enabled'=>(bool)$data['paymongo_enabled'],'paymongo_message'=>trim($data['paymongo_message']),'qr_enabled'=>(bool)$data['qr_enabled'],'qr_recipient'=>trim((string)($data['qr_recipient']??'')) ?: 'ShineKatalog','qr_instructions'=>trim((string)($data['qr_instructions']??'')) ?: 'Pay the exact total shown and submit the transaction reference for verification.']);
        abort_if($methods['qr_enabled']&&(empty($methods['qr_path'])||!Storage::disk('public')->exists($methods['qr_path'])),422,'Upload a valid subscription QR image before enabling QR payments.');
        $oldMethods=PlatformSetting::valueFor('subscription_payment_methods');PlatformSetting::updateOrCreate(['key'=>'subscription_payment_methods'],['value'=>json_encode($methods)]);
        $effective=Carbon::createFromFormat('Y-m-d',$data['tax_effective_at'])->startOfDay();abort_if($effective->lt(now()->startOfDay()),422,'Tax changes must take effect today or later.');
        $basisPoints=$data['tax_enabled']?(int)round(((float)$data['tax_rate_percent'])*100):0;
        $taxValues=['enabled'=>(bool)$data['tax_enabled'],'label'=>trim((string)($data['tax_label']??'Tax')) ?: 'Tax','rate_basis_points'=>$basisPoints,'prices_include_tax'=>(bool)$data['prices_include_tax'],'effective_at'=>$effective,'created_by'=>$r->user()->id];
        $pending=DB::table('subscription_tax_rates')->where('effective_at','>=',now())->orderByDesc('effective_at')->first();
        if($pending) DB::table('subscription_tax_rates')->where('id',$pending->id)->update([...$taxValues,'updated_at'=>now()]);else DB::table('subscription_tax_rates')->insert([...$taxValues,'created_at'=>now(),'updated_at'=>now()]);
        $this->audit($r,'billing.settings_updated',new PlatformSetting(['key'=>'subscription_payment_methods']),is_array($oldMethods)?$oldMethods:(json_decode((string)$oldMethods,true)?:[]),$methods+['tax'=>$taxValues]);
        return $this->billingSettings();
    }
    public function uploadSubscriptionQr(Request $r){
        $r->validate(['qr'=>['required','image','mimes:jpg,jpeg,png,webp','max:4096']]);
        $raw=PlatformSetting::valueFor('subscription_payment_methods');$methods=is_string($raw)?json_decode($raw,true):$raw;$methods=is_array($methods)?$methods:[];
        $oldPath=$methods['qr_path']??null;$path=$r->file('qr')->store('subscription-payment-qr','public');
        abort_if(!$path||!Storage::disk('public')->exists($path),500,'The QR image could not be saved to API public storage. Check storage permissions and try again.');
        $methods['qr_path']=$path;
        PlatformSetting::updateOrCreate(['key'=>'subscription_payment_methods'],['value'=>json_encode($methods)]);
        if($oldPath&&$oldPath!==$methods['qr_path'])Storage::disk('public')->delete($oldPath);
        $this->audit($r,'billing.qr_replaced',new PlatformSetting(['key'=>'subscription_payment_methods']),[],['qr_path'=>$methods['qr_path']]);
        return $this->billingSettings();
    }
    public function updatePromotion(Request $r,int $promotion){$target=Promotion::findOrFail($promotion);$data=$r->validate(['is_active'=>['required','boolean'],'sale_amount_centavos'=>['sometimes','integer','min:100','max:29900'],'starts_at'=>['nullable','date'],'ends_at'=>['nullable','date','after:starts_at']]);$old=$target->toArray();if(($data['is_active']??false))Promotion::where('plan_code',$target->plan_code)->where('id','!=',$target->id)->update(['is_active'=>false]);$target->update($data);$this->audit($r,'promotion.updated',$target,$old,$target->fresh()->toArray());return $target->fresh();}
    public function invoices(){return DB::table('invoices')->join('stores','stores.id','=','invoices.store_id')->join('users','users.id','=','stores.owner_id')->select('invoices.*','stores.name as store_name','users.name as owner_name','users.email as owner_email')->orderByDesc('invoices.paid_at')->paginate(50);}
    public function emailRecipients(Request $r){return Store::query()->with(['owner:id,name,email,email_verified_at,account_status,created_at','subscription:id,store_id,status,renews_at'])->when($r->boolean('expiring'),fn($q)=>$q->whereHas('subscription',fn($s)=>$s->where('status','active')->whereBetween('renews_at',[now(),now()->addDays(30)])))->latest()->get(['id','owner_id','name','slug','plan','status','created_at']);}
    public function sendOwnerCampaign(Request $r){
        $data=$r->validate(['store_ids'=>['required','array','min:1','max:100'],'store_ids.*'=>['integer','distinct','exists:stores,id'],'subject'=>['required','string','max:180'],'body'=>['required','string','max:10000']]);
        $stores=Store::with(['owner','subscription'])->whereIn('id',$data['store_ids'])->whereHas('owner',fn($q)=>$q->where('account_status','active')->whereNotNull('email_verified_at'))->get();
        abort_if($stores->isEmpty(),422,'No selected store has an active, verified owner.');
        $campaign=DB::transaction(function()use($r,$data,$stores){$campaign=OwnerEmailCampaign::create(['created_by'=>$r->user()->id,'subject'=>$data['subject'],'body'=>$data['body'],'recipient_count'=>$stores->count(),'status'=>'queued']);foreach($stores as $store)$campaign->recipients()->create(['user_id'=>$store->owner_id,'store_id'=>$store->id,'email'=>$store->owner->email,'status'=>'queued']);return $campaign;});
        foreach($campaign->recipients()->orderBy('id')->get() as $index=>$recipient)SendOwnerCampaignEmail::dispatch($recipient->id)->delay(now()->addSeconds($index*20));
        $this->audit($r,'owner_campaign.queued',$campaign,[],['recipient_count'=>$campaign->recipient_count,'subject'=>$campaign->subject]);
        return response()->json(['message'=>"{$campaign->recipient_count} owner email(s) queued safely.",'campaign_id'=>$campaign->id,'recipient_count'=>$campaign->recipient_count],202);
    }
    private function audit(Request $r,string $action,$target,array $old,array $new): void {AuditLog::create(['actor_id'=>$r->user()->id,'action'=>$action,'target_type'=>$target::class,'target_id'=>$target->id,'old_values'=>$old,'new_values'=>$new,'ip_address'=>$r->ip()]);}
}
