<?php

namespace App\Console\Commands;

use App\Models\Vendor;
use App\Services\Marketplace\PlanTransitionService;
use Illuminate\Console\Command;

class ApplyMarketplacePlanTransitions extends Command
{
    protected $signature = 'marketplace:plans:apply-transitions';

    protected $description = 'Apply the limits of vendor plan windows that have started (pauses items above a lower limit). Idempotent.';

    public function handle(PlanTransitionService $transitions): int
    {
        if (! config('marketplace.enabled')) {
            $this->info('Marketplace is disabled; nothing to do.');

            return self::SUCCESS;
        }
        $paused = 0;
        $vendors = 0;
        foreach (Vendor::whereIn('id', $transitions->dueVendorIds())->get() as $vendor) {
            $vendors++;
            $r = $transitions->applyDueFor($vendor);
            $paused += count($r['listings']) + count($r['banners']);
        }
        $this->info("Checked {$vendors} business(es); paused {$paused} item(s).");

        return self::SUCCESS;
    }
}
