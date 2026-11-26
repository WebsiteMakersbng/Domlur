<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\BillingPresenter;
use App\Models\MarketplaceOrder;
use App\Models\MarketplacePlan;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Plan catalogue management (marketplace.plans.manage, super admin only). Public and vendor pricing pages read
 * active plans straight from this table. Every purchase snapshots its price and limits into the order and the
 * entitlement it creates, so editing a plan only affects future purchases. Plans with orders are deactivated, not deleted.
 */
class PlanController extends Controller
{
    use Concerns;

    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request)
    {
        $q = MarketplacePlan::query()->orderBy('audience')->orderBy('id');
        if ($request->filled('audience')) {
            $q->where('audience', $request->string('audience'));
        }
        $counts = MarketplaceOrder::selectRaw('plan_id, count(*) c')->groupBy('plan_id')->pluck('c', 'plan_id');

        return ApiResponse::ok($q->get()->map(fn (MarketplacePlan $p) => $this->present($p, (int) ($counts[$p->id] ?? 0)))->values());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, null);
        $plan = MarketplacePlan::create($data + ['currency' => 'INR']);
        $this->audit->log('marketplace.plan_created', $request->user(), $plan, $this->snapshot($plan));

        return ApiResponse::ok($this->present($plan, 0), message: 'Plan created.', status: 201);
    }

    public function update(Request $request, MarketplacePlan $plan)
    {
        $data = $this->validated($request, $plan);
        $before = $this->snapshot($plan);
        if (($data['is_active'] ?? true) === false && $plan->is_active && $this->lastActive($plan)) {
            return $this->invalidState("This is the only active {$plan->audience} plan. Activate another one first, or buyers will have nothing to purchase.");
        }
        $plan->fill($data);
        $dirty = array_keys($plan->getDirty());
        if ($dirty) {
            $plan->save();
            $this->audit->log('marketplace.plan_updated', $request->user(), $plan, ['fields' => $dirty, 'before' => array_intersect_key($before, array_flip($dirty)), 'after' => array_intersect_key($this->snapshot($plan), array_flip($dirty))]);
        }

        return ApiResponse::ok($this->present($plan->fresh(), MarketplaceOrder::where('plan_id', $plan->id)->count()));
    }

    public function destroy(Request $request, MarketplacePlan $plan)
    {
        if (MarketplaceOrder::where('plan_id', $plan->id)->exists()) {
            return ApiResponse::error('has_history', 'This plan has been purchased, so it cannot be deleted. Deactivate it to hide it from buyers.', 409);
        }
        if ($plan->is_active && $this->lastActive($plan)) {
            return $this->invalidState("This is the only active {$plan->audience} plan. Activate another one first.");
        }
        $this->audit->log('marketplace.plan_deleted', $request->user(), $plan, $this->snapshot($plan));
        $plan->delete();

        return ApiResponse::ok(['code' => $plan->code, 'deleted' => true]);
    }

    private function lastActive(MarketplacePlan $plan): bool
    {
        return ! MarketplacePlan::where('audience', $plan->audience)->where('is_active', true)->where('id', '!=', $plan->id)->exists();
    }

    private function validated(Request $request, ?MarketplacePlan $plan): array
    {
        $create = $plan === null;
        $audience = $create ? $request->input('audience') : $plan->audience;
        $rules = [
            'name' => [$create ? 'required' : 'sometimes', 'string', 'min:3', 'max:120'],
            'duration_days' => [$create ? 'required' : 'sometimes', 'integer', 'min:1', 'max:3650'],
            // Integer paise. Minimum 100 (one rupee): the payment gateway rejects smaller amounts.
            'price_paise' => [$create ? 'required' : 'sometimes', 'integer', 'min:100', 'max:100000000'],
            'is_active' => ['sometimes', 'boolean'],
            'reveal_limit' => [$audience === 'customer' ? ($create ? 'required' : 'sometimes') : 'prohibited', 'integer', 'min:1', 'max:100000'],
            'listing_limit' => [$audience === 'vendor' ? ($create ? 'required' : 'sometimes') : 'prohibited', 'integer', 'min:0', 'max:1000'],
            'banner_limit' => [$audience === 'vendor' ? ($create ? 'required' : 'sometimes') : 'prohibited', 'integer', 'min:0', 'max:50'],
        ];
        if ($create) {
            $rules['code'] = ['required', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique('marketplace_plans', 'code')];
            $rules['audience'] = ['required', 'in:customer,vendor'];
        } else {
            // The code and audience are referenced by orders and checkout links; they never change.
            $rules['code'] = ['prohibited'];
            $rules['audience'] = ['prohibited'];
        }

        return $request->validate($rules);
    }

    private function snapshot(MarketplacePlan $p): array
    {
        return $p->only(['code', 'audience', 'name', 'duration_days', 'price_paise', 'reveal_limit', 'listing_limit', 'banner_limit', 'is_active']);
    }

    private function present(MarketplacePlan $p, int $orders): array
    {
        return BillingPresenter::plan($p) + ['id' => $p->id, 'is_active' => $p->is_active, 'orders_count' => $orders, 'can_delete' => $orders === 0];
    }
}
