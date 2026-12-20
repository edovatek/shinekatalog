<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProductReview;
use App\Models\Store;
use App\Notifications\VerifyProductReview;
use App\Services\StoreAccess;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductReviewController extends Controller
{
    public function __construct(private StoreAccess $access) {}

    public function index(string $slug, int $product)
    {
        $store=Store::where('slug',$slug)->where('status','published')->firstOrFail();
        $item=$store->products()->where('is_active',true)->where('plan_locked',false)->findOrFail($product);
        $approved=$item->reviews()->where('status','approved')->whereNotNull('email_verified_at');
        $count=(clone $approved)->count();
        $average=$count ? round((float)(clone $approved)->avg('rating'),1) : null;
        $reviews=$item->reviews_visible ? (clone $approved)->latest('published_at')->limit(50)->get(['id','customer_name','rating','comment','owner_reply','owner_replied_at','published_at']) : collect();
        return ['enabled'=>(bool)$item->reviews_enabled,'ratings_visible'=>(bool)$item->ratings_visible,'reviews_visible'=>(bool)$item->reviews_visible,'summary'=>['count'=>$count,'average'=>$item->ratings_visible?$average:null],'reviews'=>$reviews];
    }

    public function store(Request $request,string $slug,int $product)
    {
        $store=Store::where('slug',$slug)->where('status','published')->firstOrFail();
        $item=$store->products()->where('is_active',true)->where('plan_locked',false)->findOrFail($product);
        abort_unless($item->reviews_enabled,403,'Reviews are not enabled for this product.');
        $data=$request->validate([
            'customer_name'=>['required','string','min:2','max:100'],
            'customer_email'=>['required','email:rfc','max:255'],
            'rating'=>['required','integer','between:1,5'],
            'comment'=>['nullable','string','min:10','max:1000'],
            'consent'=>['accepted'],
            'visitor_id'=>['nullable','uuid'],
            'website'=>['nullable','max:0'],
        ]);
        $email=strtolower(trim($data['customer_email']));
        $token=Str::random(64);
        try {
            $review=ProductReview::create([
                'store_id'=>$store->id,'product_id'=>$item->id,'customer_name'=>trim($data['customer_name']),
                'customer_email'=>$email,'email_hash'=>hash_hmac('sha256',$email,(string)config('app.key')),
                'rating'=>$data['rating'],'comment'=>trim((string)($data['comment']??'')) ?: null,
                'status'=>'pending','verification_token_hash'=>hash('sha256',$token),
                'browser_hash'=>isset($data['visitor_id'])?hash_hmac('sha256',$data['visitor_id'],(string)config('app.key')):null,
            ]);
        } catch (QueryException) {
            throw ValidationException::withMessages(['customer_email'=>['This email has already reviewed this product.']]);
        }
        Notification::route('mail',$email)->notify(new VerifyProductReview($review->load('product'),$token));
        return response()->json(['message'=>'Check your email to confirm the review. It will then follow the store owner’s moderation settings.'],202);
    }

    public function verify(Request $request)
    {
        $data=$request->validate(['token'=>['required','string','size:64']]);
        $review=ProductReview::where('verification_token_hash',hash('sha256',$data['token']))->firstOrFail();
        abort_if($review->created_at->lt(now()->subDay()),410,'This review confirmation link has expired. Please submit your review again.');
        if(!$review->email_verified_at){
            $requiresApproval=(bool)$review->product->reviews_require_approval;
            $review->update(['email_verified_at'=>now(),'verification_token_hash'=>null,'status'=>$requiresApproval?'pending':'approved','published_at'=>$requiresApproval?null:now()]);
        }
        return ['message'=>$review->status==='approved'?'Your review is now public.':'Your review is confirmed and waiting for store-owner approval.','store_slug'=>$review->store->slug,'product_id'=>$review->product_id];
    }

    public function ownerIndex(Request $request,int $store)
    {
        $owned=$this->access->find($request->user(),$store);
        return $owned->reviews()->with('product:id,name')->when($request->integer('product'),fn($q,$id)=>$q->where('product_id',$id))->latest()->paginate(50);
    }

    public function moderate(Request $request,int $store,int $review)
    {
        $owned=$this->access->find($request->user(),$store);
        $item=$owned->reviews()->findOrFail($review);
        $data=$request->validate(['status'=>['sometimes',Rule::in(['pending','approved','hidden','spam'])],'owner_reply'=>['nullable','string','max:1000']]);
        abort_if(($data['status']??null)==='approved'&&!$item->email_verified_at,422,'The customer must verify their email before approval.');
        if(array_key_exists('status',$data)){$data['published_at']=$data['status']==='approved'?($item->published_at?:now()):null;}
        if(array_key_exists('owner_reply',$data)){$data['owner_replied_at']=$data['owner_reply']?now():null;}
        $item->update($data);
        return $item->fresh()->load('product:id,name');
    }
}
