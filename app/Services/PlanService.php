<?php

namespace App\Services;

use App\Models\PlanDefinition;
use App\Models\Promotion;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PlanService
{
    public function entitlements(Store $store): array
    {
        $code=$store->plan ?: 'free';
        if (Schema::hasTable('plan_definitions')) {
            $plan=PlanDefinition::find($code);
            if($plan) {
                $features=Schema::hasTable('plan_features')?DB::table('plan_features')->where('plan_code',$code)->pluck('enabled','feature_code'):collect();
                return [
                'categories'=>null,
                'products'=>(int)$plan->product_limit,
                'products_per_category'=>null,
                'images_per_product'=>(int)$plan->images_per_product,
                'admins'=>(int)$plan->admin_limit,
                'analytics'=>(bool)$plan->analytics_enabled,
                'seo'=>(bool)$plan->seo_enabled,
                'csv'=>(bool)$plan->csv_enabled,
                'custom_domains'=>$features->has('custom_domains')?(bool)$features->get('custom_domains'):(bool)$plan->custom_domains_enabled,
                'assistant'=>(bool)$plan->assistant_enabled,
                'shopee_links'=>$features->has('shopee_links')?(bool)$features->get('shopee_links'):$code==='starter',
                'public_location_map'=>$features->has('public_location_map')?(bool)$features->get('public_location_map'):$code==='starter',
                ];
            }
        }
        return config('plans.'.$code, config('plans.free'));
    }

    public function limit(Store $store, string $feature): ?int
    {
        $value = $this->entitlements($store)[$feature] ?? null;
        return is_int($value) ? $value : null;
    }

    public function enabled(Store $store, string $feature): bool
    {
        return (bool) ($this->entitlements($store)[$feature] ?? false);
    }

    public function limitResponse(Store $store, string $message)
    {
        return response()->json([
            'code' => 'PLAN_LIMIT', 'plan' => $store->plan,
            'message' => $message, 'upgrade_available' => $store->plan === 'free',
        ], 422);
    }

    public function catalog(): array
    {
        $fallback=collect(config('plans'))->map(function($limits,$code){return ['code'=>$code,'name'=>ucfirst($code),'amount_centavos'=>$code==='starter'?29900:0,'term_days'=>30,'limits'=>$limits,'promotion'=>null];})->values()->all();
        if(!Schema::hasTable('plan_definitions')) return $fallback;
        return PlanDefinition::query()->where('is_active',true)->orderBy('amount_centavos')->get()->map(function($plan){
            $promotion=Promotion::query()->where('plan_code',$plan->code)->where('is_active',true)->latest()->get()->first(fn($item)=>$item->isAvailable());
            $features=Schema::hasTable('plan_features')?DB::table('plan_features')->where('plan_code',$plan->code)->pluck('enabled','feature_code'):collect();
            return ['code'=>$plan->code,'name'=>$plan->name,'amount_centavos'=>(int)$plan->amount_centavos,'term_days'=>(int)$plan->term_days,
                'limits'=>['categories'=>null,'products'=>(int)$plan->product_limit,'products_per_category'=>null,'images_per_product'=>(int)$plan->images_per_product,'admins'=>(int)$plan->admin_limit,'analytics'=>(bool)$plan->analytics_enabled,'seo'=>(bool)$plan->seo_enabled,'csv'=>(bool)$plan->csv_enabled,'custom_domains'=>$features->has('custom_domains')?(bool)$features->get('custom_domains'):(bool)$plan->custom_domains_enabled,'assistant'=>(bool)$plan->assistant_enabled,'shopee_links'=>$features->has('shopee_links')?(bool)$features->get('shopee_links'):$plan->code==='starter','public_location_map'=>$features->has('public_location_map')?(bool)$features->get('public_location_map'):$plan->code==='starter'],
                'promotion'=>$promotion?['id'=>$promotion->id,'name'=>$promotion->name,'sale_amount_centavos'=>(int)$promotion->sale_amount_centavos,'ends_at'=>$promotion->ends_at]:null];
        })->all();
    }

    public function quote(string $code): array
    {
        abort_unless($code==='starter',422,'Only the Starter plan is available.');
        $plan=PlanDefinition::where('code',$code)->where('is_active',true)->firstOrFail();
        $promotion=Promotion::where('plan_code',$code)->where('is_active',true)->latest()->get()->first(fn($item)=>$item->isAvailable());
        $charged=$promotion?(int)$promotion->sale_amount_centavos:(int)$plan->amount_centavos;
        return ['plan'=>$plan,'promotion'=>$promotion,'regular'=>(int)$plan->amount_centavos,'charged'=>$charged,'discount'=>(int)$plan->amount_centavos-$charged];
    }

    public function applyDowngrade(Store $store): void
    {
        DB::transaction(function()use($store){
            $locked=Store::whereKey($store->id)->lockForUpdate()->firstOrFail();
            $limit=(int)(PlanDefinition::find('free')?->product_limit ?? config('plans.free.products') ?? 6);
            $keep=$locked->products()->where('is_active',true)->where('plan_locked',false)->orderBy('position')->orderBy('id')->limit($limit)->pluck('id');
            if($keep->count()<$limit){
                $more=$locked->products()->whereNotIn('id',$keep)->orderBy('position')->orderBy('id')->limit($limit-$keep->count())->pluck('id');
                $keep=$keep->merge($more);
            }
            $locked->products()->update(['plan_locked'=>true]);
            if($keep->isNotEmpty()) $locked->products()->whereIn('id',$keep)->update(['plan_locked'=>false]);
            $locked->update(['plan'=>'free']);
        });
    }

    public function activateStarter(Store $store): void
    {
        DB::transaction(function()use($store){
            $locked=Store::whereKey($store->id)->lockForUpdate()->firstOrFail();
            $locked->update(['plan'=>'starter']);
            $locked->products()->update(['plan_locked'=>false]);
        });
    }
}
