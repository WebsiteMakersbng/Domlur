<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogPresenter;
use App\Http\Resources\VendorPresenter;
use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\Vendor;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\QuotaException;
use App\Services\Marketplace\QuotaGuard;
use App\Support\ApiResponse;
use App\Support\Catalog\AttributeValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A vendor's own listings. {vendor} is resolved from membership (EnsureVendorMember) and {listing}
 * through the vendor's relation (scoped bindings), so another business's id is a 404.
 *
 * Status flow: draft -> pending (submit) -> published | rejected (staff).  rejected -> draft (edit).
 * published + edit => a pending REVISION; the public keeps seeing the approved version.
 * any non-archived -> archived (frees the slot);  archived -> draft (restore).
 */
class ListingController extends Controller
{
    use Concerns;

    private const MAX_LISTINGS_PER_VENDOR = 100;

    public function __construct(private QuotaGuard $quota, private AuditLogger $audit)
    {
    }

    public function index(Request $request, Vendor $vendor)
    {
        $q = $vendor->listings()->with(['category', 'revisions'])->orderByDesc('updated_at');
        if ($request->filled('status')) {
            $q->where('status', $request->string('status'));
        }

        return ApiResponse::ok($q->get()->map(fn ($l) => VendorPresenter::listing($l, withFlags: true))->values());
    }

    /** All ACTIVE attribute fields of a category, for the listing form (not only the public filter ones). */
    public function categoryFields(string $slug)
    {
        $category = CatalogCategory::active()->where('slug', $slug)->first();
        if (! $category) {
            return ApiResponse::error('category_not_found', 'That category does not exist.', 404);
        }

        return ApiResponse::ok([
            'category' => ['slug' => $category->slug, 'name' => $category->name],
            'fields' => $category->activeFields()->get()->map(fn ($f) => CatalogPresenter::field($f) + ['is_required' => $f->is_required])->values(),
        ]);
    }

    public function show(Request $request, Vendor $vendor, CatalogListing $listing)
    {
        return ApiResponse::ok(VendorPresenter::listing($listing->load(['category', 'revisions']), withFlags: true) + [
            'pending_revision' => ($rev = $listing->revisions()->where('status', 'pending')->latest()->first()) ? ['id' => $rev->id, 'data' => $rev->data, 'submitted_at' => $rev->submitted_at->toIso8601String()] : null,
        ]);
    }

    public function store(Request $request, Vendor $vendor)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if ($vendor->listings()->count() >= self::MAX_LISTINGS_PER_VENDOR) {
            return ApiResponse::error('too_many_listings', 'Draft limit reached; archive some listings first.', 422);
        }

        $data = $request->validate([
            'category' => ['required', 'string', Rule::exists('catalog_categories', 'slug')->whereNull('archived_at')],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'summary' => ['nullable', 'string', 'max:280'],
            'description' => ['nullable', 'string', 'max:5000'],
            'locality_id' => ['nullable', 'integer', Rule::exists('localities', 'id')->where('city_id', $vendor->city_id)],
            'attributes' => ['nullable', 'array'],
        ]);

        $category = CatalogCategory::where('slug', $data['category'])->firstOrFail();
        $attributes = AttributeValidator::clean($category, $data['attributes'] ?? []);

        $listing = CatalogListing::create([
            'vendor_id' => $vendor->id,
            'category_id' => $category->id,
            'city_id' => $vendor->city_id,
            'locality_id' => $data['locality_id'] ?? $vendor->locality_id,
            'title' => $data['title'],
            'slug' => $this->uniqueSlug($data['title']),
            'summary' => $data['summary'] ?? null,
            'description' => $data['description'] ?? null,
            'attributes' => $attributes,
            'status' => 'draft',
        ]);

        $this->audit->log('marketplace.listing_created', $request->user(), $listing, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::listing($listing->load('category'), withFlags: true), message: 'Draft saved.', status: 201);
    }

    public function update(Request $request, Vendor $vendor, CatalogListing $listing)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if (in_array($listing->status, ['pending', 'archived'], true)) {
            return ApiResponse::error('locked', $listing->status === 'pending' ? 'This listing is waiting for review and cannot be edited.' : 'Restore this listing before editing it.', 409);
        }

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:160'],
            'summary' => ['nullable', 'string', 'max:280'],
            'description' => ['nullable', 'string', 'max:5000'],
            'locality_id' => ['nullable', 'integer', Rule::exists('localities', 'id')->where('city_id', $vendor->city_id)],
            'attributes' => ['nullable', 'array'],
        ]);
        if (array_key_exists('attributes', $data)) {
            $data['attributes'] = AttributeValidator::clean($listing->category, $data['attributes'] ?? []);
        }

        // Live content: stage the change as a revision. The public keeps the approved version.
        if ($listing->status === 'published') {
            $payload = array_merge(array_intersect_key([
                'title' => $listing->title, 'summary' => $listing->summary, 'description' => $listing->description,
                'locality_id' => $listing->locality_id, 'attributes' => $listing->attributes ?? [],
            ], array_flip(['title', 'summary', 'description', 'locality_id', 'attributes'])), $data);

            $revision = $listing->revisions()->where('status', 'pending')->latest()->first();
            $revision
                ? $revision->update(['data' => $payload, 'submitted_at' => now()])
                : $listing->revisions()->create(['data' => $payload, 'status' => 'pending', 'submitted_at' => now()]);

            $this->audit->log('marketplace.listing_revision_submitted', $request->user(), $listing, ['vendor_id' => $vendor->id]);

            return ApiResponse::ok(VendorPresenter::listing($listing->fresh(['category', 'revisions']), withFlags: true) + ['revision_pending' => true],
                message: 'Your change is waiting for review. The live listing is unchanged until it is approved.');
        }

        // draft or rejected: edit in place; a rejected listing goes back to draft for resubmission.
        $listing->update($data + ($listing->status === 'rejected' ? ['status' => 'draft', 'review_reason' => null] : []));
        $this->audit->log('marketplace.listing_updated', $request->user(), $listing, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh(['category', 'revisions']), withFlags: true));
    }

    public function submit(Request $request, Vendor $vendor, CatalogListing $listing)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if ($listing->status !== 'draft') {
            return ApiResponse::error('invalid_state', "A {$listing->status} listing cannot be submitted.", 409);
        }

        try {
            $this->quota->withSlot($vendor, 'listings', function () use ($listing) {
                $listing->update(['status' => 'pending', 'submitted_at' => now(), 'review_reason' => null]);
            }, countPending: true);
        } catch (QuotaException $e) {
            return $this->quotaError($e);
        }

        $this->audit->log('marketplace.listing_submitted', $request->user(), $listing, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh('category')), message: 'Submitted for review.');
    }

    public function archive(Request $request, Vendor $vendor, CatalogListing $listing)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if ($listing->status !== 'archived') {
            $listing->update(['status' => 'archived']);
            $listing->revisions()->where('status', 'pending')->update(['status' => 'rejected', 'review_reason' => 'Listing archived by the vendor.']);
            $this->audit->log('marketplace.listing_archived', $request->user(), $listing, ['vendor_id' => $vendor->id, 'by' => 'vendor']);
        }

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh('category')));
    }

    public function restore(Request $request, Vendor $vendor, CatalogListing $listing)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if ($listing->status !== 'archived') {
            return ApiResponse::error('invalid_state', 'Only an archived listing can be restored.', 409);
        }
        $listing->update(['status' => 'draft', 'published_at' => null, 'review_reason' => null]);
        $this->audit->log('marketplace.listing_restored', $request->user(), $listing, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh('category')), message: 'Restored as a draft. Submit it again to publish.');
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'listing';

        return Str::limit($base, 160, '').'-'.Str::lower(Str::random(6));
    }
}
