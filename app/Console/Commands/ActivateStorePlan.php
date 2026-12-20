<?php
namespace App\Console\Commands;
use App\Models\Store;
use App\Services\PlanService;
use Illuminate\Console\Command;

class ActivateStorePlan extends Command {
    protected $signature='stores:activate-plan {store : Store ID or slug} {plan : free or starter} {--days=30}';
    protected $description='Activate a store plan for local testing or authorized manual recovery';
    public function handle(PlanService $plans): int {
        $plan=strtolower($this->argument('plan')); if(!in_array($plan,['free','starter'],true)){$this->error('Plan must be free or starter.');return self::FAILURE;}
        $store=Store::where('id',$this->argument('store'))->orWhere('slug',$this->argument('store'))->first(); if(!$store){$this->error('Store not found.');return self::FAILURE;}
        if($plan==='free')$plans->applyDowngrade($store);else$plans->activateStarter($store);
        $store->subscription()->updateOrCreate([],['provider'=>'manual','plan'=>$plan,'status'=>$plan==='free'?'free':'active','renews_at'=>$plan==='free'?null:now()->addDays(max(1,(int)$this->option('days'))),'expired_at'=>$plan==='free'?now():null]);
        $this->info("{$store->name} is now on {$plan}."); return self::SUCCESS;
    }
}
