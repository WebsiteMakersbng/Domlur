<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogPresenter;
use App\Models\CatalogCategory;
use App\Models\CatalogListing;
use App\Models\Locality;
use App\Support\ApiResponse;

class CategoryController extends Controller
{
    /** Active categories with REAL counts (eligible published listings only). */
    public function index()
    {
        $categories = CatalogCategory::active()
            ->withCount(['listings as eligible_count' => fn ($q) => $q->eligible()])
            // The category's "type" choices (Flat, Villa…), so the category page can link to them without one request each.
            ->with(['activeFields' => fn ($q) => $q->where('is_filterable', true)->where('step', 'type')->where('type', 'select')])
            ->orderBy('sort_order')->orderBy('name')
            ->get();

        return ApiResponse::ok($categories->map(fn ($c) => CatalogPresenter::category($c, (int) $c->eligible_count) + [
            'type_filter' => ($f = $c->activeFields->first()) ? ['key' => $f->key, 'options' => $f->options] : null,
        ])->values());
    }

    /** One category, its public filter definitions, and only the localities that actually have listings. */
    public function show(string $slug)
    {
        $category = CatalogCategory::active()->where('slug', $slug)->first();
        if (! $category) {
            return ApiResponse::error('category_not_found', 'That category does not exist.', 404);
        }

        $count = CatalogListing::eligible()->where('category_id', $category->id)->count();

        $localityCounts = CatalogListing::eligible()
            ->where('category_id', $category->id)
            ->whereNotNull('locality_id')
            ->selectRaw('locality_id, count(*) as c')
            ->groupBy('locality_id')
            ->pluck('c', 'locality_id');

        $localities = Locality::whereIn('id', $localityCounts->keys())->orderBy('name')->get()
            ->map(fn ($l) => ['id' => $l->id, 'slug' => $l->slug, 'name' => $l->name, 'listing_count' => (int) $localityCounts[$l->id]])
            ->values();

        return ApiResponse::ok([
            'category' => CatalogPresenter::category($category, $count),
            'filters' => $category->activeFields()->where('is_filterable', true)->get()->map(fn ($f) => CatalogPresenter::field($f))->values(),
            'localities' => $localities,
        ]);
    }
}
