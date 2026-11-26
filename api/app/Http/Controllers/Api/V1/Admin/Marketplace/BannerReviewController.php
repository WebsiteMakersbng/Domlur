<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\VendorPresenter;
use App\Models\CatalogBanner;
use App\Models\CatalogBannerRevision;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\ContactLeakDetector;
use App\Services\Marketplace\EntitlementService;
use App\Services\Marketplace\QuotaException;
use App\Services\Marketplace\QuotaGuard;
use App\Support\ApiResponse;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Banner review (content.review) and campaign stop (content.stop). */
class BannerReviewController extends Controller
{
    use Concerns;

    public function __construct(private QuotaGuard $quota, private EntitlementService $entitlements, private AuditLogger $audit) {}

    public function queue(Request $request)
    {
        $status = $request->input('status', 'pending');
        $banners = CatalogBanner::with('vendor')->where('status', $status)->orderBy('submitted_at')->get();

        $items = $banners->map(fn (CatalogBanner $b) => ['at' => $b->submitted_at] + VendorPresenter::banner($b, "/admin/marketplace/banners/{$b->id}/image", withFlags: true) + [
            'kind' => 'banner',
            'vendor' => $b->vendor ? ['id' => $b->vendor->id, 'name' => $b->vendor->name, 'status' => $b->vendor->status, 'plan_state' => $this->entitlements->state($b->vendor)] : null,
            'age_hours' => $this->ageHours($b->submitted_at),
            'slot_conflicts' => $this->conflicts($b)->pluck('id'),
            'next_action' => $b->status === 'pending' ? 'Approve or reject' : null,
        ]);

        // Edits to LIVE banners wait here too, shown as the new values with the id of the revision (not of the banner).
        if ($status === 'pending') {
            CatalogBannerRevision::with('banner.vendor')->where('status', 'pending')->get()->each(function (CatalogBannerRevision $r) use ($items) {
                $b = $r->banner;
                $items->push(['at' => $r->submitted_at, 'kind' => 'revision', 'id' => $r->id, 'banner_id' => $b->id,
                    'title' => $r->title, 'alt_text' => $r->alt_text, 'target_url' => $r->target_url, 'placement' => $b->placement,
                    'starts_at' => $r->starts_at->toIso8601String(), 'ends_at' => $r->ends_at->toIso8601String(), 'status' => 'pending',
                    'review_reason' => null, 'submitted_at' => $r->submitted_at->toIso8601String(),
                    'image_url' => "/admin/marketplace/banner-revisions/{$r->id}/image",
                    'flags' => ContactLeakDetector::scan($r->title, $r->alt_text),
                    'vendor' => $b->vendor ? ['id' => $b->vendor->id, 'name' => $b->vendor->name, 'status' => $b->vendor->status, 'plan_state' => $this->entitlements->state($b->vendor)] : null,
                    'age_hours' => $this->ageHours($r->submitted_at),
                    'slot_conflicts' => CatalogBanner::placementConflicts($b->placement, $r->starts_at, $r->ends_at, $b->id)->pluck('id'),
                    'next_action' => 'Approve or reject the change to a live banner',
                    'current' => ['title' => $b->title, 'alt_text' => $b->alt_text, 'target_url' => $b->target_url, 'starts_at' => $b->starts_at->toIso8601String(), 'ends_at' => $b->ends_at->toIso8601String(), 'image_url' => "/admin/marketplace/banners/{$b->id}/image", 'replaces_artwork' => (bool) $r->image_path],
                ]);
            });
        }

        return ApiResponse::ok($items->sortBy('at')->map(fn ($i) => collect($i)->except('at')->all())->values());
    }

    public function approveRevision(Request $request, CatalogBannerRevision $revision)
    {
        $banner = $revision->banner;
        if ($r = $this->conflictOfInterest($request, $banner->vendor)) {
            return $r;
        }
        if ($revision->status !== 'pending') {
            return $this->invalidState('That change is no longer pending.');
        }

        // Same placement-wide lock and conflict rule as a new banner (the rule spans vendors).
        try {
            $lock = Cache::lock('marketplace:banner-placement:'.$banner->placement, 15);
            $lock->block((int) config('marketplace.banners.approval_lock_wait', 10));
        } catch (LockTimeoutException) {
            return ApiResponse::error('busy', 'Another banner approval is in progress. Please try again in a moment.', 503);
        }

        $oldImage = null;
        try {
            $error = DB::transaction(function () use ($revision, $banner, $request, &$oldImage) {
                $live = CatalogBanner::whereKey($banner->id)->lockForUpdate()->first();
                $rev = CatalogBannerRevision::whereKey($revision->id)->lockForUpdate()->first();
                if (! $rev || $rev->status !== 'pending' || ! $live || $live->status !== 'approved') {
                    return ['invalid_state', 'That change is no longer pending or its banner is not live.', 409, null];
                }
                if ($rev->ends_at->isPast()) {
                    return ['schedule_ended', 'This change\'s schedule has already ended.', 422, null];
                }
                $conflicts = CatalogBanner::placementConflicts($live->placement, $rev->starts_at, $rev->ends_at, $live->id);
                if ($conflicts->isNotEmpty()) {
                    return ['banner_slot_conflict', 'Another approved banner already holds this placement for part of that schedule. Stop it or ask the vendor to change the dates.', 409, ['conflicts' => $conflicts->pluck('id')]];
                }
                $apply = ['title' => $rev->title, 'alt_text' => $rev->alt_text, 'target_url' => $rev->target_url, 'starts_at' => $rev->starts_at, 'ends_at' => $rev->ends_at,
                    'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_reason' => null];
                if ($rev->image_path) {
                    $oldImage = $live->image_path;
                    $apply += ['image_path' => $rev->image_path, 'image_mime' => $rev->image_mime];
                }
                $live->update($apply);
                $rev->update(['status' => 'approved', 'pending_for' => null, 'image_path' => null, 'image_mime' => null, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

                return null;
            });
        } finally {
            $lock->release();
        }
        if ($error) {
            return ApiResponse::error($error[0], $error[1], $error[2], $error[3]);
        }
        $oldImage && Storage::disk('local')->delete($oldImage);

        $this->audit->log('marketplace.banner_revision_approved', $request->user(), $banner, ['revision_id' => $revision->id, 'vendor_id' => $banner->vendor_id]);
        $this->notifyMembers($banner->vendor, 'Banner change approved', "Your change to \"{$revision->title}\" is live.");

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh(), "/admin/marketplace/banners/{$banner->id}/image"));
    }

    public function rejectRevision(Request $request, CatalogBannerRevision $revision)
    {
        $banner = $revision->banner;
        if ($r = $this->conflictOfInterest($request, $banner->vendor)) {
            return $r;
        }
        $reason = $this->reason($request);
        // Conditional update: only a still-pending revision is rejected. The artwork stays (private) so the vendor can correct and resubmit.
        $changed = CatalogBannerRevision::whereKey($revision->id)->where('status', 'pending')
            ->update(['status' => 'rejected', 'pending_for' => null, 'review_reason' => $reason, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        if (! $changed) {
            return $this->invalidState('That change is no longer pending.');
        }
        $this->audit->log('marketplace.banner_revision_rejected', $request->user(), $banner, ['revision_id' => $revision->id, 'vendor_id' => $banner->vendor_id, 'reason' => $reason]);
        $this->notifyMembers($banner->vendor, 'Banner change not approved', "Your change to \"{$revision->title}\" was not approved: {$reason}");

        return ApiResponse::ok(['id' => $revision->id, 'status' => 'rejected']);
    }

    public function revisionImage(CatalogBannerRevision $revision)
    {
        abort_unless($revision->image_path, 404);

        return Storage::disk('local')->response($revision->image_path, null, [
            'Content-Type' => $revision->image_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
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
                $fresh->update(['status' => 'approved', 'review_reason' => null, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'approved_at' => now()]);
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
        $banner->revisions()->where('status', 'pending')->get()->each(function (CatalogBannerRevision $r) {
            $r->image_path && Storage::disk('local')->delete($r->image_path);
            $r->update(['status' => 'withdrawn', 'pending_for' => null, 'image_path' => null, 'image_mime' => null, 'review_reason' => 'Campaign stopped.']);
        });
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
        return CatalogBanner::placementConflicts($b->placement, $b->starts_at, $b->ends_at, $b->id);
    }
}
