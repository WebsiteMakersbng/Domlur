<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogPresenter;
use App\Http\Resources\VendorPresenter;
use App\Models\CatalogListing;
use App\Models\CatalogListingRevision;
use App\Models\Locality;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\ContactLeakDetector;
use App\Services\Marketplace\EntitlementService;
use App\Services\Marketplace\QuotaException;
use App\Services\Marketplace\QuotaGuard;
use App\Support\ApiResponse;
use App\Support\Catalog\AttributeValidator;
use App\Support\Catalog\ListingPhoto;
use App\Support\Catalog\ListingVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Listing + revision review. approve/reject need marketplace.content.review; stopping live
 * content needs marketplace.content.stop. Billing and support staff have neither.
 */
class ListingReviewController extends Controller
{
    use Concerns;

    public function __construct(private QuotaGuard $quota, private EntitlementService $entitlements, private AuditLogger $audit) {}

    /** Oldest first. Pending listings and pending revisions of live listings share one queue. */
    public function queue(Request $request)
    {
        $items = collect();

        CatalogListing::with(['vendor', 'category.activeFields', 'locality'])->where('status', 'pending')->whereNotNull('vendor_id')->get()->each(function ($l) use ($items) {
            $items->push([
                'kind' => 'listing', 'id' => $l->id, 'title' => $l->title, 'summary' => $l->summary,
                'category' => $l->category?->name, 'submitted_at' => $l->submitted_at?->toIso8601String(),
                'age_hours' => $this->ageHours($l->submitted_at), 'flags' => ContactLeakDetector::scan($l->title, $l->summary, $l->description, $l->attributes),
                'vendor' => $this->vendorBrief($l->vendor), 'next_action' => 'Approve or reject',
                'locality' => $l->locality?->name,
                'attributes' => CatalogPresenter::attributes($l->attributes ?? [], $l->category?->activeFields ?? []),
                'photo_url' => ListingPhoto::url("/admin/marketplace/listings/{$l->id}/photo", $l->photo_path),
                'photo_urls' => ListingPhoto::urls("/admin/marketplace/listings/{$l->id}/photo", $l->photoGallery()),
                'video_url' => ListingVideo::url("/admin/marketplace/listings/{$l->id}/video", $l->video_path),
                'at' => $l->submitted_at,
            ]);
        });

        $revisions = CatalogListingRevision::with(['listing.vendor', 'listing.category.activeFields'])->where('status', 'pending')->get();
        $localities = Locality::whereIn('id', $revisions->map(fn ($r) => $r->data['locality_id'] ?? $r->listing->locality_id)->filter()->unique())
            ->pluck('name', 'id');
        $revisions->each(function ($r) use ($items, $localities) {
            $d = $r->data;
            $items->push([
                'kind' => 'revision', 'id' => $r->id, 'listing_id' => $r->listing_id, 'title' => $d['title'] ?? $r->listing->title,
                'summary' => $d['summary'] ?? null, 'category' => $r->listing->category?->name,
                'submitted_at' => $r->submitted_at->toIso8601String(), 'age_hours' => $this->ageHours($r->submitted_at),
                'flags' => ContactLeakDetector::scan($d['title'] ?? null, $d['summary'] ?? null, $d['description'] ?? null, $d['attributes'] ?? null),
                'vendor' => $this->vendorBrief($r->listing->vendor), 'next_action' => 'Approve or reject the change to a live listing',
                'locality' => $localities->get($d['locality_id'] ?? $r->listing->locality_id),
                'attributes' => CatalogPresenter::attributes($d['attributes'] ?? [], $r->listing->category?->activeFields ?? []),
                'photo_url' => ListingPhoto::url("/admin/marketplace/listing-revisions/{$r->id}/photo", $d['photo_path'] ?? $r->listing->photo_path),
                'photo_urls' => ListingPhoto::urls("/admin/marketplace/listing-revisions/{$r->id}/photo", self::revisionGallery($r)),
                'video_url' => ListingVideo::url("/admin/marketplace/listing-revisions/{$r->id}/video", self::videoOfRevision($r)),
                'at' => $r->submitted_at,
            ]);
        });

        return ApiResponse::ok($items->sortBy('at')->map(fn ($i) => collect($i)->except('at')->all())->values());
    }

    /** Every vendor listing, any status, with search and filters (content.review). Newest first. */
    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', 'string', 'in:draft,pending,published,rejected,archived,paused'],
            'category' => ['nullable', 'string', 'max:100'],
            'vendor_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $q = CatalogListing::with(['vendor', 'category', 'locality'])->whereNotNull('vendor_id');
        if ($request->filled('status')) {
            $q->where('status', $request->string('status'));
        }
        if ($request->filled('vendor_id')) {
            $q->where('vendor_id', $request->integer('vendor_id'));
        }
        if ($request->filled('category')) {
            $q->whereHas('category', fn ($c) => $c->where('slug', $request->string('category')));
        }
        if ($request->filled('q')) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($request->string('q'))).'%';
            $q->where(fn ($w) => $w->whereRaw("catalog_listings.title LIKE ? ESCAPE '!'", [$like])
                ->orWhereHas('vendor', fn ($v) => $v->whereRaw("vendors.name LIKE ? ESCAPE '!'", [$like])));
        }
        $page = $q->orderByDesc('id')->paginate(min(100, max(1, $request->integer('per_page', 25))));

        return ApiResponse::ok($page->getCollection()->map(fn (CatalogListing $l) => [
            'id' => $l->id, 'title' => $l->title, 'status' => $l->status, 'category' => $l->category?->name, 'locality' => $l->locality?->name,
            'vendor' => $this->vendorBrief($l->vendor), 'review_reason' => $l->review_reason,
            'submitted_at' => $l->submitted_at?->toIso8601String(), 'published_at' => $l->published_at?->toIso8601String(),
        ])->values(), meta: ['total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]);
    }

    public function show(CatalogListing $listing)
    {
        $listing->load(['category', 'revisions', 'vendor']);

        return ApiResponse::ok(VendorPresenter::listing($listing, withFlags: true, staff: true) + [
            'vendor' => $this->vendorBrief($listing->vendor),
            'locality' => $listing->locality?->name,
            'category_attributes' => CatalogPresenter::attributes($listing->attributes ?? [], $listing->category?->activeFields ?? []),
            'public_url' => $listing->category ? '/directory/'.$listing->category->slug.'/'.$listing->slug : null,
        ]);
    }

    /** Staff edit of the text of a vendor listing (content.review). Live listings change immediately; reason is audited. */
    public function update(Request $request, CatalogListing $listing)
    {
        if ($r = $this->conflictOfInterest($request, $listing->vendor)) {
            return $r;
        }
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:160'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:300'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $reason = $data['reason'];
        unset($data['reason']);
        $before = $listing->only(array_keys($data));
        $listing->fill($data);
        $changed = array_keys($listing->getDirty());
        if ($changed) {
            $listing->save();
            $this->audit->log('marketplace.listing_edited', $request->user(), $listing, ['vendor_id' => $listing->vendor_id, 'fields' => $changed, 'before' => $before, 'reason' => $reason]);
            if ($listing->vendor) {
                $this->notifyMembers($listing->vendor, 'Listing edited by staff', "\"{$listing->title}\" was edited: {$reason}");
            }
        }

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh('category'), withFlags: true, staff: true));
    }

    /**
     * Ask the vendor for changes on a waiting listing. The listing goes back to the vendor with the written
     * request (shown as the review reason); editing it returns it to draft for resubmission.
     */
    public function requestChanges(Request $request, CatalogListing $listing)
    {
        if ($r = $this->conflictOfInterest($request, $listing->vendor)) {
            return $r;
        }
        $reason = $this->reason($request);
        $changed = CatalogListing::whereKey($listing->id)->where('status', 'pending')
            ->update(['status' => 'rejected', 'review_reason' => $reason, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        if (! $changed) {
            return $this->invalidState('Changes can only be requested on a listing that is waiting for review.');
        }
        $listing->refresh();
        $this->audit->log('marketplace.listing_changes_requested', $request->user(), $listing, ['vendor_id' => $listing->vendor_id, 'reason' => $reason]);
        if ($listing->vendor) {
            $this->notifyMembers($listing->vendor, 'Changes requested', "\"{$listing->title}\" needs changes before it can go live: {$reason}");
        }

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh('category')));
    }

    /** Put a pending, rejected or stopped listing live directly (content.review). Same quota and vendor rules as approval. */
    public function publish(Request $request, CatalogListing $listing)
    {
        if ($r = $this->conflictOfInterest($request, $listing->vendor)) {
            return $r;
        }
        if (! in_array($listing->status, ['pending', 'rejected', 'archived'], true) || ! $listing->vendor_id) {
            return $this->invalidState("Only a pending, rejected or unpublished vendor listing can be published (this one is {$listing->status}).");
        }
        if (! $listing->category || $listing->category->archived_at) {
            return $this->invalidState('This listing\'s category is archived, so it cannot be published.');
        }
        $from = $listing->status;
        try {
            $this->quota->withSlot($listing->vendor, 'listings', function () use ($listing, $request, $from) {
                $fresh = CatalogListing::whereKey($listing->id)->lockForUpdate()->first();
                if (! $fresh || $fresh->status !== $from) {
                    throw new QuotaException('invalid_state', 'That listing changed meanwhile.', 409);
                }
                $fresh->update([
                    'status' => 'published', 'published_at' => now(), 'refreshed_at' => now(),
                    'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_reason' => null,
                ]);
            });
        } catch (QuotaException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->extra ?: null);
        }
        $this->audit->log('marketplace.listing_published', $request->user(), $listing, ['vendor_id' => $listing->vendor_id, 'from' => $from]);
        $this->notifyMembers($listing->vendor, 'Listing published', "\"{$listing->title}\" is now live.");

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh('category')));
    }

    /** Permanent delete (content.stop). A live listing must be unpublished first; a reason is required and audited. */
    public function destroy(Request $request, CatalogListing $listing)
    {
        $reason = $this->reason($request);
        if ($listing->status === 'published') {
            return $this->invalidState('Unpublish this listing before deleting it.');
        }
        $this->audit->log('marketplace.listing_deleted', $request->user(), $listing, ['vendor_id' => $listing->vendor_id, 'title' => $listing->title, 'status' => $listing->status, 'reason' => $reason]);
        if ($listing->vendor) {
            $this->notifyMembers($listing->vendor, 'Listing removed', "\"{$listing->title}\" was removed: {$reason}");
        }
        $listing->delete();

        return ApiResponse::ok(['id' => $listing->id, 'deleted' => true]);
    }

    public function photo(Request $request, CatalogListing $listing)
    {
        return ListingPhoto::response(ListingPhoto::pick($listing->photoGallery(), $request));
    }

    public function revisionPhoto(Request $request, CatalogListingRevision $revision)
    {
        return ListingPhoto::response($revision->status === 'pending' ? ListingPhoto::pick(self::revisionGallery($revision), $request) : null);
    }

    public function video(CatalogListing $listing)
    {
        return ListingVideo::response($listing->video_path);
    }

    public function revisionVideo(CatalogListingRevision $revision)
    {
        return ListingVideo::response($revision->status === 'pending' ? self::videoOfRevision($revision) : null);
    }

    /** A change's video: its own (null = removed), or the live one when the change did not touch it. */
    private static function videoOfRevision(CatalogListingRevision $revision): ?string
    {
        $d = $revision->data ?? [];

        return array_key_exists('video_path', $d) ? $d['video_path'] : $revision->listing->video_path;
    }

    /** A change's photos: its own list, an older single-photo change, or (text-only change) the live photos. */
    private static function revisionGallery(CatalogListingRevision $revision): array
    {
        $d = $revision->data ?? [];

        return array_key_exists('photo_paths', $d) ? ListingPhoto::gallery($d['photo_paths'], null)
            : (isset($d['photo_path']) ? [$d['photo_path']] : $revision->listing->photoGallery());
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
            $oldPhotos = $live->photoGallery();
            $newPhotos = self::revisionGallery($rev->setRelation('listing', $live));
            $oldVideo = $live->video_path;
            $newVideo = self::videoOfRevision($rev);
            $live->update([
                'title' => $d['title'] ?? $live->title,
                'summary' => $d['summary'] ?? $live->summary,
                'description' => $d['description'] ?? $live->description,
                'locality_id' => $d['locality_id'] ?? $live->locality_id,
                // Re-validated against today's field definitions in case staff changed them meanwhile.
                'attributes' => AttributeValidator::clean($live->category, $d['attributes'] ?? []),
                'photo_paths' => $newPhotos,
                'video_path' => $newVideo,
                // The exact pin: the change's own (null = removed), or the live one when the change predates pins.
                'lat' => array_key_exists('lat', $d) ? $d['lat'] : $live->lat,
                'lng' => array_key_exists('lat', $d) ? ($d['lng'] ?? null) : $live->lng,
                'refreshed_at' => now(),
            ]);
            $rev->update(['status' => 'approved', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

            // Files the approved change dropped are no longer shown anywhere.
            return [...array_values(array_diff($oldPhotos, $newPhotos)), ...($oldVideo && $oldVideo !== $newVideo ? [$oldVideo] : [])];
        });
        if ($ok === false) {
            return $this->invalidState('That change is no longer pending or its listing is not live.');
        }

        array_map(ListingPhoto::discard(...), $ok);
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
        // New photos uploaded only for this change are never shown now.
        $revision->refresh();
        array_map(ListingPhoto::discard(...), array_diff(self::revisionGallery($revision), $revision->listing->photoGallery()));
        if (($video = self::videoOfRevision($revision)) && $video !== $revision->listing->video_path) {
            ListingPhoto::discard($video);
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
