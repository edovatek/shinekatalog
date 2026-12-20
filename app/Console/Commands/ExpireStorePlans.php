<?php
namespace App\Console\Commands;
use App\Models\Subscription;
use App\Services\PlanService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireStorePlans extends Command {
    protected $signature='subscriptions:expire';
    protected $description='Apply a three-day renewal grace period before returning stores to Free';
    public function handle(PlanService $plans): int {
        $pastDue=0;$expired=0;
        Subscription::where('status','active')->whereNotNull('renews_at')->where('renews_at','<=',now())->chunkById(100,function($items)use(&$pastDue){foreach($items as $item){$item->update(['status'=>'past_due']);$pastDue++;}});
        Subscription::with('store')->where('status','past_due')->whereNotNull('renews_at')->where('renews_at','<=',now()->subDays(3))->chunkById(100,function($items)use(&$expired,$plans){foreach($items as $item){DB::transaction(function()use($item,$plans){if($item->store)$plans->applyDowngrade($item->store);$item->update(['status'=>'free','expired_at'=>now()]);});$expired++;}});
        $this->info("Marked {$pastDue} subscription(s) past due and moved {$expired} beyond-grace store(s) to Free."); return self::SUCCESS;
    }
}
