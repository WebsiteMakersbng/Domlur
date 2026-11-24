<?php

namespace App\Http\Middleware;

use App\Models\Vendor;
use App\Services\Marketplace\PlanTransitionService;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;

/**
 * Business isolation. Resolves {vendor} ONLY from the authenticated user's memberships:
 * a business the user does not belong to is a 404 (not 403), so its existence is not even
 * confirmed. Child records ({listing}, {banner}) are scoped to this vendor by route
 * scoped-bindings, so another vendor's record id is a 404 as well.
 */
class EnsureVendorMember
{
    public function handle(Request $request, Closure $next)
    {
        $param = $request->route('vendor');
        $id = $param instanceof Vendor ? $param->id : $param;

        $vendor = $request->user()?->vendors()->where('vendors.id', $id)->first();
        if (! $vendor) {
            return ApiResponse::error('not_found', 'Not found.', 404);
        }

        // A plan window that has started applies its (possibly lower) limits before anything is read or changed.
        app(PlanTransitionService::class)->applyDueFor($vendor);

        $request->route()->setParameter('vendor', $vendor);
        $request->attributes->set('vendor_role', $vendor->pivot->role);

        return $next($request);
    }
}
