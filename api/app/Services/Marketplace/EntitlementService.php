<?php

namespace App\Services\Marketplace;

use App\Models\CatalogBanner;
use App\Models\MarketplaceOrder;
use App\Models\MarketplacePlan;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\Billing\PurchaseWindow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Single source of truth for a vendor's plan state, limits and usage. Content
 * visibility reads the same windows via VendorEntitlement::scopeActive().
 */
class EntitlementService
{
    public function __construct(private AuditLogger $audit) {}

    public function current(Vendor $vendor): ?VendorEntitlement
    {
        return $vendor->entitlements()->active()->orderByDesc('ends_at')->first();
    }

    /** unpaid = never had access; active; expired = had access, none now; scheduled = only a future window. */
    public function state(Vendor $vendor): string
    {
        if ($this->current($vendor)) {
            return 'active';
        }
        $all = $vendor->entitlements()->where('status', 'active')->get();
        if ($all->isEmpty()) {
            return 'unpaid';
        }

        return $all->contains(fn ($e) => $e->starts_at->isFuture()) ? 'scheduled' : 'expired';
    }

    /** @return array{listings:int,banners:int} limits of the CURRENT entitlement (0 when none) */
    public function limits(Vendor $vendor): array
    {
        $e = $this->current($vendor);

        return ['listings' => $e?->listing_limit ?? 0, 'banners' => $e?->banner_limit ?? 0];
    }

    /** @return array{listings:int,banners:int} live slots in use. Drafts and pending items consume nothing. */
    public function usage(Vendor $vendor): array
    {
        return [
            'listings' => $vendor->listings()->where('status', 'published')->count(),
            'banners' => $this->liveBanners($vendor)->count(),
        ];
    }

    /** Approved banners that have not ended yet (scheduled ones hold a slot too). */
    public function liveBanners(Vendor $vendor)
    {
        return CatalogBanner::where('vendor_id', $vendor->id)->where('status', 'approved')->where('ends_at', '>', now());
    }

    public function summary(Vendor $vendor): array
    {
        $current = $this->current($vendor);
        $limits = $this->limits($vendor);
        $usage = $this->usage($vendor);

        return [
            'state' => $this->state($vendor),
            'has_renewed' => $vendor->entitlements()->where('status', 'active')->count() > 1,
            'starts_at' => $current?->starts_at?->toIso8601String(),
            'expires_at' => $current?->ends_at?->toIso8601String(),
            'days_left' => $current ? max(0, (int) ceil(now()->floatDiffInDays($current->ends_at, false))) : null,
            'limits' => $limits,
            'usage' => $usage,
            'remaining' => ['listings' => max(0, $limits['listings'] - $usage['listings']), 'banners' => max(0, $limits['banners'] - $usage['banners'])],
        ];
    }

    /**
     * Manual grant (billing permission). A grant starting while another window is still running is
     * chained to start when it ends (early renewal adds time instead of overlapping).
     */
    public function grant(Vendor $vendor, User $actor, array $data): VendorEntitlement
    {
        // Lock the vendor so two grants (or a grant racing a paid order) can't both pass the overlap check.
        return DB::transaction(function () use ($vendor, $actor, $data) {
            Vendor::whereKey($vendor->id)->lockForUpdate()->first();

            return $this->grantLocked($vendor, $actor, $data);
        });
    }

    private function grantLocked(Vendor $vendor, User $actor, array $data): VendorEntitlement
    {
        $latestEnd = $vendor->entitlements()->where('status', 'active')->max('ends_at');
        $start = isset($data['starts_at'])
            ? Carbon::parse($data['starts_at'])->utc()
            : ($latestEnd && Carbon::parse($latestEnd)->isFuture() ? Carbon::parse($latestEnd)->utc() : now()->utc());
        $end = isset($data['ends_at']) ? Carbon::parse($data['ends_at'])->utc() : $start->copy()->addDays($data['days'] ?? config('marketplace.entitlement.days'));

        // An end given on its own can land before the (computed) start; never store an inverted window.
        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['ends_at' => ['The end must be after the start of the access window.']]);
        }

        // Until a replacement policy is agreed, two access windows may never overlap: the plan limits come
        // from a single window, so an overlap would silently ignore one grant's limits.
        $clash = $vendor->entitlements()->where('status', 'active')->where('starts_at', '<', $end)->where('ends_at', '>', $start)->orderByDesc('ends_at')->first();
        if ($clash) {
            throw ValidationException::withMessages(['starts_at' => [
                'This window overlaps an existing access window (until '.$clash->ends_at->utc()->format('j M Y H:i').' UTC). Leave the start empty to extend from its end, or wait until it ends.',
            ]]);
        }

        $e = VendorEntitlement::create([
            'vendor_id' => $vendor->id,
            'starts_at' => $start,
            'ends_at' => $end,
            'status' => 'active',
            'source' => $data['source'] ?? 'manual',
            'listing_limit' => $data['listing_limit'] ?? config('marketplace.entitlement.listing_limit'),
            'banner_limit' => $data['banner_limit'] ?? config('marketplace.entitlement.banner_limit'),
            'reason' => $data['reason'] ?? null,
            'granted_by' => $actor->id,
        ]);

        $this->audit->log('marketplace.entitlement_granted', $actor, $vendor, [
            'entitlement_id' => $e->id, 'starts_at' => $start->toIso8601String(), 'ends_at' => $end->toIso8601String(),
            'listing_limit' => $e->listing_limit, 'banner_limit' => $e->banner_limit, 'reason' => $e->reason, 'source' => $e->source,
        ]);

        return $e;
    }

    /**
     * A window bought through a verified marketplace order. Called inside the fulfilment transaction with the vendor
     * row locked. Early renewal adds the plan's days to the existing expiry; late renewal starts now. Idempotent per
     * order (vendor_entitlements.order_id is unique).
     */
    public function grantFromOrder(Vendor $vendor, User $payer, MarketplaceOrder $order, MarketplacePlan $plan): VendorEntitlement
    {
        $existing = VendorEntitlement::where('order_id', $order->id)->first();
        if ($existing) {
            return $existing;
        }
        $latestEnd = $vendor->entitlements()->where('status', 'active')->max('ends_at');
        [$start, $end] = PurchaseWindow::next($latestEnd, $plan->duration_days);

        $e = VendorEntitlement::create([
            'vendor_id' => $vendor->id, 'starts_at' => $start, 'ends_at' => $end, 'status' => 'active', 'source' => 'purchase',
            'listing_limit' => (int) $plan->listing_limit, 'banner_limit' => (int) $plan->banner_limit,
            'reason' => 'Sandbox purchase '.$order->uuid, 'granted_by' => null, 'order_id' => $order->id,
        ]);
        $this->audit->log('marketplace.entitlement_purchased', $payer, $vendor, [
            'entitlement_id' => $e->id, 'order_id' => $order->id, 'starts_at' => $start->toIso8601String(), 'ends_at' => $end->toIso8601String(),
        ]);

        return $e;
    }
}
