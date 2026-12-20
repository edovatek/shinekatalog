<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PartnerDomainController extends Controller {
    private const KEYS=['affiliate_enabled','hostinger_affiliate_url','bluehost_affiliate_url','affiliate_disclosure','domain_setup_fee','free_domain_limit','starter_domain_limit'];
    public function publicSettings(){
        $values=PlatformSetting::whereIn('key',self::KEYS)->pluck('value','key');
        return ['enabled'=>$values->get('affiliate_enabled')==='1','partners'=>array_values(array_filter([
            $values->get('hostinger_affiliate_url')?['code'=>'hostinger','name'=>'Hostinger','url'=>$values->get('hostinger_affiliate_url')]:null,
            $values->get('bluehost_affiliate_url')?['code'=>'bluehost','name'=>'Bluehost','url'=>$values->get('bluehost_affiliate_url')]:null,
        ])),'disclosure'=>$values->get('affiliate_disclosure'),'setup_fee'=>(int)$values->get('domain_setup_fee',0),'domain_limits'=>['free'=>(int)$values->get('free_domain_limit',0),'starter'=>(int)$values->get('starter_domain_limit',3)]];
    }
    public function click(Request $request){
        $data=$request->validate(['partner'=>['required',Rule::in(['hostinger','bluehost'])],'store_id'=>['nullable','integer','exists:stores,id'],'visitor_id'=>['nullable','string','max:120']]);
        $url=PlatformSetting::valueFor($data['partner'].'_affiliate_url'); abort_unless(PlatformSetting::valueFor('affiliate_enabled','0')==='1'&&$url,404);
        DB::table('partner_referral_clicks')->insert(['user_id'=>$request->user()?->id,'store_id'=>$data['store_id']??null,'partner'=>$data['partner'],'visitor_hash'=>isset($data['visitor_id'])?hash('sha256',$data['visitor_id'].'|'.config('app.key')):null,'clicked_at'=>now()]);
        return ['url'=>$url];
    }
    public function adminShow(){ return PlatformSetting::whereIn('key',self::KEYS)->pluck('value','key'); }
    public function adminUpdate(Request $request){
        $data=$request->validate(['affiliate_enabled'=>['required','boolean'],'hostinger_affiliate_url'=>['nullable','url','max:2000'],'bluehost_affiliate_url'=>['nullable','url','max:2000'],'affiliate_disclosure'=>['required','string','min:30','max:500'],'domain_setup_fee'=>['required','integer','min:0','max:10000000'],'free_domain_limit'=>['required','integer','min:0','max:5'],'starter_domain_limit'=>['required','integer','min:1','max:20']]);
        foreach($data as $key=>$value)PlatformSetting::updateOrCreate(['key'=>$key],['value'=>is_bool($value)?($value?'1':'0'):(string)($value??'')]);
        return $this->adminShow();
    }
}
