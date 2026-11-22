<?php

namespace App\Services\Marketplace\Billing;

use App\Models\CatalogListing;
use App\Models\CustomerContactReveal;
use App\Models\CustomerEntitlement;
use App\Models\MarketplaceOrder;
use App\Models\MarketplacePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The customer-side counterpart of EntitlementService: plan windows and the per-window distinct-reveal allowance. */
class CustomerEntitlementService
{
    public function current(User $user): ?CustomerEntitlement
    {
        return CustomerEntitlement::where('user_id', $user->id)->active()->orderByDesc('ends_at')->first();
    }

    /** unpaid = never had access; active; expired = had access, none now; scheduled = only a future window. */
    public function state(User $user): string
    {
        if ($this->current($user)) {
            return 'active';
        }
        $all = CustomerEntitlement::where('user_id', $user->id)->where('status', 'active')->get();
        if ($all->isEmpty()) {
            return 'unpaid';
        }

        return $all->contains(fn ($e) => $e->starts_at->isFuture()) ? 'scheduled' : 'expired';
    }

    public function summary(User $user): array
    {
        $current = $this->current($user);
        $used = $current ? $current->reveals()->count() : 0;
        $limit = $current?->reveal_limit ?? 0;

        return [
            'state' => $this->state($user),
            'starts_at' => $current?->starts_at?->toIso8601String(),
            'expires_at' => $current?->ends_at?->toIso8601String(),
            'days_left' => $current ? max(0, (int) ceil(now()->floatDiffInDays($current->ends_at, false))) : null,
            'reveals' => ['limit' => $limit, 'used' => $used, 'remaining' => max(0, $limit - $used)],
        ];
    }

    /** Called inside the fulfilment transaction with the user row locked. Idempotent per order via the unique order_id. */
    public function grantFromOrder(User $user, MarketplaceOrder $order, MarketplacePlan $plan): CustomerEntitlement
    {
        $existing = CustomerEntitlement::where('order_id', $order->id)->first();
        if ($existing) {
            return $existing;
        }
        $latestEnd = CustomerEntitlement::where('user_id', $user->id)->where('status', 'active')->max('ends_at');
        [$start, $end] = PurchaseWindow::next($latestEnd, $plan->duration_days);

        return CustomerEntitlement::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'order_id' => $order->id, 'starts_at' => $start, 'ends_at' => $end,
            'status' => 'active', 'source' => 'purchase', 'reveal_limit' => (int) $plan->reveal_limit,
        ]);
    }

    /**
     * Spend one distinct reveal of the CURRENT window. Revealing the same listing again in the same window is free.
     * Slice 4's reveal endpoint calls this before it returns any contact detail.
     *
     * @return array{limit:int,used:int,remaining:int,charged:bool}
     *
     * @throws BillingException plan_required (402) | reveal_quota_exceeded (402)
     */
    public function consumeReveal(User $user, CatalogListing $listing): array
    {
        return DB::transaction(function () use ($user, $listing) {
            // Lock the window row so two simultaneous reveals cannot both take the last slot.
            $window = CustomerEntitlement::where('user_id', $user->id)->active()->orderByDesc('ends_at')->lockForUpdate()->first();
            if (! $window) {
                throw new BillingException('plan_required', 'You need an active customer plan to reveal contact details.', 402);
            }
            $already = CustomerContactReveal::where('customer_entitlement_id', $window->id)->where('catalog_listing_id', $listing->id)->exists();
            $used = CustomerContactReveal::where('customer_entitlement_id', $window->id)->count();
            if ($already) {
                return ['limit' => $window->reveal_limit, 'used' => $used, 'remaining' => max(0, $window->reveal_limit - $used), 'charged' => false];
            }
            if ($used >= $window->reveal_limit) {
                throw new BillingException('reveal_quota_exceeded', "You have used all {$window->reveal_limit} contact reveals in this plan period.", 402,
                    ['quota' => ['limit' => $window->reveal_limit, 'used' => $used, 'expires_at' => $window->ends_at->toIso8601String()]]);
            }
            CustomerContactReveal::create(['customer_entitlement_id' => $window->id, 'user_id' => $user->id, 'catalog_listing_id' => $listing->id, 'revealed_at' => now()]);
            $used++;

            return ['limit' => $window->reveal_limit, 'used' => $used, 'remaining' => max(0, $window->reveal_limit - $used), 'charged' => true];
        });
    }

    /** Read-only: has this listing already been unlocked in the CURRENT window? Never charges. Null when there is no active pass. */
    public function alreadyRevealed(User $user, CatalogListing $listing): ?bool
    {
        $window = $this->current($user);
        if (! $window) {
            return null;
        }

        return CustomerContactReveal::where('customer_entitlement_id', $window->id)->where('catalog_listing_id', $listing->id)->exists();
    }
}
