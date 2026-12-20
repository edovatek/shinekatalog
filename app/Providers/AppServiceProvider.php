<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('owner-auth', fn(Request $request)=>Limit::perMinute(5)->by(strtolower((string)$request->input('email')).'|'.$request->ip()));
        RateLimiter::for('owner-api', fn(Request $request)=>Limit::perMinute(120)->by((string)($request->user()?->id ?? $request->ip())));
        RateLimiter::for('product-reviews', fn(Request $request)=>[
            Limit::perMinute(3)->by($request->ip()),
            Limit::perDay(10)->by(strtolower((string)$request->input('customer_email')).'|'.$request->ip()),
        ]);
        RateLimiter::for('owner-campaign-mail', fn()=>Limit::perMinute(3)->by('shinekatalog-owner-campaign-mail'));
    }
}
