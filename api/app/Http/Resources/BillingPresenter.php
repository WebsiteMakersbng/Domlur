<?php

namespace App\Http\Resources;

use App\Models\MarketplaceOrder;
use App\Models\MarketplacePlan;
use App\Services\Marketplace\Billing\PurchaseWindow;

/** Response shapes for marketplace billing. Amounts are integer paise plus a display rupee string; never floats. */
class BillingPresenter
{
    public static function money(int $paise, string $currency = 'INR'): string
    {
        return ($currency === 'INR' ? '₹' : $currency.' ').number_format($paise / 100, 2);
    }

    public static function plan(MarketplacePlan $p): array
    {
        return [
            'code' => $p->code, 'audience' => $p->audience, 'name' => $p->name, 'duration_days' => $p->duration_days,
            'price_paise' => $p->price_paise, 'price' => self::money($p->price_paise, $p->currency), 'currency' => $p->currency,
            'allowances' => $p->audience === 'customer'
                ? ['contact_reveals' => $p->reveal_limit]
                : ['active_listings' => $p->listing_limit, 'active_banners' => $p->banner_limit],
            'sandbox' => true,
        ];
    }

    public static function order(MarketplaceOrder $o, bool $withStaffDetail = false): array
    {
        $out = [
            'id' => $o->uuid, 'audience' => $o->audience, 'status' => $o->status, 'plan' => $o->plan?->code,
            'amount_paise' => $o->amount_paise, 'amount' => self::money($o->amount_paise, $o->currency), 'currency' => $o->currency,
            'provider' => $o->provider, 'provider_order_id' => $o->provider_order_id, 'failure_code' => $o->failure_code,
            'paid_at' => $o->paid_at?->toIso8601String(), 'access_granted' => $o->fulfilled_at !== null, 'created_at' => $o->created_at?->toIso8601String(),
            'sandbox' => true,
        ];
        if ($withStaffDetail) {
            $out += [
                'payer' => $o->user ? ['id' => $o->user->id, 'name' => $o->user->name] : null,
                'vendor' => $o->vendor ? ['id' => $o->vendor->id, 'name' => $o->vendor->name] : null,
                'provider_payment_id' => $o->provider_payment_id,
                'events' => $o->events->map(fn ($e) => ['event_id' => $e->event_id, 'type' => $e->type, 'status' => $e->status, 'outcome' => $e->outcome, 'received_at' => $e->received_at?->toIso8601String()])->values(),
            ];
        }

        return $out;
    }

    /** What buying now would do: extend the running window (early renewal) or start a new one (late / first purchase). */
    public static function renewalPreview(MarketplacePlan $plan, mixed $latestEnd): array
    {
        [$start, $end] = PurchaseWindow::next($latestEnd, $plan->duration_days);

        return [
            'extends_existing_expiry' => $latestEnd !== null && $start->gt(now()->addSeconds(5)),
            'new_window_starts_at' => $start->toIso8601String(),
            'new_expires_at' => $end->toIso8601String(),
        ];
    }
}
