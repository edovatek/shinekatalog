<?php
namespace App\Console\Commands;
use App\Models\Subscription;
use App\Notifications\SubscriptionExpiring;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
class SendSubscriptionReminders extends Command {
    protected $signature='subscriptions:remind'; protected $description='Queue Starter expiration reminders at 7, 3, and 1 days';
    public function handle(): int {
        $count=0; Subscription::with('store.owner')->where('status','active')->where('plan','starter')->whereNotNull('renews_at')->chunkById(100,function($items)use(&$count){
            foreach($items as $subscription){$seconds=now()->diffInSeconds($subscription->renews_at,false);$days=(int)ceil($seconds/86400);if(!in_array($days,[7,3,1],true)||$seconds<=0||!$subscription->store?->owner)continue;
                $inserted=DB::table('subscription_reminders')->insertOrIgnore(['subscription_id'=>$subscription->id,'days_before'=>$days,'sent_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
                if($inserted){$subscription->store->owner->notify(new SubscriptionExpiring($subscription,$days));$count++;}
            }
        }); $this->info("Queued {$count} reminder(s)."); return self::SUCCESS;
    }
}
