<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ListingResource;
use App\Models\ContactReveal;
use App\Models\Listing;
use App\Models\ListingPhoto;
use App\Models\PgSharingOption;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ListingController extends Controller
{
    /**
     * Browsing and full detail are always public — the legacy site behind
     * this rebuild hard-walled everything behind login; we deliberately
     * don't. Only the contact reveal below is gated. Detail is public for *approved* listings; see show().
     */
    public function index(Request $request)
    {
        $query = Listing::query()
            ->with(['locality', 'city', 'owner', 'photos', 'amenities', 'pgSharingOptions'])
            ->where('status', 'approved');

        if ($types = $this->csv($request, 'type')) {
            $query->whereIn('type', $types);
        }
        if ($cityId = $request->integer('city_id')) {
            $query->where('city_id', $cityId);
        }
        if ($localityIds = $this->csv($request, 'locality_id')) {
            $query->whereIn('locality_id', $localityIds);
        }
        if ($bhks = $this->csv($request, 'bhk')) {
            $query->whereIn('bhk', $bhks);
        }
        if ($request->filled('rent_min')) {
            $query->where('rent', '>=', (int) $request->input('rent_min'));
        }
        if ($request->filled('rent_max')) {
            $query->where('rent', '<=', (int) $request->input('rent_max'));
        }
        if ($request->filled('deposit_min')) {
            $query->where('deposit', '>=', (int) $request->input('deposit_min'));
        }
        if ($request->filled('deposit_max')) {
            $query->where('deposit', '<=', (int) $request->input('deposit_max'));
        }
        if ($furnishing = $this->csv($request, 'furnishing')) {
            $query->whereIn('furnishing', $furnishing);
        }
        if ($gender = $request->input('gender')) {
            if ($gender !== 'any') {
                $query->whereIn('gender_preference', [$gender, 'any']);
            }
        }
        if ($preferredTenant = $request->input('preferred_tenant')) {
            $query->where('preferred_tenant', $preferredTenant);
        }
        if ($amenitySlugs = $this->csv($request, 'amenity')) {
            foreach ($amenitySlugs as $slug) {
                $query->whereHas('amenities', fn ($q) => $q->where('slug', $slug));
            }
        }
        if ($q = trim((string) $request->input('q', ''))) {
            $query->where(function ($w) use ($q) {
                $w->where('title', 'like', "%$q%")
                    ->orWhere('description', 'like', "%$q%")
                    ->orWhereHas('locality', fn ($l) => $l->where('name', 'like', "%$q%"));
            });
        }

        $total = (clone $query)->count();

        match ($request->input('sort', 'relevance')) {
            'recent' => $query->orderByDesc('posted_at'),
            'rent_asc' => $query->orderBy('rent'),
            'rent_desc' => $query->orderByDesc('rent'),
            default => $query->orderByRaw('COALESCE(bumped_at, posted_at) DESC'),
        };

        $cfg = config('flatxhub.pagination');
        $perPage = min((int) $request->input('per_page', $cfg['per_page']), $cfg['max_per_page']);
        $page = max(1, (int) $request->input('page', 1));

        $listings = $query->forPage($page, $perPage)->get();
        // This route is intentionally public (no auth:sanctum middleware) so guests can
        // browse — but that also means the default 'web' guard behind a bare $request->user()
        // never resolves a Bearer token. Naming the 'sanctum' guard explicitly resolves it
        // when a token IS present, while still returning null for a genuine guest.
        $user = $request->user('sanctum');

        $favIds = $user ? $user->favorites()->pluck('listings.id')->all() : [];
        $revealedIds = $user ? ContactReveal::where('user_id', $user->id)->pluck('listing_id')->all() : [];

        $data = $listings->map(fn ($l) => new ListingResource(
            $l,
            viewer: $user,
            isFavoriteOverride: in_array($l->id, $favIds),
            contactRevealedOverride: in_array($l->id, $revealedIds),
        ));

        return ApiResponse::ok($data, meta: [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => (int) ceil($total / $perPage),
            'showing' => sprintf('Showing %d - %d of %d results', $total ? (($page - 1) * $perPage) + 1 : 0, min($page * $perPage, $total), $total),
        ]);
    }

    public function show(Request $request, Listing $listing)
    {
        // Detail is public for approved listings only. A pending/rejected/other listing answers 404 (not 403) to
        // everyone but its owner and staff, so its existence is not disclosed and its view counter is not touched.
        if (! \App\Policies\ListingPolicy::canView($request->user('sanctum'), $listing)) {
            throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel(Listing::class, [$listing->id]);
        }

        $listing->load(['locality', 'city', 'owner', 'photos', 'amenities', 'pgSharingOptions']);
        $listing->increment('views');

        // See index()'s identical comment — this route has no auth:sanctum middleware
        // (browsing/detail stays public), so the 'sanctum' guard must be named explicitly
        // for $request->user() to ever see a logged-in viewer's Bearer token.
        $user = $request->user('sanctum');
        $isFavorite = $user ? $user->favorites()->where('listings.id', $listing->id)->exists() : false;
        $revealed = $user ? ContactReveal::where('user_id', $user->id)->where('listing_id', $listing->id)->exists() : false;

        $similar = Listing::with(['locality', 'city', 'owner', 'photos', 'amenities', 'pgSharingOptions'])
            ->where('status', 'approved')
            ->where('locality_id', $listing->locality_id)
            ->where('id', '!=', $listing->id)
            // rent is BIGINT UNSIGNED — a plain `rent - ?` underflows in
            // unsigned arithmetic and throws whenever a candidate's rent is
            // lower than this listing's, which is the common case.
            ->orderByRaw('ABS(CAST(rent AS SIGNED) - ?)', [$listing->rent])
            ->limit(6)
            ->get();

        return ApiResponse::ok([
            'listing' => new ListingResource($listing, full: true, viewer: $user, isFavoriteOverride: $isFavorite, contactRevealedOverride: $revealed),
            'similar' => ListingResource::collection($similar->map(fn ($l) => new ListingResource($l, viewer: $user))),
            'quota' => $user ? [
                'used' => ContactReveal::where('user_id', $user->id)->count(),
                'allowed' => config('flatxhub.quota.free_contact_reveals'),
            ] : null,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Listing::class);
        \Log::info('Listing store request', $request->all());

        if ($request->has('meals_included')) {
            $raw = $request->input('meals_included');
            $request->merge([
                'meals_included' => ($raw === null || $raw === '' || $raw === 'null')
                    ? null
                    : (filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $raw),
            ]);
        }

        $data = $request->validate([
            'type'           => ['required', 'in:flat,room,flatmate,pg'],
            'locality_id'    => ['required', 'exists:localities,id'],
            'title'          => ['nullable', 'string', 'max:200'],
            'description'    => ['nullable', 'string'],
            // Rent is required if pg_sharing is not provided; for PG it can also be derived from pg_sharing.
            'rent'           => ['required_without:pg_sharing', 'nullable', 'integer', 'min:1'],
            'deposit'        => ['nullable', 'integer', 'min:0'],
            'maintenance'    => ['nullable', 'integer', 'min:0'],
            'bhk'            => ['nullable', 'integer', 'min:1', 'max:6'],
            'furnishing'     => ['nullable', 'in:unfurnished,semi_furnished,furnished'],
            'meals_included' => ['nullable', 'boolean'],
            'gender_preference' => ['nullable', 'in:male,female,any'],
            'preferred_tenant'  => ['nullable', 'string', 'max:60'],
            'spots'          => ['nullable', 'integer', 'min:1', 'max:6'],
            'available_from' => ['nullable', 'date'],
            'lat'            => ['nullable', 'numeric', 'between:-90,90'],
            'lng'            => ['nullable', 'numeric', 'between:-180,180'],
            'amenity_id'     => ['nullable', 'array'],
            'amenity_id.*'   => ['integer', 'exists:amenities,id'],
            'photos'         => ['nullable', 'array', 'max:12'],
            'photos.*'       => ['image', 'max:6144'],
            // PG-only sharing options — array of {sharing, rent, deposit?}
            'pg_sharing'             => ['nullable', 'array'],
            'pg_sharing.*.sharing'   => ['required_with:pg_sharing', 'integer', 'min:1', 'max:6'],
            'pg_sharing.*.rent'      => ['required_with:pg_sharing', 'integer', 'min:1'],
            'pg_sharing.*.deposit'   => ['nullable', 'integer', 'min:0'],
        ]);

        $locality = \App\Models\Locality::findOrFail($data['locality_id']);
        $title = $data['title'] ?? (ucfirst(str_replace('_', ' ', $data['type'])) . ' in ' . $locality->name);

        // For PG listings the canonical rent is the cheapest sharing tier so
        // that browse cards show a sensible "starting from" price.
        $pgSharing = $data['pg_sharing'] ?? null;
        if (!empty($pgSharing)) {
            $rent = min(array_column($pgSharing, 'rent'));
        } else {
            $rent = (int) ($data['rent'] ?? 0);
        }

        $listing = Listing::create([
            'owner_id'          => $request->user()->id,
            'type'              => $data['type'],
            'city_id'           => $locality->city_id,
            'locality_id'       => $locality->id,
            'title'             => $title,
            'slug'              => Str::slug($title) . '-' . Str::random(6),
            'description'       => $data['description'] ?? null,
            'rent'              => $rent,
            'deposit'           => $data['deposit'] ?? null,
            'maintenance'       => $data['maintenance'] ?? 0,
            'bhk'               => $data['bhk'] ?? null,
            'furnishing'        => $data['furnishing'] ?? 'semi_furnished',
            'meals_included'    => $data['meals_included'] ?? null,
            'gender_preference' => $data['gender_preference'] ?? 'any',
            'preferred_tenant'  => $data['preferred_tenant'] ?? null,
            'spots'             => $data['spots'] ?? 1,
            'available_from'    => $data['available_from'] ?? null,
            // Falls back to the locality's own coordinates when the PM doesn't drop a precise
            // pin — approximate but still lets the map on the listing page show something real,
            // rather than every self-created listing having no location at all.
            'lat'               => $data['lat'] ?? $locality->lat,
            'lng'               => $data['lng'] ?? $locality->lng,
            'status'            => 'pending',
        ]);

        if ($data['type'] === 'pg' && !empty($pgSharing)) {
            $this->syncPgSharingOptions($listing, $pgSharing);
        }

        if (! empty($data['amenity_id'])) {
            $listing->amenities()->sync($data['amenity_id']);
        }

        foreach ($request->file('photos', []) as $i => $file) {
            $path = $file->store('listings', 'public');
            $listing->photos()->create(['path' => $path, 'sort_order' => $i]);
        }

        $listing->load(['locality', 'city', 'owner', 'photos', 'amenities', 'pgSharingOptions']);

        return ApiResponse::ok(
            ['listing' => new ListingResource($listing, full: true, viewer: $request->user())],
            message: 'Your listing is submitted for review.',
            status: 201
        );
    }

    public function update(Request $request, Listing $listing)
    {
        $this->authorize('update', $listing);

        if ($request->has('meals_included')) {
            $raw = $request->input('meals_included');
            $request->merge([
                'meals_included' => ($raw === null || $raw === '' || $raw === 'null')
                    ? null
                    : (filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $raw),
            ]);
        }

        $data = $request->validate([
            'type'           => ['sometimes', 'in:flat,room,flatmate,pg'],
            'locality_id'    => ['sometimes', 'exists:localities,id'],
            'title'          => ['sometimes', 'string', 'max:200'],
            'description'    => ['sometimes', 'nullable', 'string'],
            'rent'           => ['sometimes', 'nullable', 'integer', 'min:1'],
            'deposit'        => ['sometimes', 'nullable', 'integer', 'min:0'],
            'maintenance'    => ['sometimes', 'integer', 'min:0'],
            'bhk'            => ['sometimes', 'nullable', 'integer', 'min:1', 'max:6'],
            'furnishing'     => ['sometimes', 'in:unfurnished,semi_furnished,furnished'],
            'meals_included' => ['sometimes', 'nullable', 'boolean'],
            'gender_preference' => ['sometimes', 'in:male,female,any'],
            'preferred_tenant'  => ['sometimes', 'nullable', 'string', 'max:60'],
            'spots'          => ['sometimes', 'integer', 'min:1', 'max:6'],
            'available_from' => ['sometimes', 'nullable', 'date'],
            'lat'            => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'lng'            => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'amenity_id'     => ['sometimes', 'nullable', 'array'],
            'amenity_id.*'   => ['integer', 'exists:amenities,id'],
            // PG-only sharing options (optional on update — omitting leaves existing tiers unchanged)
            'pg_sharing'           => ['sometimes', 'nullable', 'array', 'min:1'],
            'pg_sharing.*.sharing' => ['required', 'integer', 'min:1', 'max:6'],
            'pg_sharing.*.rent'    => ['required', 'integer', 'min:1'],
            'pg_sharing.*.deposit' => ['nullable', 'integer', 'min:0'],
        ]);

        if (isset($data['locality_id'])) {
            $data['city_id'] = \App\Models\Locality::findOrFail($data['locality_id'])->city_id;
        }

        // If new sharing tiers are provided for a PG, sync them and update the
        // canonical rent to the cheapest tier so browse/search stays consistent.
        $pgSharing = $data['pg_sharing'] ?? null;
        unset($data['pg_sharing']);

        $effectiveType = $data['type'] ?? $listing->type;
        if ($effectiveType === 'pg' && $pgSharing) {
            $this->syncPgSharingOptions($listing, $pgSharing);
            $data['rent'] = min(array_column($pgSharing, 'rent'));
        }

        if (array_key_exists('amenity_id', $data)) {
            $listing->amenities()->sync($data['amenity_id'] ?? []);
            unset($data['amenity_id']);
        }

        $listing->update($data);
        $listing->load(['locality', 'city', 'owner', 'photos', 'amenities', 'pgSharingOptions']);

        return ApiResponse::ok(['listing' => new ListingResource($listing, full: true, viewer: $request->user())]);
    }

    public function destroy(Request $request, Listing $listing)
    {
        $this->authorize('delete', $listing);
        $listing->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    /** Soft-delete has always been one-way in the UI — this is the way back. */
    public function restore(Request $request, int $id)
    {
        $listing = Listing::onlyTrashed()->findOrFail($id);
        $this->authorize('delete', $listing);

        $listing->restore();

        return ApiResponse::ok(['restored' => true]);
    }

    public function showPhoto(Request $request, Listing $listing, ListingPhoto $photo)
    {
        abort_unless(\App\Policies\ListingPolicy::canView($request->user('sanctum'), $listing), 404);

        // Uploaded files have server-generated names. CDN photos keep their
        // original URLs and never go through this local-file response.
        abort_unless(preg_match('/\Alistings\/[A-Za-z0-9][A-Za-z0-9._-]*\z/', $photo->path), 404);
        $disk = \Storage::disk('public');
        abort_unless($disk->exists($photo->path), 404);
        $mime = $disk->mimeType($photo->path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp', 'image/x-ms-bmp'], true), 404);

        return $disk->response($photo->path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Photo records with their real ids — ListingResource's `photos` is a plain string[] used everywhere else, so this is separate, just for the manage-photos view. */
    public function photos(Request $request, Listing $listing)
    {
        $this->authorize('update', $listing);

        return ApiResponse::ok($listing->photos()->orderBy('sort_order')->get()->map(fn (ListingPhoto $p) => [
            'id' => $p->id,
            'path' => $p->url(),
        ]));
    }

    /** Adds one photo to an already-existing listing — creation-time upload is handled in store() above. */
    public function addPhoto(Request $request, Listing $listing)
    {
        $this->authorize('update', $listing);

        $data = $request->validate(['photo' => ['required', 'image', 'max:6144']]);

        $sortOrder = ((int) $listing->photos()->max('sort_order')) + 1;
        $path = $data['photo']->store('listings', 'public');
        $photo = $listing->photos()->create(['path' => $path, 'sort_order' => $sortOrder]);

        return ApiResponse::ok(['id' => $photo->id, 'path' => $photo->url()], status: 201);
    }

    public function removePhoto(Request $request, ListingPhoto $listingPhoto)
    {
        $this->authorize('update', $listingPhoto->listing);

        $listingPhoto->delete();

        return ApiResponse::ok(['deleted' => true]);
    }

    public function bump(Request $request, Listing $listing)
    {
        $this->authorize('bump', $listing);
        $listing->update(['bumped_at' => now()]);

        return ApiResponse::ok(['bumped' => true], message: 'Listing bumped to the top.');
    }

    /**
     * The one gated action. Browsing and detail stay free; revealing a
     * poster's phone number is metered. Re-revealing something already
     * unlocked never costs another credit.
     */
    public function revealContact(Request $request, Listing $listing)
    {
        $user = $request->user();

        // Same visibility rule as show(): a listing the caller may not see answers 404 *before* any quota is read or
        // spent and before any contact detail is touched, so a pending/rejected/expired listing leaks nothing.
        if (! \App\Policies\ListingPolicy::canView($user, $listing)) {
            throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel(Listing::class, [$listing->id]);
        }

        $already = ContactReveal::where('user_id', $user->id)->where('listing_id', $listing->id)->exists();
        $allowed = config('flatxhub.quota.free_contact_reveals');
        $used = ContactReveal::where('user_id', $user->id)->count();

        if (! $already) {
            if ($used >= $allowed) {
                return ApiResponse::error(
                    'quota_exceeded',
                    "You've used all {$allowed} free contacts. Upgrade to Domlur.com Pro for more.",
                    402,
                    ['quota' => ['used' => $used, 'allowed' => $allowed]]
                );
            }
            ContactReveal::create(['user_id' => $user->id, 'listing_id' => $listing->id]);
            $used++;
        }

        return ApiResponse::ok([
            'contact' => ['name' => $listing->owner->name, 'phone' => $listing->owner->phone],
            'quota' => ['used' => $used, 'allowed' => $allowed],
        ]);
    }

    private function csv(Request $request, string $key): array
    {
        $v = $request->input($key);
        if (! $v) {
            return [];
        }

        return is_array($v) ? $v : array_filter(array_map('trim', explode(',', $v)), fn ($s) => $s !== '');
    }

    /**
     * Replace all sharing-tier rows for a PG listing in one operation.
     * Delete-then-insert (rather than upsert) is intentional: it guarantees
     * stale tiers that the PM removed are gone, not just overwritten.
     *
     * @param  array<array{sharing: int, rent: int, deposit: int|null}>  $tiers
     */
    private function syncPgSharingOptions(Listing $listing, array $tiers): void
    {
        $listing->pgSharingOptions()->delete();

        $rows = [];
        foreach ($tiers as $tier) {
            $rows[] = [
                'listing_id' => $listing->id,
                'sharing'    => (int) $tier['sharing'],
                'rent'       => (int) $tier['rent'],
                'deposit'    => isset($tier['deposit']) ? (int) $tier['deposit'] : null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        PgSharingOption::insert($rows);
    }
}

