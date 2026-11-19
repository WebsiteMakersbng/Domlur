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
