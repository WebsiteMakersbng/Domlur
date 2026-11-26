<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\BillingPresenter;
use App\Models\MarketplaceOrder;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Read-only order and payment-event history for staff with marketplace.billing.view. */
class BillingOrderController extends Controller
{
    public function index(Request $request)
    {
        $q = MarketplaceOrder::with(['plan', 'user', 'vendor', 'events'])->latest('id');
        $request->validate([
            'status' => ['nullable', 'string', 'max:30'], 'audience' => ['nullable', 'in:customer,vendor'], 'plan' => ['nullable', 'string', 'max:40'],
            'vendor_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        foreach (['status', 'audience', 'vendor_id'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->input($f));
            }
        }
        if ($request->filled('plan')) {
            $q->whereHas('plan', fn ($p) => $p->where('code', $request->string('plan')));
        }
        if ($request->filled('from')) {
            $q->where('created_at', '>=', Carbon::parse($request->input('from'))->startOfDay());
        }
        if ($request->filled('to')) {
            $q->where('created_at', '<=', Carbon::parse($request->input('to'))->endOfDay());
        }
        if ($request->filled('q')) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($request->string('q'))).'%';
            $q->where(fn ($w) => $w->whereRaw("uuid LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("provider_order_id LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("provider_payment_id LIKE ? ESCAPE '!'", [$like])
                ->orWhereHas('vendor', fn ($v) => $v->whereRaw("name LIKE ? ESCAPE '!'", [$like]))
                ->orWhereHas('user', fn ($u) => $u->whereRaw("name LIKE ? ESCAPE '!'", [$like])->orWhereRaw("email LIKE ? ESCAPE '!'", [$like])));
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
