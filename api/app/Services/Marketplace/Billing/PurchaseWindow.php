<?php

namespace App\Services\Marketplace\Billing;

use Illuminate\Support\Carbon;

/**
 * Where the next paid window goes. Early renewal (a window is still running or scheduled) adds the plan's
 * days to the existing expiry; late renewal (nothing running) starts at the moment payment is verified.
 */
class PurchaseWindow
{
    /** @return array{0: Carbon, 1: Carbon} [starts_at, ends_at] in UTC */
    public static function next(Carbon|string|null $latestEnd, int $days): array
    {
        $end = $latestEnd ? Carbon::parse($latestEnd)->utc() : null;
        $start = $end && $end->isFuture() ? $end : now()->utc();

        return [$start->copy(), $start->copy()->addDays($days)];
    }
}
