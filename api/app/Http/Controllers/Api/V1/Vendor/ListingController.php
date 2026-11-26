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
use App\Services\Notifications\NotificationDispatcher;
use App\Support\ApiResponse;
use App\Support\Catalog\AttributeValidator;
use App\Support\Catalog\ListingLocation;
use App\Support\Catalog\ListingPhoto;
use App\Support\Catalog\ListingVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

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

    /** The optional exact pin: both coordinates or neither; clear_location removes it. */
    private const LOCATION_RULES = [
        'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
        'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        'clear_location' => ['sometimes', 'boolean'],
    ];

    public function __construct(private QuotaGuard $quota, private AuditLogger $audit) {}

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
            'pending_revision' => ($rev = $listing->revisions()->where('status', 'pending')->latest()->first())
                ? ['id' => $rev->id, 'data' => collect($rev->data)->except(['photo_path', 'photo_paths'])->all(), 'submitted_at' => $rev->submitted_at->toIso8601String(),
                    'photo_urls' => ListingPhoto::urls("/vendor/businesses/{$vendor->id}/listings/{$listing->id}/photo", $this->stagedGallery($listing, $rev)),
                    'video_url' => ListingVideo::url("/vendor/businesses/{$vendor->id}/listings/{$listing->id}/video", $this->stagedVideo($listing, $rev)),
                    'staged_photos' => true]
                : null,
        ]);
    }

    /** The vendor sees the gallery they are editing: a pending change's photos while one is waiting, else the live ones. */
    public function photo(Request $request, Vendor $vendor, CatalogListing $listing)
    {
        $rev = $listing->revisions()->where('status', 'pending')->latest()->first();

        return ListingPhoto::response(ListingPhoto::pick($rev ? $this->stagedGallery($listing, $rev) : $listing->photoGallery(), $request));
    }

    /** Like photo(): the waiting change's video while one is pending, else the live one. */
    public function video(Vendor $vendor, CatalogListing $listing)
    {
        $rev = $listing->revisions()->where('status', 'pending')->latest()->first();

        return ListingVideo::response($rev ? $this->stagedVideo($listing, $rev) : $listing->video_path);
    }

    private function stagedVideo(CatalogListing $listing, $revision): ?string
    {
        $d = $revision?->data ?? [];

        return array_key_exists('video_path', $d) ? $d['video_path'] : $listing->video_path;
    }

    /** The pin a waiting change carries (lat/lng keys, null = removed), or the live pin when the change did not touch it. */
    private function stagedPin(CatalogListing $listing, $revision): array
    {
        $d = $revision?->data ?? [];

        return array_key_exists('lat', $d) ? ['lat' => $d['lat'], 'lng' => $d['lng'] ?? null] : ['lat' => $listing->lat, 'lng' => $listing->lng];
    }

    /**
     * The pin this request sets: ['lat' => …, 'lng' => …] (both null for clear_location), or null when it does not touch
     * the pin. A pin must be within MAX_KM of the locality (else city) centre when that centre is known.
     */
    private function pinChange(array $data, ?int $localityId, ?int $cityId): ?array
    {
        if (! isset($data['lat'], $data['lng'])) {
            return empty($data['clear_location']) ? null : ['lat' => null, 'lng' => null];
        }
        $lat = round((float) $data['lat'], 7);
        $lng = round((float) $data['lng'], 7);
        $centre = ListingLocation::centre($localityId, $cityId);
        if ($centre && ListingLocation::distanceM($centre[0], $centre[1], $lat, $lng) > ListingLocation::MAX_KM * 1000) {
            throw ValidationException::withMessages(['lat' => ['That pin is too far from the chosen area. Drop it where the service actually is.']]);
        }

        return ['lat' => $lat, 'lng' => $lng];
    }

    private function stagedGallery(CatalogListing $listing, $revision): array
    {
        $d = $revision?->data ?? [];

        return array_key_exists('photo_paths', $d) ? ListingPhoto::gallery($d['photo_paths'], null)
            : (isset($d['photo_path']) ? [$d['photo_path']] : $listing->photoGallery());
    }

    public function store(Request $request, Vendor $vendor)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        // Archived listings do not count, so archiving (or deleting) really does free room as the message says.
        if ($vendor->listings()->where('status', '!=', 'archived')->count() >= self::MAX_LISTINGS_PER_VENDOR) {
            return ApiResponse::error('too_many_listings', 'You have reached the limit of '.self::MAX_LISTINGS_PER_VENDOR.' services. Archive or delete some first.', 422);
        }

        $this->decodeMultipartAttributes($request);
        $data = $request->validate([
            'category' => ['required', 'string', Rule::exists('catalog_categories', 'slug')->whereNull('archived_at')],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'summary' => ['nullable', 'string', 'max:280'],
            'description' => ['nullable', 'string', 'max:5000'],
            'locality_id' => ['nullable', 'integer', Rule::exists('localities', 'id')->where('city_id', $vendor->city_id)],
            'attributes' => ['nullable', 'array'],
            'photo' => ListingPhoto::RULES,
            'photos' => ['sometimes', 'array', 'max:'.ListingPhoto::MAX],
            'photos.*' => ListingPhoto::FILE_RULES,
            'video' => ListingVideo::rules(),
            ...self::LOCATION_RULES,
        ], ListingVideo::messages());
        $pin = $this->pinChange($data, $data['locality_id'] ?? $vendor->locality_id, $vendor->city_id);
        $files = array_values(array_filter([$data['photo'] ?? null, ...($data['photos'] ?? [])]));
        if (count($files) > ListingPhoto::MAX) {
            return $this->photoError('A service can have up to '.ListingPhoto::MAX.' photos.');
        }

        $category = CatalogCategory::where('slug', $data['category'])->firstOrFail();
        $attributes = AttributeValidator::clean($category, $data['attributes'] ?? []);

        $stored = [];
        $video = null;
        try {
            foreach ($files as $file) {
                $stored[] = ListingPhoto::store($file);
            }
            $video = isset($data['video']) ? ListingVideo::store($data['video']) : null;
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
                'photo_paths' => $stored,
                'video_path' => $video,
                'status' => 'draft',
            ] + ($pin ?? []));
        } catch (Throwable $e) {
            array_map(ListingPhoto::discard(...), [...$stored, $video]);
            throw $e;
        }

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

        $this->decodeMultipartAttributes($request);
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:160'],
            'summary' => ['nullable', 'string', 'max:280'],
            'description' => ['nullable', 'string', 'max:5000'],
            'locality_id' => ['nullable', 'integer', Rule::exists('localities', 'id')->where('city_id', $vendor->city_id)],
            'attributes' => ['nullable', 'array'],
            'photo' => ListingPhoto::RULES,
            'remove_photo' => ['sometimes', 'boolean', 'prohibits:photo,photos'],
            // The whole gallery in one request: keep_photos is the new order (the first becomes the cover). A number is
            // a current photo's position; "n0", "n1"... is a file from photos[]. New files it does not name go last.
            'photos' => ['sometimes', 'array', 'max:'.ListingPhoto::MAX],
            'photos.*' => ListingPhoto::FILE_RULES,
            'keep_photos' => ['sometimes', 'array', 'max:'.ListingPhoto::MAX],
            'keep_photos.*' => ['distinct', 'regex:/^n?\d+$/'],
            'video' => ListingVideo::rules(),
            'remove_video' => ['sometimes', 'boolean', 'prohibits:video'],
            ...self::LOCATION_RULES,
        ], ListingVideo::messages());
        // null = the pin is not part of this edit (a text-only change keeps the staged or live pin).
        $pin = $this->pinChange($data, $data['locality_id'] ?? $listing->locality_id ?? $vendor->locality_id, $vendor->city_id);
        unset($data['lat'], $data['lng'], $data['clear_location']);
        $removeVideo = (bool) ($data['remove_video'] ?? false);
        $touchesVideo = $removeVideo || isset($data['video']);
        $videoFile = $data['video'] ?? null;
        unset($data['video'], $data['remove_video']);
        $removePhoto = (bool) ($data['remove_photo'] ?? false);
        $newFiles = array_values(array_filter([$data['photo'] ?? null, ...($data['photos'] ?? [])]));
        $replaceCover = isset($data['photo']);
        $keep = $request->has('keep_photos') ? array_map('strval', $data['keep_photos'] ?? []) : null;
        $touchesPhotos = $removePhoto || $newFiles || $keep !== null;
        unset($data['remove_photo'], $data['photo'], $data['photos'], $data['keep_photos']);
        if ($removePhoto && $listing->status === 'published') {
            // A live service always shows at least one photo, so say so instead of silently ignoring the request.
            return ApiResponse::error('validation_error', 'Please check the fields you submitted.', 422, [
                'error' => ['code' => 'validation_error', 'message' => 'Please check the fields you submitted.',
                    'fields' => ['remove_photo' => ['A live service always keeps a photo once it has one. Choose a new photo to replace it.']]],
            ]);
        }
        if (array_key_exists('attributes', $data)) {
            $data['attributes'] = AttributeValidator::clean($listing->category, $data['attributes'] ?? []);
        }

        $stored = [];
        $newVideo = null;
        try {
            foreach ($newFiles as $file) {
                $stored[] = ListingPhoto::store($file);
            }
            $newVideo = $videoFile ? ListingVideo::store($videoFile) : null;
            [$status, $unused] = DB::transaction(function () use ($listing, $data, $stored, $removePhoto, $replaceCover, $keep, $touchesPhotos, $touchesVideo, $newVideo, $pin) {
                $current = CatalogListing::lockForUpdate()->findOrFail($listing->id);
                $status = $current->status;
                if (in_array($status, ['pending', 'archived'], true)) {
                    return [$status, [...$stored, $newVideo]];
                }
                $live = $current->photoGallery();
                $liveVideo = $current->video_path;

                if ($status === 'published') {
                    // Changes stay private while review is pending. A text-only edit keeps any photos already
                    // queued for this revision.
                    $revision = $current->revisions()->where('status', 'pending')->latest()->lockForUpdate()->first();
                    $staged = $revision ? $this->stagedGallery($current, $revision) : $live;
                    $gallery = $touchesPhotos ? $this->nextGallery($staged, $stored, $removePhoto, $replaceCover, $keep) : $staged;
                    if ($gallery === [] && $live !== []) {
                        throw ValidationException::withMessages(['photos' => ['A live service keeps at least one photo. Add a new photo before removing the last one.']]);
                    }
                    $stagedVideo = $revision ? $this->stagedVideo($current, $revision) : $liveVideo;
                    $video = $touchesVideo ? $newVideo : $stagedVideo;
                    $location = $pin ?? $this->stagedPin($current, $revision);
                    $payload = array_replace([
                        'title' => $current->title, 'summary' => $current->summary, 'description' => $current->description,
                        'locality_id' => $current->locality_id, 'attributes' => $current->attributes ?? [],
                    ], $data, ['photo_paths' => $gallery, 'photo_path' => $gallery[0] ?? null, 'video_path' => $video], $location);

                    if ($revision) {
                        $revision->update(['data' => $payload, 'submitted_at' => now()]);
                    } else {
                        $current->revisions()->create(['data' => $payload, 'status' => 'pending', 'submitted_at' => now()]);
                    }

                    // Files that were only queued in the old version of this change and are no longer used.
                    return [$status, [...array_diff($staged, $gallery, $live), ...($stagedVideo !== $video && $stagedVideo !== $liveVideo ? [$stagedVideo] : [])]];
                }

                $gallery = $touchesPhotos ? $this->nextGallery($live, $stored, $removePhoto, $replaceCover, $keep) : $live;
                $extra = match ($status) {
                    'paused' => ['edited_while_paused' => true],
                    'rejected' => ['status' => 'draft', 'review_reason' => null],
                    default => [],
                };
                $current->update($data + $extra + ($touchesPhotos ? ['photo_paths' => $gallery] : []) + ($touchesVideo ? ['video_path' => $newVideo] : []) + ($pin ?? []));

                return [$status, [...array_diff($live, $gallery), ...($touchesVideo && $liveVideo ? [$liveVideo] : [])]];
            });
        } catch (Throwable $e) {
            array_map(ListingPhoto::discard(...), [...$stored, $newVideo]);
            throw $e;
        }
        array_map(ListingPhoto::discard(...), $unused);

        if (in_array($status, ['pending', 'archived'], true)) {
            return ApiResponse::error('locked', $status === 'pending' ? 'This listing is waiting for review and cannot be edited.' : 'Restore this listing before editing it.', 409);
        }

        if ($status === 'published') {
            $this->audit->log('marketplace.listing_revision_submitted', $request->user(), $listing, ['vendor_id' => $vendor->id]);
            app(NotificationDispatcher::class)->notifyStaff('marketplace.content.review', 'Listing change to review', "{$vendor->name} edited the live listing \"{$listing->title}\".");

            return ApiResponse::ok(VendorPresenter::listing($listing->fresh(['category', 'revisions']), withFlags: true) + ['revision_pending' => true],
                message: 'Your change is waiting for review. The live listing is unchanged until it is approved.');
        }

        $this->audit->log('marketplace.listing_updated', $request->user(), $listing, ['vendor_id' => $vendor->id]
            + ($status === 'paused' ? ['while_paused' => true] : []));

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh(['category', 'revisions']), withFlags: true));
    }

    public function submit(Request $request, Vendor $vendor, CatalogListing $listing)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if ($listing->status !== 'draft') {
            $hint = $listing->status === 'rejected' ? ' Edit it to address the reviewer\'s note, then submit it again.' : '';

            return ApiResponse::error('invalid_state', "A {$listing->status} listing cannot be submitted.{$hint}", 409);
        }
        $listing->loadMissing('category');
        if (! $listing->category || $listing->category->archived_at) {
            return ApiResponse::error('category_unavailable', 'This category is no longer available, so the listing cannot be submitted.', 422);
        }
        // Field rules may have changed since the draft was saved; never queue a listing staff could not approve.
        AttributeValidator::clean($listing->category, $listing->attributes ?? []);

        try {
            $this->quota->withSlot($vendor, 'listings', function () use ($listing) {
                $listing->update(['status' => 'pending', 'submitted_at' => now(), 'review_reason' => null]);
            }, countPending: true);
        } catch (QuotaException $e) {
            return $this->quotaError($e);
        }

        $this->audit->log('marketplace.listing_submitted', $request->user(), $listing, ['vendor_id' => $vendor->id]);
        $this->notifyMembers($vendor, 'Listing submitted', "\"{$listing->title}\" is waiting for review. We will let you know once it is checked.");
        app(NotificationDispatcher::class)->notifyStaff('marketplace.content.review', 'New listing to review', "{$vendor->name} submitted \"{$listing->title}\".");

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh('category')), message: 'Submitted for review.');
    }

    /**
     * Bring a paused listing back. Needs a free slot, a verified business with an active plan and an active category. A listing that
     * was NOT edited while paused is exactly what staff approved, so it goes straight back live; one that was edited goes back to
     * review (and counts like any submission), because the approved content is no longer what would be shown.
     */
    public function resume(Request $request, Vendor $vendor, CatalogListing $listing)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if ($listing->status !== 'paused') {
            return ApiResponse::error('invalid_state', "Only a paused listing can be resumed (this one is {$listing->status}).", 409);
        }
        $listing->loadMissing('category');
        if (! $listing->category || $listing->category->archived_at) {
            return ApiResponse::error('category_unavailable', 'This category is no longer available, so the listing cannot be resumed.', 422);
        }
        $needsReview = (bool) $listing->edited_while_paused;

        try {
            $this->quota->withSlot($vendor, 'listings', function () use ($listing, $needsReview) {
                $fresh = CatalogListing::whereKey($listing->id)->lockForUpdate()->first();
                if (! $fresh || $fresh->status !== 'paused') {
                    throw new QuotaException('invalid_state', 'That listing is no longer paused.', 409);
                }
                $clear = ['paused_at' => null, 'pause_reason' => null, 'edited_while_paused' => false];
                $needsReview
                    ? $fresh->update($clear + ['status' => 'pending', 'submitted_at' => now(), 'review_reason' => null])
                    : $fresh->update($clear + ['status' => 'published', 'refreshed_at' => now()]);
            }, countPending: $needsReview);
        } catch (QuotaException $e) {
            return $this->quotaError($e);
        }

        $this->audit->log($needsReview ? 'marketplace.listing_resubmitted' : 'marketplace.listing_resumed', $request->user(), $listing, ['vendor_id' => $vendor->id]);
        if ($needsReview) {
            app(NotificationDispatcher::class)->notifyStaff('marketplace.content.review', 'New listing to review', "{$vendor->name} resubmitted \"{$listing->title}\".");
        }

        return ApiResponse::ok(VendorPresenter::listing($listing->fresh('category')),
            message: $needsReview ? 'You edited this listing while it was paused, so it was sent for review.' : 'Listing is live again.');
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

    /**
     * Permanently delete a listing that never reached customers: a draft, a rejected listing or an archived one, with no
     * contact reveals, reports or recorded views (those rows would cascade away with it). Anything with history stays
     * archived instead. Live, pending and paused listings must be archived first.
     */
    public function destroy(Request $request, Vendor $vendor, CatalogListing $listing)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if (! in_array($listing->status, ['draft', 'rejected', 'archived'], true)) {
            return ApiResponse::error('invalid_state', "A {$listing->status} listing cannot be deleted. Archive it first.", 409);
        }
        $history = [
            'contact_reveals' => DB::table('customer_contact_reveals')->where('catalog_listing_id', $listing->id)->count(),
            'reports' => DB::table('marketplace_reports')->where('listing_id', $listing->id)->count(),
            'views' => DB::table('catalog_listing_daily_views')->where('listing_id', $listing->id)->count(),
        ];
        if (array_sum($history) > 0) {
            return ApiResponse::error('has_history', 'Customers have already seen this listing, so it stays archived for your records instead of being deleted.', 409, ['history' => $history]);
        }

        $photos = $listing->revisions()->pluck('data')->flatMap(fn ($d) => [...($d['photo_paths'] ?? []), $d['photo_path'] ?? null, $d['video_path'] ?? null])
            ->merge([...$listing->photoGallery(), $listing->video_path])->filter()->unique()->values();
        $this->audit->log('marketplace.listing_deleted', $request->user(), $listing, ['vendor_id' => $vendor->id, 'title' => $listing->title, 'status' => $listing->status, 'by' => 'vendor']);
        $listing->delete();
        $photos->each(fn ($p) => ListingPhoto::discard($p));

        return ApiResponse::ok(['id' => $listing->id, 'deleted' => true], message: 'Service deleted.');
    }

    /**
     * The gallery after an edit. `remove_photo` clears it; the older single `photo` field replaces the cover;
     * otherwise keep_photos in its order (a number is a position in $base, "nI" the I-th new file; when absent every
     * current photo is kept), then any new files it did not name.
     */
    private function nextGallery(array $base, array $stored, bool $remove, bool $replaceCover, ?array $keep): array
    {
        if ($remove) {
            return [];
        }
        if ($replaceCover) {
            return array_slice([...$stored, ...array_slice($base, 1)], 0, ListingPhoto::MAX);
        }
        $gallery = [];
        $used = [];
        foreach ($keep ?? array_map('strval', array_keys($base)) as $token) {
            $isNew = str_starts_with($token, 'n');
            $i = (int) ($isNew ? substr($token, 1) : $token);
            $path = $isNew ? ($stored[$i] ?? null) : ($base[$i] ?? null);
            if ($path === null) {
                throw ValidationException::withMessages(['keep_photos' => ['That photo is no longer part of this service. Reload and try again.']]);
            }
            $gallery[] = $path;
            if ($isNew) {
                $used[$i] = true;
            }
        }
        foreach ($stored as $i => $path) {
            if (! isset($used[$i])) {
                $gallery[] = $path;
            }
        }
        if (count($gallery) > ListingPhoto::MAX) {
            throw ValidationException::withMessages(['photos' => ['A service can have up to '.ListingPhoto::MAX.' photos.']]);
        }

        return $gallery;
    }

    private function photoError(string $message)
    {
        return ApiResponse::error('validation_error', 'Please check the fields you submitted.', 422, [
            'error' => ['code' => 'validation_error', 'message' => 'Please check the fields you submitted.', 'fields' => ['photos' => [$message]]],
        ]);
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'listing';

        return Str::limit($base, 160, '').'-'.Str::lower(Str::random(6));
    }

    private function decodeMultipartAttributes(Request $request): void
    {
        // A form upload sends these lists as JSON text (an empty list cannot be expressed as form fields).
        foreach (['attributes', 'keep_photos'] as $key) {
            $value = $request->input($key);
            if (! $request->isJson() && is_string($value)) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $request->merge([$key => $decoded]);
                }
            }
        }
    }
}
