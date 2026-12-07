<?php

use App\Models\RadiusPostAuthRecord;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('billing:run')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('ldap:sync --all')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

Schedule::command('routers:check-status')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('monitoring:collect-router-health')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('subscriptions:reconcile-confirmed-ip-leases --recovering')
    ->everyMinute()
    ->skip(fn (): bool => now()->minute % 5 === 0)
    ->withoutOverlapping(3)
    ->runInBackground()
    ->when(fn (): bool => config('radius_allocation.reconcile_confirmed'));

Schedule::command('monitoring:collect-subscription-bandwidth')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('subscriptions:sync-connection-status')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('subscriptions:kick-suspended-online')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('usage:reconcile')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('usage:rollover')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('horizon:snapshot')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('monitoring:prune-orphans')
    ->daily()
    ->withoutOverlapping();

Schedule::command('model:prune', [
    '--model' => [RadiusPostAuthRecord::class],
])
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('security:harden-storage --prune')->daily()->withoutOverlapping()->when(fn (): bool => config('security.maintain_storage'));

Schedule::command('ipdr:sync')->everyMinute()->withoutOverlapping(30)->when(fn () => config('ipdr.enabled') || config('ipdr.dns_queries_enabled'));

Schedule::command('communications:process')->everyMinute()->withoutOverlapping(10);

Schedule::command('vpn:sync-status')->everyMinute()->withoutOverlapping();

Schedule::command('subscriptions:release-expired-ip-leases')->everyMinute()->withoutOverlapping();

Schedule::command('subscriptions:reconcile-confirmed-ip-leases')
    ->everyFiveMinutes()
    ->withoutOverlapping(3)
    ->runInBackground()
    ->when(fn (): bool => config('radius_allocation.reconcile_confirmed'));

Schedule::command('acs:sync')->everyFiveMinutes()->withoutOverlapping();
