<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\VendorPresenter;
use App\Models\CatalogListing;
use App\Models\CatalogListingRevision;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\ContactLeakDetector;
use App\Services\Marketplace\EntitlementService;
use App\Services\Marketplace\QuotaException;
use App\Services\Marketplace\QuotaGuard;
use App\Support\ApiResponse;
use App\Support\Catalog\AttributeValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Listing + revision review. approve/reject need marketplace.content.review; stopping live
 * content needs marketplace.content.stop. Billing and support staff have neither.
 */
class ListingReviewController extends Controller
{
    use Concerns;

    public function __construct(private QuotaGuard $quota, private EntitlementService $entitlements, private AuditLogger $audit)
    {
    }

    /** Oldest first. Pending listings and pending revisions of live listings share one queue. */
    public function queue(Request $request)
    {
        $items = collect();

        CatalogListing::with(['vendor', 'category'])->where('status', 'pending')->whereNotNull('vendor_id')->get()->each(function ($l) use ($items) {
            $items->push([
                'kind' => 'listing', 'id' => $l->id, 'title' => $l->title, 'summary' => $l->summary,
                'category' => $l->category?->name, 'submitted_at' => $l->submitted_at?->toIso8601String(),
                'age_hours' => $this->ageHours($l->submitted_at), 'flags' => ContactLeakDetector::scan($l->title, $l->summary, $l->description),
                'vendor' => $this->vendorBrief($l->vendor), 'next_action' => 'Approve or reject',
                'at' => $l->submitted_at,
            ]);
        });

        CatalogListingRevision::with(['listing.vendor', 'listing.category'])->where('status', 'pending')->get()->each(function ($r) use ($items) {
            $d = $r->data;
            $items->push([
                'kind' => 'revision', 'id' => $r->id, 'listing_id' => $r->listing_id, 'title' => $d['title'] ?? $r->listing->title,
                'summary' => $d['summary'] ?? null, 'category' => $r->listing->category?->name,
                'submitted_at' => $r->submitted_at->toIso8601String(), 'age_hours' => $this->ageHours($r->submitted_at),
                'flags' => ContactLeakDetector::scan($d['title'] ?? null, $d['summary'] ?? null, $d['description'] ?? null),
                'vendor' => $this->vendorBrief($r->listing->vendor), 'next_action' => 'Approve or reject the change to a live listing',
                'at' => $r->submitted_at,
            ]);
        });

        return ApiResponse::ok($items->sortBy('at')->map(fn ($i) => collect($i)->except('at')->all())->values());
    }

    public function show(CatalogListing $listing)
    {
        return ApiResponse::ok(VendorPresenter::listing($listing->load(['category', 'revisions', 'vendor']), withFlags: true));
    }

    public function approve(Request $request, CatalogListing $listing)
    {
        if ($r = $this->conflictOfInterest($request, $listing->vendor)) {
            return $r;
        }
        if ($listing->status !== 'pending' || ! $listing->vendor_id) {
            return $this->invalidState("Only a pending vendor listing can be approved (this one is {$listing->status}).");
        }

        try {
            $this->quota->withSlot($listing->vendor, 'listings', function () use ($listing, $request) {
                // Re-read under lock: the vendor may have archived it since the check above.
                $fresh = CatalogListing::whereKey($listing->id)->lockForUpdate()->first();
                if (! $fresh || $fresh->status !== 'pending') {
                    throw new QuotaException('invalid_state', 'That listing is no longer pending.', 409);
                }
                $fresh->update([
                    'status' => 'published', 'published_at' => now(), 'refreshed_at' => now(),
                    'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_reason' => null,
                ]);
            });
        } catch (QuotaException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->extra ?: null);
        }

        $this->audit->log('marketplace.listing_approved', $request->user(), $listing, ['vendor_id' => $listing->vendor_id]);
        $this->notifyMembers($listing->vendor, 'Listing approved', "\"{$listing->title}\" is now live.");

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh('category')));
    }

    public function reject(Request $request, CatalogListing $listing)
    {
        if ($r = $this->conflictOfInterest($request, $listing->vendor)) {
            return $r;
        }
        $reason = $this->reason($request);
        // Conditional update: only a still-pending listing is rejected, even if the vendor changed it meanwhile.
        $changed = CatalogListing::whereKey($listing->id)->where('status', 'pending')
            ->update(['status' => 'rejected', 'review_reason' => $reason, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        if (! $changed) {
            return $this->invalidState('That listing is no longer pending.');
        }
        $listing->refresh();
        $this->audit->log('marketplace.listing_rejected', $request->user(), $listing, ['vendor_id' => $listing->vendor_id, 'reason' => $reason]);
        if ($listing->vendor) {
            $this->notifyMembers($listing->vendor, 'Listing needs changes', "\"{$listing->title}\" was not approved: {$reason}");
        }

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh('category')));
    }

    /** Take LIVE content down (content.stop). The vendor can restore it as a draft and resubmit. */
    public function stop(Request $request, CatalogListing $listing)
    {
        $reason = $this->reason($request);
        $changed = CatalogListing::whereKey($listing->id)->where('status', 'published')
            ->update(['status' => 'archived', 'review_reason' => $reason, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        if (! $changed) {
            return $this->invalidState('Only a published listing can be stopped.');
        }
        $listing->refresh();
        $this->audit->log('marketplace.listing_stopped', $request->user(), $listing, ['vendor_id' => $listing->vendor_id, 'reason' => $reason]);
        if ($listing->vendor) {
            $this->notifyMembers($listing->vendor, 'Listing taken down', "\"{$listing->title}\" was taken down: {$reason}");
        }

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh('category')));
    }

    public function approveRevision(Request $request, CatalogListingRevision $revision)
    {
        $listing = $revision->listing;
        if ($r = $this->conflictOfInterest($request, $listing->vendor)) {
            return $r;
        }

        $ok = DB::transaction(function () use ($revision, $listing, $request) {
            // Re-read both rows under lock so an archive or a withdrawn revision cannot be overwritten.
            $live = CatalogListing::whereKey($listing->id)->lockForUpdate()->first();
            $rev = CatalogListingRevision::whereKey($revision->id)->lockForUpdate()->first();
            if (! $live || ! $rev || $rev->status !== 'pending' || $live->status !== 'published') {
                return false;
            }
            $d = $rev->data;
            $live->update([
                'title' => $d['title'] ?? $live->title,
                'summary' => $d['summary'] ?? $live->summary,
                'description' => $d['description'] ?? $live->description,
                'locality_id' => $d['locality_id'] ?? $live->locality_id,
                // Re-validated against today's field definitions in case staff changed them meanwhile.
                'attributes' => AttributeValidator::clean($live->category, $d['attributes'] ?? []),
                'refreshed_at' => now(),
            ]);
            $rev->update(['status' => 'approved', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

            return true;
        });
        if (! $ok) {
            return $this->invalidState('That change is no longer pending or its listing is not live.');
        }

        $listing->refresh();
        $this->audit->log('marketplace.revision_approved', $request->user(), $listing, ['revision_id' => $revision->id, 'vendor_id' => $listing->vendor_id]);
        $this->notifyMembers($listing->vendor, 'Change approved', "Your change to \"{$listing->title}\" is live.");

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh('category')));
    }

    public function rejectRevision(Request $request, CatalogListingRevision $revision)
    {
        if ($r = $this->conflictOfInterest($request, $revision->listing->vendor)) {
            return $r;
        }
        $reason = $this->reason($request);
        $changed = CatalogListingRevision::whereKey($revision->id)->where('status', 'pending')
            ->update(['status' => 'rejected', 'review_reason' => $reason, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        if (! $changed) {
            return $this->invalidState('That change is no longer pending.');
        }
        $this->audit->log('marketplace.revision_rejected', $request->user(), $revision->listing, ['revision_id' => $revision->id, 'reason' => $reason]);
        $this->notifyMembers($revision->listing->vendor, 'Change not approved', "Your change to \"{$revision->listing->title}\" was not approved: {$reason}");

        return ApiResponse::ok(['id' => $revision->id, 'status' => 'rejected']);
    }

    private function vendorBrief($vendor): ?array
    {
        return $vendor ? ['id' => $vendor->id, 'name' => $vendor->name, 'status' => $vendor->status, 'plan_state' => $this->entitlements->state($vendor)] : null;
    }
}
