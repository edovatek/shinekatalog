<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('stores:backup')->dailyAt('02:00')->withoutOverlapping()->onOneServer();
Schedule::command('subscriptions:expire')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('billing:expire-payment-orders')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('subscriptions:remind')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('registrations:purge-unverified')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('media:purge-stale-videos')->dailyAt('03:00')->withoutOverlapping()->onOneServer();
