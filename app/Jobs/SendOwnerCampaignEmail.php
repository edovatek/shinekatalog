<?php
namespace App\Jobs;
use App\Mail\OwnerCampaignMail;
use App\Models\OwnerEmailRecipient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;
class SendOwnerCampaignEmail implements ShouldQueue {
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $tries=3;
    public array $backoff=[60,300,900];
    public function __construct(public int $recipientId) {}
    public function middleware(): array{return [(new RateLimited('owner-campaign-mail'))->releaseAfter(30)];}
    public function handle(): void {
        $recipient=OwnerEmailRecipient::with(['campaign','user','store.subscription'])->find($this->recipientId);
        if(!$recipient||$recipient->status==='sent')return;
        $expiry=$recipient->store->subscription?->renews_at?->format('F j, Y') ?? 'not currently scheduled';
        $replace=['{owner_name}'=>$recipient->user->name,'{store_name}'=>$recipient->store->name,'{plan_name}'=>ucfirst($recipient->store->plan),'{expiry_date}'=>$expiry];
        Mail::to($recipient->email)->send(new OwnerCampaignMail(strtr($recipient->campaign->subject,$replace),strtr($recipient->campaign->body,$replace)));
        $recipient->update(['status'=>'sent','sent_at'=>now(),'error'=>null]);
        if(!$recipient->campaign->recipients()->where('status','!=','sent')->exists())$recipient->campaign->update(['status'=>'completed']);
    }
    public function failed(Throwable $error): void {OwnerEmailRecipient::whereKey($this->recipientId)->update(['status'=>'failed','error'=>mb_substr($error->getMessage(),0,2000)]);}
}
