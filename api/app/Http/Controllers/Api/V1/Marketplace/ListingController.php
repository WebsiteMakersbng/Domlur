<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogPresenter;
use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\Locality;
use App\Services\Marketplace\ListingViewTracker;
use App\Support\ApiResponse;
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
            ? $query->orderBy('title')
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

    public function show(Request $request, ListingViewTracker $views, string $slug)
    {
        $listing = CatalogListing::eligible()->with(['category', 'city', 'locality', 'vendor'])->where('slug', $slug)->first();
        if (! $listing) {
            return ApiResponse::error('listing_not_found', 'That listing is not available.', 404);
        }

        $views->record($request, $listing, $request->user('sanctum'));

        return ApiResponse::ok(CatalogPresenter::listing($listing, $listing->category->activeFields()->get(), detail: true));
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
