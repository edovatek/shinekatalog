<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PlanService;
use App\Services\StoreAccess;
use Illuminate\Http\Request;

class StoreMemberController extends Controller {
    public function __construct(private StoreAccess $access, private PlanService $plans) {}
    public function index(Request $request,int $store) {
        $owned=$this->access->find($request->user(),$store,true);
        return response()->json(['owner'=>$owned->owner()->first(['id','name','email']),'admins'=>$owned->members()->get(['users.id','users.name','users.email'])]);
    }
    public function store(Request $request,int $store) {
        $owned=$this->access->find($request->user(),$store,true); $data=$request->validate(['email'=>['required','email']]);
        $limit=$this->plans->limit($owned,'admins')??1;
        if(1+$owned->members()->count()>=$limit) return $this->plans->limitResponse($owned,"The {$owned->plan} plan supports {$limit} administrator account(s).");
        $user=User::where('email',$data['email'])->firstOrFail();
        abort_if($user->id===$owned->owner_id,422,'The store owner already has access.');
        $owned->members()->syncWithoutDetaching([$user->id=>['role'=>'admin','invited_by'=>$request->user()->id,'joined_at'=>now()]]);
        return response()->json($user->only(['id','name','email']),201);
    }
    public function destroy(Request $request,int $store,int $user) {
        $owned=$this->access->find($request->user(),$store,true); $owned->members()->detach($user); return response()->noContent();
    }
}
