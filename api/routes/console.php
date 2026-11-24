<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A Laravel schedule only fires while something invokes `schedule:run`
// continuously — a real cron entry, or `php artisan schedule:work` left
// running locally. It does nothing on its own.
Schedule::command('leases:remind-expiring')->daily();
Schedule::command('rent:mark-overdue')->dailyAt('00:30');
Schedule::command('rent:remind-due')->dailyAt('09:00');
Schedule::command('maintenance:escalate-stale')->hourly();

// Marketplace plan expiry reminders (7/3/1 days). Hourly so each threshold goes out soon after it is crossed;
// the reminder ledger makes repeat runs harmless, and the command does nothing while MARKETPLACE_ENABLED is off.
Schedule::command('marketplace:billing:remind-expiring')->hourly();

// Vendor plan downgrades (slice 9): when a lower-limit window starts, pause the items above the new limits. Every vendor portal
// request and every quota-checked action also applies a due window first, so this only closes the gap for the public site.
Schedule::command('marketplace:plans:apply-transitions')->everyMinute()->withoutOverlapping();
