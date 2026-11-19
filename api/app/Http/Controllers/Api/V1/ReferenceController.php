<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Amenity;
use App\Models\City;
use App\Models\Locality;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class ReferenceController extends Controller
{
    public function cities()
    {
        return ApiResponse::ok(City::where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug']));
    }

    public function localities(Request $request)
    {
        $query = Locality::query()->withCount(['listings' => fn ($q) => $q->where('status', 'approved')]);

        if ($cityId = $request->integer('city_id')) {
            $query->where('city_id', $cityId);
        }
        if ($q = trim((string) $request->input('q', ''))) {
            $query->where('name', 'like', "%$q%");
        }

        $localities = $query->orderByDesc('listings_count')->orderBy('name')->get();

        return ApiResponse::ok($localities->map(fn ($l) => [
            'id' => $l->id,
            'city_id' => $l->city_id,
            'name' => $l->name,
            'slug' => $l->slug,
            'lat' => $l->lat,
            'lng' => $l->lng,
            'listing_count' => $l->listings_count,
        ]));
    }

    public function amenities()
    {
        return ApiResponse::ok(Amenity::orderBy('id')->get(['id', 'name', 'slug', 'icon']));
    }
}
