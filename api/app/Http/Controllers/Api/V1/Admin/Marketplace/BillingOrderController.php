<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\BillingPresenter;
use App\Models\MarketplaceOrder;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/** Read-only order and payment-event history for staff with marketplace.billing.view. */
class BillingOrderController extends Controller
{
    public function index(Request $request)
    {
        $q = MarketplaceOrder::with(['plan', 'user', 'vendor', 'events'])->latest('id');
        foreach (['status', 'audience'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->input($f));
            }
        }
        $page = $q->paginate(min(50, max(1, $request->integer('per_page', 20))));

        return ApiResponse::ok($page->getCollection()->map(fn ($o) => BillingPresenter::order($o, true))->values(),
            meta: ['page' => $page->currentPage(), 'total' => $page->total(), 'total_pages' => $page->lastPage()]);
    }

    public function show(MarketplaceOrder $order)
    {
        return ApiResponse::ok(BillingPresenter::order($order->load(['plan', 'user', 'vendor', 'events']), true));
    }
}
