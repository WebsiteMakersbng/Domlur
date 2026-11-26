<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogPresenter;
use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\Locality;
use App\Services\Marketplace\Billing\CustomerEntitlementService;
use App\Services\Marketplace\ListingViewTracker;
use App\Support\ApiResponse;
use App\Support\Catalog\ListingPhoto;
use App\Support\Catalog\ListingVideo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ListingController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'category' => ['nullable', 'string', 'max:80'],
            'locality' => ['nullable', 'string', 'max:80'],
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:recent,title'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1'],
            'attr' => ['nullable', 'array'],
            // Comma-separated, for a visitor's saved list. Visibility rules still apply, and no view is counted.
            'slugs' => ['nullable', 'string', 'max:10000'],
        ]);

        $query = CatalogListing::eligible()->with(['category', 'city', 'locality']);
        $category = null;

        if (! empty($data['category'])) {
            $category = CatalogCategory::active()->where('slug', $data['category'])->first();
            if (! $category) {
                return ApiResponse::error('category_not_found', 'That category does not exist.', 404);
            }
            $query->where('category_id', $category->id);
        }

        if (! empty($data['slugs'])) {
            $query->whereIn('slug', explode(',', $data['slugs']));
        }

        if (! empty($data['locality'])) {
            $locality = Locality::where('slug', $data['locality'])->first();
            // An unknown locality is a valid filter with zero matches, not an error.
            $query->where('locality_id', $locality?->id ?? 0);
        }

        if (! empty($data['q'])) {
            // '!' as the LIKE escape char keeps this portable across SQLite and MySQL.
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($data['q'])).'%';
            $query->where(function (Builder $w) use ($like) {
                $w->whereRaw("title LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("summary LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("description LIKE ? ESCAPE '!'", [$like]);
            });
        }

        if ($category && ! empty($data['attr'])) {
            $this->applyAttributeFilters($query, $category, $data['attr']);
        }

        ($data['sort'] ?? 'recent') === 'title'
            ? $query->orderBy('title')->orderBy('id')
            : $query->orderByRaw('COALESCE(refreshed_at, published_at) DESC')->orderByDesc('id');

        $perPage = min((int) ($data['per_page'] ?? config('marketplace.pagination.per_page')), config('marketplace.pagination.max_per_page'));
        $page = $query->paginate($perPage);

        $fieldsByCategory = [];
        $rows = collect($page->items())->map(function (CatalogListing $l) use (&$fieldsByCategory) {
            $fieldsByCategory[$l->category_id] ??= $l->category->activeFields()->get();

            return CatalogPresenter::listing($l, $fieldsByCategory[$l->category_id]);
        })->values();

        return ApiResponse::ok($rows, meta: [
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'last_page' => $page->lastPage(),
        ]);
    }

    /** The newest eligible listing of each featured category, so the home page can show a varied row in one request. */
    public function featured()
    {
        $slugs = config('marketplace.featured_categories');
        $categories = CatalogCategory::active()->whereIn('slug', $slugs)->get()->keyBy('slug');

        $rows = collect($slugs)->map(fn (string $slug) => $categories->get($slug))->filter()->map(function (CatalogCategory $category) {
            $listing = CatalogListing::eligible()->with(['category', 'city', 'locality'])->where('category_id', $category->id)
                ->orderByRaw('COALESCE(refreshed_at, published_at) DESC')->orderByDesc('id')->first();

            return $listing ? CatalogPresenter::listing($listing, $category->activeFields()->get()) : null;
        })->filter()->values();

        return ApiResponse::ok($rows);
    }

    public function show(Request $request, ListingViewTracker $views, string $slug)
    {
        $listing = CatalogListing::eligible()->with(['category', 'city', 'locality', 'vendor'])->where('slug', $slug)->first();
        if (! $listing) {
            return ApiResponse::error('listing_not_found', 'That listing is not available.', 404);
        }

        $viewer = $request->user('sanctum');
        $views->record($request, $listing, $viewer);

        // The exact pin is a Premium detail: an active customer pass sees it, without spending a contact unlock.
        $exact = $viewer && app(CustomerEntitlementService::class)->current($viewer) !== null;
        $response = ApiResponse::ok(CatalogPresenter::listing($listing, $listing->category->activeFields()->get(), detail: true, exactLocation: $exact));
        // The body differs per viewer; one that carries the exact pin must never be stored by a browser, CDN or proxy.
        $response->headers->set('Vary', 'Authorization, Cookie');
        if ($exact) {
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }

    public function video(string $slug)
    {
        $listing = CatalogListing::eligible()->where('slug', $slug)->first();

        return ListingVideo::response($listing?->video_path);
    }

    public function photo(string $slug)
    {
        $listing = CatalogListing::eligible()->where('slug', $slug)->first();

        return ListingPhoto::response($listing ? ListingPhoto::pick($listing->photoGallery(), request()) : null);
    }

    /** Only filterable fields defined for THIS category can be filtered on; keys are checked against that list. */
    private function applyAttributeFilters(Builder $query, CatalogCategory $category, array $attr): void
    {
        $filterable = $category->activeFields()->where('is_filterable', true)->get()->keyBy('key');

        foreach ($attr as $key => $value) {
            $field = $filterable->get($key);
            if (! $field) {
                continue;
            }
            $path = "attributes->{$field->key}";

            switch ($field->type) {
                case 'boolean':
                    $query->where($path, filter_var($value, FILTER_VALIDATE_BOOLEAN));
                    break;
                case 'select':
                    if (is_string($value)) {
                        $query->where($path, $value);
                    }
                    break;
                case 'multiselect':
                    if (is_string($value)) {
                        $query->whereJsonContains($path, $value);
                    }
                    break;
                case 'number':
                    if (is_array($value)) {
                        if (isset($value['min']) && is_numeric($value['min'])) {
                            $query->where($path, '>=', $value['min'] + 0);
                        }
                        if (isset($value['max']) && is_numeric($value['max'])) {
                            $query->where($path, '<=', $value['max'] + 0);
                        }
                    }
                    break;
            }
        }
    }
}
