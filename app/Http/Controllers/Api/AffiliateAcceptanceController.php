<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LegalDocument;
use App\Services\StoreAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AffiliateAcceptanceController extends Controller {
    public function __construct(private StoreAccess $access) {}

    public function status(Request $request, int $store) {
        $owned=$this->access->find($request->user(),$store);
        $document=LegalDocument::where('slug','marketplace-affiliate')->where('is_active',true)->firstOrFail();
        $accepted=DB::table('affiliate_acceptances')->where('store_id',$owned->id)->where('terms_version',$document->version)->latest('accepted_at')->first();
        return ['version'=>$document->version,'accepted_at'=>$accepted?->accepted_at,'requires_acceptance'=>!$accepted];
    }

    public function accept(Request $request, int $store) {
        $owned=$this->access->find($request->user(),$store,true);
        $data=$request->validate(['version'=>['required','string'],'approved_account'=>['accepted'],'eligible_media'=>['accepted'],'own_links'=>['accepted'],'content_rights'=>['accepted'],'compliance_acknowledged'=>['accepted']]);
        $document=LegalDocument::where('slug','marketplace-affiliate')->where('is_active',true)->firstOrFail();
        abort_unless($data['version']===$document->version,422,'Affiliate terms changed. Please review the current version.');
        DB::table('affiliate_acceptances')->insert(['store_id'=>$owned->id,'user_id'=>$request->user()->id,'terms_version'=>$document->version,'ip_address'=>$request->ip(),'user_agent'=>substr((string)$request->userAgent(),0,512),'accepted_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        return $this->status($request,$store);
    }
}
