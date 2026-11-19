<?php

namespace App\Console\Commands;

use App\Models\RentPayment;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Console\Command;

class RemindDueRent extends Command
{
    protected $signature = 'rent:remind-due';

    protected $description = 'Notify tenants about due or overdue rent payments';

    public function handle(NotificationDispatcher $notifications): int
    {
        $payments = RentPayment::whereIn('status', ['due', 'overdue'])
            ->with('lease.tenantProfile.user', 'lease.listing')
            ->get();

        $count = 0;
        foreach ($payments as $payment) {
            $tenantUser = $payment->lease?->tenantProfile?->user;
            if (! $tenantUser) {
                continue;
            }

            $title = $payment->lease->listing->title ?? 'your listing';
            $period = $payment->period_month->format('F Y');
            $verb = $payment->status === 'overdue' ? 'overdue' : 'due';

            $notifications->notify(
                $tenantUser,
                'lease',
                'Rent payment '.$verb,
                "Your rent for {$period} on \"{$title}\" is {$verb}."
            );
            $count++;
        }

        $this->info("Notified for {$count} due/overdue rent payment(s).");

        return self::SUCCESS;
    }
}
