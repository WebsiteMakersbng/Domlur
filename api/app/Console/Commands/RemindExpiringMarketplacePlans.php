<?php

namespace App\Console\Commands;

use App\Services\Marketplace\Billing\ExpiryReminderService;
use Illuminate\Console\Command;

class RemindExpiringMarketplacePlans extends Command
{
    protected $signature = 'marketplace:billing:remind-expiring';

    protected $description = 'Send in-app and email reminders 7, 3 and 1 day before a marketplace plan expires';

    public function handle(ExpiryReminderService $reminders): int
    {
        if (! config('marketplace.enabled')) {
            $this->info('Marketplace is disabled; nothing to do.');

            return self::SUCCESS;
        }
        $stats = $reminders->run();
        $this->info("Checked {$stats['windows']} expiring plan window(s): {$stats['in_app']} in-app and {$stats['email']} email reminder(s) sent.");
        if ($stats['email_failed'] || $stats['errors']) {
            $this->warn("{$stats['email_failed']} email(s) failed and {$stats['errors']} reminder(s) errored; they will be retried on the next run.");
        }

        return self::SUCCESS;
    }
}
