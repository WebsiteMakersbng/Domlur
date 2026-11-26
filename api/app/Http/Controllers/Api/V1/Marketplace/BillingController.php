<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\BillingPresenter;
use App\Models\CustomerEntitlement;
use App\Models\MarketplaceOrder;
use App\Models\MarketplacePlan;
use App\Services\Marketplace\Billing\BillingException;
use App\Services\Marketplace\Billing\BillingOrderService;
use App\Services\Marketplace\Billing\CustomerEntitlementService;
use App\Services\Marketplace\Billing\PaymentEventProcessor;
use App\Services\Marketplace\Billing\SandboxGateway;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Customer-facing marketplace billing (sandbox). Nothing here touches rent payments. */
class BillingController extends Controller
{
    public function __construct(private BillingOrderService $orders, private CustomerEntitlementService $access)
    {
    }

    public function plans()
    {
        return ApiResponse::ok(MarketplacePlan::where('is_active', true)->orderBy('audience')->orderBy('id')->get()->map(fn ($p) => BillingPresenter::plan($p))->values());
    }

    public function customer(Request $request)
    {
        $user = $request->user();
        // Null when staff have switched the customer plan off: the pass state and payment history must still load.
        $plan = $this->orders->defaultPlan('customer');
        $latestEnd = CustomerEntitlement::where('user_id', $user->id)->where('status', 'active')->max('ends_at');

        return ApiResponse::ok([
            'plan' => $plan ? BillingPresenter::plan($plan) : null,
            'access' => $this->access->summary($user),
            'renewal' => $plan ? BillingPresenter::renewalPreview($plan, $latestEnd) : null,
            'orders' => MarketplaceOrder::with('plan')->where('user_id', $user->id)->where('audience', 'customer')->latest('id')->limit(10)->get()->map(fn ($o) => BillingPresenter::order($o))->values(),
        ]);
    }

    public function createOrder(Request $request)
    {
        try {
            [$order, $created] = $this->orders->create($request->user(), 'customer', null, $this->idempotencyKey($request));
        } catch (BillingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::ok(BillingPresenter::order($order->load('plan')), message: 'Checkout started. Access is added only after the payment is verified.', status: $created ? 201 : 200);
    }

    public function showOrder(Request $request, MarketplaceOrder $order)
    {
        if ($order->user_id !== $request->user()->id) {
            return ApiResponse::error('not_found', 'Not found.', 404);
        }

        return ApiResponse::ok(BillingPresenter::order($order->load('plan')));
    }

    /**
     * Sandbox only: produce a SIGNED provider event for the caller's own order and push it through the exact path the
     * real webhook uses (signature check, dedupe, amount check, fulfilment). Never marks anything paid directly.
     */
    public function simulate(Request $request, MarketplaceOrder $order, PaymentEventProcessor $processor)
    {
        $secret = config('marketplace.billing.webhook_secret');
        // Defence in depth: the simulator can never run in a production environment, whatever the flag says.
        if (app()->environment('production') || ! config('marketplace.billing.simulator') || ! $secret || config('marketplace.billing.live_checkout') || $order->user_id !== $request->user()->id) {
            return ApiResponse::error('not_found', 'Not found.', 404);
        }
        $data = $request->validate(['outcome' => ['required', 'in:pending,failed,paid']]);

        $body = json_encode([
            'id' => 'evt_sim_'.Str::lower(Str::random(24)), 'type' => 'payment.'.$data['outcome'], 'created_at' => now()->timestamp,
            'data' => array_filter([
                'order_id' => $order->provider_order_id, 'payment_id' => 'sbx_pay_'.Str::lower(Str::random(16)),
                'amount' => $order->amount_paise, 'currency' => $order->currency,
                'failure_code' => $data['outcome'] === 'failed' ? 'sandbox_declined' : null,
            ], fn ($v) => $v !== null),
        ]);
        $result = $processor->ingest($body, SandboxGateway::sign($body, $secret));

        return ApiResponse::ok(['result' => $result['body'], 'order' => BillingPresenter::order($order->fresh('plan'))]);
    }

    private function idempotencyKey(Request $request): ?string
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));

        return $key === '' ? null : substr($key, 0, 80);
    }
}
