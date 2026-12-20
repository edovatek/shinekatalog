<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Services\PlanService;
use App\Services\StoreAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductCsvController extends Controller {
    private const HEADERS=['name','category','description','price','vendor','brand','badge','image_url','sales_channel','shopee_url','button_label'];
    private const REQUIRED_HEADERS=['name','category','description','price','vendor','brand','badge','image_url'];
    public function __construct(private StoreAccess $access,private PlanService $plans) {}
    private function storeFor(Request $r,int $id){$s=$this->access->find($r->user(),$id);abort_unless($this->plans->enabled($s,'csv'),403,'CSV import/export requires Starter.');return $s;}
    public function export(Request $r,int $store){
        $owned=$this->storeFor($r,$store); $rows=$owned->products()->with(['category','images'])->get();
        return response()->streamDownload(function()use($rows){$out=fopen('php://output','w');fputcsv($out,self::HEADERS);foreach($rows as $p)fputcsv($out,[$p->name,$p->category?->name,$p->description,$p->price,$p->vendor,$p->brand,$p->badge,$p->images->first()?->path,$p->sales_channel,$p->external_purchase_url,$p->external_button_label]);fclose($out);},Str::slug($owned->name).'-products.csv',['Content-Type'=>'text/csv']);
    }
    public function import(Request $r,int $store){
        $owned=$this->storeFor($r,$store); $r->validate(['file'=>['required','file','mimes:csv,txt','max:5120']]);
        $handle=fopen($r->file('file')->getRealPath(),'r'); $headers=array_map(fn($v)=>strtolower(trim($v)),fgetcsv($handle)?:[]);
        abort_unless(self::REQUIRED_HEADERS===array_slice($headers,0,count(self::REQUIRED_HEADERS)),422,'CSV headers must begin with: '.implode(',',self::REQUIRED_HEADERS));
        $rows=[]; while(($line=fgetcsv($handle))!==false){if(count(array_filter($line,fn($v)=>trim((string)$v)!==''))===0)continue;abort_unless(count($line)<=count($headers),422,'A CSV row contains more columns than the header.');$rows[]=array_combine($headers,array_pad($line,count($headers),null));} fclose($handle);
        $limit=$this->plans->limit($owned,'products'); abort_if($limit!==null&&$owned->products()->count()+count($rows)>$limit,422,'This import exceeds your product limit.');
        $usesShopee=collect($rows)->contains(fn($row)=>in_array($row['sales_channel']??'catalog',['shopee','both'],true));abort_if($usesShopee&&!$this->plans->enabled($owned,'shopee_links'),403,'Shopee product links are not enabled for this plan.');
        if($usesShopee){$version=\App\Models\LegalDocument::where('slug','marketplace-affiliate')->where('is_active',true)->value('version');abort_unless($version&&DB::table('affiliate_acceptances')->where('store_id',$owned->id)->where('terms_version',$version)->exists(),403,'Accept the current affiliate addendum before importing Shopee links.');}
        $created=DB::transaction(function()use($owned,$rows){$count=0;foreach($rows as $i=>$row){validator($row,['name'=>'required|string|max:160','category'=>'required|string|max:80','description'=>'required|string|max:5000','price'=>'required|numeric|min:0','vendor'=>'nullable|string|max:160','brand'=>'nullable|string|max:160','badge'=>'nullable|in:New,Bestseller,Limited,Featured,Sale','image_url'=>'nullable|url|max:2048','sales_channel'=>'nullable|in:catalog,shopee,both','shopee_url'=>['nullable','url:https','max:2048',function($attribute,$value,$fail){if(!$value)return;$host=strtolower((string)parse_url($value,PHP_URL_HOST));if($host!=='shopee.ph'&&!str_ends_with($host,'.shopee.ph')&&$host!=='shope.ee'&&!str_ends_with($host,'.shope.ee'))$fail('The Shopee URL is invalid.');}],'button_label'=>'nullable|string|max:80'])->validate();$channel=($row['sales_channel']??null)?:'catalog';if(in_array($channel,['shopee','both'],true)&&empty($row['shopee_url']))throw \Illuminate\Validation\ValidationException::withMessages(['shopee_url'=>"Row ".($i+2)." requires a Shopee URL."]);$category=$owned->categories()->firstOrCreate(['name'=>trim($row['category'])],['position'=>($owned->categories()->max('position')??-1)+1]);$product=$owned->products()->create(['category_id'=>$category->id,'name'=>$row['name'],'description'=>$row['description'],'price'=>$row['price'],'vendor'=>$row['vendor']?:null,'brand'=>$row['brand']?:null,'badge'=>$row['badge']?:null,'sales_channel'=>$channel,'external_purchase_url'=>($row['shopee_url']??null)?:null,'external_button_label'=>($row['button_label']??null)?:null]);$product->variations()->create(['name'=>'Standard','price'=>$row['price'],'position'=>0]);if(!empty($row['image_url']))$product->images()->create(['disk'=>'external','path'=>$row['image_url'],'alt_text'=>$row['name'],'position'=>0]);$count++;}return $count;});
        return response()->json(['imported'=>$created],201);
    }
}
