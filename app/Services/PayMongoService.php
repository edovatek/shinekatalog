<?php
namespace App\Services;
use App\Models\Store;
use App\Models\PaymentOrder;
use Illuminate\Support\Facades\Http;

class PayMongoService {
    public function createCheckout(Store $store,PaymentOrder $order): array {
        $price=(int)$order->charged_amount_centavos; $frontend=rtrim(config('shinekatalog.frontend_url'),'/');
        $response=Http::withBasicAuth(config('services.paymongo.secret_key'),'')->acceptJson()->post(config('services.paymongo.base_url').'/checkout_sessions',['data'=>['attributes'=>[
            'billing'=>['name'=>$store->owner->name,'email'=>$store->owner->email],
            'line_items'=>[['currency'=>'PHP','amount'=>$price,'name'=>'ShineKatalog Starter — 1 calendar month','quantity'=>1]],
            'payment_method_types'=>['card','gcash'],
            'description'=>'ShineKatalog plan for '.$store->name,
            'metadata'=>['store_id'=>(string)$store->id,'plan'=>'starter','order_id'=>(string)$order->id,'billing_interval'=>'calendar_month'],
            'success_url'=>$frontend.'/?billing=success&store='.$store->id,
            'cancel_url'=>$frontend.'/?billing=cancelled&store='.$store->id,
        ]]]);
        $response->throw(); return $response->json('data');
    }

    public function retrieveCheckout(string $reference): array {
        $response=Http::withBasicAuth(config('services.paymongo.secret_key'),'')->acceptJson()
            ->get(config('services.paymongo.base_url').'/checkout_sessions/'.urlencode($reference));
        $response->throw(); return $response->json('data');
    }

    public function expireCheckout(string $reference): void {
        $response=Http::withBasicAuth(config('services.paymongo.secret_key'),'')->acceptJson()
            ->post(config('services.paymongo.base_url').'/checkout_sessions/'.urlencode($reference).'/expire');
        $response->throw();
    }

    public function checkoutIsPaid(array $session, PaymentOrder $order): bool {
        $attributes=$session['attributes']??[]; $metadata=$attributes['metadata']??[];
        $itemsTotal=collect($attributes['line_items']??[])->sum(fn($item)=>(int)($item['amount']??0)*(int)($item['quantity']??0));
        $paid=collect($attributes['payments']??[])->contains(fn($payment)=>
            ($payment['attributes']['status']??null)==='paid' &&
            ($payment['attributes']['currency']??null)==='PHP' &&
            (int)($payment['attributes']['amount']??0)===(int)$order->charged_amount_centavos
        );
        $testKey=str_starts_with((string)config('services.paymongo.secret_key'),'sk_test_');
        return ($session['id']??null)===$order->checkout_reference &&
            ($metadata['store_id']??null)===(string)$order->store_id &&
            ($metadata['plan']??null)===$order->plan_code &&
            ($metadata['order_id']??null)===(string)$order->id &&
            $itemsTotal===(int)$order->charged_amount_centavos && $paid &&
            (bool)($attributes['livemode']??false)!==$testKey;
    }
    public function validSignature(string $payload,?string $header): bool {
        if(!$header||!config('services.paymongo.webhook_secret'))return false;
        $parts=[];foreach(explode(',',$header) as $part){[$key,$value]=array_pad(explode('=',trim($part),2),2,null);$parts[$key]=$value;}
        $timestamp=$parts['t']??null; $signature=$parts[str_starts_with((string)config('services.paymongo.secret_key'),'sk_test_')?'te':'li']??null;
        if(!$timestamp||!$signature||abs(time()-(int)$timestamp)>300)return false;
        return hash_equals(hash_hmac('sha256',$timestamp.'.'.$payload,config('services.paymongo.webhook_secret')),$signature);
    }
}
