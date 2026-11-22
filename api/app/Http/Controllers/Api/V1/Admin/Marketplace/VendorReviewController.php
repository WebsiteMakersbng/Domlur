<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\VendorPresenter;
use App\Models\CatalogBanner;
use App\Models\CatalogListing;
use App\Models\Vendor;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\ContactLeakDetector;
use App\Services\Marketplace\EntitlementService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * Vendor verification (marketplace.vendors.review) and suspension (marketplace.vendors.suspend).
 * The private business contact is only included for holders of vendors.review; support and
 * billing staff can see a vendor but never its contact.
 */
class VendorReviewController extends Controller
{
    use Concerns;

    public function __construct(private EntitlementService $entitlements, private AuditLogger $audit)
    {
    }

    public function index(Request $request)
    {
        $q = Vendor::query()->with(['category', 'locality']);
        if ($request->filled('status')) {
            $q->where('status', $request->string('status'));
        }
        if ($request->filled('q')) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($request->string('q'))).'%';
            $q->whereRaw("name LIKE ? ESCAPE '!'", [$like]);
        }
        // Oldest waiting first: the queue is worked in submission order.
        $q->orderByRaw('COALESCE(submitted_at, created_at) ASC');

        $page = $q->paginate(min((int) $request->input('per_page', 25), 100));

        return ApiResponse::ok($page->getCollection()->map(fn (Vendor $v) => VendorPresenter::vendor($v) + [
            'age_hours' => $this->ageHours($v->submitted_at ?? $v->created_at),
            'plan_state' => $this->entitlements->state($v),
            'next_action' => match ($v->status) {
                Vendor::SUBMITTED => 'Verify or reject',
                Vendor::VERIFIED => $v->pending_profile ? 'Review the name or description change' : null,
                Vendor::DRAFT => 'Waiting for the vendor to submit',
                Vendor::REJECTED => 'Waiting for the vendor to resubmit',
                Vendor::SUSPENDED => 'Review the suspension',
                default => null,
            },
        ])->values(), meta: ['total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]);
    }

    public function show(Request $request, Vendor $vendor)
    {
        $vendor->load(['category', 'locality', 'contact']);
        $user = $request->user();

        return ApiResponse::ok([
            'vendor' => VendorPresenter::vendor($vendor, withContact: $user->hasPermission('marketplace.vendors.review')),
            'plan' => $this->entitlements->summary($vendor),
            'listing_counts' => $vendor->listings()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status'),
            'banner_counts' => $vendor->banners()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status'),
            'profile_flags' => $user->hasPermission('marketplace.vendors.review') && $vendor->pending_profile
                ? ContactLeakDetector::scan($vendor->pending_profile['name'] ?? null, $vendor->pending_profile['description'] ?? null) : [],
            'can' => [
                'review' => $user->hasPermission('marketplace.vendors.review'),
                'suspend' => $user->hasPermission('marketplace.vendors.suspend'),
                'grant' => $user->hasPermission('marketplace.billing.grant'),
            ],
        ]);
    }

    public function verify(Request $request, Vendor $vendor)
    {
        if ($r = $this->conflictOfInterest($request, $vendor)) {
            return $r;
        }
        if ($vendor->status !== Vendor::SUBMITTED) {
            return $this->invalidState("Only a submitted business can be verified (this one is {$vendor->status}).");
        }
        $vendor->update(['status' => Vendor::VERIFIED, 'status_reason' => null, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        $this->audit->log('marketplace.vendor_verified', $request->user(), $vendor);
        $this->notifyMembers($vendor, 'Business verified', "{$vendor->name} is verified. You can now submit listings once a plan is active.");

        return ApiResponse::ok(VendorPresenter::vendor($vendor->fresh(['category', 'locality'])));
    }

    public function reject(Request $request, Vendor $vendor)
    {
        if ($r = $this->conflictOfInterest($request, $vendor)) {
            return $r;
        }
        $reason = $this->reason($request);
        if ($vendor->status !== Vendor::SUBMITTED) {
            return $this->invalidState("Only a submitted business can be rejected (this one is {$vendor->status}).");
        }
        $vendor->update(['status' => Vendor::REJECTED, 'status_reason' => $reason, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        $this->audit->log('marketplace.vendor_rejected', $request->user(), $vendor, ['reason' => $reason]);
        $this->notifyMembers($vendor, 'Business not verified', "{$vendor->name} was not verified: {$reason}");

        return ApiResponse::ok(VendorPresenter::vendor($vendor->fresh(['category', 'locality'])));
    }

    /** Staged name/description change of a verified business (vendors.review). */
    public function approveProfile(Request $request, Vendor $vendor)
    {
        if ($r = $this->conflictOfInterest($request, $vendor)) {
            return $r;
        }
        if (! $vendor->pending_profile) {
            return $this->invalidState('There is no pending profile change for this business.');
        }
        $changes = $vendor->pending_profile;
        $vendor->update($changes + ['pending_profile' => null, 'pending_profile_at' => null, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        $this->audit->log('marketplace.vendor_profile_approved', $request->user(), $vendor, ['fields' => array_keys($changes)]);
        $this->notifyMembers($vendor, 'Profile change approved', 'Your business name or description change is live.');

        return ApiResponse::ok(VendorPresenter::vendor($vendor->fresh(['category', 'locality'])));
    }

    public function rejectProfile(Request $request, Vendor $vendor)
    {
        if ($r = $this->conflictOfInterest($request, $vendor)) {
            return $r;
        }
        $reason = $this->reason($request);
        if (! $vendor->pending_profile) {
            return $this->invalidState('There is no pending profile change for this business.');
        }
        $fields = array_keys($vendor->pending_profile);
        $vendor->update(['pending_profile' => null, 'pending_profile_at' => null]);
        $this->audit->log('marketplace.vendor_profile_rejected', $request->user(), $vendor, ['fields' => $fields, 'reason' => $reason]);
        $this->notifyMembers($vendor, 'Profile change not approved', "Your business name or description change was not approved: {$reason}");

        return ApiResponse::ok(VendorPresenter::vendor($vendor->fresh(['category', 'locality'])));
    }

    /** What suspending would take offline right now — shown before the destructive action. */
    public function suspensionPreview(Vendor $vendor)
    {
        return ApiResponse::ok([
            'vendor_id' => $vendor->id,
            'status' => $vendor->status,
            'live_listings_hidden' => CatalogListing::eligible()->where('vendor_id', $vendor->id)->count(),
            'live_banners_hidden' => CatalogBanner::showable()->where('vendor_id', $vendor->id)->count(),
            'effect' => 'All of this business\'s public listings and banners are hidden at once and its portal becomes read-only. Nothing is deleted; reinstating restores eligible content.',
        ]);
    }

    public function suspend(Request $request, Vendor $vendor)
    {
        $reason = $this->reason($request);
        if ($vendor->status !== Vendor::VERIFIED) {
            return $this->invalidState("Only a verified business can be suspended (this one is {$vendor->status}).");
        }
        $hidden = ['listings' => CatalogListing::eligible()->where('vendor_id', $vendor->id)->count(), 'banners' => CatalogBanner::showable()->where('vendor_id', $vendor->id)->count()];
        $vendor->update(['status' => Vendor::SUSPENDED, 'status_reason' => $reason, 'suspended_by' => $request->user()->id, 'suspended_at' => now()]);
        $this->audit->log('marketplace.vendor_suspended', $request->user(), $vendor, ['reason' => $reason, 'hidden' => $hidden]);
        $this->notifyMembers($vendor, 'Business suspended', "{$vendor->name} was suspended: {$reason}");

        return ApiResponse::ok(VendorPresenter::vendor($vendor->fresh(['category', 'locality'])) + ['hidden' => $hidden]);
    }

    public function reinstate(Request $request, Vendor $vendor)
    {
        if ($r = $this->conflictOfInterest($request, $vendor)) {
            return $r;
        }
        if ($vendor->status !== Vendor::SUSPENDED) {
            return $this->invalidState('Only a suspended business can be reinstated.');
        }
        $vendor->update(['status' => Vendor::VERIFIED, 'status_reason' => null, 'suspended_by' => null, 'suspended_at' => null]);
        $this->audit->log('marketplace.vendor_reinstated', $request->user(), $vendor);
        $this->notifyMembers($vendor, 'Business reinstated', "{$vendor->name} is active again.");

        return ApiResponse::ok(VendorPresenter::vendor($vendor->fresh(['category', 'locality'])));
    }
}
