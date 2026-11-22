<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\VendorPresenter;
use App\Models\CatalogBanner;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\EntitlementService;
use App\Services\Marketplace\QuotaException;
use App\Services\Marketplace\QuotaGuard;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** Banner review (content.review) and campaign stop (content.stop). */
class BannerReviewController extends Controller
{
    use Concerns;

    public function __construct(private QuotaGuard $quota, private EntitlementService $entitlements, private AuditLogger $audit)
    {
    }

    public function queue(Request $request)
    {
        $status = $request->input('status', 'pending');
        $banners = CatalogBanner::with('vendor')->where('status', $status)->orderBy('submitted_at')->get();

        return ApiResponse::ok($banners->map(fn (CatalogBanner $b) => VendorPresenter::banner($b, "/admin/marketplace/banners/{$b->id}/image", withFlags: true) + [
            'vendor' => $b->vendor ? ['id' => $b->vendor->id, 'name' => $b->vendor->name, 'status' => $b->vendor->status, 'plan_state' => $this->entitlements->state($b->vendor)] : null,
            'age_hours' => $this->ageHours($b->submitted_at),
            'slot_conflicts' => $this->conflicts($b)->pluck('id'),
            'next_action' => $b->status === 'pending' ? 'Approve or reject' : null,
        ])->values());
    }

    public function approve(Request $request, CatalogBanner $banner)
    {
        if ($r = $this->conflictOfInterest($request, $banner->vendor)) {
            return $r;
        }
        if ($banner->status !== 'pending') {
            return $this->invalidState("Only a pending banner can be approved (this one is {$banner->status}).");
        }
        if ($banner->ends_at->isPast()) {
            return ApiResponse::error('schedule_ended', 'This banner\'s schedule has already ended.', 422);
        }

        // The one-banner-per-placement rule spans vendors, so the per-vendor quota lock is not enough:
        // serialise every approval for this placement. The lock is taken BEFORE the transaction starts so
        // the next approver's transaction sees this one's committed result.
        try {
            $lock = Cache::lock('marketplace:banner-placement:'.$banner->placement, 15);
            $lock->block((int) config('marketplace.banners.approval_lock_wait', 10));
        } catch (LockTimeoutException) {
            return ApiResponse::error('busy', 'Another banner approval is in progress. Please try again in a moment.', 503);
        }

        try {
            $this->quota->withSlot($banner->vendor, 'banners', function () use ($banner, $request) {
                $fresh = CatalogBanner::whereKey($banner->id)->lockForUpdate()->first();
                if (! $fresh || $fresh->status !== 'pending') {
                    throw new QuotaException('invalid_state', 'That banner is no longer pending.', 409);
                }
                $conflicts = $this->conflicts($fresh);
                if ($conflicts->isNotEmpty()) {
                    throw new QuotaException('banner_slot_conflict', 'Another approved banner already holds this placement for part of that schedule. Stop it or ask the vendor to change the dates.', 409, ['conflicts' => $conflicts->pluck('id')]);
                }
                $fresh->update(['status' => 'approved', 'review_reason' => null, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
            });
        } catch (QuotaException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->extra ?: null);
        } finally {
            $lock->release();
        }

        $this->audit->log('marketplace.banner_approved', $request->user(), $banner, ['vendor_id' => $banner->vendor_id]);
        $this->notifyMembers($banner->vendor, 'Banner approved', "\"{$banner->title}\" is approved and will run on its scheduled dates.");

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh(), "/admin/marketplace/banners/{$banner->id}/image"));
    }

    public function reject(Request $request, CatalogBanner $banner)
    {
        if ($r = $this->conflictOfInterest($request, $banner->vendor)) {
            return $r;
        }
        $reason = $this->reason($request);
        $changed = CatalogBanner::whereKey($banner->id)->where('status', 'pending')
            ->update(['status' => 'rejected', 'review_reason' => $reason, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        if (! $changed) {
            return $this->invalidState('That banner is no longer pending.');
        }
        $banner->refresh();
        $this->audit->log('marketplace.banner_rejected', $request->user(), $banner, ['vendor_id' => $banner->vendor_id, 'reason' => $reason]);
        $this->notifyMembers($banner->vendor, 'Banner not approved', "\"{$banner->title}\" was not approved: {$reason}");

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh(), "/admin/marketplace/banners/{$banner->id}/image"));
    }

    /** Stop a running or approved campaign (content.stop). */
    public function stop(Request $request, CatalogBanner $banner)
    {
        $reason = $this->reason($request);
        $changed = CatalogBanner::whereKey($banner->id)->whereIn('status', ['approved', 'pending'])
            ->update(['status' => 'stopped', 'review_reason' => $reason, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        if (! $changed) {
            return $this->invalidState('Only an approved or pending banner can be stopped.');
        }
        $banner->refresh();
        $this->audit->log('marketplace.banner_stopped', $request->user(), $banner, ['vendor_id' => $banner->vendor_id, 'reason' => $reason]);
        $this->notifyMembers($banner->vendor, 'Banner stopped', "\"{$banner->title}\" was stopped: {$reason}");

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh(), "/admin/marketplace/banners/{$banner->id}/image"));
    }

    public function image(CatalogBanner $banner)
    {
        return Storage::disk('local')->response($banner->image_path, null, [
            'Content-Type' => $banner->image_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Other approved banners in the same placement whose schedule overlaps this one. */
    private function conflicts(CatalogBanner $b)
    {
        return CatalogBanner::where('placement', $b->placement)->where('status', 'approved')->where('id', '!=', $b->id)
            ->where('starts_at', '<', $b->ends_at)->where('ends_at', '>', $b->starts_at)->get(['id']);
    }
}
