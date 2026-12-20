<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\CustomDomain;
use App\Services\PlanService;
use App\Services\StoreAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\PlatformSetting;

class CustomDomainController extends Controller {
    public function __construct(private StoreAccess $access,private PlanService $plans) {}
    public function index(Request $r,int $store){ return $this->access->find($r->user(),$store)->customDomains; }
    public function store(Request $r,int $store){
        $owned=$this->access->find($r->user(),$store,true); abort_unless($this->plans->enabled($owned,'custom_domains'),403,'Custom domains are not enabled for this plan.');
        $data=$r->validate(['hostname'=>['required','string','max:253','regex:/^(?=.{1,253}$)(?:(?!-)[a-z0-9-]{1,63}(?<!-)\.)+(?!-)[a-z0-9-]{2,63}(?<!-)$/i'],'ownership_confirmed'=>['accepted']]);
        $limit=(int)PlatformSetting::valueFor(($owned->plan==='starter'?'starter':'free').'_domain_limit',$owned->plan==='starter'?3:0);
        abort_if($owned->customDomains()->count()>=$limit,422,"Your {$owned->plan} plan includes {$limit} custom domain".($limit===1?'':'s').'.');
        $host=strtolower(rtrim($data['hostname'],'.')); $domain=$owned->customDomains()->create(['hostname'=>$host,'verification_token'=>'sk-'.Str::random(48),'ownership_confirmed_at'=>now(),'ownership_confirmed_by'=>$r->user()->id]);
        return response()->json(['domain'=>$domain->makeVisible('verification_token'),'dns'=>['type'=>'TXT','name'=>'_shinekatalog-verification.'.$host,'value'=>$domain->verification_token],'routing'=>['type'=>'CNAME','name'=>$host,'value'=>config('shinekatalog.domain_target')]],201);
    }
    public function verify(Request $r,int $store,int $domain){
        $owned=$this->access->find($r->user(),$store,true); $item=$owned->customDomains()->findOrFail($domain);
        $records=dns_get_record('_shinekatalog-verification.'.$item->hostname,DNS_TXT)?:[];
        $valid=collect($records)->contains(fn($record)=>($record['txt']??null)===$item->verification_token);
        if(!$valid) return response()->json(['code'=>'DNS_NOT_VERIFIED','message'=>'The required TXT record was not found yet.'],422);
        $item->update(['status'=>'active','verified_at'=>now()]); return $item->fresh();
    }
    public function destroy(Request $r,int $store,int $domain){ $owned=$this->access->find($r->user(),$store,true); $owned->customDomains()->findOrFail($domain)->delete(); return response()->noContent(); }
    public function resolve(string $hostname){ $domain=CustomDomain::where('hostname',strtolower($hostname))->where('status','active')->firstOrFail(); abort_unless($this->plans->enabled($domain->store,'custom_domains'),404); return app(StoreController::class)->publicShow($domain->store->slug); }
}
