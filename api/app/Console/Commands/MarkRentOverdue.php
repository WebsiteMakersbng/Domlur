<?php

namespace App\Console\Commands;

use App\Models\RentPayment;
use Illuminate\Console\Command;

class MarkRentOverdue extends Command
{
    protected $signature = 'rent:mark-overdue';

    protected $description = 'Flip due rent payments to overdue once their due date has passed';

    public function handle(): int
    {
        $count = RentPayment::where('status', 'due')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now())
            ->update(['status' => 'overdue']);

        $this->info("Marked {$count} rent payment(s) overdue.");

        return self::SUCCESS;
    }
}
