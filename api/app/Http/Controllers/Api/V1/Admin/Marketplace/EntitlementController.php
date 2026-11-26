<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use App\Services\Audit\AuditLogger;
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

    public function __construct(private EntitlementService $entitlements, private AuditLogger $audit) {}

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

    /** Switch off a manual grant (billing.grant). Paid windows are left alone: ending them is a refund decision, not a toggle. */
    public function revoke(Request $request, Vendor $vendor, VendorEntitlement $entitlement)
    {
        if ($entitlement->vendor_id !== $vendor->id) {
            abort(404);
        }
        if ($r = $this->conflictOfInterest($request, $vendor)) {
            return $r;
        }
        $reason = $this->reason($request);
        if ($entitlement->source === 'purchase' || $entitlement->order_id) {
            return $this->invalidState('Access bought through a paid order cannot be switched off here.');
        }
        if ($entitlement->status !== 'active') {
            return $this->invalidState("This access window is already {$entitlement->status}.");
        }
        $entitlement->update(['status' => 'revoked', 'reason' => trim(($entitlement->reason ? $entitlement->reason.' | ' : '').'Revoked: '.$reason)]);
        $this->audit->log('marketplace.entitlement_revoked', $request->user(), $vendor, ['entitlement_id' => $entitlement->id, 'reason' => $reason]);
        $this->notifyMembers($vendor, 'Plan access ended', "Your plan access was switched off by staff: {$reason}");

        return ApiResponse::ok(['entitlement' => $this->present($entitlement->load('grantedBy:id,name')), 'plan' => $this->entitlements->summary($vendor)], message: 'Access switched off.');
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
