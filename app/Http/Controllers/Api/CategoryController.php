<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\PlanService;
use App\Services\StoreAccess;

class CategoryController extends Controller {
    public function __construct(private StoreAccess $access, private PlanService $plans) {}
    public function store(Request $request, int $store) {
        $owned=$this->access->find($request->user(),$store);
        $limit=$this->plans->limit($owned,'categories');
        if($limit!==null && $owned->categories()->count()>=$limit) return $this->plans->limitResponse($owned,"The {$owned->plan} plan supports {$limit} categories.");
        $data=$request->validate(['name'=>['required','string','max:80']]);
        return response()->json($owned->categories()->create(['name'=>$data['name'],'position'=>$owned->categories()->max('position')+1]),201);
    }
    public function update(Request $request,int $store,int $category) {
        $owned=$this->access->find($request->user(),$store); $item=$owned->categories()->findOrFail($category);
        $item->update($request->validate(['name'=>['required','string','max:80']])); return $item;
    }
    public function destroy(Request $request,int $store,int $category) {
        $owned=$this->access->find($request->user(),$store); $item=$owned->categories()->findOrFail($category);
        if($item->products()->exists()) return response()->json(['code'=>'CATEGORY_IN_USE','message'=>'Move or delete related products before deleting this category.'],409);
        $item->delete(); return response()->noContent();
    }
}
