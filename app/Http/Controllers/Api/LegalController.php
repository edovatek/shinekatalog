<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\LegalAcceptance;
use App\Models\LegalDocument;
use Illuminate\Http\Request;

class LegalController extends Controller {
    public function index(){ return LegalDocument::where('is_active',true)->orderBy('title')->get(); }
    public function show(string $slug){ return LegalDocument::where('slug',$slug)->where('is_active',true)->firstOrFail(); }
    public function status(Request $request){
        $terms=LegalDocument::where('slug','terms')->where('is_active',true)->firstOrFail();
        $privacy=LegalDocument::where('slug','privacy')->where('is_active',true)->firstOrFail();
        $user=$request->user();
        return ['current'=>['terms_version'=>$terms->version,'privacy_version'=>$privacy->version], 'accepted'=>['terms_version'=>$user->terms_version,'privacy_version'=>$user->privacy_version,'accepted_at'=>$user->legal_accepted_at], 'requires_acceptance'=>$user->terms_version!==$terms->version||$user->privacy_version!==$privacy->version];
    }
    public function accept(Request $request){
        $data=$request->validate(['terms_version'=>['required','string'],'privacy_version'=>['required','string'],'legal_consent'=>['accepted']]);
        $terms=LegalDocument::where('slug','terms')->where('is_active',true)->firstOrFail();
        $privacy=LegalDocument::where('slug','privacy')->where('is_active',true)->firstOrFail();
        abort_unless($data['terms_version']===$terms->version&&$data['privacy_version']===$privacy->version,422,'The legal documents changed. Review the current versions and try again.');
        $now=now(); $user=$request->user();
        LegalAcceptance::create(['user_id'=>$user->id,'terms_version'=>$terms->version,'privacy_version'=>$privacy->version,'source'=>'account_update','ip_address'=>$request->ip(),'user_agent'=>substr((string)$request->userAgent(),0,2000),'accepted_at'=>$now]);
        $user->forceFill(['terms_version'=>$terms->version,'privacy_version'=>$privacy->version,'legal_accepted_at'=>$now,'legal_acceptance_ip'=>$request->ip()])->save();
        return $this->status($request);
    }
}
