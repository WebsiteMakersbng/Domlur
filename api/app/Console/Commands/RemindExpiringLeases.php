<?php

namespace App\Console\Commands;

use App\Models\Lease;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Console\Command;

class RemindExpiringLeases extends Command
{
    protected $signature = 'leases:remind-expiring {--days=30 : Notify for leases ending within this many days}';

    protected $description = 'Notify tenants and PMs about leases ending soon';

    public function handle(NotificationDispatcher $notifications): int
    {
        $days = (int) $this->option('days');
        $cutoff = now()->addDays($days)->endOfDay();

        $leases = Lease::query()
            ->where('status', 'active')
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<=', $cutoff)
            ->whereDate('end_date', '>=', now())
            ->with(['tenantProfile.user', 'listing.owner'])
            ->get();

        foreach ($leases as $lease) {
            $daysLeft = now()->diffInDays($lease->end_date, false);
            $title = $lease->listing->title ?? 'your listing';

            if ($tenantUser = $lease->tenantProfile?->user) {
                $notifications->notify(
                    $tenantUser,
                    'lease',
                    'Lease ending soon',
                    "Your lease on \"{$title}\" ends in {$daysLeft} day(s)."
                );
            }
            if ($owner = $lease->listing?->owner) {
                $notifications->notify(
                    $owner,
                    'lease',
                    'Tenant lease ending soon',
                    "The lease on \"{$title}\" ends in {$daysLeft} day(s)."
                );
            }
        }

        $this->info("Notified for {$leases->count()} expiring lease(s).");

        return self::SUCCESS;
    }
}
