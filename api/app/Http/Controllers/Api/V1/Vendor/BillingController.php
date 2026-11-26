<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Resources\BillingPresenter;
use App\Models\MarketplaceOrder;
use App\Models\MarketplacePlan;
use App\Models\Vendor;
use App\Services\Marketplace\Billing\BillingException;
use App\Services\Marketplace\Billing\BillingOrderService;
use App\Services\Marketplace\EntitlementService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/** A business's plan and purchases (sandbox). Members can read; only the owner can start a purchase. */
class BillingController extends Controller
{
    use Concerns;

    public function __construct(private BillingOrderService $orders, private EntitlementService $access)
    {
    }

    public function show(Request $request, Vendor $vendor)
    {
        // Null when staff have switched every vendor plan off: the plan state and payment history must still load.
        $plan = $this->orders->defaultPlan('vendor');
        $latestEnd = $vendor->entitlements()->where('status', 'active')->max('ends_at');

        return ApiResponse::ok([
            'plan' => $plan ? BillingPresenter::plan($plan) : null,
            'plans' => MarketplacePlan::where('audience', 'vendor')->where('is_active', true)->orderBy('id')->get()->map(fn ($p) => BillingPresenter::plan($p))->values(),
            'access' => $this->access->summary($vendor),
            'renewal' => $plan ? BillingPresenter::renewalPreview($plan, $latestEnd) : null,
            'orders' => $vendor->orders()->with('plan')->latest('id')->limit(10)->get()->map(fn ($o) => BillingPresenter::order($o))->values(),
        ]);
    }

    public function createOrder(Request $request, Vendor $vendor)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if ($r = $this->ownerOnly($request)) {
            return $r;
        }
        if (! $vendor->isVerified()) {
            return ApiResponse::error('vendor_not_verified', 'Your business must be verified before you can buy a plan.', 409);
        }
        $key = trim((string) $request->header('Idempotency-Key', ''));

        try {
            $code = $request->validate(['plan' => ['nullable', 'string', 'max:40']])['plan'] ?? null;
            [$order, $created] = $this->orders->create($request->user(), 'vendor', $vendor, $key === '' ? null : substr($key, 0, 80), $code);
        } catch (BillingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::ok(BillingPresenter::order($order->load('plan')), message: 'Checkout started. Access is added only after the payment is verified.', status: $created ? 201 : 200);
    }

    public function showOrder(Request $request, Vendor $vendor, MarketplaceOrder $order)
    {
        return ApiResponse::ok(BillingPresenter::order($order->load('plan')));
    }
}
