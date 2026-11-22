<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use App\Services\Marketplace\EntitlementService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * Billing staff only. Viewing needs marketplace.billing.view; a manual access grant needs
 * marketplace.billing.grant AND a written reason, and is audited with its dates and limits.
 * Moderators cannot do either.
 */
class EntitlementController extends Controller
{
    use Concerns;

    public function __construct(private EntitlementService $entitlements)
    {
    }

    public function index(Vendor $vendor)
    {
        return ApiResponse::ok([
            'plan' => $this->entitlements->summary($vendor),
            'history' => $vendor->entitlements()->with('grantedBy:id,name')->orderByDesc('starts_at')->get()
                ->map(fn (VendorEntitlement $e) => $this->present($e))->values(),
        ]);
    }

    public function store(Request $request, Vendor $vendor)
    {
        if ($r = $this->conflictOfInterest($request, $vendor)) {
            return $r;
        }
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'days' => ['nullable', 'integer', 'min:1', 'max:366'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'listing_limit' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'banner_limit' => ['nullable', 'integer', 'min:0', 'max:50'],
        ]);
        $data['source'] = 'manual';

        $e = $this->entitlements->grant($vendor, $request->user(), $data);

        return ApiResponse::ok(['entitlement' => $this->present($e->load('grantedBy:id,name')), 'plan' => $this->entitlements->summary($vendor)], message: 'Access granted.', status: 201);
    }

    private function present(VendorEntitlement $e): array
    {
        return [
            'id' => $e->id, 'status' => $e->status, 'source' => $e->source,
            'starts_at' => $e->starts_at->toIso8601String(), 'ends_at' => $e->ends_at->toIso8601String(),
            'listing_limit' => $e->listing_limit, 'banner_limit' => $e->banner_limit,
            'reason' => $e->reason, 'granted_by' => $e->grantedBy?->name,
        ];
    }
}
