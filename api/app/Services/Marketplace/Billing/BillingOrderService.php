<?php

namespace App\Services\Marketplace\Billing;

use App\Models\MarketplaceOrder;
use App\Models\MarketplacePlan;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class BillingOrderService
{
    /** An unpaid order younger than this is reused instead of creating a second one (prevents double checkout). */
    private const REUSE_MINUTES = 60;

    public function __construct(private SandboxGateway $gateway, private AuditLogger $audit)
    {
    }

    /** @param  string|null  $code  a specific active plan of this audience; null = the audience's default (its oldest active plan) */
    public function plan(string $audience, ?string $code = null): MarketplacePlan
    {
        if ($code !== null) {
            // A code the client named must be an ACTIVE plan of THIS audience; anything else is the caller's mistake.
            $plan = MarketplacePlan::where('audience', $audience)->where('is_active', true)->where('code', $code)->first();
            if (! $plan) {
                throw new BillingException('invalid_plan', 'That plan is not available.', 422);
            }

            return $plan;
        }
        $plan = $this->defaultPlan($audience);
        if (! $plan) {
            throw new BillingException('plan_unavailable', 'No plan is available right now.', 503);
        }

        return $plan;
    }

    /** The audience's default plan (its oldest active one), or null when staff have switched every plan off. */
    public function defaultPlan(string $audience): ?MarketplacePlan
    {
        return MarketplacePlan::where('audience', $audience)->where('is_active', true)->orderBy('id')->first();
    }

    /** @return array{0: MarketplaceOrder, 1: bool} the order and whether it was newly created */
    public function create(User $payer, string $audience, ?Vendor $vendor = null, ?string $idempotencyKey = null, ?string $planCode = null): array
    {
        if (config('marketplace.billing.live_checkout')) {
            throw new BillingException('live_checkout_unavailable', 'Live checkout is not available. Only sandbox billing exists.', 503);
        }
        $plan = $this->plan($audience, $planCode);

        try {
            [$order, $created] = DB::transaction(function () use ($payer, $plan, $audience, $vendor, $idempotencyKey) {
                // Serialise checkout per payer: two simultaneous clicks must not both find "no open order" and each create one.
                User::whereKey($payer->id)->lockForUpdate()->first();

                if ($idempotencyKey !== null) {
                    $same = MarketplaceOrder::where('user_id', $payer->id)->where('idempotency_key', $idempotencyKey)->first();
                    if ($same) {
                        if ($same->plan_id !== $plan->id || $same->vendor_id !== $vendor?->id) {
                            throw new BillingException('idempotency_conflict', 'That Idempotency-Key was already used for a different purchase.', 409);
                        }

                        return [$same, false];
                    }
                }

                // Only an open order at the plan's CURRENT price is reused: after a price change the next checkout is a new order.
                $open = MarketplaceOrder::where('user_id', $payer->id)->where('plan_id', $plan->id)->where('vendor_id', $vendor?->id)
                    ->where('amount_paise', $plan->price_paise)->where('currency', $plan->currency)
                    ->whereIn('status', ['created', 'pending'])->where('created_at', '>', now()->subMinutes(self::REUSE_MINUTES))->latest('id')->first();
                if ($open) {
                    return [$open, false];
                }

                $order = MarketplaceOrder::create([
                    'plan_id' => $plan->id, 'audience' => $audience, 'user_id' => $payer->id, 'vendor_id' => $vendor?->id,
                    'amount_paise' => $plan->price_paise, 'currency' => $plan->currency, 'status' => 'created',
                    'provider' => SandboxGateway::PROVIDER, 'idempotency_key' => $idempotencyKey,
                ]);
                $order->update(['provider_order_id' => $this->gateway->createOrder($order)]);

                return [$order, true];
            });
        } catch (UniqueConstraintViolationException) {
            // Backstop: the unique (user_id, idempotency_key) index caught a parallel request that slipped past the lock.
            return [MarketplaceOrder::where('user_id', $payer->id)->where('idempotency_key', $idempotencyKey)->firstOrFail(), false];
        }

        if (! $created) {
            return [$order, false];
        }

        $this->audit->log('marketplace.order_created', $payer, $order, ['plan' => $plan->code, 'amount_paise' => $order->amount_paise, 'vendor_id' => $vendor?->id]);

        return [$order, true];
    }
}
