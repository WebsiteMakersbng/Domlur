<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Vendor;
use App\Services\Marketplace\PlanTransitionService;
use App\Services\Marketplace\QuotaException;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * "What will pause when my lower plan starts, and what do I keep?" Any member can look; only the owner can choose
 * (the same rule as buying a plan). The choice is advisory input to the server-side run that happens when the window starts.
 */
class PlanTransitionController extends Controller
{
    use Concerns;

    public function __construct(private PlanTransitionService $transitions)
    {
    }

    public function show(Request $request, Vendor $vendor)
    {
        return ApiResponse::ok(['transition' => $this->transitions->preview($vendor)]);
    }

    public function save(Request $request, Vendor $vendor)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if ($r = $this->ownerOnly($request)) {
            return $r;
        }
        $data = $request->validate([
            'listing_ids' => ['present', 'array'], 'listing_ids.*' => ['integer'],
            'banner_ids' => ['present', 'array'], 'banner_ids.*' => ['integer'],
        ]);

        try {
            $this->transitions->saveSelection($vendor, $request->user(), $data['listing_ids'], $data['banner_ids']);
        } catch (QuotaException $e) {
            return $this->quotaError($e);
        }

        return ApiResponse::ok(['transition' => $this->transitions->preview($vendor)], message: 'Your choice is saved. It applies when the new plan starts.');
    }

    public function clear(Request $request, Vendor $vendor)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if ($r = $this->ownerOnly($request)) {
            return $r;
        }
        try {
            $this->transitions->clearSelection($vendor, $request->user());
        } catch (QuotaException $e) {
            return $this->quotaError($e);
        }

        return ApiResponse::ok(['transition' => $this->transitions->preview($vendor)], message: 'Choice cleared. The oldest approved items will be kept.');
    }
}
