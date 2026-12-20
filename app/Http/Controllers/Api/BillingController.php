<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\PaymentOrder;
use App\Models\PlatformSetting;
use App\Models\Store;
use App\Services\PayMongoService;
use App\Services\PlanService;
use App\Services\StoreAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    public function __construct(private StoreAccess $access, private PayMongoService $paymongo, private PlanService $plans) {}

    private function paymentSettings(): array
    {
        $value = PlatformSetting::valueFor('subscription_payment_methods');
        $settings = is_string($value) ? json_decode($value, true) : $value;
        return array_merge(['paymongo_enabled'=>true,'paymongo_message'=>'PayMongo checkout is temporarily unavailable. Please use QR payment.','qr_enabled'=>false,'qr_recipient'=>'','qr_instructions'=>'Pay the exact amount shown and submit the transaction reference for verification.','qr_path'=>null], is_array($settings) ? $settings : []);
    }

    private function taxSettings(?Carbon $at = null): array
    {
        $query = DB::table('subscription_tax_rates')->orderByDesc('effective_at')->orderByDesc('id');
        if ($at) $query->where('effective_at', '<=', $at);
        $rate = $query->first();
        return ['enabled'=>(bool)($rate->enabled ?? false),'label'=>$rate->label ?? 'Tax','rate_basis_points'=>(int)($rate->rate_basis_points ?? 0),'prices_include_tax'=>(bool)($rate->prices_include_tax ?? false),'effective_at'=>$rate->effective_at ?? null];
    }

    private function paymentOptions(): array
    {
        $settings = $this->paymentSettings();
        $qrPath=$settings['qr_path'] ?? null;
        $qrUrl=$qrPath && Storage::disk('public')->exists($qrPath) ? Storage::disk('public')->url($qrPath) : null;
        $qrConfigured=(bool)$settings['qr_enabled'] && (bool)$qrUrl;
        return ['paymongo_enabled'=>(bool)$settings['paymongo_enabled'],'paymongo_message'=>$settings['paymongo_message'],'qr_enabled'=>$qrConfigured,'qr_configured'=>$qrConfigured,'qr_setup_message'=>(bool)$settings['qr_enabled'] && !$qrUrl ? 'Subscription QR is enabled in Superadmin, but its uploaded image is not available on the API storage. Re-upload it or contact support.' : null,'qr_recipient'=>trim((string)($settings['qr_recipient'] ?? '')) ?: 'ShineKatalog','qr_instructions'=>$settings['qr_instructions'],'qr_url'=>$qrUrl];
    }

    private function quoteAmounts(int $subtotal, array $tax): array
    {
        $rate = $tax['enabled'] ? (int)$tax['rate_basis_points'] : 0;
        if ($rate <= 0) return ['taxable'=>$subtotal,'tax'=>0,'total'=>$subtotal];
        if ($tax['prices_include_tax']) {
            $taxAmount = intdiv($subtotal * $rate + intdiv(10000 + $rate, 2), 10000 + $rate);
            return ['taxable'=>$subtotal - $taxAmount,'tax'=>$taxAmount,'total'=>$subtotal];
        }
        $taxAmount = intdiv($subtotal * $rate + 5000, 10000);
        return ['taxable'=>$subtotal,'tax'=>$taxAmount,'total'=>$subtotal + $taxAmount];
    }

    private function newPaymentOrder(Store $store, array $quote, string $method): PaymentOrder
    {
        $tax = $this->taxSettings(now());
        $amounts = $this->quoteAmounts((int)$quote['charged'], $tax);
        $order = $store->paymentOrders()->create([
            'promotion_id'=>$quote['promotion']?->id,'plan_code'=>'starter',
            'regular_amount_centavos'=>$quote['regular'],'discount_amount_centavos'=>$quote['discount'],
            'subtotal_amount_centavos'=>$quote['charged'],'taxable_amount_centavos'=>$amounts['taxable'],'tax_amount_centavos'=>$amounts['tax'],
            'tax_label'=>$tax['enabled'] ? $tax['label'] : null,'tax_rate_basis_points'=>$tax['enabled'] ? $tax['rate_basis_points'] : 0,
            'prices_include_tax'=>$tax['prices_include_tax'],'charged_amount_centavos'=>$amounts['total'],'currency'=>'PHP',
            'status'=>'pending','payment_method'=>$method,'expires_at'=>now()->addHours(24),
        ]);
        return $order;
    }

    public function summary(Request $r, int $store)
    {
        $owned=$this->access->find($r->user(),$store,true);
        $subscription=$owned->subscription;
        $open=$owned->paymentOrders()->whereIn('status',['pending','pending_verification'])->latest()->first();
        $quote=$this->plans->quote('starter');$tax=$this->taxSettings(now());$amounts=$this->quoteAmounts((int)$quote['charged'],$tax);
        return ['plan'=>$owned->plan,'subscription'=>['status'=>$subscription?->status ?? 'free','renews_at'=>$subscription?->renews_at,'billing_anchor_day'=>$subscription?->billing_anchor_day,'grace_ends_at'=>$subscription && $subscription->renews_at ? $subscription->renews_at->copy()->addDays(3) : null],'starter_price'=>['subtotal_amount_centavos'=>$quote['charged'],'tax_amount_centavos'=>$amounts['tax'],'tax_label'=>$tax['enabled']?$tax['label']:null,'charged_amount_centavos'=>$amounts['total']],'payment_options'=>$this->paymentOptions(),'pending_payment'=>$open];
    }

    public function checkout(Request $r, int $store)
    {
        $owned=$this->access->find($r->user(),$store,true);
        $data=$r->validate(['plan'=>['required','in:starter'],'payment_method'=>['sometimes',Rule::in(['paymongo','qr'])]]);
        $method=$data['payment_method'] ?? 'paymongo';
        $options=$this->paymentOptions();
        if ($method==='paymongo') {
            abort_unless($options['paymongo_enabled'],503,$options['paymongo_message'] ?: 'PayMongo checkout is temporarily unavailable.');
            abort_unless(config('services.paymongo.secret_key'),503,'PayMongo is not configured.');
        } else {
            abort_unless($options['qr_enabled'] && $options['qr_url'],503,$options['qr_setup_message'] ?: 'Manual QR payment is not available right now.');
        }
        // Reuse an unfinished order so repeated clicks cannot create duplicate charges.
        $existing=$owned->paymentOrders()->where('payment_method',$method)->where('status','pending')->latest()->first();
        if($existing&&$existing->expires_at&&$existing->expires_at->lte(now())){$this->expirePaymentOrder($existing);$existing=null;}
        if($existing){
            if($method==='qr')return ['method'=>'qr','order_id'=>$existing->id,'reference'=>$existing->checkout_reference,'subtotal_amount_centavos'=>$existing->subtotal_amount_centavos,'taxable_amount_centavos'=>$existing->taxable_amount_centavos,'tax_amount_centavos'=>$existing->tax_amount_centavos,'tax_label'=>$existing->tax_label,'tax_rate_basis_points'=>$existing->tax_rate_basis_points,'charged_amount_centavos'=>$existing->charged_amount_centavos,'currency'=>$existing->currency,'qr_url'=>$options['qr_url'],'recipient'=>$options['qr_recipient'],'instructions'=>$options['qr_instructions'],'status'=>$existing->status,'expires_at'=>$existing->expires_at];
            if($existing->checkout_reference){
                $session=$this->paymongo->retrieveCheckout($existing->checkout_reference);
                if($this->paymongo->checkoutIsPaid($session,$existing)){
                    $this->activate($existing,'reconcile:'.$existing->checkout_reference,$session);
                    return response()->json(['method'=>'paymongo','status'=>'paid','order_id'=>$existing->id],200);
                }
                if(($session['attributes']['status']??null)==='expired'){$existing->update(['status'=>'expired']);abort(409,'This checkout expired. Start a new payment request.');}
                $checkoutUrl=$session['attributes']['checkout_url']??null;
                if(!$checkoutUrl){$existing->update(['status'=>'failed']);abort(409,'This checkout has expired. Start a new payment request.');}
                return ['method'=>'paymongo','checkout_url'=>$checkoutUrl,'reference'=>$existing->checkout_reference,'order_id'=>$existing->id,'subtotal_amount_centavos'=>$existing->subtotal_amount_centavos,'tax_amount_centavos'=>$existing->tax_amount_centavos,'tax_label'=>$existing->tax_label,'charged_amount_centavos'=>$existing->charged_amount_centavos,'currency'=>$existing->currency,'expires_at'=>$existing->expires_at];
            }
        }
        $quote=$this->plans->quote('starter');
        $order=$this->newPaymentOrder($owned,$quote,$method);
        if ($method==='qr') {
            $reference='SK-'.now()->format('Ymd').'-'.str_pad((string)$order->id,8,'0',STR_PAD_LEFT);
            $order->update(['checkout_reference'=>$reference]);
            return response()->json(['method'=>'qr','order_id'=>$order->id,'reference'=>$reference,'subtotal_amount_centavos'=>$order->subtotal_amount_centavos,'taxable_amount_centavos'=>$order->taxable_amount_centavos,'tax_amount_centavos'=>$order->tax_amount_centavos,'tax_label'=>$order->tax_label,'tax_rate_basis_points'=>$order->tax_rate_basis_points,'charged_amount_centavos'=>$order->charged_amount_centavos,'currency'=>$order->currency,'qr_url'=>$options['qr_url'],'recipient'=>$options['qr_recipient'],'instructions'=>$options['qr_instructions'],'status'=>$order->status,'expires_at'=>$order->expires_at],201);
        }
        try{$session=$this->paymongo->createCheckout($owned,$order);}catch(\Throwable $error){$order->update(['status'=>'failed']);throw $error;}
        $order->update(['checkout_reference'=>$session['id']]);
        $owned->subscription()->updateOrCreate([],['provider'=>'paymongo','plan'=>'starter','checkout_reference'=>$session['id']]);
        return ['method'=>'paymongo','checkout_url'=>$session['attributes']['checkout_url'],'reference'=>$session['id'],'order_id'=>$order->id,'subtotal_amount_centavos'=>$order->subtotal_amount_centavos,'tax_amount_centavos'=>$order->tax_amount_centavos,'tax_label'=>$order->tax_label,'charged_amount_centavos'=>$order->charged_amount_centavos,'currency'=>$order->currency,'expires_at'=>$order->expires_at];
    }

    public function confirm(Request $r, int $store)
    {
        $owned=$this->access->find($r->user(),$store,true);
        $order=$owned->paymentOrders()->where('payment_method','paymongo')->whereNotNull('checkout_reference')->latest()->first();
        if($order?->status==='paid')return response()->json(['status'=>'active','plan'=>'starter','renews_at'=>$owned->subscription?->renews_at]);
        abort_unless($order&&$order->status==='pending',404,'No pending PayMongo checkout was found.');
        if($order->expires_at&&$order->expires_at->lte(now())){$this->expirePaymentOrder($order);$order->refresh();if($order->status==='expired')return response()->json(['status'=>'expired','message'=>'This payment checkout expired. Start a new payment request.']);if($order->status==='paid')return response()->json(['status'=>'active','plan'=>'starter','renews_at'=>$owned->subscription?->renews_at]);}
        $session=$this->paymongo->retrieveCheckout($order->checkout_reference);
        if(!$this->paymongo->checkoutIsPaid($session,$order)){
            if(($session['attributes']['status']??null)==='expired'){$order->update(['status'=>'expired']);return response()->json(['status'=>'expired','message'=>'This payment checkout expired. Start a new payment request.']);}
            return response()->json(['status'=>'pending','message'=>'PayMongo has not confirmed this checkout as paid yet.'],202);
        }
        $this->activate($order,'reconcile:'.$order->checkout_reference,$session);
        return response()->json(['status'=>'active','plan'=>'starter','renews_at'=>$owned->subscription()->value('renews_at')]);
    }

    public function orders(Request $r, int $store)
    {
        $owned=$this->access->find($r->user(),$store,true);
        return $owned->paymentOrders()->whereIn('status',['pending','pending_verification','rejected','expired'])->latest()->limit(20)->get(['id','plan_code','subtotal_amount_centavos','taxable_amount_centavos','tax_amount_centavos','tax_label','tax_rate_basis_points','charged_amount_centavos','currency','status','payment_method','checkout_reference','customer_reference','submitted_at','verification_note','expires_at','created_at']);
    }

    public function resumeOrder(Request $r, int $store, int $orderId)
    {
        $owned=$this->access->find($r->user(),$store,true);
        $order=$owned->paymentOrders()->whereKey($orderId)->firstOrFail();
        if(in_array($order->status,['pending','rejected'],true)&&$order->expires_at&&$order->expires_at->lte(now())){$this->expirePaymentOrder($order);$order->refresh();abort_if($order->status==='expired',409,'This payment request expired. Start a new payment request.');}
        abort_unless(in_array($order->status,['pending','rejected'],true),409,'This payment can no longer be resumed.');
        if($order->payment_method==='qr'){
            abort_if($order->expires_at&&$order->expires_at->lte(now()),409,'This QR payment request expired. Start a new payment request.');
            $options=$this->paymentOptions();
            abort_unless($options['qr_enabled']&&$options['qr_url'],503,$options['qr_setup_message']?:'Manual QR payment is not available right now.');
            abort_unless(in_array($order->status,['pending','rejected'],true),409,'This QR payment cannot be resumed.');
            return ['method'=>'qr','order_id'=>$order->id,'reference'=>$order->checkout_reference,'subtotal_amount_centavos'=>$order->subtotal_amount_centavos,'taxable_amount_centavos'=>$order->taxable_amount_centavos,'tax_amount_centavos'=>$order->tax_amount_centavos,'tax_label'=>$order->tax_label,'tax_rate_basis_points'=>$order->tax_rate_basis_points,'charged_amount_centavos'=>$order->charged_amount_centavos,'currency'=>$order->currency,'qr_url'=>$options['qr_url'],'recipient'=>$options['qr_recipient'],'instructions'=>$options['qr_instructions'],'status'=>$order->status,'expires_at'=>$order->expires_at];
        }
        abort_unless($order->payment_method==='paymongo'&&$order->status==='pending'&&$order->checkout_reference,409,'This PayMongo checkout can no longer be resumed.');
        $options=$this->paymentOptions();
        abort_unless($options['paymongo_enabled'],503,$options['paymongo_message']?:'PayMongo checkout is temporarily unavailable.');
        $session=$this->paymongo->retrieveCheckout($order->checkout_reference);
        if($this->paymongo->checkoutIsPaid($session,$order)){
            $this->activate($order,'reconcile:'.$order->checkout_reference,$session);
            return ['method'=>'paymongo','status'=>'paid','order_id'=>$order->id];
        }
        if(($session['attributes']['status']??null)==='expired'){$order->update(['status'=>'expired']);abort(409,'This PayMongo checkout expired. Start a new payment request.');}
        $checkoutUrl=$session['attributes']['checkout_url']??null;
        if(!$checkoutUrl){$order->update(['status'=>'failed']);abort(409,'This checkout has expired. Start a new payment request.');}
        return ['method'=>'paymongo','checkout_url'=>$checkoutUrl,'reference'=>$order->checkout_reference,'order_id'=>$order->id,'subtotal_amount_centavos'=>$order->subtotal_amount_centavos,'tax_amount_centavos'=>$order->tax_amount_centavos,'tax_label'=>$order->tax_label,'charged_amount_centavos'=>$order->charged_amount_centavos,'currency'=>$order->currency,'expires_at'=>$order->expires_at];
    }

    public function submitManualPayment(Request $r, int $store, int $orderId)
    {
        $owned=$this->access->find($r->user(),$store,true);
        $order=$owned->paymentOrders()->whereKey($orderId)->firstOrFail();
        $data=$r->validate(['customer_reference'=>['required','string','min:4','max:120',Rule::unique('payment_orders','customer_reference')->ignore($order->id)],'proof'=>['nullable','file','mimes:jpg,jpeg,png,webp,pdf','max:5120']]);
        abort_unless($order->payment_method==='qr'&&in_array($order->status,['pending','rejected'],true),409,'This QR payment cannot be submitted again.');
        abort_if($order->expires_at&&$order->expires_at->lte(now()),409,'This QR payment request expired. Start a new payment request.');
        $path=$r->file('proof')?->store('subscription-payment-proofs','local');
        $order->update(['customer_reference'=>$data['customer_reference'],'proof_path'=>$path,'submitted_at'=>now(),'status'=>'pending_verification','verification_note'=>null]);
        return response()->json(['id'=>$order->id,'status'=>$order->status,'submitted_at'=>$order->submitted_at],202);
    }

    public function invoices(Request $r, int $store){$owned=$this->access->find($r->user(),$store,true);return $owned->invoices()->latest('paid_at')->paginate(20);}

    private function expirePaymentOrder(PaymentOrder $order): bool
    {
        if(!in_array($order->status,['pending','rejected'],true)||!$order->expires_at||$order->expires_at->isFuture())return false;
        if($order->payment_method==='qr'){
            return PaymentOrder::whereKey($order->id)->whereIn('status',['pending','rejected'])->update(['status'=>'expired'])>0;
        }
        if($order->status!=='pending')return false;
        if($order->payment_method==='paymongo'&&$order->checkout_reference){
            $session=$this->paymongo->retrieveCheckout($order->checkout_reference);
            // Reconcile a payment made before the deadline even if its webhook is delayed.
            if($this->paymongo->checkoutIsPaid($session,$order)){
                $this->activate($order,'reconcile:'.$order->checkout_reference,$session);
                return false;
            }
            if(($session['attributes']['status']??null)!=='expired')$this->paymongo->expireCheckout($order->checkout_reference);
        }
        return PaymentOrder::whereKey($order->id)->where('status','pending')->update(['status'=>'expired'])>0;
    }

    public function expirePendingPayments(): array
    {
        $expired=0;$failed=0;$checked=0;
        PaymentOrder::whereIn('status',['pending','rejected'])->whereNotNull('expires_at')->where('expires_at','<=',now())->orderBy('id')->chunkById(100,function($orders)use(&$expired,&$failed,&$checked){
            foreach($orders as $order){$checked++;try{if($this->expirePaymentOrder($order))$expired++;}catch(\Throwable $error){$failed++;\Illuminate\Support\Facades\Log::warning('Could not expire subscription payment order',['order_id'=>$order->id,'error'=>$error->getMessage()]);}}
        });
        return compact('checked','expired','failed');
    }

    public function webhook(Request $r)
    {
        $raw=$r->getContent();abort_unless($this->paymongo->validSignature($raw,$r->header('Paymongo-Signature')),401,'Invalid webhook signature.');
        $payload=json_decode($raw,true,512,JSON_THROW_ON_ERROR);$event=$payload['data']??[];$eventId=$event['id']??null;$type=$event['attributes']['type']??null;abort_unless($eventId&&$type,422,'Malformed event.');
        DB::transaction(function()use($eventId,$type,$payload,$event){
            $inserted=DB::table('payment_webhook_events')->insertOrIgnore(['provider'=>'paymongo','provider_event_id'=>$eventId,'event_type'=>$type,'payload'=>json_encode($payload),'created_at'=>now(),'updated_at'=>now()]);if(!$inserted)return;
            if($type==='checkout_session.payment.paid'){$resource=$event['attributes']['data']??[];$attributes=$resource['attributes']??$resource;$metadata=$attributes['metadata']??[];$order=PaymentOrder::find($metadata['order_id']??null);if($order&&$order->payment_method==='paymongo'&&$order->status==='pending'&&$this->paymongo->checkoutIsPaid($resource,$order))$this->activate($order,$eventId,$resource);}
            DB::table('payment_webhook_events')->where('provider_event_id',$eventId)->update(['processed_at'=>now(),'updated_at'=>now()]);
        });return response()->json(['received'=>true]);
    }

    public function manualQueue(Request $r)
    {
        return PaymentOrder::with(['store.owner:id,name,email'])->where('payment_method','qr')->where('status','pending_verification')->latest('submitted_at')->paginate(25);
    }

    public function manualProof(int $orderId)
    {
        $order=PaymentOrder::where('payment_method','qr')->findOrFail($orderId);abort_unless($order->proof_path&&Storage::disk('local')->exists($order->proof_path),404,'No payment attachment was uploaded.');
        return Storage::disk('local')->response($order->proof_path);
    }

    public function verifyManual(Request $r, int $orderId)
    {
        $data=$r->validate(['received_at'=>['nullable','date','before_or_equal:now'],'verification_note'=>['nullable','string','max:1000']]);
        $order=PaymentOrder::findOrFail($orderId);
        DB::transaction(function()use($order,$r,$data){
            $locked=PaymentOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if($locked->status==='paid')return;
            abort_unless($locked->payment_method==='qr'&&$locked->status==='pending_verification',409,'Only submitted QR payments can be verified.');
            $received=isset($data['received_at'])?Carbon::parse($data['received_at']):now();
            abort_if($received->lt($locked->created_at),422,'The received date cannot be earlier than this payment request.');
            $locked->update(['status'=>'paid','paid_at'=>$received,'received_at'=>$received,'verified_at'=>now(),'verified_by'=>$r->user()->id,'verification_note'=>$data['verification_note']??null]);
            $this->activate($locked,'manual:'.$locked->id,[], $received);
            AuditLog::create(['actor_id'=>$r->user()->id,'action'=>'billing.manual_payment_verified','target_type'=>PaymentOrder::class,'target_id'=>$locked->id,'old_values'=>['status'=>'pending_verification'],'new_values'=>['status'=>'paid','received_at'=>$received->toIso8601String(),'amount_centavos'=>$locked->charged_amount_centavos],'ip_address'=>$r->ip()]);
        });
        return PaymentOrder::with('invoice')->findOrFail($order->id);
    }

    public function rejectManual(Request $r, int $orderId)
    {
        $data=$r->validate(['reason'=>['required','string','min:4','max:1000']]);
        $order=PaymentOrder::findOrFail($orderId);
        abort_unless($order->payment_method==='qr'&&$order->status==='pending_verification',409,'Only submitted QR payments can be rejected.');
        $order->update(['status'=>'rejected','expires_at'=>now()->addHours(24),'verified_by'=>$r->user()->id,'verified_at'=>now(),'verification_note'=>$data['reason']]);
        AuditLog::create(['actor_id'=>$r->user()->id,'action'=>'billing.manual_payment_rejected','target_type'=>PaymentOrder::class,'target_id'=>$order->id,'old_values'=>['status'=>'pending_verification'],'new_values'=>['status'=>'rejected','reason'=>$data['reason']],'ip_address'=>$r->ip()]);
        return $order->fresh();
    }

    private function activate(PaymentOrder $order, string $eventId, array $session=[], ?Carbon $paidAt=null): void
    {
        DB::transaction(function()use($order,$eventId,$session,$paidAt){
            $lockedOrder=PaymentOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();if($lockedOrder->status==='paid'&&$lockedOrder->invoice()->exists())return;
            abort_unless(in_array($lockedOrder->status,['pending','pending_verification','paid'],true),409,'This payment order cannot be activated.');
            $store=Store::whereKey($lockedOrder->store_id)->lockForUpdate()->firstOrFail();
            $payment=collect(data_get($session,'attributes.payments',[]))->first(fn($item)=>data_get($item,'attributes.status')==='paid');
            $received=$paidAt?->copy() ?? ($lockedOrder->paid_at?->copy() ?? now());
            $subscription=$store->subscription()->lockForUpdate()->first();
            $withinCurrentPeriod=$subscription && in_array($subscription->status,['active','past_due'],true) && $subscription->renews_at && $received->lte($subscription->renews_at->copy()->addDays(3));
            if($withinCurrentPeriod){$starts=$subscription->renews_at->copy();$anchor=(int)($subscription->billing_anchor_day ?: $starts->day);}else{$starts=$received;$anchor=$received->day;}
            $nextMonth=$starts->copy()->startOfMonth()->addMonthNoOverflow();$ends=$nextMonth->copy()->setDay(min($anchor,$nextMonth->daysInMonth))->setTime($starts->hour,$starts->minute,$starts->second);
            $lockedOrder->update(['status'=>'paid','provider_payment_id'=>data_get($payment,'id') ?? $lockedOrder->provider_payment_id,'paid_at'=>$received]);
            $this->plans->activateStarter($store);
            $store->subscription()->updateOrCreate([],['provider'=>$lockedOrder->payment_method,'provider_reference'=>$lockedOrder->checkout_reference,'status'=>'active','plan'=>'starter','renews_at'=>$ends,'billing_anchor_day'=>$anchor,'expired_at'=>null,'checkout_reference'=>$lockedOrder->checkout_reference,'last_webhook_id'=>$eventId]);
            $lockedOrder->invoice()->firstOrCreate([],['store_id'=>$store->id,'receipt_number'=>'SK-'.$starts->format('Ymd').'-'.str_pad((string)$lockedOrder->id,7,'0',STR_PAD_LEFT),'plan_code'=>'starter','regular_amount_centavos'=>$lockedOrder->regular_amount_centavos,'discount_amount_centavos'=>$lockedOrder->discount_amount_centavos,'subtotal_amount_centavos'=>$lockedOrder->subtotal_amount_centavos,'taxable_amount_centavos'=>$lockedOrder->taxable_amount_centavos,'tax_amount_centavos'=>$lockedOrder->tax_amount_centavos,'tax_label'=>$lockedOrder->tax_label,'tax_rate_basis_points'=>$lockedOrder->tax_rate_basis_points,'prices_include_tax'=>$lockedOrder->prices_include_tax,'amount_paid_centavos'=>$lockedOrder->charged_amount_centavos,'currency'=>$lockedOrder->currency,'payment_method'=>$lockedOrder->payment_method,'status'=>'paid','paid_at'=>$received,'period_starts_at'=>$starts,'period_ends_at'=>$ends]);
        });
    }
}
