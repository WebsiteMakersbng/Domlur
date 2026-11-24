<?php

namespace App\Services\Marketplace;

use App\Models\Vendor;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Serialises quota-sensitive actions per vendor: the vendor row is locked inside a
 * transaction, so two simultaneous approvals cannot both take the last slot (on MySQL;
 * SQLite serialises writes anyway). The callback runs only when a slot is free.
 */
class QuotaGuard
{
    public function __construct(private EntitlementService $entitlements, private PlanTransitionService $transitions)
    {
    }

    /** The same standing checks as withSlot() without taking a slot: for editing something that already holds one. */
    public function requireActive(Vendor $vendor): void
    {
        $this->transitions->applyDueFor($vendor);
        $fresh = Vendor::whereKey($vendor->id)->firstOrFail();
        if (! $fresh->isVerified()) {
            throw new QuotaException('vendor_not_verified', 'This business must be verified first.', 403);
        }
        if ($this->entitlements->state($fresh) !== 'active') {
            throw new QuotaException('no_active_plan', 'This business has no active plan.', 402);
        }
    }

    /**
     * @param  'listings'|'banners'  $kind
     * @return mixed the callback's result
     *
     * @throws QuotaException
     */
    public function withSlot(Vendor $vendor, string $kind, Closure $callback, bool $countPending = false)
    {
        $this->transitions->applyDueFor($vendor); // a started lower-limit window must be in force before capacity is judged
        return DB::transaction(function () use ($vendor, $kind, $callback, $countPending) {
            $locked = Vendor::whereKey($vendor->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isVerified()) {
                throw new QuotaException('vendor_not_verified', 'This business must be verified first.', 403);
            }
            if ($this->entitlements->state($locked) !== 'active') {
                throw new QuotaException('no_active_plan', 'This business has no active plan.', 402);
            }

            $limits = $this->entitlements->limits($locked);
            $usage = $this->entitlements->usage($locked);
            // At SUBMISSION, items already waiting for review also count, so a vendor cannot queue more
            // than the plan could ever publish. At APPROVAL only live slots count.
            $pending = $countPending
                ? ($kind === 'listings' ? $locked->listings()->where('status', 'pending')->count() : $locked->banners()->where('status', 'pending')->count())
                : 0;
            if ($usage[$kind] + $pending >= $limits[$kind]) {
                throw new QuotaException('quota_exceeded', "This plan allows {$limits[$kind]} live {$kind}; all slots are in use.", 409, ['quota' => ['limit' => $limits[$kind], 'used' => $usage[$kind], 'pending' => $pending]]);
            }

            return $callback($locked);
        });
    }
}
